# DESIGN.md: LP Builder Pro (Internal Admin System)

Design Read: Reading this as an internal landing-page authoring and tracking tool for direct-response marketers, in a calm utilitarian Slate & Cobalt workspace language, dial `ENERGY 1 / RHYTHM 1 / MOTION 1`.

Dial: ENERGY 1 / RHYTHM 1 / MOTION 1

## 1. Identity & Mood
- **Identity:** Utilitarian workspace for publishing fast direct-response pages and managing Meta Pixel / CAPI / Clarity profiles without distraction.
- **Personality:** Crisp, direct, high-contrast, zero ornament. Controls look like controls; data comes first.

## 2. Palette (2 Core Neutrals + 1 Accent, WCAG AA Verified)
- **Canvas Base:** `#f8fafc` (`slate-50`) and Surface `#ffffff` with `#e2e8f0` (`slate-200`) structural borders.
  - *Reason:* Clean separation between workspace chrome and editable page canvas without floating shadows everywhere.
- **Ink / Typography:** Primary `#0f172a` (`slate-900`, `17.4:1` on white), Secondary `#475569` (`slate-600`, `7.58:1` on white, `7.25:1` on `#f8fafc`).
  - *Reason:* Guarantees readability on mobile outdoors and passes WCAG AA (`>= 4.5:1`) across all body and label sizes.
- **Primary Accent:** `#2563eb` (`blue-600`, hover `#1d4ed8` `blue-700`; `#ffffff` text on `#2563eb` = `5.17:1` PASS).
  - *Reason:* Used strictly for the one primary action per screen, active selection ring, and focus-visible outline.
- **Semantic Status Tokens (Text + Icon paired, never color-only):**
  - Published / Success: `#166534` (`green-800`) on `#dcfce7` (`green-100`, `7.12:1` PASS).
  - Draft / Muted: `#334155` (`slate-700`) on `#f1f5f9` (`slate-100`, `9.73:1` PASS).
  - Danger / Delete: `#b91c1c` (`red-700`) on `#fef2f2` (`red-50`, `5.92:1` PASS) or `#ffffff` on `#dc2626` (`red-600`, `4.83:1` PASS).
  - WhatsApp CTA Preset (Builder): `#ffffff` on `#075e54` (`7.67:1` PASS, replacing `#25d366` which failed at `1.98:1`).

## 3. Typography
- **UI Sans:** `Inter`, system-ui fallback.
  - *Reason:* High x-height and tabular clarity for dense form labels, URL slugs, and Pixel IDs at `12px-15px`.
- **Code / Token Mono:** `ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace`.
  - *Reason:* Unambiguous characters for Pure HTML editing, CAPI tokens, and Clarity IDs.
- **Icons:** Material Symbols Outlined (`20px` default), always paired with visible text or `aria-label` + tooltip on compact actions.
  - *Reason:* Single consistent icon language across login, dashboard, tracking, and visual editor (replaces mixed FontAwesome + emoji).

## 4. Layout, Spacing & Touch
- **Spacing Scale:** `4px` base (`8, 12, 16, 24, 32px`), compact header (`56px`), content list immediately above the fold (inline status pills instead of tall stat cards).
  - *Reason:* Maximizes visible landing pages and canvas editing space on 13-inch laptops and phones.
- **Border Radius Hierarchy:** `8px` inputs/chips, `10px` buttons/dropdown items, `14px` cards/modals. Never all-pill.
  - *Reason:* Distinguishes inputs, clickable actions, and container surfaces at a glance.
- **Responsive & Touch:** Minimum `44x44px` hit target on all interactive controls; pinch-to-zoom enabled; Visual Builder uses 3-pane layout at `>= 1024px` and slide-over drawers / bottom bar below `1024px`.
  - *Reason:* Eliminates maintaining a separate broken mobile editor (`builderhp.php`) while holding up across phone, tablet, and desktop.

## 5. Motion & Interaction (Emil Kowalski Standards)
- **Curves:** `--ease-out: cubic-bezier(0.23, 1, 0.32, 1)` for dropdowns/popovers/buttons; `--ease-drawer: cubic-bezier(0.32, 0.72, 0, 1)` for drawers/modals.
- **Durations:** `150ms` button press (`scale(0.97)` on `:active`), `160ms` dropdowns, `220ms` modal enter / `160ms` modal exit. Zero `transition: all`.
- **Guards:** Hover movement gated behind `@media (hover: hover) and (pointer: fine)`; all motion respects `@media (prefers-reduced-motion: reduce)`.
