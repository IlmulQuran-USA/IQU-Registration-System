# IQU Registration — Claude Code rules

Read this file and `DESIGN.md` at the start of every session in this repo.

## 1. What this project is

WordPress plugin `iqu-registration` (v3.7.20) for Ilm-Ul-Quran USA (IQU), an online Quran learning nonprofit serving Muslim families in the US and Canada. Plain PHP, vanilla JS + jQuery, plain CSS. No build step, no Composer, no npm in the plugin itself.

| Surface | Entry points | Styles / scripts |
|---|---|---|
| Public forms (shortcodes `[iqu_registration_form]`, `[iqu_summer_form]`, `[iqu_weekend_form]`) | `public/class-iqu-form.php`, `class-iqu-summer-form.php`, `class-iqu-weekend-form.php` | `public/css/form.css`, `public/js/form.js`, `public/js/dob.js` |
| Admin (menu slug `iqu-registrations`) | `admin/class-iqu-admin.php` (dashboard, lists, view), coupon, waitlist, enrollment, discount ledger, Zeffy | `admin/css/admin.css`, `admin/js/admin.js`, `pager.js`, `chart-defaults.js` (Chart.js 4.4.1) |
| Billing (Stripe) | `includes/billing/bootstrap.php`, `admin/billing/*` | `admin/css/billing.css`, `admin/js/billing.js` |
| Zeffy payments | `admin/class-iqu-zeffy-admin.php`, `includes/class-iqu-zeffy-*` | `admin/css/zeffy.css`, `admin/js/zeffy.js` |

Bootstrap and load order: `iqu-registration.php`. Billing classes load on `plugins_loaded` priority 20; one-time migrations run on `init` priority 12.

## 2. Code conventions

- Every PHP file starts with the `ABSPATH` guard.
- Keep each file's existing line endings (most files are CRLF, some are LF). Do not convert a whole file.
- Comments mix Bangla and English. Keep that style, and tag new changes with the next version, e.g. `// 3.7.21: …`.
- Version bump: change the `Version:` header and `IQU_VERSION` together. CSS/JS are cache-busted by `IQU_VERSION`.
- CDN assets are version-pinned with integrity hashes (`IQU_CDN`). Never use `@latest`, ranges or unpinned URLs. A new CDN library needs an exact version and an integrity hash.
- WordPress security on every change: nonce check, capability check (`manage_options` / the class `CAP`), `$wpdb->prepare()`, sanitize input, escape output (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`).
- Admin icons come from `IQU_Icons` (inline Lucide SVG, 24×24, 2px stroke, `aria-hidden`). No emoji as UI icons, no icon fonts.
- No new dependency, framework or build tool without asking first.

## 3. Money and student data — ask before touching

- Stripe billing (`includes/billing/*`: webhook, arrears, refund, chase, payouts), Zeffy, coupons and the discount ledger: do not change amounts, pricing logic, webhook handling or DB schema without explicit approval. Explain the change and its effect on existing families first.
- Billed students are archived, never hard-deleted (`class-iqu-archive.php`). Keep that rule.
- Schema changes go through the owning class's `maybe_upgrade()`. Never drop tables or columns.
- Work only against the local site. Never run anything against ilmulquranus.org. Stripe in test mode only.
- Submitting a form locally can send real emails and Telegram notifications (`IQU_Mailer`, `IQU_Notifier`, `IQU_Telegram`). Ask before submitting any form, and confirm those are pointed at test targets.
- Do not add new keys, phone numbers or email addresses in code. Existing constants stay in `iqu-registration.php`.

## 4. Design rules

- Read `DESIGN.md` before creating or changing any UI. Use its tokens; no one-off hex, px or shadow values.
- There are two design systems: public forms (`--iqu-primary` …, Poppins) and admin (`--iqu-navy` …, system font). Never mix them.
- Change only what was asked. No drive-by restyling of other screens.
- Class prefixes: `.iqu-` (admin and public), `.iquz-` (Zeffy), `.wk-` (Weekend program). Scope selectors under the plugin wrappers (`.iqu-admin-wrap`, `.iqu-billing`, `.iqu-form-wrapper`) so the theme and core WP admin are not affected.
- `!important` only to beat theme or third-party CSS, with a one-line comment saying why.
- Never: gradient-text headlines, purple-to-blue gradients, emoji icon tiles, glassmorphism, decorative WebGL or stock-photo filler. IQU's look is calm, clear and trustworthy for parents.
- Respect Islamic etiquette in copy and imagery: modest dress, the Mushaf shown respectfully (never on the floor or under other objects), respectful wording for the Quran and the Prophet ﷺ. New illustrations follow the existing style in `assets/images/weekend-hero.png` (see `DESIGN.md`).

### Non-negotiable UX and accessibility

- Hit targets at least 24×24px; at least 44×44px for touch controls and close (X) buttons on mobile.
- Never add `user-scalable=no` or `maximum-scale`. The viewport tag belongs to the theme; do not touch it.
- Every async action (form submit, AJAX buttons in admin) shows a pending state: button disabled, spinner (WP `.spinner` in admin) or "Saving…" text, and is re-enabled with a visible message on error.
- Visible keyboard focus: `outline: var(--iqu-focus-outline); outline-offset: 2px;` in admin, the equivalent in forms.
- Text contrast at least 4.5:1 (3:1 for large or bold text at 18.66px+). Check the "Known issues" list in `DESIGN.md`.
- Respect `prefers-reduced-motion` (the pattern already exists in the CSS).
- Inputs keep a visible label, correct `autocomplete`, and an error message tied with `aria-describedby`.

## 5. How the installed tools fit this project

- **Impeccable** — `/impeccable critique|audit|polish|harden|adapt <one target>`. One screen or one component at a time. `PRODUCT.md` comes from `/impeccable init`. Do **not** run `/impeccable document`: `DESIGN.md` is written from the real CSS; if a regenerate is ever wanted, diff it against the current file first.
- **web-design-guidelines (Vercel)** — accessibility and UX review of the forms and admin tables.
- **design-taste-frontend (Taste Skill)** — only for a brand-new public marketing section (for example a new program hero). Never for admin screens and never to restyle existing forms. Follow `DESIGN.md` over its defaults; no shaders or bundled stock photos.
- **Playwright MCP** — the visual QA loop below.

## 6. Visual QA loop (Playwright MCP)

Local URLs — edit these to match the local install:

- `SITE` = `http://localhost/wordpress` (XAMPP: C:\xampp\htdocs\wordpress)
- Admin dashboard: `SITE/wp-admin/admin.php?page=iqu-registrations` (other screens: the `page=` slug of the screen you changed)
- Public forms: `SITE/<page-with-iqu_registration_form>`, `SITE/<page-with-iqu_summer_form>`, `SITE/<page-with-iqu_weekend_form>`

After any UI change:

1. `browser_navigate` to the changed screen. If the WordPress login page appears, stop and ask the user to log in inside the opened browser window (the profile is kept). Never type a password.
2. Check the widths 1440, 1024, 782 (WP admin breakpoint), 600 and 375 with `browser_resize`.
3. At each width: `browser_take_screenshot`, `browser_snapshot` for structure, `browser_console_messages` for JS errors.
4. Click every element you touched. Confirm: no horizontal page scroll, wide tables scroll inside their own container, close (X) buttons and CTAs stay inside their card, no text overlap, pending states show.
5. Fix and repeat. In the final message, list the screens and widths checked.

## 7. Release

The plugin folder is web-accessible on the server, so these files must never ship: `CLAUDE.md`, `DESIGN.md`, `PRODUCT.md`, `.claude/`, `.agents/`, `.mcp.json`, `.impeccable/`, `.playwright-mcp/`, `node_modules/`, the setup and release scripts. Build the upload zip with `make-release.ps1` (Windows) or `make-release.sh`, which read `.distignore`.
