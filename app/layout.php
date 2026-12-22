<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
| Shared UI blocks
| ---------------------------------------------------------------------- */

function render_flashes(): void
{
    foreach (take_flashes() as $flash): ?>
        <div class="flash flash-<?= e($flash['type'] ?? 'info') ?>" role="status">
            <span class="flash-icon"><?= icon(($flash['type'] ?? '') === 'error' ? 'alert' : 'check', 18) ?></span>
            <span class="flash-text"><?= e(str_replace(["\x1c", "\x1d"], '', (string) ($flash['message'] ?? ''))) ?></span>
            <button type="button" class="flash-close" data-dismiss aria-label="Dismiss message"><?= icon('close', 16) ?></button>
        </div>
    <?php endforeach;
}

function render_sidebar_brand(string $href, string $name, string $subtitle, string $logoUrl = ''): void
{
    ?>
    <a class="brand" href="<?= e($href) ?>">
        <span class="brand-mark<?= $logoUrl !== '' ? ' has-logo' : '' ?>">
            <?php if ($logoUrl !== ''): ?><img src="<?= e($logoUrl) ?>" alt=""><?php else: ?><?= icon('wrench', 22) ?><?php endif; ?>
        </span>
        <span class="brand-text">
            <span class="brand-name"><?= data_text($name) ?></span>
            <span class="brand-sub"><?= e($subtitle) ?></span>
        </span>
    </a>
    <?php
}

function render_sidebar_user(array $user, string $active = ''): void
{
    ?>
    <div class="sidebar-user<?= $active === 'account' ? ' is-active' : '' ?>">
        <span class="avatar"><?= data_text(initials((string) $user['name'])) ?></span>
        <span class="sidebar-user-info">
            <span class="sidebar-user-name" title="<?= data_text($user['name']) ?>"><?= data_text($user['name']) ?></span>
            <span class="sidebar-user-role"><?= e(role_label((string) $user['role'])) ?></span>
        </span>
        <a class="sidebar-account-link" href="/account.php" title="Account settings" aria-label="Account settings"><?= icon('user', 17) ?></a>
    </div>
    <form class="sidebar-logout" method="post" action="/logout.php">
        <?= csrf_field() ?>
        <button class="sidebar-logout-btn" type="submit"><?= icon('log-out', 16) ?><span>Sign out</span></button>
    </form>
    <?php
}

function render_sidebar_expiry_card(array $garage): void
{
    $status = garage_status($garage);
    $tone = in_array($status['key'], ['expired'], true) ? ' is-danger' : (in_array($status['key'], ['expiring', 'unset'], true) ? ' is-warning' : '');
    ?>
    <div class="sidebar-card<?= $tone ?>">
        <span class="sidebar-card-icon"><?= icon('calendar', 18) ?></span>
        <div>
            <strong><?= $garage['expires_at'] ? 'Expires ' . e(format_date($garage['expires_at'], 'd M Y')) : 'Subscription' ?></strong>
            <span><?= e(garage_days_label($garage)) ?></span>
        </div>
    </div>
    <?php
}

/* -------------------------------------------------------------------------
| Theme handling (browser cookie + localStorage, with system preference)
| ---------------------------------------------------------------------- */

function render_theme_bootstrap(): void
{
    ?>
    <script>
        (function () {
            var root = document.documentElement;
            var current = root.getAttribute('data-theme');
            var stored = null;
            if (current !== 'light' && current !== 'dark') current = null;
            try { stored = window.localStorage.getItem('pg_theme'); } catch (e) {}
            if (stored !== 'light' && stored !== 'dark') stored = null;
            var theme = current || stored;
            if (!theme) {
                theme = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
            } else if (stored && stored !== current) {
                theme = stored;
                try { document.cookie = 'pg_theme=' + theme + '; path=/; max-age=31536000; SameSite=Lax'; } catch (e) {}
            }
            root.setAttribute('data-theme', theme);
        })();
    </script>
    <?php
}

function render_language_toggle(string $class = ''): void
{
    $current = current_language();
    $next = $current === 'th' ? 'en' : 'th';
    $label = $next === 'th' ? 'ไทย' : 'EN';
    $title = $next === 'th' ? 'Switch to Thai' : 'Switch to English';
    $href = language_switch_url($next);
    ?>
    <a class="lang-toggle <?= e($class) ?>" href="<?= e($href) ?>" title="<?= e($title) ?>" aria-label="<?= e($title) ?>">
        <?= icon('globe', 16) ?><span lang="<?= e($next) ?>"><?= e($label) ?></span>
    </a>
    <?php
}

function render_theme_toggle(string $class = '', bool $withLabel = false): void
{
    $isDark = current_theme() === 'dark';
    $label = $isDark ? 'Switch to light theme' : 'Switch to dark theme';
    $lightTheme = translate_plain_text('Light theme');
    $darkTheme = translate_plain_text('Dark theme');
    $switchLight = translate_plain_text('Switch to light theme');
    $switchDark = translate_plain_text('Switch to dark theme');
    ?>
    <button class="theme-toggle <?= e($class) ?>" type="button" data-theme-toggle
            data-label-light="<?= e($lightTheme) ?>" data-label-dark="<?= e($darkTheme) ?>"
            data-action-light="<?= e($switchLight) ?>" data-action-dark="<?= e($switchDark) ?>"
            aria-label="<?= e($label) ?>" aria-pressed="<?= $isDark ? 'true' : 'false' ?>" title="<?= e($label) ?>">
        <span class="theme-icon theme-icon-moon"><?= icon('moon', 18) ?></span>
        <span class="theme-icon theme-icon-sun"><?= icon('sun', 18) ?></span>
        <?php if ($withLabel): ?><span class="theme-label" data-theme-label><?= $isDark ? e($lightTheme) : e($darkTheme) ?></span><?php endif; ?>
    </button>
    <?php
}

/* -------------------------------------------------------------------------
| Garage workspace shell
| ---------------------------------------------------------------------- */

function workshop_nav_items(array $user): array
{
    $navItems = [
        ['', 'Dashboard', 'dashboard', 'dashboard'],
        ['orders.php', 'Repair orders', 'wrench', 'orders'],
        ['customers.php', 'Customers', 'users', 'customers'],
        ['vehicles.php', 'Vehicles', 'car', 'vehicles'],
        ['search.php', 'Search', 'search', 'search'],
    ];

    if (can_manage_team($user)) {
        $navItems[] = ['team.php', 'Team', 'user-check', 'team'];
        $navItems[] = ['billing.php', 'Billing', 'credit-card', 'billing'];
        $navItems[] = ['settings.php', 'Settings', 'settings', 'settings'];
    }

    return $navItems;
}

function render_open_workspace_form(int $garageId, string $buttonClass = 'btn btn-primary btn-sm', string $label = 'Open workspace'): void
{
    ?>
    <form class="inline-form" method="post" action="/admin/workspace.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $garageId ?>">
        <button class="<?= e($buttonClass) ?>" type="submit"><?= icon('dashboard', 15) ?><span><?= e($label) ?></span></button>
    </form>
    <?php
}

function render_header(string $title, string $active = '', array $options = []): void
{
    $user = current_user();
    $garage = current_garage();
    $businessName = $garage ? setting('business_name', (string) $garage['name']) : PG_APP_NAME;
    $pageTitle = $title !== '' ? e($title) . ' · ' . data_text($businessName) : data_text($businessName);
    $searchQuery = (string) ($options['search'] ?? '');

    $navItems = workshop_nav_items($user);
    $sidebarLogoUrl = $garage ? garage_logo_url((int) $garage['id']) : '';

    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!doctype html>
<html lang="<?= e(current_language()) ?>"<?= current_theme() ? ' data-theme="' . e(current_theme()) . '"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="pg-base-path" content="<?= e(PG_BASE_PATH) ?>">
    <meta name="pg-version" content="<?= e(app_version()) ?>">
    <?php render_theme_bootstrap(); ?>
    <title><?= $pageTitle ?></title>
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/app.css?v=<?= e(app_version()) ?>">
</head>
<body class="app-body">
<a class="skip-link" href="#main-content">Skip to content</a>
<div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <?php render_sidebar_brand('/', $businessName, is_admin($user) ? 'Administrator workspace' : 'Garage management', $sidebarLogoUrl); ?>

        <nav class="nav">
            <p class="nav-label">Workshop</p>
            <?php foreach ($navItems as [$href, $label, $iconName, $key]): ?>
                <a class="nav-link<?= $active === $key ? ' is-active' : '' ?>" href="/<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
                    <?= icon($iconName, 19) ?>
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-spacer"></div>
        <?php if ($garage): ?>
            <?php render_sidebar_expiry_card($garage); ?>
        <?php endif; ?>
        <?php if ($user): ?>
            <?php render_sidebar_user($user, $active); ?>
        <?php endif; ?>
        <div class="sidebar-foot">
            <span class="live-dot"></span> MariaDB connected
            <span class="sidebar-version">v<?= e(app_version()) ?></span>
        </div>
    </aside>
    <button class="sidebar-backdrop" type="button" data-sidebar-close aria-label="Close navigation"></button>

    <div class="main">
        <header class="topbar">
            <button class="icon-btn mobile-menu" type="button" data-sidebar-toggle aria-label="Open navigation" aria-controls="sidebar">
                <?= icon('menu', 22) ?>
            </button>
            <form class="global-search" action="/search.php" method="get" role="search">
                <span class="global-search-icon"><?= icon('search', 19) ?></span>
                <input type="search" name="q" value="<?= e($searchQuery) ?>" placeholder="Search name, mobile or car plate…" aria-label="Search customers, vehicles and repair orders">
                <button type="submit" class="global-search-submit">Search</button>
            </form>
            <div class="topbar-actions">
                <?php render_language_toggle('btn btn-secondary btn-sm'); ?>
                <?php if (is_admin($user)): ?>
                    <a class="btn btn-secondary btn-sm" href="/admin/" aria-label="Open the administrator console">
                        <?= icon('shield', 16) ?><span>Admin console</span>
                    </a>
                <?php endif; ?>
                <?php render_theme_toggle('icon-btn'); ?>
                <?php if (can_manage_operations($user)): ?>
                    <a class="btn btn-primary btn-sm" href="/order_form.php" aria-label="New repair order">
                        <?= icon('plus', 17) ?><span>New repair order</span>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <main class="page" id="main-content">
            <?php render_flashes(); ?>
    <?php
}

function render_footer(): void
{
    ?>
        </main>
    </div>
</div>
<script src="/assets/app.js?v=<?= e(app_version()) ?>"></script>
</body>
</html>
    <?php
}

/* -------------------------------------------------------------------------
| Administrator console shell
| ---------------------------------------------------------------------- */

function render_admin_header(string $title, string $active = 'admin'): void
{
    $user = current_user();
    $pageTitle = $title !== '' ? $title . ' · ' . PG_APP_NAME . ' Administration' : PG_APP_NAME . ' Administration';

    $navItems = [
        ['/admin/', 'Garages', 'building', 'admin'],
        ['/admin/emails.php', 'Email log', 'inbox', 'emails'],
    ];
    $workspaceGarage = current_garage();
    $workspaceNavItems = $workspaceGarage ? workshop_nav_items($user) : [];

    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!doctype html>
<html lang="<?= e(current_language()) ?>"<?= current_theme() ? ' data-theme="' . e(current_theme()) . '"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="pg-base-path" content="<?= e(PG_BASE_PATH) ?>">
    <meta name="pg-version" content="<?= e(app_version()) ?>">
    <?php render_theme_bootstrap(); ?>
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/app.css?v=<?= e(app_version()) ?>">
</head>
<body class="app-body admin-body">
<a class="skip-link" href="#main-content">Skip to content</a>
<div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Administration navigation">
        <?php render_sidebar_brand('/admin/', PG_APP_NAME, 'Administration'); ?>

        <nav class="nav">
            <p class="nav-label">Platform</p>
            <?php foreach ($navItems as [$href, $label, $iconName, $key]): ?>
                <a class="nav-link<?= $active === $key ? ' is-active' : '' ?>" href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
                    <?= icon($iconName, 19) ?>
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
            <?php if ($workspaceGarage): ?>
                <p class="nav-label">Workspace · <?= e($workspaceGarage['name']) ?></p>
                <?php foreach ($workspaceNavItems as [$href, $label, $iconName, $key]): ?>
                    <a class="nav-link<?= $active === $key ? ' is-active' : '' ?>" href="/<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
                        <?= icon($iconName, 19) ?>
                        <span><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </nav>

        <div class="sidebar-spacer"></div>
        <div class="sidebar-card">
            <span class="sidebar-card-icon"><?= icon('mail', 18) ?></span>
            <div>
                <strong><?= mail_driver() === 'smtp' ? 'SMTP email' : 'Local email log' ?></strong>
                <span><?= mail_driver() === 'smtp' ? e(PG_SMTP_HOST ?: 'not configured') : 'Capture mode — configure SMTP for real delivery' ?></span>
            </div>
        </div>
        <?php if ($user): ?>
            <?php render_sidebar_user($user, $active); ?>
        <?php endif; ?>
        <div class="sidebar-foot">
            <span class="live-dot"></span> MariaDB connected
            <span class="sidebar-version">v<?= e(app_version()) ?></span>
        </div>
    </aside>
    <button class="sidebar-backdrop" type="button" data-sidebar-close aria-label="Close navigation"></button>

    <div class="main">
        <header class="topbar admin-topbar">
            <button class="icon-btn mobile-menu" type="button" data-sidebar-toggle aria-label="Open navigation" aria-controls="sidebar">
                <?= icon('menu', 22) ?>
            </button>
            <div class="topbar-heading">
                <span class="topbar-kicker">Platform administration</span>
                <strong><?= e($title) ?></strong>
            </div>
            <div class="topbar-actions">
                <?php render_language_toggle('btn btn-secondary btn-sm'); ?>
                <?php render_theme_toggle('icon-btn'); ?>
            </div>
        </header>

        <main class="page" id="main-content">
            <?php render_flashes(); ?>
    <?php
}

function render_admin_footer(): void
{
    render_footer();
}

/* -------------------------------------------------------------------------
| Public authentication pages
| ---------------------------------------------------------------------- */

function render_auth_header(string $title, string $subtitle = '', bool $wide = false): void
{
    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!doctype html>
<html lang="<?= e(current_language()) ?>"<?= current_theme() ? ' data-theme="' . e(current_theme()) . '"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="pg-base-path" content="<?= e(PG_BASE_PATH) ?>">
    <meta name="pg-version" content="<?= e(app_version()) ?>">
    <?php render_theme_bootstrap(); ?>
    <title><?= e($title) ?> · <?= e(PG_APP_NAME) ?></title>
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/app.css?v=<?= e(app_version()) ?>">
</head>
<body class="auth-body">
<main class="auth-shell">
    <section class="auth-aside">
        <div class="auth-topline">
            <a class="auth-brand" href="/login.php">
                <span class="brand-mark"><?= icon('wrench', 22) ?></span>
                <span class="brand-text">
                    <span class="brand-name"><?= e(PG_APP_NAME) ?></span>
                    <span class="brand-sub">Multi-garage workshop platform</span>
                </span>
            </a>
            <div class="auth-top-actions">
                <?php render_language_toggle('auth-lang-toggle'); ?>
                <?php render_theme_toggle('auth-theme-toggle'); ?>
            </div>
        </div>
        <div class="auth-aside-copy">
            <span class="auth-kicker">Run every garage from one place</span>
            <h1>One workshop platform.<br>Every garage.</h1>
            <p>Register a garage, verify the manager, and keep each workshop's customers, repair orders and bills separate.</p>
            <ul class="auth-points">
                <li><?= icon('building', 18) ?><span>Separate records and billing for every garage</span></li>
                <li><?= icon('users', 18) ?><span>Manager, Technician and Labor access</span></li>
                <li><?= icon('printer', 18) ?><span>Customer bills on A4, A5 and 80mm thermal paper</span></li>
            </ul>
        </div>
        <div class="auth-aside-foot">
            <span class="live-dot"></span> Local secure workshop server
        </div>
    </section>
    <section class="auth-main">
        <div class="auth-card<?= $wide ? ' is-wide' : '' ?>">
            <?php render_flashes(); ?>
            <div class="auth-card-head">
                <span class="auth-card-kicker"><?= e(PG_APP_NAME) ?></span>
                <h1><?= e($title) ?></h1>
                <?php if ($subtitle !== ''): ?><p><?= e($subtitle) ?></p><?php endif; ?>
            </div>
    <?php
}

function render_auth_footer(): void
{
    ?>
        </div>
        <p class="auth-footnote">Powered by <?= e(PG_APP_NAME) ?> v<?= e(app_version()) ?> · Local garage management</p>
    </section>
</main>
<script src="/assets/app.js?v=<?= e(app_version()) ?>"></script>
</body>
</html>
    <?php
}

/* -------------------------------------------------------------------------
| Not-found and page building helpers
| ---------------------------------------------------------------------- */

function abort_not_found(string $title = 'Record not found', string $message = 'The record you requested does not exist or may have been deleted.'): never
{
    http_response_code(404);
    render_header($title);
    ?>
    <div class="empty-state empty-state-lg">
        <span class="empty-icon"><?= icon('search', 30) ?></span>
        <h1><?= e($title) ?></h1>
        <p><?= e($message) ?></p>
        <div class="empty-actions">
            <a class="btn btn-primary" href="/"><?= icon('dashboard', 17) ?> Back to dashboard</a>
            <a class="btn btn-secondary" href="/orders.php"><?= icon('wrench', 17) ?> Repair orders</a>
        </div>
    </div>
    <?php
    render_footer();
    exit;
}

function abort_admin_not_found(string $title = 'Garage not found', string $message = 'That garage record does not exist.'): never
{
    http_response_code(404);
    render_admin_header($title);
    ?>
    <div class="empty-state empty-state-lg">
        <span class="empty-icon"><?= icon('building', 30) ?></span>
        <h1><?= e($title) ?></h1>
        <p><?= e($message) ?></p>
        <div class="empty-actions">
            <a class="btn btn-primary" href="/admin/"><?= icon('building', 17) ?> All garages</a>
        </div>
    </div>
    <?php
    render_admin_footer();
    exit;
}

/**
 * Page header block with title, supporting text and optional action HTML.
 */
function page_heading(string $title, string $subtitle = '', string $actionsHtml = ''): void
{
    ?>
    <div class="page-heading">
        <div class="page-heading-text">
            <h1><?= e($title) ?></h1>
            <?php if ($subtitle !== ''): ?><p class="page-subtitle"><?= e($subtitle) ?></p><?php endif; ?>
        </div>
        <?php if ($actionsHtml !== ''): ?>
            <div class="page-actions"><?= $actionsHtml ?></div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Render page navigation for a list.
 */
function render_pagination(array $pagination, string $path, array $query = [], string $pageKey = 'page'): void
{
    $totalPages = (int) ($pagination['total_pages'] ?? 1);
    if ($totalPages <= 1) {
        return;
    }
    $page = (int) $pagination['page'];
    $pageUrl = static fn (int $target): string => e(pagination_url($path, $query, $pageKey, $target));
    ?>
    <nav class="pagination" aria-label="Pagination">
        <div class="pagination-info">
            <span class="pagination-range"><?= number_format((int) $pagination['from']) ?>–<?= number_format((int) $pagination['to']) ?> / <?= number_format((int) $pagination['total']) ?></span>
            <span class="pagination-page"><span class="pagination-page-label">Page</span> <?= number_format($page) ?> / <?= number_format($totalPages) ?></span>
        </div>
        <div class="pagination-links">
            <?php if ($page > 1): ?>
                <a class="page-link" href="<?= $pageUrl($page - 1) ?>" rel="prev"><?= icon('arrow-left', 14) ?><span>Previous</span></a>
            <?php else: ?>
                <span class="page-link is-disabled"><?= icon('arrow-left', 14) ?><span>Previous</span></span>
            <?php endif; ?>
            <?php foreach (pagination_window($page, $totalPages) as $pageNumber): ?>
                <?php if ($pageNumber === null): ?>
                    <span class="page-ellipsis" aria-hidden="true">…</span>
                <?php elseif ($pageNumber === $page): ?>
                    <span class="page-link is-current" aria-current="page"><?= number_format($pageNumber) ?></span>
                <?php else: ?>
                    <a class="page-link" href="<?= $pageUrl($pageNumber) ?>" aria-label="Page <?= number_format($pageNumber) ?>"><?= number_format($pageNumber) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($page < $totalPages): ?>
                <a class="page-link" href="<?= $pageUrl($page + 1) ?>" rel="next"><span>Next</span><?= icon('arrow-right', 14) ?></a>
            <?php else: ?>
                <span class="page-link is-disabled"><span>Next</span><?= icon('arrow-right', 14) ?></span>
            <?php endif; ?>
        </div>
    </nav>
    <?php
}

/**
 * Small KPI card. $valueHtml is trusted markup (e.g. money() output).
 */
function stat_card(string $label, string $valueHtml, string $iconName, string $hint = '', string $tone = 'brand', string $href = ''): void
{
    $tag = $href !== '' ? 'a' : 'div';
    $attr = $href !== '' ? ' href="' . e($href) . '"' : '';
    ?>
    <<?= $tag ?> class="stat-card tone-<?= e($tone) ?>"<?= $attr ?>>
        <span class="stat-icon"><?= icon($iconName, 21) ?></span>
        <span class="stat-label"><?= e($label) ?></span>
        <span class="stat-value"><?= $valueHtml ?></span>
        <?php if ($hint !== ''): ?><span class="stat-hint"><?= e($hint) ?></span><?php endif; ?>
    </<?= $tag ?>>
    <?php
}
