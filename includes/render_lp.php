<?php
/**
 * Satu mesin render HTML Landing Page untuk:
 * - mode 'live'    (view_page.php)
 * - mode 'preview' (pages/preview.php: tampilkan penuh meski draft, matikan tracking live)
 * - mode 'export'  (pages/export_html.php: file HTML mandiri tanpa bocor token CAPI)
 */
function renderLandingPageHTML(array $page, array $elements, array $pix, array $opts = []): string {
    $mode = $opts['mode'] ?? 'live';
    $isPreview = ($mode === 'preview');
    $isExport = ($mode === 'export');
    $isPublished = (($page['status'] ?? '') === 'published');
    $showActiveControls = $isPublished || $isPreview;
    $enableTracking = ($isPublished && !$isPreview);
    $enableServerBeacon = ($enableTracking && !$isExport);
    $actionPrefix = $opts['action_prefix'] ?? 'actions/';
    $editUrl = $opts['edit_url'] ?? '';

    $metaEvent = $pix['meta_event_name'] ?? 'ViewContent';
    $pixelId = $pix['pixel_id'] ?? '';
    $clarityId = $pix['clarity_id'] ?? '';
    $pageTitle = (string)($page['title'] ?? 'Landing Page');
    $pageSlug = (string)($page['slug'] ?? '');

    $previewBanner = '';
    if ($isPreview) {
        $statusLabel = $isPublished ? 'Aktif' : 'Draft';
        $editBtn = $editUrl !== ''
            ? '<a href="' . htmlspecialchars($editUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#2563eb;color:#fff;text-decoration:none;padding:6px 12px;border-radius:8px;font-weight:600;font-size:13px;">Edit Halaman</a>'
            : '';
        $previewBanner = '<div style="position:sticky;top:0;z-index:9999;background:#0f172a;color:#f8fafc;padding:10px 16px;font-family:system-ui,-apple-system,sans-serif;font-size:13px;display:flex;align-items:center;justify-content:space-between;gap:12px;border-bottom:1px solid #334155;">'
            . '<span><strong>Mode Pratinjau</strong> (' . htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') . ') · Tracking iklan dinonaktifkan</span>'
            . $editBtn
            . '</div>';
    }

    // Script Pixel, Beacon CAPI, Clarity, dan Estafet Parameter Funnel
    $pixelScript = '';
    if ($enableTracking && $pixelId !== '') {
        $extraTrack = ($metaEvent !== 'PageView')
            ? "\n    fbq('track', '" . addslashes($metaEvent) . "');"
            : '';
        $pixelScript .= "\n<script>\n"
            . "    !function(f,b,e,v,n,t,s)\n"
            . "    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?\n"
            . "    n.callMethod.apply(n,arguments):n.queue.push(arguments)};\n"
            . "    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';\n"
            . "    n.queue=[];t=b.createElement(e);t.async=!0;\n"
            . "    t.src=v;s=b.getElementsByTagName(e)[0];\n"
            . "    s.parentNode.insertBefore(t,s)}(window, document,'script',\n"
            . "    'https://connect.facebook.net/en_US/fbevents.js');\n"
            . "    fbq('init', '" . htmlspecialchars($pixelId, ENT_QUOTES, 'UTF-8') . "');\n"
            . "    fbq('track', 'PageView');" . $extraTrack . "\n"
            . "</script>\n"
            . "<noscript><img height=\"1\" width=\"1\" style=\"display:none\" src=\"https://www.facebook.com/tr?id="
            . htmlspecialchars($pixelId, ENT_QUOTES, 'UTF-8') . "&ev=" . urlencode($metaEvent) . "&noscript=1\"/></noscript>";
    }

    $beaconScript = '';
    if ($enableServerBeacon && $pixelId !== '') {
        $beaconUrl = addslashes($actionPrefix . 'pageview.php');
        $beaconScript = "\n<script>\n"
            . "(function() {\n"
            . "    function getCookie(name) {\n"
            . "        const value = `; \${document.cookie}`;\n"
            . "        const parts = value.split(`; \${name}=`);\n"
            . "        if (parts.length === 2) return parts.pop().split(';').shift();\n"
            . "        return '';\n"
            . "    }\n"
            . "    const urlParams = new URLSearchParams(window.location.search);\n"
            . "    const fbclid = urlParams.get('fbclid');\n"
            . "    if (fbclid && !getCookie('_fbc')) {\n"
            . "        const exp = new Date(); exp.setDate(exp.getDate() + 90);\n"
            . "        document.cookie = `_fbc=fb.1.\${Date.now()}.\${fbclid}; expires=\${exp.toUTCString()}; path=/; SameSite=Lax`;\n"
            . "    }\n"
            . "    const fbc = getCookie('_fbc') || fbclid || '';\n"
            . "    const fbp = getCookie('_fbp') || '';\n"
            . "    const payload = {\n"
            . "        page_slug: '" . addslashes($pageSlug) . "',\n"
            . "        event: '" . addslashes($metaEvent) . "',\n"
            . "        fbp: fbp,\n"
            . "        fbc: fbc,\n"
            . "        user_agent: navigator.userAgent\n"
            . "    };\n"
            . "    const blob = new Blob([JSON.stringify(payload)], { type: 'application/json' });\n"
            . "    if (navigator.sendBeacon) {\n"
            . "        navigator.sendBeacon('{$beaconUrl}', blob);\n"
            . "    } else {\n"
            . "        fetch('{$beaconUrl}', { method: 'POST', body: blob, keepalive: true }).catch(function(){});\n"
            . "    }\n"
            . "})();\n"
            . "</script>";
    }

    $clarityScript = '';
    if ($enableTracking && $clarityId !== '') {
        $clarityScript = "\n<script>\n"
            . "window.addEventListener('load', function() {\n"
            . "    setTimeout(function() {\n"
            . "        (function(c,l,a,r,i,t,y){\n"
            . "            c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};\n"
            . "            t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+i;\n"
            . "            y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);\n"
            . "        })(window, document, 'clarity', 'script', '" . htmlspecialchars($clarityId, ENT_QUOTES, 'UTF-8') . "');\n"
            . "        if (typeof clarity === 'function') {\n"
            . "            clarity('set', 'PageName', '" . addslashes($pageTitle) . "');\n"
            . "            clarity('set', 'PageSlug', '" . addslashes($pageSlug) . "');\n"
            . "        }\n"
            . "    }, 2000);\n"
            . "});\n"
            . "</script>";
    }

    $funnelScript = "\n<script>\n"
        . "document.addEventListener('DOMContentLoaded', function() {\n"
        . "    const urlParams = new URLSearchParams(window.location.search);\n"
        . "    const CTA_SELECTOR = 'a[href*=\"co.php\"], a[href*=\"co-free.php\"], a.custom-button, a.btn-cta, a[href*=\"pixelcrm\"]';\n"
        . "    function appendParams(el) {\n"
        . "        const href = el.getAttribute('href');\n"
        . "        if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;\n"
        . "        try {\n"
        . "            const url = new URL(href, window.location.origin);\n"
        . "            let modified = false;\n"
        . "            urlParams.forEach(function(val, key) {\n"
        . "                if (!url.searchParams.has(key)) {\n"
        . "                    url.searchParams.set(key, val);\n"
        . "                    modified = true;\n"
        . "                }\n"
        . "            });\n"
        . "            if (modified) el.setAttribute('href', url.toString());\n"
        . "        } catch (e) {}\n"
        . "    }\n"
        . "    if (urlParams.toString()) {\n"
        . "        document.querySelectorAll(CTA_SELECTOR).forEach(appendParams);\n"
        . "        document.addEventListener('click', function(e) {\n"
        . "            const targetBtn = e.target.closest(CTA_SELECTOR);\n"
        . "            if (targetBtn) appendParams(targetBtn);\n"
        . "        }, true);\n"
        . "    }\n"
        . "    const fbclid = urlParams.get('fbclid');\n"
        . "    if (fbclid) {\n"
        . "        document.querySelectorAll('.fbc-input, input[name=\"fbclid\"]').forEach(function(inp) {\n"
        . "            if (!inp.value) inp.value = fbclid;\n"
        . "        });\n"
        . "    }\n"
        . "    document.querySelectorAll('.input-nowa, input[name=\"nomor_wa\"]').forEach(function(inp) {\n"
        . "        inp.addEventListener('blur', function() {\n"
        . "            const phone = this.value.trim().replace(/[^0-9]/g, '');\n"
        . "            if (phone.length >= 5 && phone.startsWith('0')) {\n"
        . "                this.value = '62' + phone.substring(1);\n"
        . "            }\n"
        . "        });\n"
        . "    });\n"
        . "});\n"
        . "</script>";

    // ==========================================
    // MODE 1: PURE HTML
    // ==========================================
    if (!empty($page['is_pure_html'])) {
        if (!$showActiveControls) {
            return "<!DOCTYPE html><html lang=\"id\"><head><meta charset=\"UTF-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><meta name=\"robots\" content=\"noindex,nofollow\"><title>Belum Dibuka</title></head><body style=\"font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;text-align:center;\"><div style=\"background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:32px;max-width:420px;\"><h1 style=\"font-size:18px;margin:0 0 8px;\">Halaman Belum Dibuka</h1><p style=\"font-size:14px;color:#475569;margin:0;\">Penjualan atau pendaftaran pada halaman ini sedang ditutup.</p></div></body></html>";
        }

        $rawHtml = (string)($page['pure_html_content'] ?? '');
        $headInject = $pixelScript . $beaconScript . $clarityScript;

        if ($headInject !== '') {
            if (stripos($rawHtml, '</head>') !== false) {
                $rawHtml = preg_replace('/<\/head>/i', $headInject . "\n</head>", $rawHtml, 1);
            } else {
                $rawHtml = $headInject . "\n" . $rawHtml;
            }
        }

        if ($previewBanner !== '') {
            if ( preg_match('/<body[^>]*>/i', $rawHtml) ) {
                $rawHtml = preg_replace('/(<body[^>]*>)/i', '$1' . "\n" . $previewBanner, $rawHtml, 1);
            } else {
                $rawHtml = $previewBanner . "\n" . $rawHtml;
            }
        }

        if (stripos($rawHtml, '</body>') !== false) {
            $rawHtml = preg_replace('/<\/body>/i', $funnelScript . "\n</body>", $rawHtml, 1);
        } else {
            $rawHtml .= "\n" . $funnelScript;
        }

        return $rawHtml;
    }

    // ==========================================
    // MODE 2: VISUAL BUILDER ELEMENTS
    // ==========================================
    $hasFaq = false;
    ob_start();
    foreach ($elements as $element) {
        $type = (string)($element['type'] ?? '');
        $content = (string)($element['content'] ?? '');
        $styles = json_decode((string)($element['styles'] ?? ''), true) ?: [];

        $bgColor = (string)($styles['bg_color'] ?? '#ffffff');
        $textColor = (string)($styles['text_color'] ?? '#0f172a');
        $link = (string)($styles['link'] ?? '#');

        switch ($type) {
            case 'header':
                echo "<div class='header-element' style='background-color:" . htmlspecialchars($bgColor, ENT_QUOTES, 'UTF-8') . ";color:" . htmlspecialchars($textColor, ENT_QUOTES, 'UTF-8') . ";padding:12px;border-radius:8px;'>{$content}</div>";
                break;

            case 'paragraph':
                echo "<div class='paragraph-element' style='background-color:" . htmlspecialchars($bgColor, ENT_QUOTES, 'UTF-8') . ";color:" . htmlspecialchars($textColor, ENT_QUOTES, 'UTF-8') . ";padding:10px;border-radius:8px;'>{$content}</div>";
                break;

            case 'divider':
                $thickness = preg_replace('/[^0-9]/', '', (string)($styles['thickness'] ?? '2')) ?: '2';
                $rawDivStyle = (string)($styles['divider_style'] ?? 'solid');
                $divStyle = in_array($rawDivStyle, ['solid', 'dashed', 'dotted'], true) ? $rawDivStyle : 'solid';
                $margin = (int)($styles['margin'] ?? 20);
                echo "<div class='divider-element' style='margin:{$margin}px 0;'><hr style='border:0;height:0;border-top:{$thickness}px {$divStyle} " . htmlspecialchars($textColor, ENT_QUOTES, 'UTF-8') . ";margin:0;'></div>";
                break;

            case 'image':
                if (trim($content) !== '') {
                    $imgClass = (string)($styles['img_class'] ?? 'img-fluid rounded');
                    $altText = (string)($styles['alt_text'] ?? $pageTitle);
                    echo "<div class='image-element'>"
                        . "<img src='" . htmlspecialchars(trim($content), ENT_QUOTES, 'UTF-8') . "'"
                        . " class='" . htmlspecialchars($imgClass, ENT_QUOTES, 'UTF-8') . "'"
                        . " alt='" . htmlspecialchars($altText, ENT_QUOTES, 'UTF-8') . "'"
                        . " loading='lazy' decoding='async'>"
                        . "</div>";
                }
                break;

            case 'button':
                $btnSize = (string)($styles['btn_size'] ?? '');
                $btnText = $content !== '' ? $content : 'Lanjutkan';
                if ($showActiveControls) {
                    if (!$isExport) {
                        $forwardKeys = ['lead_id', 'fbclid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
                        foreach ($forwardKeys as $pKey) {
                            if (!empty($_GET[$pKey]) && strpos($link, $pKey . '=') === false) {
                                $sep = strpos($link, '?') !== false ? '&' : '?';
                                $link .= $sep . $pKey . '=' . urlencode((string)$_GET[$pKey]);
                            }
                        }
                    }
                    $relAttr = strpos($link, 'http') === 0 ? ' rel="noopener"' : '';
                    echo "<div class='button-element'>"
                        . "<a href='" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "'"
                        . " class='custom-button " . htmlspecialchars($btnSize, ENT_QUOTES, 'UTF-8') . "'"
                        . " style='background:" . htmlspecialchars($bgColor, ENT_QUOTES, 'UTF-8') . ";color:" . htmlspecialchars($textColor, ENT_QUOTES, 'UTF-8') . ";'{$relAttr}>"
                        . htmlspecialchars($btnText, ENT_QUOTES, 'UTF-8')
                        . "</a></div>";
                } else {
                    echo "<div class='coming-soon-notice'><p>Penjualan belum dibuka.</p></div>";
                }
                break;

            case 'form':
                if ($showActiveControls) {
                    $formData = json_decode($content, true);
                    if (is_array($formData)) {
                        $formPid = $formData['produk_id'] ?? ($styles['produk_id'] ?? '');
                        $btnLabel = !empty($formData['btn_text']) ? $formData['btn_text'] : 'Dapatkan Panduan Gratis';
                        $formAction = !empty($formData['action_url']) ? $formData['action_url'] : ($styles['action_url'] ?? 'https://app.edumuslim.my.id/pixelcrm/co-free.php');
                    } else {
                        $formPid = !empty($styles['produk_id']) ? (int)$styles['produk_id'] : (is_numeric($content) ? (int)$content : '');
                        $btnLabel = !empty($styles['btn_text']) ? $styles['btn_text'] : (($content !== '' && !is_numeric($content)) ? $content : 'Dapatkan Panduan Gratis');
                        $formAction = !empty($styles['action_url']) ? $styles['action_url'] : 'https://app.edumuslim.my.id/pixelcrm/co-free.php';
                    }

                    $curFbclid = htmlspecialchars((string)($_GET['fbclid'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $btnBg = !empty($styles['btn_bg']) ? $styles['btn_bg'] : '#047857'; // WCAG AA 5.48:1 with white
                    $btnColor = !empty($styles['btn_color']) ? $styles['btn_color'] : '#ffffff';

                    echo "<div class='lead-form-element' style='background:" . htmlspecialchars($bgColor, ENT_QUOTES, 'UTF-8') . ";'>"
                        . "<form action='" . htmlspecialchars((string)$formAction, ENT_QUOTES, 'UTF-8') . "' method='POST' class='lead-magnet-form'>";
                    if ($formPid !== '') {
                        echo "<input type='hidden' name='id' value='" . (int)$formPid . "'>";
                    }
                    echo "<input type='hidden' name='fbclid' class='fbc-input' value='{$curFbclid}'>"
                        . "<div style='position:absolute;left:-9999px;top:-9999px;opacity:0;pointer-events:none;' aria-hidden='true'>"
                        . "<input type='text' name='website_url' tabindex='-1' autocomplete='off'></div>"
                        . "<div class='lf-field'>"
                        . "<label style='color:" . htmlspecialchars($textColor, ENT_QUOTES, 'UTF-8') . ";'>Nama Lengkap</label>"
                        . "<input type='text' name='nama' required minlength='3' maxlength='70' placeholder='Masukkan nama Anda'>"
                        . "</div>"
                        . "<div class='lf-field'>"
                        . "<label style='color:" . htmlspecialchars($textColor, ENT_QUOTES, 'UTF-8') . ";'>Nomor WhatsApp</label>"
                        . "<input type='tel' name='nomor_wa' class='input-nowa' required inputmode='numeric' pattern='[0-9]{10,15}' minlength='10' maxlength='15' placeholder='081234567890'>"
                        . "<small>Materi dikirim ke nomor WhatsApp ini.</small>"
                        . "</div>"
                        . "<button type='submit' class='btn-submit-lead' style='background:" . htmlspecialchars((string)$btnBg, ENT_QUOTES, 'UTF-8') . ";color:" . htmlspecialchars((string)$btnColor, ENT_QUOTES, 'UTF-8') . ";'>"
                        . htmlspecialchars((string)$btnLabel, ENT_QUOTES, 'UTF-8')
                        . "</button>"
                        . "<p class='lf-note'>Data Anda dijaga dan tidak dibagikan ke pihak lain.</p>"
                        . "</form></div>";
                } else {
                    echo "<div class='coming-soon-notice'><p>Pendaftaran belum dibuka.</p></div>";
                }
                break;

            case 'youtube':
                $videoId = preg_replace('/[^a-zA-Z0-9_-]/', '', $content);
                if ($videoId !== '') {
                    $videoSize = (string)($styles['video_size'] ?? 'ratio-16x9');
                    echo "<div class='youtube-element'><div class='" . htmlspecialchars($videoSize, ENT_QUOTES, 'UTF-8') . "'>"
                        . "<iframe src='https://www.youtube.com/embed/" . htmlspecialchars($videoId, ENT_QUOTES, 'UTF-8') . "'"
                        . " title='Video YouTube' allow='accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share' allowfullscreen loading='lazy'></iframe>"
                        . "</div></div>";
                }
                break;

            case 'html':
                echo "<div class='custom-html-element'>{$content}</div>";
                break;

            case 'video':
                if ($content !== '') {
                    $poster = !empty($styles['poster']) ? " poster='" . htmlspecialchars((string)$styles['poster'], ENT_QUOTES, 'UTF-8') . "'" : '';
                    $controls = (!isset($styles['controls']) || $styles['controls']) ? ' controls' : '';
                    $autoplay = !empty($styles['autoplay']) ? ' autoplay' : '';
                    echo "<div class='video-element'><video{$controls}{$autoplay}{$poster}><source src='" . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . "' type='video/mp4'></video></div>";
                }
                break;

            case 'audio':
                if ($content !== '') {
                    $controls = (!isset($styles['controls']) || $styles['controls']) ? ' controls' : '';
                    $autoplay = !empty($styles['autoplay']) ? ' autoplay' : '';
                    $loop = !empty($styles['loop']) ? ' loop' : '';
                    echo "<div class='audio-element'><audio{$controls}{$autoplay}{$loop}><source src='" . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . "' type='audio/mpeg'></audio></div>";
                }
                break;

            case 'iframe':
                if ($content !== '') {
                    $height = htmlspecialchars((string)($styles['height'] ?? '400px'), ENT_QUOTES, 'UTF-8');
                    $allowFs = (!isset($styles['allow_fullscreen']) || $styles['allow_fullscreen']) ? ' allowfullscreen' : '';
                    echo "<div class='iframe-element'><iframe src='" . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . "' style='width:100%;height:{$height};border:1px solid #cbd5e1;border-radius:8px;'{$allowFs}></iframe></div>";
                }
                break;

            case 'faq':
                $faqs = json_decode($content, true) ?: [];
                if (is_array($faqs) && !empty($faqs)) {
                    $hasFaq = true;
                    echo "<div class='faq-element' style='background:" . htmlspecialchars($bgColor, ENT_QUOTES, 'UTF-8') . ";color:" . htmlspecialchars($textColor, ENT_QUOTES, 'UTF-8') . ";'>";
                    foreach ($faqs as $i => $item) {
                        $q = htmlspecialchars((string)($item['q'] ?? ($item['question'] ?? '')), ENT_QUOTES, 'UTF-8');
                        $a = htmlspecialchars((string)($item['a'] ?? ($item['answer'] ?? '')), ENT_QUOTES, 'UTF-8');
                        $isFirst = ($i === 0);
                        $expanded = $isFirst ? 'true' : 'false';
                        $symbol = $isFirst ? '−' : '+';
                        $openClass = $isFirst ? ' is-open' : '';

                        echo "<div class='faq-item{$openClass}'>"
                            . "<button type='button' class='faq-question' aria-expanded='{$expanded}' style='color:inherit;'>"
                            . "<span>{$q}</span><span class='faq-toggle' data-open='−' data-close='+' aria-hidden='true'>{$symbol}</span>"
                            . "</button>"
                            . "<div class='faq-answer'><div class='faq-answer-inner'><p>" . nl2br($a) . "</p></div></div>"
                            . "</div>";
                    }
                    echo "</div>";
                }
                break;
        }
        echo "<div class='element-spacing'></div>";
    }
    $bodyContent = ob_get_clean();

    $robotsMeta = !$isPublished ? "\n<meta name=\"robots\" content=\"noindex, nofollow\">" : '';
    $faqScript = $hasFaq ? "\n<script>\n"
        . "document.addEventListener('DOMContentLoaded', function() {\n"
        . "    document.querySelectorAll('.faq-question').forEach(function(btn) {\n"
        . "        btn.addEventListener('click', function() {\n"
        . "            const item = this.closest('.faq-item');\n"
        . "            const isOpen = item.classList.contains('is-open');\n"
        . "            const faqRoot = item.closest('.faq-element');\n"
        . "            faqRoot.querySelectorAll('.faq-item').forEach(function(el) {\n"
        . "                el.classList.remove('is-open');\n"
        . "                const b = el.querySelector('.faq-question');\n"
        . "                const t = el.querySelector('.faq-toggle');\n"
        . "                if (b) b.setAttribute('aria-expanded', 'false');\n"
        . "                if (t) t.textContent = t.dataset.close;\n"
        . "            });\n"
        . "            if (!isOpen) {\n"
        . "                item.classList.add('is-open');\n"
        . "                this.setAttribute('aria-expanded', 'true');\n"
        . "                const toggle = this.querySelector('.faq-toggle');\n"
        . "                if (toggle) toggle.textContent = toggle.dataset.open;\n"
        . "            }\n"
        . "        });\n"
        . "    });\n"
        . "});\n"
        . "</script>" : '';

    return "<!DOCTYPE html>\n"
        . "<html lang=\"id\">\n"
        . "<head>\n"
        . "<meta charset=\"UTF-8\">\n"
        . "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n"
        . "<title>" . htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . "</title>\n"
        . "<link rel=\"icon\" href=\"/favicon.ico\">"
        . $robotsMeta . "\n"
        . "<link rel=\"preconnect\" href=\"https://fonts.googleapis.com\">\n"
        . "<link rel=\"preconnect\" href=\"https://fonts.gstatic.com\" crossorigin>\n"
        . "<link href=\"https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap\" rel=\"stylesheet\">"
        . $pixelScript
        . "\n<style>\n"
        . ":root{--ease-out:cubic-bezier(0.23,1,0.32,1)}\n"
        . "*{box-sizing:border-box}\n"
        . "body{font-family:'Nunito',system-ui,-apple-system,sans-serif;background:#f1f5f9;color:#0f172a;margin:0;padding:0;line-height:1.6}\n"
        . "h1,h2,h3{line-height:1.3;margin:0 0 0.35em}\n"
        . "p{margin:0 0 0.5em}\n"
        . ".page-container{max-width:700px;margin:20px auto;padding:20px 36px 36px;background:#fff;border-radius:14px;border:1px solid #e2e8f0;box-shadow:0 4px 16px rgba(15,23,42,0.06)}\n"
        . ".content-wrapper{padding:20px 24px}\n"
        . ".element-spacing{margin-bottom:28px}\n"
        . ".element-spacing:last-child{margin-bottom:0}\n"
        . "@media(max-width:768px){.page-container{margin:10px;padding:12px;border-radius:12px}.content-wrapper{padding:12px 8px}.element-spacing{margin-bottom:22px}}\n"
        . ".header-element,.paragraph-element{margin-bottom:8px}\n"
        . ".image-element{text-align:center;margin:0 auto}\n"
        . ".image-element img{max-width:100%;height:auto;max-height:480px;border-radius:10px}\n"
        . ".button-element{text-align:center}\n"
        . ".custom-button{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:13px 28px;text-decoration:none;border-radius:10px;font-weight:700;font-size:20px;line-height:1.25;max-width:100%;transition:transform 150ms var(--ease-out),box-shadow 150ms ease}\n"
        . ".custom-button:active,.btn-submit-lead:active{transform:scale(0.97)}\n"
        . ".custom-button:focus-visible,.btn-submit-lead:focus-visible,.faq-question:focus-visible,.lead-form-element input:focus-visible{outline:2px solid #2563eb;outline-offset:2px}\n"
        . "@media(hover:hover) and (pointer:fine){.custom-button:hover{transform:translateY(-2px);box-shadow:0 6px 16px rgba(15,23,42,0.14)}.faq-question:hover{background:rgba(15,23,42,0.03)}}\n"
        . ".custom-button.btn-sm{padding:10px 20px;font-size:17px}\n"
        . ".custom-button.btn-lg{padding:15px 32px;font-size:24px}\n"
        . ".lead-form-element{max-width:480px;margin:16px auto;padding:24px;border-radius:14px;border:1px solid #cbd5e1;box-shadow:0 4px 14px rgba(15,23,42,0.05)}\n"
        . ".lf-field{margin-bottom:16px;text-align:left}\n"
        . ".lf-field label{display:block;font-weight:700;font-size:14px;margin-bottom:6px}\n"
        . ".lf-field input{width:100%;min-height:46px;padding:12px 14px;border-radius:8px;border:1px solid #94a3b8;font-size:15px;color:#0f172a;background:#fff}\n"
        . ".lf-field small{display:block;margin-top:5px;font-size:12px;color:#475569}\n"
        . ".btn-submit-lead{width:100%;min-height:48px;padding:14px 20px;font-size:16px;font-weight:800;border-radius:10px;border:none;cursor:pointer;transition:transform 150ms var(--ease-out),opacity 150ms ease}\n"
        . ".lf-note{text-align:center;margin:12px 0 0;font-size:12px;color:#475569}\n"
        . ".coming-soon-notice{text-align:center;padding:24px 16px;background:#fef2f2;border-radius:10px;border:1px dashed #dc2626;color:#b91c1c;font-weight:700}\n"
        . ".coming-soon-notice p{margin:0}\n"
        . ".youtube-element,.video-element,.audio-element,.iframe-element{margin:0 auto;max-width:100%}\n"
        . ".video-element video{max-width:100%;height:auto;border-radius:10px}\n"
        . ".audio-element{background:#f8fafc;padding:16px;border-radius:10px;border:1px solid #e2e8f0}\n"
        . ".audio-element audio{width:100%}\n"
        . ".ratio-16x9,.ratio-4x3,.ratio-1x1{position:relative;height:0;overflow:hidden;border-radius:10px}\n"
        . ".ratio-16x9{padding-bottom:56.25%}.ratio-4x3{padding-bottom:75%}.ratio-1x1{padding-bottom:100%}\n"
        . ".ratio-16x9 iframe,.ratio-4x3 iframe,.ratio-1x1 iframe{position:absolute;top:0;left:0;width:100%;height:100%;border:0}\n"
        . ".faq-element{border-radius:12px;border:1px solid rgba(15,23,42,0.12);overflow:hidden}\n"
        . ".faq-item{border-bottom:1px solid rgba(15,23,42,0.1)}\n"
        . ".faq-item:last-child{border-bottom:none}\n"
        . ".faq-question{width:100%;min-height:48px;padding:14px 16px;background:transparent;border:0;cursor:pointer;font:inherit;font-weight:700;text-align:left;display:flex;justify-content:space-between;align-items:center;gap:12px}\n"
        . ".faq-toggle{font-size:1.25em;width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}\n"
        . ".faq-answer{display:grid;grid-template-rows:0fr;transition:grid-template-rows 200ms var(--ease-out)}\n"
        . ".faq-item.is-open .faq-answer{grid-template-rows:1fr}\n"
        . ".faq-answer-inner{overflow:hidden;padding:0 16px}\n"
        . ".faq-item.is-open .faq-answer-inner{padding:0 16px 16px}\n"
        . ".ql-align-center{text-align:center}.ql-align-right{text-align:right}.ql-align-justify{text-align:justify}\n"
        . ".ql-size-small{font-size:0.8em}.ql-size-large{font-size:1.4em}.ql-size-huge{font-size:2.1em}\n"
        . "blockquote{border-left:4px solid #2563eb;margin:12px 0;font-style:italic;color:#334155;background:#f8fafc;padding:14px 16px;border-radius:0 8px 8px 0}\n"
        . "@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:0.01ms!important;transition-duration:0.01ms!important;transform:none!important}}\n"
        . "</style>\n"
        . "</head>\n"
        . "<body>"
        . $previewBanner
        . "\n<div class=\"page-container\"><div class=\"content-wrapper\">"
        . $bodyContent
        . "</div></div>"
        . $beaconScript
        . $faqScript
        . $clarityScript
        . $funnelScript
        . "\n</body>\n</html>";
}
