<?php
if (!defined('ABSPATH')) exit;

/**
 * Class IQU_Billing_Page
 *
 * IQU Registrations → Billing. One menu item with tabs:
 *   Student Billing (default) · Payments · Payouts · Reports · Add Student · Import · Settings
 *
 * Student Billing tab: every enrollment in a monthly program, its fee, its billing
 * status and the actions. Several families can be sent links at once.
 *
 * 3.7.20: "Export" (CSV or Excel) downloads the list itself: every student matching the status pill and search,
 * through the same filter as the screen (filtered_rows), not only the page shown.
 *
 * Security:
 * - manage_options only; the bulk send and the export have a nonce.
 * - Selections from the URL are re-checked on the server before anything
 *   is created; fees always come from IQU_Billing_Pricing.
 * - At most 25 families per bulk send.
 * - All output is escaped.
 */
class IQU_Billing_Page
{
    public const SLUG          = IQU_Admin::BILLING_SLUG; // the main tab row's "Billing" opens this page
    public const PAYMENTS_SLUG = 'iqu-billing-payments';
    public const BULK_SLUG     = 'iqu-billing-bulk';
    private const CAP          = 'manage_options';
    private const A_BULK       = 'iqu_billing_bulk_send';
    public const A_EXPORT      = 'iqu_billing_students_export'; // 3.7.20
    private const A_BULK_EMAIL = 'iqu_billing_bulk_email'; // 3.7.22: Send email to selected
    private const TX           = 'iqu_billing_bulk_';
    /** Rows per page, as on the dashboard: 10 / 20 / 30, default 10. */
    private const BULK_MAX     = 25;

    /** Programs billed monthly. Summer is a one-time fee paid at enrollment. */
    public const MONTHLY_FORMS = ['free'];

    public static function init(): void
    {
        add_action('admin_menu', [__CLASS__, 'register'], 19);
        add_action('admin_head', [__CLASS__, 'hide_tab_pages']); // after WordPress has checked access
        add_action('admin_post_' . self::A_BULK, [__CLASS__, 'handle_bulk']);
        add_action('admin_post_' . self::A_BULK_EMAIL, [__CLASS__, 'handle_bulk_email']); // 3.7.22
        add_action('admin_post_' . self::A_EXPORT, [__CLASS__, 'handle_export']); // 3.7.20
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_style']);
        // more than IQU_Pager::LOCAL_MAX students: the table card alone, for live search and paging
        IQU_Pager::remote('iqu-students', function () { self::students_region(self::students_context()); }, self::CAP);
    }

    /** Billing screens, plus the Enroll for Free list (Import button). */
    public static function enqueue_style(string $hook): void
    {
        if (strpos($hook, 'iqu-billing') === false && strpos($hook, 'iqu-list-free') === false) return;
        wp_enqueue_style('iqu-billing-style', IQU_PLUGIN_URL . 'admin/css/billing.css', ['iqu-admin-style'], IQU_VERSION);
        if (strpos($hook, 'iqu-billing') === false) return;
        // Tables, CSV of what is shown, charts. Chart.js ("chartjs") is registered by IQU_Admin on every IQU screen.
        $deps = ['chartjs', 'iqu-chart-defaults', 'iqu-pager'];
        if (strpos($hook, IQU_Billing_Add_Student::PAGE_SLUG) !== false) {
            // Add Student: the website's own Date of Birth control (Month | Day | Year), loaded before billing.js
            wp_enqueue_script('iqu-dob', IQU_PLUGIN_URL . 'public/js/dob.js', [], IQU_VERSION, true);
            $deps[] = 'iqu-dob';
        }
        wp_enqueue_script('iqu-billing-js', IQU_PLUGIN_URL . 'admin/js/billing.js', $deps, IQU_VERSION, true);
    }

    /** Hand chart definitions to admin/js/billing.js (call while rendering a billing screen). */
    public static function chart_data(array $charts): void
    {
        wp_add_inline_script('iqu-billing-js', 'window.IQU_BILLING = ' . wp_json_encode(['charts' => array_values($charts)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) . ';', 'before');
    }

    public static function register(): void
    {
        add_submenu_page('iqu-registrations', 'Student Billing — IQU', 'Billing', self::CAP, self::SLUG, [__CLASS__, 'render_students']);
        add_submenu_page('iqu-registrations', 'Billing Payments — IQU', 'Billing Payments', self::CAP, self::PAYMENTS_SLUG, [__CLASS__, 'render_payments']);
        add_submenu_page('iqu-registrations', 'Send Links — IQU', 'Send Links', self::CAP, self::BULK_SLUG, [__CLASS__, 'render_bulk']);
    }

    /** Only "Billing" shows in the menu; the rest are tabs inside it. */
    public static function hide_tab_pages(): void
    {
        foreach ([self::PAYMENTS_SLUG, self::BULK_SLUG, 'iqu-billing-add-student', 'iqu-billing-import', 'iqu-billing-settings', 'iqu-billing-reports', 'iqu-billing-payouts'] as $slug) {
            remove_submenu_page('iqu-registrations', $slug);
        }
    }

    /** Shared top bar with the tabs for every billing screen (same markup as the other IQU screens). */
    /**
     * The Billing tab row: the main Dashboard first (the same page as the main tab row's
     * "Dashboard", from IQU_Admin), then the Billing pages. key => [label, page slug].
     */
    public const TABS = [
        'dashboard' => [IQU_Admin::DASHBOARD_LABEL, IQU_Admin::DASHBOARD_SLUG],
        'students'  => ['Student Billing', self::SLUG],
        'payments'  => ['Payments', self::PAYMENTS_SLUG],
        'payouts'   => ['Payouts', 'iqu-billing-payouts'],
        'reports'   => ['Reports', 'iqu-billing-reports'],
        'add'       => ['Add Student', 'iqu-billing-add-student'],
        'import'    => ['Import', 'iqu-billing-import'],
        'settings'  => ['Settings', 'iqu-billing-settings'],
    ];

    public static function tabs(string $active): void
    {
        $tabs = self::TABS;
        echo '<div class="iqu-top-bar"><div class="iqu-top-bar-left">'
            . '<div class="iqu-logo-mark iqu-billing-logo" role="img" aria-label="IQU Logo"></div>'
            . '<div><div class="iqu-page-title">Billing</div><div class="iqu-page-sub">Ilm-Ul-Quran USA — Monthly tuition</div></div>'
            . '</div><div class="iqu-top-bar-right"><nav class="iqu-tabs" aria-label="Billing">';
        foreach ($tabs as $key => [$label, $slug]) {
            printf(
                '<a href="%s" class="iqu-tab%s">%s</a>',
                esc_url(admin_url('admin.php?page=' . $slug)),
                $key === $active ? ' iqu-tab-active' : '',
                esc_html($label)
            );
        }
        echo '</nav></div></div><hr class="wp-header-end">';
        // Shown on every Billing tab until dismissed, after the link key changed (IQU_Link_Keys).
        IQU_Link_Keys::render_renewed_notice();
    }

    /**
     * Page header under the tabs: title, one-line description, actions on the right
     * (secondary buttons first, primary last). $actions is trusted HTML built by the caller.
     */
    public static function page_header(string $title, string $desc, string $actions = ''): void
    {
        echo '<div class="iqu-page-head"><div class="iqu-page-head-text">'
            . '<h1 class="iqu-page-head-title">' . esc_html($title) . '</h1>'
            . ($desc !== '' ? '<p class="iqu-page-head-desc">' . esc_html($desc) . '</p>' : '')
            . '</div>'
            . ($actions !== '' ? '<div class="iqu-page-head-actions iqu-btn-group">' . $actions . '</div>' : '')
            . '</div>';
    }

    /** "Test mode. …" as a slim note for the page header's right side (escaped HTML). */
    public static function mode_note(string $text): string
    {
        return '<p class="iqu-mode-note" role="note"><span class="iqu-mode-dot" aria-hidden="true"></span><strong>Test mode.</strong> ' . esc_html($text) . '</p>';
    }

    /** A Dashicon for a button label (decorative: the button text says what it does). */
    public static function icon(string $name): string
    {
        return '<span class="dashicons dashicons-' . esc_attr($name) . '" aria-hidden="true"></span>';
    }

    /**
     * "Import" with two choices, CSV or Excel (.xlsx): each opens the Import page with its file picker set to
     * that type (format=csv / format=xlsx). Student Billing, Reports and the Enroll for Free list.
     */
    public static function import_choice(string $class = 'iqu-btn iqu-btn--secondary'): string
    {
        return IQU_Export::choice(['label' => 'Import', 'class' => $class, 'icon' => self::icon('upload'), 'href' => admin_url('admin.php?page=' . IQU_Billing_Import::PAGE_SLUG)]);
    }

    /** Chip colour for an account status: gold, green, red or neutral (see admin/css/billing.css). */
    public static function status_tone(string $status): string
    {
        if ($status === 'ending') return 'gold'; // 3.7.0: "Ends {date}"
        return ['link_sent' => 'gold', 'active' => 'green', 'failed' => 'red'][self::group_for_status($status)] ?? 'neutral';
    }

    // ------------------------------------------------------------
    // Data
    // ------------------------------------------------------------

    /** Every monthly enrollment with its fee and billing state (3.7.12: shared with the Daily Summary — IQU_Billing_Service::student_rows). */
    public static function rows(): array
    {
        return IQU_Billing_Service::student_rows(self::MONTHLY_FORMS);
    }

    private static function group_for_status(string $status): string
    {
        return IQU_Billing_Service::group_for_status($status);
    }

    /** Dot colour of each status filter pill (the status chip tones; "All" is navy). */
    private const GROUP_TONES = [
        'all' => 'navy', 'not_set_up' => 'neutral', 'needs_course' => 'blue', 'link_sent' => 'gold',
        'active' => 'green', 'failed' => 'red', 'not_billed' => 'muted',
    ];

    private const GROUPS = [
        'all'          => 'All',
        'not_set_up'   => 'Not set up',
        'needs_course' => 'Needs course',
        'link_sent'    => 'Link sent',
        'active'       => 'Active',
        'failed'       => 'Payment problem',
        'not_billed'   => 'Not billed',
    ];

    // ------------------------------------------------------------
    // Student Billing tab
    // ------------------------------------------------------------

    /** What the Student Billing search looks in (lower case): name, email, guardian, WhatsApp (also its digits), IQU number. */
    private static function search_text(array $r): string
    {
        $wa = (string) ($r['reg']['whatsapp'] ?? '');
        return mb_strtolower($r['reg']['first_name'] . ' ' . $r['reg']['last_name'] . ' ' . $r['reg']['email'] . ' ' . $r['reg']['guardian_name'] . ' ' . $wa . ' ' . preg_replace('/\D+/', '', $wa) . ' iqu-' . $r['reg']['id'] . ' #' . $r['reg']['id'], 'UTF-8');
    }

    /** 3.7.20: the status pill (show) and search (q) of a request: ['filter' => group key or 'all', 'q' => text]. */
    public static function list_filter(array $src): array
    {
        $filter = sanitize_key(is_string($src['show'] ?? null) ? $src['show'] : 'all');
        if (!isset(self::GROUPS[$filter])) $filter = 'all';
        $q = trim(sanitize_text_field(wp_unslash(is_string($src['q'] ?? null) ? $src['q'] : '')));
        return ['filter' => $filter, 'q' => $q];
    }

    /**
     * 3.7.20: the students the list shows for a status pill and search — the one filter of the screen and of Export, so
     * the list and the file can never differ. $rows: self::rows() (students marked Left or Archived are already out).
     */
    public static function filtered_rows(array $rows, string $filter, string $q): array
    {
        return array_values(array_filter($rows, function ($r) use ($filter, $q) {
            if ($filter !== 'all' && $r['group'] !== $filter) return false;
            if ($q === '') return true;
            // Case-insensitive in any language (mb_), partial: name, guardian, email, WhatsApp (also its digits), IQU number.
            return mb_strpos(self::search_text($r), mb_strtolower($q, 'UTF-8'), 0, 'UTF-8') !== false;
        }));
    }

    /**
     * The students for the request's status pill (show), search (q) and page. Up to IQU_Pager::LOCAL_MAX
     * students: every one is sent and pager.js filters and pages them (local); more: one page.
     */
    private static function students_context(): array
    {
        $rows = self::rows();
        ['filter' => $filter, 'q' => $q] = self::list_filter($_GET);
        $shown = self::filtered_rows($rows, $filter, $q);

        $local = IQU_Pager::local(count($rows));
        $out = $on = [];
        if ($local) {
            $id = fn(array $r) => (int) $r['reg']['id'];
            ['pager' => $pager, 'out' => $out, 'shown' => $on] = IQU_Pager::local_view(array_map($id, $rows), array_map($id, $shown), $_GET);
        } else {
            // The shared pager (IQU_Pager): this list is filtered in PHP, then one page of it is shown.
            $pager = IQU_Pager::from($_GET, count($shown));
            $shown = array_slice($shown, $pager['offset'], $pager['per']);
        }
        return ['rows' => $rows, 'filter' => $filter, 'q' => $q, 'local' => $local, 'shown_rows' => $shown, 'pager' => $pager, 'out' => $out, 'shown' => $on,
            // The list with the current filter chip, search and page size (encoded: add_query_arg does not).
            // "All" is the default: left out, so the same view has one address
            'pager_url' => IQU_Pager::url(self::SLUG, ['show' => $filter === 'all' ? '' : $filter, 'q' => $q, 'per_page' => $pager['per']])];
    }

    public static function render_students(): void
    {
        if (!current_user_can(self::CAP)) wp_die('You do not have permission to view this page.', 403);

        $c = self::students_context();
        ['rows' => $rows, 'filter' => $filter, 'q' => $q, 'pager' => $pager, 'pager_url' => $pager_url] = $c;

        $counts = array_fill_keys(array_keys(self::GROUPS), 0);
        $monthly_active = 0.0;
        foreach ($rows as $r) {
            $counts['all']++;
            $counts[$r['group']]++;
            if ($r['group'] === 'active' && $r['acc']) $monthly_active += (float) $r['p']['net'];
        }

        $per   = $pager['per'];
        $list  = fn(array $args = []) => $pager_url($args);

        $not_set_up_total = 0.0;
        foreach ($rows as $r) if ($r['group'] === 'not_set_up') $not_set_up_total += (float) $r['p']['net'];
        ?>
<div class="wrap iqu-admin-wrap iqu-billing">
    <?php self::tabs('students'); ?>
    <?php self::page_header('Student Billing', 'Everyone on monthly tuition. Send payment links to families who are not set up yet, and follow up on payment problems.'); ?>
    <?php echo class_exists('IQU_Billing_Stop_Admin') ? IQU_Billing_Stop_Admin::left_notice() : ''; // 3.7.9; escaped inside ?>
    <?php IQU_Billing_Send::flash_notice(); // 3.7.21: "Email sent to …" / why not, after a row's Send email; escaped inside ?>

    <?php $missing = count(array_filter($rows, fn($r) => !$r['acc'] && IQU_Billing_Pricing::course_missing($r['reg']))); if ($missing): ?>
    <div class="notice notice-warning inline" data-course-missing-notice>
        <p>
            <strong><?php echo $missing === 1 ? '1 student has no course.' : $missing . ' students have no course.'; ?></strong>
            Billing cannot start for their families until a course is chosen, because the monthly fee depends on it.
            <a href="<?php echo esc_url($list(['show' => 'needs_course'])); ?>" data-iqu-set="show=needs_course"
                data-iqu-set-for="iqu-students">Show them</a>, then use <em>Choose course</em> on each row.
        </p>
    </div>
    <?php endif; ?>

    <?php if (!IQU_Stripe::is_ready()): ?>
    <div class="notice notice-error inline">
        <p><?php echo esc_html(IQU_Stripe::not_ready_reason()); ?></p>
    </div>
    <?php elseif (IQU_Stripe::expected_mode() === 'test'): ?>
    <div class="notice notice-warning inline">
        <p><strong>Test mode.</strong> No real money moves, and emails only go to our own addresses — never to families.
        </p>
    </div>
    <?php endif; ?>

    <!-- ── Metric Cards ─────────────────────────────── -->
    <div class="iqu-metrics">
        <?php
                $cards = [
                    // label, value, accent, icon (IQU_Icons), tone, sub-line
                    ['Monthly students', (string) $counts['all'], 'total', 'users', 'navy', ''],
                    ['Billing active', (string) $counts['active'], 'l1', 'check-circle', 'green', ''],
                    ['Not set up yet', (string) $counts['not_set_up'], 'l2', 'user-plus', 'gold', IQU_Pricing::format($not_set_up_total) . '/mo'],
                    ['Payment problems', (string) $counts['failed'], 'problem', 'alert-circle', 'red', ''],
                ];
                foreach ($cards as [$label, $value, $accent, $icon, $tone, $sub]): ?>
        <div class="iqu-metric iqu-stat">
            <div class="iqu-metric-accent iqu-metric-accent--<?php echo $accent; ?>"></div>
            <?php echo IQU_Icons::stat_head($icon, $tone, esc_html($value)); ?>
            <div class="iqu-metric-lbl"><?php echo esc_html($label); ?></div>
            <?php if ($sub !== ''): ?><div class="iqu-metric-sub"><?php echo esc_html($sub); ?></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ── Status filter ────────────────────────────── -->
    <nav class="iqu-seg iqu-billing-filters" aria-label="Billing status" data-iqu-tabs="is-active">
        <?php foreach (self::GROUPS as $key => $label): // with JavaScript a pill filters the list in place (data-iqu-set) ?>
        <a href="<?php echo esc_url($list(['show' => $key])); ?>"
            class="iqu-seg-pill<?php echo $filter === $key ? ' is-active' : ''; ?>"
            <?php echo $filter === $key ? ' aria-current="page"' : ''; ?>
            data-iqu-set="show=<?php echo $key === 'all' ? '' : esc_attr($key); ?>"
            data-iqu-set-for="iqu-students"><span
                class="iqu-seg-dot iqu-seg-dot--<?php echo esc_attr(self::GROUP_TONES[$key] ?? 'neutral'); ?>"
                aria-hidden="true"></span><?php echo esc_html($label); ?><span
                class="iqu-billing-count"><?php echo (int) $counts[$key]; ?></span></a>
        <?php endforeach; ?>
    </nav>

    <!-- ── Filter Bar ────────────────────────────────── -->
    <div class="iqu-billing-toolbar">
        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="iqu-filter-bar" role="search"
            data-iqu-live="iqu-students">
            <input type="hidden" name="page" value="<?php echo esc_attr(self::SLUG); ?>">
            <?php if ($filter !== 'all'): ?><input type="hidden" name="show"
                value="<?php echo esc_attr($filter); ?>"><?php endif; ?>
            <?php if ($per !== IQU_Pager::DEFAULT): ?><input type="hidden" name="per_page"
                value="<?php echo (int) $per; ?>"><?php endif; ?>
            <label class="screen-reader-text" for="iqu-q">Search students</label>
            <input id="iqu-q" type="search" name="q" value="<?php echo esc_attr($q); ?>"
                placeholder="Name, email, WhatsApp or IQU number" data-iqu-search="contains">
            <?php echo IQU_Pager::live_status() . IQU_Pager::noscript_submit('Search', 'iqu-btn iqu-btn--secondary'); // results update as you type ?>
        </form>
        <div class="iqu-btn-group iqu-billing-toolbar-actions">
            <?php echo self::import_choice(); // Import → CSV or Excel: the Import page, set to that file type ?>
            <?php // 3.7.20: Export → CSV or Excel of this list (pill + search, every page); pager.js keeps the links on the list's filter
                    echo IQU_Export::choice(['label' => 'Export', 'class' => 'iqu-btn iqu-btn--secondary', 'icon' => self::icon('download'), 'href' => self::export_url($filter, $q),
                        'attrs' => ['data-iqu-export' => 'show,q', 'data-iqu-export-for' => 'iqu-students']]); // escaped inside ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=iqu-billing-add-student')); ?>"
                class="iqu-btn iqu-btn--primary"><?php echo self::icon('plus-alt2'); ?>Add existing student</a>
        </div>
    </div>

    <?php self::students_region($c); ?>
    <?php echo class_exists('IQU_Billing_Stop_Admin') ? IQU_Billing_Stop_Admin::left_dialog() : ''; // 3.7.9: the Left dialog, once; escaped inside ?>
    <?php echo IQU_Billing_Send::list_email_form(); // 3.7.21: the rows' Send email buttons submit this form (no nested forms); escaped inside ?>
    <?php // 3.7.22: "Send email to selected" submits this form (POST + nonce); the script adds the ticked accounts[] ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="iqu-bulk-email-form"
        data-max="<?php echo (int) self::BULK_MAX; ?>" hidden>
        <input type="hidden" name="action" value="<?php echo esc_attr(self::A_BULK_EMAIL); ?>">
        <?php wp_nonce_field(self::A_BULK_EMAIL); ?>
    </form>
</div>
<script>
(function() {
    // Delegated: live search replaces the table, so the elements are looked up on every change.
    // 3.7.22: the ticked families (account ids, once each: brothers and sisters share one account)
    function accounts(form) {
        var seen = {};
        form.querySelectorAll('input[name="accounts[]"]:checked').forEach(function(b) {
            seen[b.value] = 1;
        });
        return Object.keys(seen);
    }

    function sync() {
        var form = document.getElementById('iqu-bulk-form'),
            btn = document.getElementById('iqu-bulk-btn'),
            ebtn = document.getElementById('iqu-bulk-email-btn');
        if (!form) return;
        if (btn) { // payment links: only ids[] ("Not set up")
            var n = form.querySelectorAll('input[name="ids[]"]:checked').length;
            btn.disabled = n === 0;
            btn.textContent = n ? 'Send payment links to ' + n + ' selected' : 'Send payment links to selected';
        }
        if (ebtn && !ebtn.hasAttribute('aria-busy')) { // emails: only accounts[]
            var a = accounts(form).length;
            ebtn.disabled = a === 0;
            ebtn.textContent = a ? 'Send email to selected (' + a + ')' : 'Send email to selected';
        }
    }
    // A row that leaves the page (another page, search or pill) is no longer selected, as when the page reloaded.
    document.addEventListener('iqu:paged', function(e) {
        if (!e.target.closest || !e.target.closest('#iqu-bulk-form')) return;
        document.querySelectorAll(
            '#iqu-bulk-form tr[hidden] input[name="ids[]"]:checked, #iqu-bulk-form tr[hidden] input[name="accounts[]"]:checked'
        ).forEach(function(b) {
            b.checked = false;
        });
        var all = document.getElementById('iqu-all');
        if (all) all.checked = false;
        sync();
    });
    document.addEventListener('change', function(e) {
        var t = e.target;
        if (t.id === 'iqu-all') {
            // "Select all on this page": the rows shown, not the ones waiting on other pages
            document.querySelectorAll(
                '#iqu-bulk-form tr:not([hidden]) input[name="ids[]"], #iqu-bulk-form tr:not([hidden]) input[name="accounts[]"]'
            ).forEach(function(b) {
                b.checked = t.checked;
            });
            sync();
        } else if ((t.name === 'ids[]' || t.name === 'accounts[]') && t.form && t.form.id ===
            'iqu-bulk-form') sync();
    });
    // 3.7.22: Send email to selected — confirm, then POST only the ticked accounts (once each) with the form's nonce
    document.addEventListener('submit', function(e) {
        var f = e.target;
        if (!f || f.id !== 'iqu-bulk-email-form') return;
        if (f.hasAttribute('data-busy')) {
            e.preventDefault();
            return;
        }
        var list = document.getElementById('iqu-bulk-form'),
            ids = list ? accounts(list) : [];
        var max = parseInt(f.getAttribute('data-max'), 10) || 25;
        if (!ids.length) {
            e.preventDefault();
            return;
        }
        if (ids.length > max) {
            e.preventDefault();
            window.alert('Please choose at most ' + max + ' families at a time.');
            return;
        }
        if (!window.confirm('Send the email to ' + ids.length + (ids.length === 1 ? ' family?' :
                ' families?'))) {
            e.preventDefault();
            return;
        }
        f.querySelectorAll('input[name="accounts[]"]').forEach(function(i) {
            i.remove();
        });
        ids.forEach(function(id) {
            var i = document.createElement('input');
            i.type = 'hidden';
            i.name = 'accounts[]';
            i.value = id;
            f.appendChild(i);
        });
        f.setAttribute('data-busy', '1');
        var b = document.getElementById('iqu-bulk-email-btn');
        if (b) {
            b.setAttribute('aria-busy', 'true');
            b.textContent = 'Sending…';
            setTimeout(function() {
                b.disabled = true;
            }, 0);
        }
    });
    // 3.7.21: a row's Send / Resend email — the list's current address (filter, search, page) goes along
    // for the way back; one send per click ("Sending…", then disabled once the form data is taken).
    document.addEventListener('submit', function(e) {
        var f = e.target;
        if (!f || f.id !== 'iqu-email-form') return;
        if (f.getAttribute('data-busy')) {
            e.preventDefault();
            return;
        }
        f.setAttribute('data-busy', '1');
        var ref = f.querySelector('input[name="_wp_http_referer"]');
        if (ref) ref.value = window.location.pathname + window.location.search;
        var b = e.submitter;
        if (b) {
            b.setAttribute('data-label', b.textContent);
            b.textContent = 'Sending…';
            b.setAttribute('aria-busy', 'true');
            setTimeout(function() {
                b.disabled = true;
            }, 0);
        }
    });
    // Back from the next page (page cache): the buttons work again
    window.addEventListener('pageshow', function(e) {
        if (!e.persisted) return;
        var f = document.getElementById('iqu-email-form');
        if (f) f.removeAttribute('data-busy');
        document.querySelectorAll('.iqu-action-btn--email[data-label]').forEach(function(b) {
            b.textContent = b.getAttribute('data-label');
            b.disabled = false;
            b.removeAttribute('aria-busy');
            b.removeAttribute('data-label');
        });
        var bf = document.getElementById('iqu-bulk-email-form'),
            bb = document.getElementById('iqu-bulk-email-btn'); // 3.7.22
        if (bf) bf.removeAttribute('data-busy');
        if (bb) bb.removeAttribute('aria-busy');
        sync();
    });
})();
</script>
<?php
    }

    /** The Students card (data-iqu-live-region="iqu-students"): printed by the page and by IQU_Pager::ajax(). */
    private static function students_region(array $c): void
    {
        ['q' => $q, 'local' => $local, 'pager' => $pager, 'pager_url' => $pager_url] = $c;
        $tid   = $local ? 'iqu-students-list' : '';
        $clear = $pager_url(['q' => null, 'per_page' => $pager['per']]);
        ?>
<!-- ── Table ─────────────────────────────────────── -->
<div class="iqu-card iqu-students-card" <?php echo IQU_Pager::region_attrs('iqu-students', $local); ?>>
    <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" id="iqu-bulk-form">
        <input type="hidden" name="page" value="<?php echo esc_attr(self::BULK_SLUG); ?>">
        <div class="iqu-card-head iqu-billing-bulkbar">
            <div class="iqu-billing-bulkbar-left">
                <button type="submit" class="iqu-btn-primary" id="iqu-bulk-btn" disabled>Send payment links to
                    selected</button>
                <?php // 3.7.22: a button of #iqu-bulk-email-form (POST, outside this GET form); the script sends only the ticked accounts[] ?>
                <button type="submit" class="iqu-btn-ghost iqu-btn-email" id="iqu-bulk-email-btn"
                    form="iqu-bulk-email-form" disabled>Send email to selected</button>
                <span class="iqu-fld-hint" id="iqu-bulk-count">Tick “Not set up” students to send payment links, or students already on billing to email their family.<br>Brothers and sisters get one email. “Select all” ticks only this page.</span>
            </div>
            <div class="iqu-billing-bulkbar-right">
                <?php echo IQU_Pager::head($pager, $pager_url, 'Students per page', $tid); // escaped inside ?>
            </div>
        </div>

        <div class="iqu-table-wrap">
            <table class="iqu-tbl iqu-billing-tbl iqu-students-tbl"
                <?php echo $local ? ' id="iqu-students-list"' . IQU_Pager::local_attrs() : ''; ?>>
                <caption class="screen-reader-text">Students on monthly tuition. Select a row to open the family page.
                </caption>
                <thead>
                    <tr>
                        <td class="check-column"><label class="screen-reader-text" for="iqu-all">Select all on this
                                page</label><input id="iqu-all" type="checkbox"></td>
                        <th scope="col">Student and guardian</th>
                        <th scope="col">Course</th>
                        <th scope="col" class="is-num">Monthly</th>
                        <th scope="col">Billing</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <?php if ($local):
                            // every student: what pager.js filters on (the status pill; the search's text)
                            IQU_Pager::local_body($c['rows'], fn(array $r) => (int) $r['reg']['id'], fn(array $r) => ['v-show' => $r['group'], 's' => self::search_text($r)], $c,
                                '<td colspan="6" class="iqu-empty-state">' . IQU_Pager::none_variants($q, $clear, 'No students here.') . '</td>',
                                fn(array $r, string $attrs) => self::render_row($r, $attrs));
                        else: ?>
                <tbody>
                    <?php if (!$c['shown_rows']): ?>
                    <tr>
                        <td colspan="6" class="iqu-empty-state">
                            <?php echo $q !== '' ? IQU_Pager::no_results($q, $clear) : 'No students here.'; ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php foreach ($c['shown_rows'] as $r): self::render_row($r); endforeach; ?>
                </tbody>
                <?php endif; ?>
            </table>
        </div>
    </form>

    <?php echo IQU_Pager::foot($pager, $pager_url, $tid); // escaped inside ?>
</div>
<?php
    }

    private static function render_row(array $r, string $attrs = ''): void
    {
        $reg = $r['reg']; $p = $r['p']; $acc = $r['acc']; $id = (int) $reg['id'];
        $send = admin_url('admin.php?page=' . IQU_Billing_Send::SEND_SLUG . '&ids=' . $id);
        // Status chip: neutral, gold, green, red (blue for "Needs course"); see admin/css/billing.css
        $pill = function (string $text, string $tone) {
            return '<span class="iqu-chip iqu-chip--' . $tone . '">' . esc_html($text) . '</span>';
        };
        $open = $acc ? self::family_url((int) $acc['id']) : admin_url('admin.php?page=iqu-view-registration&id=' . $id);
        $name = trim($reg['first_name'] . ' ' . $reg['last_name']);
        ?>
<tr data-href="<?php echo esc_url($open); ?>" <?php echo $attrs; ?>>
    <th scope="row" class="check-column">
        <?php if ($r['group'] === 'not_set_up'): ?>
        <label class="screen-reader-text" for="s<?php echo $id; ?>">Select</label>
        <input id="s<?php echo $id; ?>" type="checkbox" name="ids[]" value="<?php echo $id; ?>">
        <?php elseif ($acc): // 3.7.22: on billing → ticked for "Send email to selected" (its own name: links and emails never mix) ?>
        <label class="screen-reader-text" for="a<?php echo $id; ?>">Select for email</label>
        <input id="a<?php echo $id; ?>" type="checkbox" name="accounts[]" value="<?php echo (int) $acc['id']; ?>">
        <?php endif; ?>
    </th>
    <td class="iqu-td-name">
        <div class="iqu-student-cell">
            <span class="iqu-avatar" aria-hidden="true"><?php echo esc_html(self::initials($name)); ?></span>
            <div class="iqu-student-lines">
                <strong><a href="<?php echo esc_url($open); ?>"><?php echo esc_html($name); ?></a></strong>
                <span class="iqu-billing-sub">IQU-<?php echo $id; ?></span>
                <?php // guardian · email; left out when both are empty, so a 2-line block stays centred on the avatar
                        $who = implode(' · ', array_filter([$reg['guardian_name'] ? esc_html('Guardian ' . $reg['guardian_name']) : '', self::email_html((string) $reg['email'])]));
                        if ($who !== '') echo '<span class="iqu-billing-sub">' . $who . '</span>'; ?>
            </div>
        </div>
    </td>
    <td>
        <?php if (IQU_Billing_Pricing::course_missing($reg)): ?>
        <span class="iqu-chip iqu-chip--gold iqu-course-missing" data-course-missing>Course missing</span>
        <?php else: ?>
        <span
            class="iqu-course-name"><?php echo self::course_name_html($p['course_label'] ?: 'Course not set'); ?></span>
        <?php endif; ?>
        <span class="iqu-billing-sub">
            <?php echo esc_html(implode(' · ', array_filter([
                        $p['days_per_week'] ? (int) $p['days_per_week'] . ' days/week' : '',
                        [IQU_Database::VIA_ADMIN => 'added by admin', IQU_Database::VIA_IMPORT => 'imported from CSV/Excel'][IQU_Database::created_via($reg)]
                            ?? (IQU_Billing_Service::is_free_month_eligible($reg) ? '' : 'existing student · no free month'),
                    ])) ?: 'Monthly classes'); ?>
        </span>
    </td>
    <td class="is-num iqu-monthly-cell">
        <?php if ($p['billable']): ?>
        <?php if ($p['discount'] > 0): ?>
        <span class="iqu-billing-strike"><?php echo esc_html(IQU_Pricing::format($p['gross'])); ?></span>
        <strong><?php echo esc_html(IQU_Pricing::format($p['net'])); ?></strong>
        <br><span class="iqu-billing-sub"><?php echo esc_html($p['discount_label']); ?></span>
        <?php else: ?>
        <strong><?php echo esc_html(IQU_Pricing::format($p['net'])); ?></strong>
        <?php if (!empty($p['legacy'])): ?><br><span class="iqu-billing-sub">fee chosen at
            enrollment</span><?php endif; ?>
        <?php endif; ?>
        <?php else: ?>
        —
        <?php endif; ?>
    </td>
    <td>
        <?php
                if ($acc) {
                    echo $pill(IQU_Billing_Send::status_chip($acc), self::status_tone($acc['status']));
                    if (!empty($acc['link_outdated']) && empty($acc['stripe_subscription_id'])) echo ' <span class="iqu-chip iqu-chip--gold" data-link-outdated>Link outdated — resend</span>';
                    $bits = [];
                    if ($acc['first_charge_date']) $bits[] = 'first charge ' . wp_date('j M', strtotime($acc['first_charge_date'] . ' 12:00:00 UTC'));
                    $bits[] = $acc['email_sent_at'] ? 'email sent' : 'email not sent';
                    $bits[] = $acc['whatsapp_sent_at'] ? 'WhatsApp sent' : 'WhatsApp not sent';
                    echo '<br><span class="iqu-billing-sub">' . esc_html(implode(' · ', $bits)) . '</span>';
                } elseif ($r['group'] === 'not_set_up') {
                    echo $pill('Not set up', 'neutral');
                } elseif ($r['group'] === 'needs_course') {
                    echo $pill('Needs course', 'blue');
                    echo '<br><span class="iqu-billing-sub">' . esc_html(IQU_Billing_Pricing::course_missing($reg)
                        ? 'Billing cannot start until a course is chosen'
                        : 'No course or fee on the record') . '</span>';
                } else {
                    echo $pill(!empty($p['scholarship']) ? 'Full scholarship' : 'Not billed', 'neutral');
                    if ($p['reason']) echo '<br><span class="iqu-billing-sub">' . esc_html($p['reason']) . '</span>';
                }
                ?>
    </td>
    <td class="iqu-td-actions">
        <div class="iqu-billing-actions">
            <?php if ($acc): ?>
            <?php echo IQU_Billing_Send::list_email_button($acc); // 3.7.21: Send / Resend email (submits #iqu-email-form, outside the bulk form); escaped inside ?>
            <a class="iqu-action-btn iqu-action-btn--view"
                href="<?php echo esc_url(admin_url('admin.php?page=' . IQU_Billing_Send::MSG_SLUG . '&account=' . (int) $acc['id'])); ?>">Message</a>
            <?php elseif ($r['group'] === 'not_set_up'): ?>
            <a class="iqu-action-btn iqu-action-btn--primary" href="<?php echo esc_url($send); ?>">Send payment link</a>
            <a class="iqu-action-btn" href="<?php echo esc_url($send . '&then=copy'); ?>">Copy message</a>
            <?php elseif ($r['group'] === 'needs_course'): ?>
            <a class="iqu-action-btn iqu-action-btn--view" href="<?php echo esc_url($send); ?>">Choose course</a>
            <?php endif; ?>
            <?php echo class_exists('IQU_Billing_Stop_Admin') ? IQU_Billing_Stop_Admin::left_button($reg) : ''; // 3.7.9: on every row; escaped inside ?>
        </div>
    </td>
</tr>
<?php
    }

    // ------------------------------------------------------------
    // Export (3.7.20)
    // ------------------------------------------------------------

    /** The export link for a status pill and search (admin-post, nonce); IQU_Export::choice adds format=csv / xlsx. */
    public static function export_url(string $filter, string $q): string
    {
        $args = array_filter(['show' => $filter === 'all' ? '' : $filter, 'q' => $q], fn($v) => $v !== '');
        return wp_nonce_url(add_query_arg(['action' => self::A_EXPORT] + rawurlencode_deep($args), admin_url('admin-post.php')), self::A_EXPORT);
    }

    /** Columns of the export, in order. */
    public const EXPORT_COLUMNS = ['IQU no', 'Student', 'Guardian', 'Email', 'WhatsApp', 'Course', 'Days/week', 'Regular fee', 'Discount', 'Discount label',
        'Monthly fee', 'Billing status', 'Billing detail', 'First charge', 'Link emailed', 'Link on WhatsApp', 'Added via'];

    /** One student as an export row (the values the row on screen shows). Money: 2 decimals, empty when not billed; dates: Y-m-d, site time zone. */
    public static function export_row(array $r): array
    {
        $reg = $r['reg']; $p = $r['p']; $acc = $r['acc'];
        $money = fn($v) => $p['billable'] ? number_format((float) $v, 2, '.', '') : '';
        $day = fn($utc) => (string) $utc !== '' && strtotime($utc . ' UTC') ? wp_date('Y-m-d', strtotime($utc . ' UTC')) : '';
        if ($acc) {
            $detail = IQU_Billing_Send::status_chip($acc);
            if (!empty($acc['link_outdated']) && empty($acc['stripe_subscription_id'])) $detail .= ' · Link outdated — resend';
        } elseif ($r['group'] === 'not_set_up') {
            $detail = 'Not set up';
        } elseif ($r['group'] === 'needs_course') {
            $detail = 'Needs course';
        } else {
            $detail = !empty($p['scholarship']) ? 'Full scholarship' : 'Not billed';
        }
        return [
            'IQU-' . (int) $reg['id'],
            trim($reg['first_name'] . ' ' . $reg['last_name']),
            (string) $reg['guardian_name'],
            (string) $reg['email'],
            (string) $reg['whatsapp'],
            IQU_Billing_Pricing::course_missing($reg) ? 'Course missing' : ($p['course_label'] ?: 'Course not set'),
            $p['days_per_week'] ? (string) (int) $p['days_per_week'] : '',
            $money($p['gross']),
            $money($p['discount']),
            $p['billable'] && $p['discount'] > 0 ? (string) $p['discount_label'] : '',
            $money($p['net']),
            self::GROUPS[$r['group']] ?? $r['group'],
            $detail,
            $acc ? (string) ($acc['first_charge_date'] ?? '') : '', // a date of the site's calendar already
            $acc ? $day((string) ($acc['email_sent_at'] ?? '')) : '',
            $acc ? $day((string) ($acc['whatsapp_sent_at'] ?? '')) : '',
            ['public' => 'website', 'admin' => 'admin', 'import' => 'import'][IQU_Database::created_via($reg)],
        ];
    }

    /** The file: UTF-8 (BOM), the header, one row per student, every cell through IQU_CSV::put (formula guard). */
    public static function write_export($out, array $rows): void
    {
        fputs($out, "\xEF\xBB\xBF");
        IQU_CSV::put($out, self::EXPORT_COLUMNS);
        foreach ($rows as $r) IQU_CSV::put($out, self::export_row($r));
    }

    /** admin-post: the list for show / q, every matching student (not one page), as CSV or Excel (format). */
    public static function handle_export(): void
    {
        if (!current_user_can(self::CAP)) wp_die('You do not have permission to do this.', 403);
        check_admin_referer(self::A_EXPORT);
        ['filter' => $filter, 'q' => $q] = self::list_filter($_GET);
        $rows = self::filtered_rows(self::rows(), $filter, $q);
        nocache_headers();
        $out = IQU_Export::open('iqu-student-billing-' . wp_date('Y-m-d') . '.csv'); // CSV, or Excel (format=xlsx)
        self::write_export($out, $rows);
        IQU_Export::close($out);
        exit;
    }

    // ------------------------------------------------------------
    // Payments tab (admin/billing/class-iqu-billing-payments.php)
    // ------------------------------------------------------------

    public static function render_payments(): void
    {
        if (!current_user_can(self::CAP)) wp_die('You do not have permission to view this page.', 403);
        IQU_Billing_Payments_Screen::render();
    }

    /** The family page in the admin (Message screen) for one billing account. */
    public static function family_url(int $account_id): string
    {
        return admin_url('admin.php?page=' . IQU_Billing_Send::MSG_SLUG . '&account=' . $account_id);
    }

    /**
     * Where "← Back to Student Billing" goes: the Student Billing list with the status filter
     * and search the admin came from (read from the referer, only when it is that list),
     * otherwise the plain list. Only a known filter key and a sanitised search are kept.
     */
    public static function list_url_from_referer(bool $keep_page = false): string
    {
        $url = admin_url('admin.php?page=' . self::SLUG);
        $ref = (string) wp_get_referer();
        if ($ref === '') return $url;
        $q = [];
        parse_str((string) wp_parse_url($ref, PHP_URL_QUERY), $q);
        if (($q['page'] ?? '') !== self::SLUG) return $url;
        $args = [];
        $show = sanitize_key((string) ($q['show'] ?? ''));
        if ($show !== '' && isset(self::GROUPS[$show])) $args['show'] = $show;
        $search = mb_substr(sanitize_text_field((string) ($q['q'] ?? '')), 0, 100);
        if ($search !== '') $args['q'] = $search;
        if ($keep_page) { // 3.7.21: also the page size and page (back from a row's Send email)
            $per = IQU_Pager::per($q);
            if ($per !== IQU_Pager::DEFAULT) $args['per_page'] = $per;
            $paged = absint($q['paged'] ?? 0);
            if ($paged > 1) $args['paged'] = $paged;
            return $args ? add_query_arg(array_map('rawurlencode', $args), $url) : $url; // encoded: add_query_arg does not
        }
        return $args ? add_query_arg($args, $url) : $url;
    }

    /**
     * A course name that can wrap only at its " / " separator ("Qa'idah /" then "Nazirah"),
     * never between other words: each part is one unbreakable span. Escaped HTML.
     */
    private static function course_name_html(string $label): string
    {
        $parts = explode(' / ', $label);
        $last  = count($parts) - 1;
        $out   = [];
        foreach ($parts as $i => $part) {
            $out[] = '<span class="iqu-course-part">' . esc_html($part . ($i < $last ? ' /' : '')) . '</span>';
        }
        return implode(' ', $out);
    }

    /**
     * An email that, when its column is narrow, breaks after the "@" and before a dot
     * ("huda.noor@" then "example.org") rather than at a random letter. Same text; escaped HTML.
     */
    private static function email_html(string $email): string
    {
        return str_replace(['@', '.'], ['@<wbr>', '<wbr>.'], esc_html($email));
    }

    /** "SK" from "Sara Khan" (avatar initials). */
    public static function initials(string $name): string
    {
        $out = '';
        foreach (preg_split('/\s+/', trim($name)) ?: [] as $w) {
            if ($w !== '' && mb_strlen($out) < 2) $out .= mb_strtoupper(mb_substr($w, 0, 1));
        }
        return $out !== '' ? $out : '?';
    }

    /** "Sara Khan — Ayesha K., Bilal K." */
    public static function family_label(array $acc): string
    {
        $names = [];
        foreach (IQU_Billing_DB::get_members((int) $acc['id']) as $m) {
            $reg = IQU_Database::get_registration((int) $m['registration_id']);
            if ($reg) $names[] = IQU_Billing_Service::short_name($reg);
        }
        $g = trim((string) $acc['guardian_name']);
        return ($g !== '' ? $g . ' — ' : '') . implode(', ', $names);
    }

    // ------------------------------------------------------------
    // Bulk send
    // ------------------------------------------------------------

    /** Group selected enrollments into families by email. */
    private static function families(array $ids): array
    {
        $fam = [];
        foreach ($ids as $id) {
            $reg = IQU_Database::get_registration($id);
            if (!$reg || !in_array($reg['form_type'], self::MONTHLY_FORMS, true)) continue;
            if ((string) ($reg['left_at'] ?? '') !== '') continue; // 3.7.9: Left
            if (IQU_Billing_DB::account_for_registration($id)) continue;
            $p = IQU_Billing_Pricing::for_registration($reg);
            if (!$p['billable']) continue;
            $key = substr(md5(strtolower(trim($reg['email']))), 0, 12);
            $fam[$key]['email'] = $reg['email'];
            $fam[$key]['regs'][] = $reg;
            $fam[$key]['total'] = ($fam[$key]['total'] ?? 0) + $p['net'];
        }
        return $fam;
    }

    public static function render_bulk(): void
    {
        if (!current_user_can(self::CAP)) wp_die('You do not have permission to view this page.', 403);

        echo '<div class="wrap iqu-admin-wrap iqu-billing">';
        self::tabs('students');

        $done = get_transient(self::TX . get_current_user_id());
        if ($done) {
            delete_transient(self::TX . get_current_user_id());
            // 3.7.22: Send email to selected leaves ['kind' => 'email', 'sent', 'not_sent', 'rows'] — the same table, with a summary on top
            $email = ($done['kind'] ?? '') === 'email';
            if ($email) {
                $s = (int) ($done['sent'] ?? 0); $f = (int) ($done['not_sent'] ?? 0);
                echo '<div class="notice notice-' . ($f ? 'warning' : 'success') . ' inline"><p><strong>' . esc_html($s . ' sent, ' . $f . ' not sent') . '</strong>'
                    . (!empty($done['note']) ? ' — ' . esc_html($done['note']) : '') . '</p></div>';
                $done = (array) ($done['rows'] ?? []);
            }
            echo '<div class="iqu-card iqu-list-card"><div class="iqu-card-head iqu-list-head"><span class="iqu-card-head-title">' . ($email ? 'Emails' : 'Result') . '</span>' . IQU_Pager::client_head('iqu-t-bulk-result', 'Families per page') . '</div>'
                . '<div class="iqu-table-wrap"><table class="iqu-tbl iqu-billing-tbl" id="iqu-t-bulk-result"' . IQU_Pager::client_attrs('res') . '><thead><tr><th>Family</th><th>Result</th><th></th></tr></thead><tbody>';
            foreach ($done as $d) {
                echo '<tr><td>' . esc_html($d['who']) . '</td><td class="iqu-billing-wrap">' . esc_html($d['text']) . '</td><td class="iqu-td-actions">';
                if (!empty($d['account'])) echo '<a class="iqu-action-btn iqu-action-btn--view" href="' . esc_url(admin_url('admin.php?page=' . IQU_Billing_Send::MSG_SLUG . '&account=' . (int) $d['account'])) . '">Message</a>';
                echo '</td></tr>';
            }
            echo '</tbody></table></div>' . IQU_Pager::client_foot('iqu-t-bulk-result') . '<div class="iqu-cpn-actions"><a class="iqu-btn-ghost" href="' . esc_url(admin_url('admin.php?page=' . self::SLUG)) . '">Back to Student Billing</a></div></div></div>';
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('absint', (array) ($_GET['ids'] ?? [])))));
        $fam = self::families($ids);
        if (!$fam) {
            echo '<div class="iqu-card"><div class="iqu-empty-state">Nothing to send. Choose students marked “Not set up” on the Student Billing tab.</div></div></div>';
            return;
        }
        if (count($fam) > self::BULK_MAX) {
            echo '<div class="notice notice-error"><p>Please choose at most ' . (int) self::BULK_MAX . ' families at a time.</p></div></div>';
            return;
        }
        ?>
<div class="iqu-card">
    <div class="iqu-card-head">
        <span class="iqu-card-head-title">Send payment links to <?php echo count($fam); ?>
            famil<?php echo count($fam) === 1 ? 'y' : 'ies'; ?></span>
    </div>
    <div class="iqu-billing-body">
        <p class="iqu-billing-intro">Check each family's first charge. Every family is charged on the billing day (the
            <?php echo esc_html(IQU_Billing_Service::billing_day_text()); ?>): new students from the first billing day
            after their 30 free days, current students from the next billing day (or a later one).</p>
        <?php if (IQU_Stripe::expected_mode() === 'test'): ?>
        <div class="notice notice-warning inline">
            <p><strong>Test mode:</strong> billing records are created in Stripe test mode and no email goes to
                families.</p>
        </div>
        <?php endif; ?>
    </div>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr(self::A_BULK); ?>">
        <?php wp_nonce_field(self::A_BULK); ?>
        <div class="iqu-table-wrap">
            <table class="iqu-tbl iqu-billing-tbl">
                <thead>
                    <tr>
                        <th>Send</th>
                        <th>Family</th>
                        <th>Students</th>
                        <th>Monthly</th>
                        <th>First charge</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fam as $key => $f):
                        $types = array_unique(array_map(['IQU_Billing_Service', 'student_type'], $f['regs']));
                        $guardian = trim((string) $f['regs'][0]['guardian_name']); ?>
                    <tr>
                        <td><input type="checkbox" name="inc[<?php echo esc_attr($key); ?>]" value="1" checked
                                aria-label="Send to this family"></td>
                        <td><?php echo esc_html($guardian ?: '—'); ?><br><span
                                class="iqu-billing-sub"><?php echo esc_html($f['email']); ?></span></td>
                        <td><?php foreach ($f['regs'] as $reg): ?>
                            <?php echo esc_html($reg['first_name'] . ' ' . $reg['last_name']); ?> <span
                                class="iqu-billing-sub">(<?php echo esc_html(IQU_Billing_Service::student_type($reg) === 'new' ? 'new' : 'current'); ?>)</span><br>
                            <input type="hidden" name="fam[<?php echo esc_attr($key); ?>][]"
                                value="<?php echo (int) $reg['id']; ?>">
                            <?php endforeach; ?>
                        </td>
                        <td><strong><?php echo esc_html(IQU_Pricing::format((float) $f['total'])); ?></strong></td>
                        <td><?php echo IQU_Billing_Send::first_charge_field('date[' . $key . ']', 'd' . $key, $f['regs'], '<label class="screen-reader-text" for="d' . esc_attr($key) . '">First charge date</label>'); // 3.7.12; escaped inside ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="iqu-cpn-actions">
            <button type="submit" class="iqu-btn-primary">Create billing and send emails</button>
            <a class="iqu-btn-ghost" href="<?php echo esc_url(admin_url('admin.php?page=' . self::SLUG)); ?>">Cancel</a>
        </div>
    </form>
    <div class="iqu-billing-body">
        <p class="iqu-fld-hint">After sending, each family's WhatsApp message is one click away in the result list.</p>
    </div>
</div>
</div>
<?php
    }

    public static function handle_bulk(): void
    {
        if (!current_user_can(self::CAP)) wp_die('You do not have permission to do this.', 403);
        check_admin_referer(self::A_BULK);

        $fam   = (array) ($_POST['fam'] ?? []);
        $inc   = (array) ($_POST['inc'] ?? []);
        $dates = (array) ($_POST['date'] ?? []);
        $out   = [];
        $n     = 0;

        foreach ($fam as $key => $ids) {
            $key = substr(preg_replace('/[^a-f0-9]/', '', (string) $key), 0, 12);
            if ($key === '' || empty($inc[$key])) continue;
            if (++$n > self::BULK_MAX) break;

            $ids  = array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
            $date = sanitize_text_field(wp_unslash((string) ($dates[$key] ?? '')));
            $who  = implode(', ', array_filter(array_map(function ($id) { $r = IQU_Database::get_registration($id); return $r ? $r['first_name'] . ' ' . $r['last_name'] : ''; }, $ids)));

            if ($date === '') { $out[] = ['who' => $who, 'text' => 'Skipped: no first charge date.']; continue; }

            $r = IQU_Billing_Service::create_account($ids, ['first_charge_date' => $date]);
            if (!$r['ok']) { $out[] = ['who' => $who, 'text' => 'Not created: ' . implode(' ', $r['errors'])]; continue; }

            $acc  = IQU_Billing_DB::get_account($r['account_id']);
            $sent = IQU_Billing_Send::send_email($acc);
            $out[] = [
                'who'     => $who,
                'account' => (int) $r['account_id'],
                'text'    => $sent ? 'Billing created, email sent.' : 'Billing created. Email not sent — ' . (IQU_Billing_Send::email_blocked_reason($acc) ?: 'check the site email settings.'),
            ];
        }

        set_transient(self::TX . get_current_user_id(), $out ?: [['who' => '—', 'text' => 'Nothing was selected.']], 300);
        wp_safe_redirect(admin_url('admin.php?page=' . self::BULK_SLUG));
        exit;
    }

    /**
     * 3.7.22: Send email to selected (Student Billing). POST, nonce, manage_options. accounts[] = billing
     * account ids, de-duplicated (brothers and sisters share one account → one email per family), at most
     * BULK_MAX. Each family gets IQU_Billing_Send::send_email() — the Message screen's email for its status.
     * An account whose students are all Left or Archived, or that is not in the current mode, gets nothing.
     * The result goes to the bulk result screen.
     */
    public static function handle_bulk_email(): void
    {
        if (!current_user_can(self::CAP)) wp_die('You do not have permission to do this.', 403);
        check_admin_referer(self::A_BULK_EMAIL);

        $ids  = array_values(array_unique(array_filter(array_map('absint', (array) wp_unslash($_POST['accounts'] ?? [])))));
        $rows = [];
        $sent = 0;
        $note = '';

        if (!$ids) {
            $note = 'Nothing was selected.';
        } elseif (count($ids) > self::BULK_MAX) {
            $note = 'Please choose at most ' . self::BULK_MAX . ' families at a time. Nothing was sent.';
        } else {
            foreach ($ids as $id) {
                $acc     = IQU_Billing_DB::get_account($id);
                $members = $acc ? IQU_Billing_DB::get_members($id) : []; // the current mode's students only
                if (!$acc || !$members) { $rows[] = ['who' => 'Billing record #' . $id, 'text' => 'Not sent — billing record not found.']; continue; }

                $open = false; // at least one student still on the list (not Left, not Archived)
                foreach ($members as $m) {
                    $reg = IQU_Database::get_registration((int) $m['registration_id']);
                    if ($reg && (string) ($reg['left_at'] ?? '') === '' && (string) ($reg['archived_at'] ?? '') === '') { $open = true; break; }
                }
                $who = self::family_label($acc);
                if (!$open) { $rows[] = ['who' => $who, 'account' => $id, 'text' => 'Not sent — every student in this family is marked Left or Archived.']; continue; }

                $ok = IQU_Billing_Send::send_email($acc);
                if ($ok) $sent++;
                $rows[] = [
                    'who'     => $who,
                    'account' => $id,
                    'text'    => $ok ? 'Sent to ' . $acc['contact_email'] . '.'
                        : 'Not sent — ' . (IQU_Billing_Send::email_blocked_reason($acc) ?: 'the email could not be sent. Check the site email settings, or send the message on WhatsApp.'),
                ];
            }
        }

        set_transient(self::TX . get_current_user_id(), ['kind' => 'email', 'sent' => $sent, 'not_sent' => count($rows) - $sent, 'note' => $note, 'rows' => $rows], 300);
        wp_safe_redirect(admin_url('admin.php?page=' . self::BULK_SLUG));
        exit;
    }
}