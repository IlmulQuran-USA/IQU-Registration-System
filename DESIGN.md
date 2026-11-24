# DESIGN.md — IQU Registration

Source of truth for every UI change in this plugin. Values below are taken from the plugin's own CSS (v3.7.20), not from a borrowed brand. When this file and the CSS disagree, the CSS wins and this file gets updated.

The plugin has **two design systems**. Pick the one for the surface you are working on and never mix them.

---

## A. Public forms (parents and students)

Files: `public/css/form.css`, `public/js/form.js`. Wrapper: `.iqu-form-wrapper` / `.iqu-form`.

### Tone
Warm, calm and trustworthy for Muslim families. Clear steps, plain English, generous spacing. Parents fill these on phones, so mobile comes first.

### Color tokens (`:root` in form.css)

| Token | Value | Use |
|---|---|---|
| `--iqu-primary` | `#1a5276` | Headings, links, focus ring, primary UI |
| `--iqu-primary-dark` | `#143f5a` | Hover/pressed of primary; text on gold |
| `--iqu-accent` | `#f0b429` | Submit button, highlights (never as text on white) |
| `--iqu-success` | `#1a8a45` | Success states |
| `--iqu-danger` | `#c0392b` | Errors, required marks |
| `--iqu-border` | `#dbe4ec` | Card and section borders |
| `--iqu-surface` | `#f7fafc` | Soft section backgrounds |
| Input text | `#000` | Inputs, selects, placeholders (55% opacity). Deliberately black, not gray |
| Input border | `#c7d2dc` (2px bottom border) | Default input edge |

Weekend Ilm Program only (`.wk-*`): `--wk-deep #123f63`, `--wk-teal #0e9490`, `--wk-teal-dark #0b6f6c`, `--wk-orange #f7941d`, `--wk-cream #fdf9ef`, `--wk-sky #e8f4f8`.

### Typography
- Family: `"Poppins", sans-serif`. The theme loads Poppins; the plugin does not enqueue it. Do not add another web font.
- Inputs 15px; submit 16px / 700; compact button 15px.

### Shape, depth, spacing
- Inputs: radius 6px, padding 10px 12px, about 46–48px tall.
- Cards and panels: radius 10–16px (12px is the most common).
- Focus: border `#1a5276` + `box-shadow: 0 0 0 3px rgba(26,82,118,.12)`.
- Inset input shadow: `inset 0 1px 2px rgba(16,42,66,.04)`.
- Hero height: `--iqu-hero-min-h` 460px desktop, 360px mobile (one number controls both enrollment pages).

### Components
- `.iqu-btn-submit` — gold gradient `#f0b429 → #e09000`, radius 15px, padding 14px 42px, lift 2px on hover, 65% opacity when disabled. `.iqu-btn-compact` for smaller contexts.
- Phone field: intl-tel-input 23.0.10 (flag sprites pinned to CDN URLs; change both if the version changes).
- Date fields: flatpickr 4.6.13 (pinned).

### Breakpoints
`1024px` (desktop split layout), `600px` (main mobile switch), plus `460px` / `425px` small-phone tweaks.

### Imagery
Soft 3D cartoon style as in `assets/images/weekend-hero.png`: modestly dressed teacher and children, Mushaf on the desk, crescent and mosque silhouette in pale mint, accents in teal, navy and gold. Payment logos are the official Zelle and Zeffy SVGs in `assets/images/`.

---

## B. Admin (staff dashboard, lists, billing)

Files: `admin/css/admin.css` (base), `admin/css/billing.css` (loads after admin.css), `admin/css/zeffy.css`. Wrappers: `.iqu-admin-wrap`, `.iqu-billing`.

### Tone
Dense but quiet working tool. Numbers first, color only to signal meaning. Matches core WP admin rather than fighting it.

### Color tokens (`:root` in admin.css)

| Token | Value | Use |
|---|---|---|
| `--iqu-navy` | `#2f4b68` | Primary buttons, headings |
| `--iqu-blue` | `#1e5fa0` | Links, focus outline |
| `--iqu-green` | `#1a8a45` | Paid, active, success |
| `--iqu-gold` | `#c98a00` | Pending, warning. As text, darken it (see below) |
| `--iqu-orange` | `#d05a10` | Attention |
| `--iqu-red` | `#b03030` | Overdue, delete, errors |
| `--iqu-purple` | `#5a3ab5` | Discounts / special categories |
| `--iqu-teal` | `#0b7a75` | Secondary category |
| `--iqu-text1` | `#1a1a2e` | Body text; primary button hover |
| `--iqu-text2` | `#6b7280` | Secondary text (4.5:1 on `--iqu-bg2`, the minimum) |
| `--iqu-bg1` | `#ffffff` | Cards |
| `--iqu-bg2` | `#f4f7fb` | Page/section background |
| `--iqu-bdr` | `#e3ebf2` | Borders |

Gold as text: `color: color-mix(in srgb, var(--iqu-gold) 65%, var(--iqu-text1));` (≈5:1 on bg2, the pattern already used in billing.css). Plain `--iqu-gold` on white is only 2.95:1 — icons and tints only.

Tones: `.iqu-tone--{navy|blue|green|gold|orange|purple|red|teal|neutral}` set `--iqu-tone`. Soft tinted squares and pills: `color-mix(in srgb, var(--iqu-tone) var(--iqu-tint), var(--iqu-bg1))` with `--iqu-tint: 11%`.

Zeffy screens only: `--z-purple #5b4ce0` (Zeffy brand), `--z-green #0f9d58`, `--z-amber #c98a00`, `--z-red #d13438`, `--z-ink #111827`, `--z-mute #6b7280`, `--z-line #e5e7eb`, `--z-bg #f7f7fb`. Do not use these outside `.iquz-*`.

### Scales — every new component uses these, no one-off values

- Spacing: `--iqu-space-1..6` = 4, 8, 12, 16, 20, 24px
- Type: `--iqu-text-2xs` 10 · `xs` 11 · `sm` 12 · `md` 13 · `lg` 15 · `xl` 17 · `2xl` 22 · `3xl` 28px
- Radius: `--iqu-radius-sm/md/lg` 5px · `--iqu-radius-xl` 12px (header card) · `--iqu-radius-icon` 10px · `--iqu-radius-pill` 999px
- Shadow: `--iqu-shadow-sm` `0 1px 3px rgba(0,0,0,.04)` · `--iqu-shadow-md` `0 2px 8px rgba(26,82,118,.06)`
- Font: `--iqu-font-sans` (system stack), `--iqu-font-mono` (SF Mono / Cascadia Code / Fira Code)
- Avatar: `--iqu-avatar-size` 42px (initials)
- Focus: `--iqu-focus-outline` `2px solid var(--iqu-blue)` + `outline-offset: 2px`

### Components
- `.iqu-card` — bg1, 1px `--iqu-bdr`, radius-lg, shadow-sm, overflow hidden.
- Stat/KPI card — `IQU_Icons::stat_head()`: icon on a tinted square in the card's tone, number on the same row. KPI grid uses `--iqu-kpi-n` / `--iqu-kpi-per-row`.
- Buttons — `.iqu-btn--primary` (navy fill, white text; hover to text1), `.iqu-btn--secondary` (white, navy text/border; hover bg2), `.iqu-btn--danger`. Weight 600, radius-md, 0.15s transitions.
- Icons — `IQU_Icons` only: Lucide outline, 24×24 grid, 2px stroke, round caps, `aria-hidden`. Add new shapes to that class.
- Long lists — `IQU_Pager` + `pager.js` (live search, per-page buttons). Reuse it; do not build another pager.
- Charts — Chart.js 4.4.1 with `chart-defaults.js`; colors from the tone tokens.

### Breakpoints
`782px` (WordPress admin's own breakpoint — keep it), `1023/1024px`, `600px`, `1400px` (wide).

---

## Shared rules

- Hit targets 24×24px minimum; 44×44px on touch.
- `prefers-reduced-motion: reduce` turns off transforms and transitions (pattern already in form.css, admin.css and billing.css).
- Async actions show a pending state and recover visibly on error.
- No gradient text, no purple-to-blue gradients, no emoji as icons, no glassmorphism.

## Known issues — raise with the user before changing (brand decisions)

1. **Submit button contrast.** White text on `#f0b429` is 1.86:1 and on `#e09000` 2.57:1. At 16px bold this counts as normal text, so WCAG asks for 4.5:1. One option: `--iqu-primary-dark` (`#143f5a`) text on the gold, 5.97:1.
2. **Weekend palette.** White on `--wk-orange` is 2.28:1 and on `--wk-teal` 3.71:1 — teal is OK only for large/bold text, orange not for text.
3. **Three reds** (`#c0392b` public, `#b03030` admin, `#d13438` Zeffy). Acceptable per surface; do not add a fourth.
4. **`!important` load in form.css** (about 160, mostly to beat the theme). Do not add more without a reason comment.
