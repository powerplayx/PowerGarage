<?php
declare(strict_types=1);

if (!defined('PG_LIST_PAGE_SIZE')) {
    define('PG_LIST_PAGE_SIZE', 100);
}

/* -------------------------------------------------------------------------
| Escaping, UI and request helpers
| ---------------------------------------------------------------------- */

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Inline SVG icon set (no external icon dependency).
 */
function icon(string $name, int $size = 18, string $class = ''): string
{
    static $icons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'wrench' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.3 2.3-2.1-.6-.6-2.1 2.3-2.3Z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'car' => '<path d="M5 17h14"/><path d="M3 17V9l2-4h14l2 4v8"/><circle cx="7.5" cy="17" r="2"/><circle cx="16.5" cy="17" r="2"/><path d="M5 9h14"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'settings' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3"/><path d="M1 14h6M9 8h6M17 16h6"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'arrow-left' => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
        'arrow-right' => '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'printer' => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8" rx="1"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92Z"/>',
        'pencil' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'trash' => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5"/>',
        'eye' => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check' => '<path d="m20 6-11 11-5-5"/>',
        'receipt' => '<path d="M5 3v18l3-2 4 2 4-2 3 2V3l-3 2-4-2-4 2-3-2Z"/><path d="M9 9h6M9 13h6"/>',
        'banknote' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'close' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M9 13h6M9 17h6"/>',
        'user-plus' => '<path d="M15 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
        'mail' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
        'map-pin' => '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'alert' => '<path d="M10.3 3.7 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.7a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'gauge' => '<path d="M12 15 8.5 9.5"/><path d="M3.3 19a10 10 0 1 1 17.4 0"/><circle cx="12" cy="14" r="1.5"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'chevron-right' => '<path d="m9 6 6 6-6 6"/>',
        'more' => '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>',
        'moon' => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/>',
        'building' => '<path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-4h6v4"/><path d="M9 9h.01M15 9h.01M9 13h.01M15 13h.01"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'credit-card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h3"/>',
        'log-out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'log-in' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5M15 12H3"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5M12 3v12"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>',
        'inbox' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11Z"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="m10.85 12.15 8.65-8.65M18 5l3 3M15 8l3 3"/>',
        'refresh' => '<path d="M3 12a9 9 0 0 1 15.36-6.36L21 8"/><path d="M21 3v5h-5M21 12a9 9 0 0 1-15.36 6.36L3 16"/><path d="M3 21v-5h5"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'mail-open' => '<path d="M21.2 8.4c.5.38.8.97.8 1.6v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V10a2 2 0 0 1 .8-1.6l8-6a2 2 0 0 1 2.4 0l8 6Z"/><path d="m22 10-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 10"/>',
        'user-check' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m16 11 2 2 4-4"/>',
    ];

    $paths = $icons[$name] ?? $icons['file'];
    $classAttr = $class !== '' ? ' ' . e($class) : '';

    return '<svg class="icon' . $classAttr . '" width="' . $size . '" height="' . $size
        . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
}

function post_str(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function query_str(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function request_id(string $key = 'id'): int
{
    $value = $_GET[$key] ?? $_POST[$key] ?? '';
    if (is_string($value) && ctype_digit($value)) {
        return (int) $value;
    }
    return (int) $value;
}

/**
 * Clamp a requested page and return its offset/range metadata.
 *
 * @return array{page:int,per_page:int,total:int,total_pages:int,offset:int,from:int,to:int}
 */
function pagination_state(int $total, int $perPage, int $requestedPage): array
{
    $perPage = max(1, $perPage);
    $total = max(0, $total);
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $requestedPage), $totalPages);
    $offset = ($page - 1) * $perPage;

    return [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => $totalPages,
        'offset' => $offset,
        'from' => $total > 0 ? $offset + 1 : 0,
        'to' => min($total, $offset + $perPage),
    ];
}

/**
 * Build a list-page URL while preserving the active filters.
 */
function pagination_url(string $path, array $query, string $pageKey, int $page): string
{
    if ($page <= 1) {
        unset($query[$pageKey]);
    } else {
        $query[$pageKey] = $page;
    }
    $query = array_filter($query, static fn ($value): bool => $value !== '' && $value !== null);
    return $path . ($query ? '?' . http_build_query($query) : '');
}

/**
 * Paper layouts offered for printed bills.
 *
 * @return array<string, array{css:string,margin:string,label:string,choice:string,button:string}>
 */
function print_paper_options(): array
{
    return [
        'A4' => [
            'css' => '210mm 297mm',
            'margin' => '12mm',
            'label' => 'A4 · 210 × 297 mm',
            'choice' => 'A4 — 210 × 297 mm',
            'button' => 'A4',
        ],
        'A5' => [
            'css' => '148mm 210mm',
            'margin' => '8mm',
            'label' => 'A5 · 148 × 210 mm',
            'choice' => 'A5 — 148 × 210 mm',
            'button' => 'A5',
        ],
        'THERMAL' => [
            'css' => '80mm 297mm',
            'margin' => '3mm',
            'label' => '80mm Thermal',
            'choice' => '80mm Thermal — thermal roll',
            'button' => '80mm',
        ],
    ];
}

/**
 * Normalize a paper key and keep the retired B4 option as a thermal alias.
 */
function normalize_print_paper(string $paper): string
{
    $paper = strtoupper(trim($paper));
    if (in_array($paper, ['B4', '80MM', '80', 'THERMAL'], true)) {
        return 'THERMAL';
    }
    return isset(print_paper_options()[$paper]) ? $paper : '';
}

/**
 * Page numbers to show, with null representing an ellipsis.
 *
 * @return array<int, int|null>
 */
function pagination_window(int $page, int $totalPages, int $radius = 2): array
{
    $start = max(1, $page - $radius);
    $end = min($totalPages, $page + $radius);
    $window = [];

    if ($start > 1) {
        $window[] = 1;
        if ($start > 2) {
            $window[] = null;
        }
    }
    for ($i = $start; $i <= $end; $i++) {
        $window[] = $i;
    }
    if ($end < $totalPages) {
        if ($end < $totalPages - 1) {
            $window[] = null;
        }
        $window[] = $totalPages;
    }

    return $window;
}

function redirect(string $path): never
{
    if (PG_BASE_PATH !== ''
        && str_starts_with($path, '/')
        && !str_starts_with($path, '//')
        && $path !== PG_BASE_PATH
        && !str_starts_with($path, PG_BASE_PATH . '/')) {
        $path = PG_BASE_PATH . $path;
    }

    header('Location: ' . $path);
    exit;
}

/**
 * Prefix root-relative HTML URLs with PG_BASE_PATH when the app is served from
 * a subdirectory. bootstrap.php passes the whole HTML response through
 * pg_finalize_html(), which applies translation for Thai and then this rewrite;
 * mail bodies and downloaded binary files are never buffered.
 */
function pg_rewrite_html_urls(string $html): string
{
    if (PG_BASE_PATH === '') {
        return $html;
    }

    $base = PG_BASE_PATH;
    $rewritten = preg_replace_callback(
        '~(\b(?:href|src|action)\s*=\s*)(["\'])(/(?!/)(?:[^"\']*))\2~i',
        static function (array $matches) use ($base): string {
            $url = $matches[3];
            if ($url === $base || str_starts_with($url, $base . '/')) {
                return $matches[0];
            }
            return $matches[1] . $matches[2] . $base . $url . $matches[2];
        },
        $html
    );

    return $rewritten ?? $html;
}

function clean_text(?string $value, int $maxLength = 0): string
{
    $value = trim((string) $value);
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    if ($maxLength > 0 && mb_strlen($value) > $maxLength) {
        $value = mb_substr($value, 0, $maxLength);
    }
    return $value;
}

function parse_number(string $value): ?float
{
    $value = trim(str_replace([',', ' '], '', $value));
    if ($value === '') {
        return null;
    }
    if (!is_numeric($value)) {
        return null;
    }
    return (float) $value;
}

function parse_int(string $value): ?int
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    if (!preg_match('/^-?\d+$/', $value)) {
        return null;
    }
    return (int) $value;
}

function valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

/* -------------------------------------------------------------------------
| CSRF and flash messages
| ---------------------------------------------------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Session expired</title></head><body style="font-family:system-ui,sans-serif;padding:40px">';
        echo '<h1>Your session has expired</h1><p>Go back, refresh the page and try again.</p><p><a href="/">Return to dashboard</a></p></body></html>';
        exit;
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

/**
 * @return array<int, array{type:string,message:string}>
 */
function take_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

/* -------------------------------------------------------------------------
| Formatting
| ---------------------------------------------------------------------- */

function setting(string $key, string $default = '', ?int $garageId = null): string
{
    static $cache = [];

    $garageId = $garageId ?? current_garage_id();
    if ($garageId <= 0) {
        return $default;
    }

    if (!array_key_exists($garageId, $cache)) {
        try {
            $stmt = db()->prepare('SELECT skey, svalue FROM settings WHERE garage_id = ?');
            $stmt->execute([$garageId]);
            $cache[$garageId] = [];
            foreach ($stmt->fetchAll() as $row) {
                $cache[$garageId][$row['skey']] = (string) $row['svalue'];
            }
        } catch (Throwable $e) {
            $cache[$garageId] = [];
        }
    }

    return array_key_exists($key, $cache[$garageId]) ? $cache[$garageId][$key] : $default;
}

function save_setting(string $key, string $value, ?int $garageId = null): void
{
    $garageId = $garageId ?? tenant_garage_id();
    $stmt = db()->prepare(
        'INSERT INTO settings (garage_id, skey, svalue) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)'
    );
    $stmt->execute([$garageId, $key, $value]);
}

/**
 * Insert the default invoice settings for a newly registered garage.
 */
function seed_garage_settings(int $garageId, string $name, string $phone, string $email, string $address = ''): void
{
    $defaults = [
        'business_name' => $name,
        'business_address' => $address,
        'business_phone' => $phone,
        'business_email' => $email,
        'tax_id' => '',
        'invoice_prefix' => 'PG',
        'tax_rate' => '7',
        'currency_symbol' => '฿',
        'invoice_footer' => 'Thank you for choosing ' . $name . '. Please keep this invoice for your records.',
        'default_paper' => 'A4',
    ];

    foreach ($defaults as $key => $value) {
        save_setting($key, $value, $garageId);
    }
}

/**
 * Copy the business identity fields onto the garage record shown to administrators.
 */
function sync_garage_profile(int $garageId): void
{
    $stmt = db()->prepare('SELECT skey, svalue FROM settings WHERE garage_id = ?');
    $stmt->execute([$garageId]);
    $values = [];
    foreach ($stmt->fetchAll() as $row) {
        $values[$row['skey']] = (string) $row['svalue'];
    }

    $stmt = db()->prepare(
        "UPDATE garages
         SET name = COALESCE(NULLIF(?, ''), name),
             phone = COALESCE(?, phone),
             email = COALESCE(NULLIF(?, ''), email),
             address = COALESCE(?, address)
         WHERE id = ?"
    );
    $name = $values['business_name'] ?? '';
    $stmt->execute([
        $name,
        $values['business_phone'] ?? '',
        $values['business_email'] ?? '',
        $values['business_address'] ?? '',
        $garageId,
    ]);
}

/**
 * The theme preference stored in the browser cookie, or null when none is stored.
 */
function current_theme(): ?string
{
    $theme = $_COOKIE['pg_theme'] ?? null;
    return is_string($theme) && in_array($theme, ['light', 'dark'], true) ? $theme : null;
}

function currency_symbol(): string
{
    return setting('currency_symbol', '฿');
}

/**
 * Returns an HTML-safe formatted amount (currency symbol + 2 decimals).
 */
function money(float $amount): string
{
    $sign = $amount < 0 ? '-' : '';
    return $sign . e(currency_symbol()) . number_format(abs($amount), 2);
}

function money_input(float $amount): string
{
    return number_format($amount, 2, '.', '');
}

function format_file_size(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / (1024 * 1024), 2) . ' MB';
}

function format_qty(float $quantity): string
{
    if (abs($quantity - round($quantity)) < 0.00001) {
        return (string) (int) round($quantity);
    }
    return rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.');
}

function format_date(?string $date, string $format = 'd M Y'): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    try {
        return localize_date_string((new DateTimeImmutable($date))->format($format));
    } catch (Throwable $e) {
        return $date;
    }
}

function format_datetime(?string $datetime, string $format = 'd M Y, H:i'): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }
    try {
        return localize_date_string((new DateTimeImmutable($datetime))->format($format));
    } catch (Throwable $e) {
        return $datetime;
    }
}

function date_heading(string $date): string
{
    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }
    return localize_date_string(date('l', $ts) . ', ' . date('j F Y', $ts));
}

function date_relative_label(string $date): string
{
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    if ($date === $today) {
        return 'Today';
    }
    if ($date === $yesterday) {
        return 'Yesterday';
    }
    return '';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $parts = array_values(array_filter($parts));
    if (!$parts) {
        return '?';
    }
    $first = mb_substr($parts[0], 0, 1);
    $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
    return mb_strtoupper($first . $last);
}

function status_label(string $status): string
{
    return [
        'pending' => 'Pending',
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ][$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function status_badge(string $status): string
{
    return '<span class="badge status-' . e($status) . '"><span class="badge-dot"></span>' . e(status_label($status)) . '</span>';
}

function item_type_label(string $type): string
{
    return $type === 'part' ? 'Part' : 'Labour';
}

function payment_method_label(string $method): string
{
    $english = [
        'cash' => 'Cash',
        'transfer' => 'Bank transfer',
        'card' => 'Card',
        'other' => 'Other',
    ];
    $thai = [
        'cash' => 'เงินสด',
        'transfer' => 'โอนผ่านธนาคาร',
        'card' => 'บัตร',
        'other' => 'อื่นๆ',
    ];
    $labels = current_language() === 'th' ? $thai : $english;
    return $labels[$method] ?? ucfirst($method);
}

function payment_methods(): array
{
    $methods = [];
    foreach (['cash', 'transfer', 'card', 'other'] as $method) {
        $methods[$method] = payment_method_label($method);
    }
    return $methods;
}

function order_statuses(): array
{
    return [
        'pending' => 'Pending',
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];
}

/* -------------------------------------------------------------------------
| Vehicle display helpers
| ---------------------------------------------------------------------- */

function plate_text(array $vehicle): string
{
    $plate = trim((string) ($vehicle['plate_no'] ?? ''));
    $province = trim((string) ($vehicle['plate_province'] ?? ''));
    return trim($plate . ($province !== '' ? ' ' . $province : ''));
}

function vehicle_name(array $vehicle): string
{
    $makeModel = trim(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? ''));
    $yearValue = $vehicle['year'] ?? ($vehicle['vehicle_year'] ?? null);
    $year = !empty($yearValue) ? ' (' . $yearValue . ')' : '';
    return $makeModel . $year;
}

function vehicle_label(array $vehicle): string
{
    $plate = plate_text($vehicle);
    $name = vehicle_name($vehicle);
    return $name !== '' ? $plate . ' · ' . $name : $plate;
}

/* -------------------------------------------------------------------------
| Database fetch helpers
| ---------------------------------------------------------------------- */

function find_customer_by_phone(int $garageId, string $phone): ?array
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if ($garageId <= 0 || $digits === '') {
        return null;
    }
    $stmt = db()->prepare(
        "SELECT * FROM customers
         WHERE garage_id = ? AND REGEXP_REPLACE(phone, '[^0-9]', '') = ?
         ORDER BY id ASC LIMIT 1"
    );
    $stmt->execute([$garageId, $digits]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function find_vehicle_by_plate(int $garageId, int $customerId, string $plate): ?array
{
    $plate = trim(preg_replace('/\s+/u', ' ', $plate) ?? '');
    if ($garageId <= 0 || $customerId <= 0 || $plate === '') {
        return null;
    }
    $compact = preg_replace('/[\s\-]+/u', '', $plate) ?? '';
    $stmt = db()->prepare(
        "SELECT * FROM vehicles
         WHERE garage_id = ? AND customer_id = ? AND (
             plate_no = ? OR CONCAT(plate_no, ' ', plate_province) = ?
             OR REPLACE(REPLACE(CONCAT(plate_no, ' ', plate_province), ' ', ''), '-', '') = ?
         )
         ORDER BY id ASC LIMIT 1"
    );
    $stmt->execute([$garageId, $customerId, $plate, $plate, $compact]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_customer(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM customers WHERE id = ? AND garage_id = ?');
    $stmt->execute([$id, tenant_garage_id()]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_vehicle(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT v.*, c.name AS customer_name, c.phone AS customer_phone
         FROM vehicles v JOIN customers c ON c.id = v.customer_id
         WHERE v.id = ? AND v.garage_id = ?'
    );
    $stmt->execute([$id, tenant_garage_id()]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_order(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
                c.address AS customer_address,
                v.plate_no, v.plate_province, v.make, v.model, v.year AS vehicle_year, v.color,
                v.vin, v.mileage AS vehicle_mileage
         FROM orders o
         JOIN customers c ON c.id = o.customer_id
         JOIN vehicles v ON v.id = o.vehicle_id
         WHERE o.id = ? AND o.garage_id = ?'
    );
    $stmt->execute([$id, tenant_garage_id()]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * @return array<int, array<string, mixed>>
 */
function get_order_items(int $orderId): array
{
    $stmt = db()->prepare(
        'SELECT oi.* FROM order_items oi
         JOIN orders o ON o.id = oi.order_id
         WHERE oi.order_id = ? AND o.garage_id = ?
         ORDER BY oi.sort_order ASC, oi.id ASC'
    );
    $stmt->execute([$orderId, tenant_garage_id()]);
    return $stmt->fetchAll();
}

/**
 * @return array<int, array<string, mixed>>
 */
function get_order_payments(int $orderId): array
{
    $stmt = db()->prepare(
        'SELECT p.* FROM payments p
         JOIN orders o ON o.id = p.order_id
         WHERE p.order_id = ? AND o.garage_id = ?
         ORDER BY p.paid_at DESC, p.id DESC'
    );
    $stmt->execute([$orderId, tenant_garage_id()]);
    return $stmt->fetchAll();
}

/**
 * Build totals from a base subtotal, discount, tax rate and amount paid.
 *
 * @return array{subtotal:float,discount:float,taxable:float,tax_rate:float,tax:float,total:float,paid:float,balance:float}
 */
function calculate_totals(float $subtotal, float $discount, float $taxRate, float $paid = 0.0): array
{
    $subtotal = round(max(0.0, $subtotal), 2);
    $discount = round(min(max(0.0, $discount), $subtotal), 2);
    $taxRate = max(0.0, min(100.0, $taxRate));
    $taxable = round(max(0.0, $subtotal - $discount), 2);
    $tax = round($taxable * $taxRate / 100, 2);
    $total = round($taxable + $tax, 2);
    $paid = round(max(0.0, $paid), 2);

    return [
        'subtotal' => $subtotal,
        'discount' => $discount,
        'taxable' => $taxable,
        'tax_rate' => $taxRate,
        'tax' => $tax,
        'total' => $total,
        'paid' => $paid,
        'balance' => round(max(0.0, $total - $paid), 2),
    ];
}

/**
 * Totals helper for joined order rows (expects subtotal and paid SQL aliases).
 */
function order_row_totals(array $order): array
{
    return calculate_totals(
        (float) ($order['subtotal'] ?? 0),
        (float) ($order['discount'] ?? 0),
        (float) ($order['tax_rate'] ?? 0),
        (float) ($order['paid'] ?? 0)
    );
}

/**
 * Totals for a complete order with items and payments.
 */
function order_full_totals(array $order, array $items, array $payments): array
{
    $subtotal = 0.0;
    foreach ($items as $item) {
        $subtotal += (float) $item['quantity'] * (float) $item['unit_price'];
    }
    $paid = 0.0;
    foreach ($payments as $payment) {
        $paid += (float) $payment['amount'];
    }

    return calculate_totals($subtotal, (float) $order['discount'], (float) $order['tax_rate'], $paid);
}

/**
 * Build the shared WHERE clause for repair-order lists.
 *
 * @return array{0:string,1:array<int,string>}
 */
function order_filter_where(array $filters = []): array
{
    $where = ['o.garage_id = ?'];
    $params = [tenant_garage_id()];

    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . $q . '%';
        $searchClauses = [
            'o.order_no LIKE ?', 'c.name LIKE ?', 'c.phone LIKE ?', 'c.email LIKE ?',
            'v.plate_no LIKE ?', 'v.plate_province LIKE ?', 'v.make LIKE ?', 'v.model LIKE ?',
            'v.vin LIKE ?', 'o.mechanic LIKE ?', 'o.complaint LIKE ?', 'o.diagnosis LIKE ?',
        ];
        for ($i = 0; $i < 12; $i++) {
            $params[] = $like;
        }

        // Allow mobile numbers and plates to be searched with or without spaces and dashes.
        $phoneDigits = preg_replace('/\D+/', '', $q) ?? '';
        if ($phoneDigits !== '') {
            $searchClauses[] = "REGEXP_REPLACE(c.phone, '[^0-9]', '') LIKE ?";
            $params[] = '%' . $phoneDigits . '%';
        }
        $plateCompact = preg_replace('/[\s\-]+/u', '', $q) ?? '';
        if ($plateCompact !== '') {
            $searchClauses[] = "REPLACE(REPLACE(CONCAT(v.plate_no, ' ', v.plate_province), ' ', ''), '-', '') LIKE ?";
            $params[] = '%' . $plateCompact . '%';
        }

        $where[] = '(' . implode(' OR ', $searchClauses) . ')';
    }

    $status = (string) ($filters['status'] ?? '');
    if ($status !== '' && array_key_exists($status, order_statuses())) {
        $where[] = 'o.status = ?';
        $params[] = $status;
    }

    if (!empty($filters['exclude_cancelled'])) {
        $where[] = "o.status <> 'cancelled'";
    }

    $from = (string) ($filters['from'] ?? '');
    if ($from !== '' && valid_date($from)) {
        $where[] = 'o.service_date >= ?';
        $params[] = $from;
    }

    $to = (string) ($filters['to'] ?? '');
    if ($to !== '' && valid_date($to)) {
        $where[] = 'o.service_date <= ?';
        $params[] = $to;
    }

    $customerId = (int) ($filters['customer_id'] ?? 0);
    if ($customerId > 0) {
        $where[] = 'o.customer_id = ?';
        $params[] = $customerId;
    }

    $vehicleId = (int) ($filters['vehicle_id'] ?? 0);
    if ($vehicleId > 0) {
        $where[] = 'o.vehicle_id = ?';
        $params[] = $vehicleId;
    }

    return [implode(' AND ', $where), $params];
}

/**
 * Fetch orders with customer/vehicle info and totals.
 *
 * Supported filters: q, status, from, to, customer_id, vehicle_id, limit, offset.
 *
 * @return array<int, array<string, mixed>>
 */
function fetch_orders(array $filters = []): array
{
    [$whereSql, $params] = order_filter_where($filters);

    $sql = 'SELECT o.*, c.name AS customer_name, c.phone AS customer_phone,
                   v.plate_no, v.plate_province, v.make, v.model, v.year AS vehicle_year,
                   COALESCE((SELECT SUM(oi.quantity * oi.unit_price) FROM order_items oi WHERE oi.order_id = o.id), 0) AS subtotal,
                   COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.order_id = o.id), 0) AS paid,
                   (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
            FROM orders o
            JOIN customers c ON c.id = o.customer_id
            JOIN vehicles v ON v.id = o.vehicle_id
            WHERE ' . $whereSql . '
            ORDER BY o.service_date DESC, o.id DESC';

    $limit = max(0, (int) ($filters['limit'] ?? 0));
    $offset = max(0, (int) ($filters['offset'] ?? 0));
    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['totals'] = order_row_totals($row);
    }
    unset($row);

    return $rows;
}

function count_orders(array $filters = []): int
{
    [$whereSql, $params] = order_filter_where($filters);
    $stmt = db()->prepare(
        'SELECT COUNT(*)
         FROM orders o
         JOIN customers c ON c.id = o.customer_id
         JOIN vehicles v ON v.id = o.vehicle_id
         WHERE ' . $whereSql
    );
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * Count and total all orders matching the filters.
 *
 * @return array{order_count:int,billed_total:float,collected_total:float,outstanding_total:float}
 */
function fetch_order_summary(array $filters = []): array
{
    [$whereSql, $params] = order_filter_where($filters);

    $stmt = db()->prepare(
        'SELECT o.status, o.discount, o.tax_rate,
                COALESCE((SELECT SUM(oi.quantity * oi.unit_price) FROM order_items oi WHERE oi.order_id = o.id), 0) AS subtotal,
                COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.order_id = o.id), 0) AS paid
         FROM orders o
         JOIN customers c ON c.id = o.customer_id
         JOIN vehicles v ON v.id = o.vehicle_id
         WHERE ' . $whereSql
    );
    $stmt->execute($params);

    $orderCount = 0;
    $billedTotal = 0.0;
    $collectedTotal = 0.0;
    $outstandingTotal = 0.0;
    while ($row = $stmt->fetch()) {
        $orderCount++;
        if ($row['status'] === 'cancelled') {
            continue;
        }
        $totals = order_row_totals($row);
        $billedTotal += $totals['total'];
        $collectedTotal += $totals['paid'];
        $outstandingTotal += $totals['balance'];
    }

    return [
        'order_count' => $orderCount,
        'billed_total' => round($billedTotal, 2),
        'collected_total' => round($collectedTotal, 2),
        'outstanding_total' => round($outstandingTotal, 2),
    ];
}

/**
 * Group order rows by service date, newest first.
 *
 * @return array<string, array<int, array<string, mixed>>>
 */
function group_orders_by_day(array $orders): array
{
    $groups = [];
    foreach ($orders as $order) {
        $groups[$order['service_date']][] = $order;
    }
    krsort($groups);
    return $groups;
}

/**
 * @return array{0:string,1:array<int,string>}
 */
function customer_filter_where(string $q = ''): array
{
    $where = 'c.garage_id = ?';
    $params = [tenant_garage_id()];
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where .= ' AND (c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.address LIKE ? OR c.notes LIKE ?';
        $params = array_merge($params, [$like, $like, $like, $like, $like]);
        $phoneDigits = preg_replace('/\D+/', '', $q) ?? '';
        if ($phoneDigits !== '') {
            $where .= " OR REGEXP_REPLACE(c.phone, '[^0-9]', '') LIKE ?";
            $params[] = '%' . $phoneDigits . '%';
        }
        $where .= ')';
    }
    return [$where, $params];
}

/**
 * @return array<int, array<string, mixed>>
 */
function fetch_customers(string $q = '', int $limit = 0, int $offset = 0): array
{
    [$where, $params] = customer_filter_where($q);

    $sql = "SELECT c.*,
                   (SELECT COUNT(*) FROM vehicles v WHERE v.customer_id = c.id) AS vehicle_count,
                   (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count,
                   (SELECT MAX(o.service_date) FROM orders o WHERE o.customer_id = c.id) AS last_visit
            FROM customers c
            WHERE {$where}
            ORDER BY c.name ASC, c.id DESC";

    $limit = max(0, $limit);
    $offset = max(0, $offset);
    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function count_customers(string $q = ''): int
{
    [$where, $params] = customer_filter_where($q);
    $stmt = db()->prepare("SELECT COUNT(*) FROM customers c WHERE {$where}");
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * @return array{0:string,1:array<int,string>}
 */
function vehicle_filter_where(string $q = '', int $customerId = 0): array
{
    $where = ['v.garage_id = ?'];
    $params = [tenant_garage_id()];
    if ($q !== '') {
        $like = '%' . $q . '%';
        $searchClauses = [
            'v.plate_no LIKE ?', 'v.plate_province LIKE ?', 'v.make LIKE ?', 'v.model LIKE ?',
            'v.vin LIKE ?', 'c.name LIKE ?', 'c.phone LIKE ?',
        ];
        $params = array_merge($params, array_fill(0, 7, $like));

        $phoneDigits = preg_replace('/\D+/', '', $q) ?? '';
        if ($phoneDigits !== '') {
            $searchClauses[] = "REGEXP_REPLACE(c.phone, '[^0-9]', '') LIKE ?";
            $params[] = '%' . $phoneDigits . '%';
        }
        $plateCompact = preg_replace('/[\s\-]+/u', '', $q) ?? '';
        if ($plateCompact !== '') {
            $searchClauses[] = "REPLACE(REPLACE(CONCAT(v.plate_no, ' ', v.plate_province), ' ', ''), '-', '') LIKE ?";
            $params[] = '%' . $plateCompact . '%';
        }

        $where[] = '(' . implode(' OR ', $searchClauses) . ')';
    }
    if ($customerId > 0) {
        $where[] = 'v.customer_id = ?';
        $params[] = $customerId;
    }
    return [implode(' AND ', $where), $params];
}

/**
 * @return array<int, array<string, mixed>>
 */
function fetch_vehicles(string $q = '', int $customerId = 0, int $limit = 0, int $offset = 0): array
{
    [$where, $params] = vehicle_filter_where($q, $customerId);

    $sql = 'SELECT v.*, c.name AS customer_name, c.phone AS customer_phone,
                   (SELECT COUNT(*) FROM orders o WHERE o.vehicle_id = v.id) AS order_count,
                   (SELECT MAX(o.service_date) FROM orders o WHERE o.vehicle_id = v.id) AS last_visit,
                   (SELECT MAX(o.mileage_in) FROM orders o WHERE o.vehicle_id = v.id) AS last_mileage
            FROM vehicles v
            JOIN customers c ON c.id = v.customer_id
            WHERE ' . $where . '
            ORDER BY v.plate_no ASC, v.id DESC';

    $limit = max(0, $limit);
    $offset = max(0, $offset);
    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function count_vehicles(string $q = '', int $customerId = 0): int
{
    [$where, $params] = vehicle_filter_where($q, $customerId);
    $stmt = db()->prepare(
        'SELECT COUNT(*)
         FROM vehicles v
         JOIN customers c ON c.id = v.customer_id
         WHERE ' . $where
    );
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * Create a daily order number such as PG-20261221-001.
 */
function generate_order_no(string $serviceDate): string
{
    $prefix = trim(setting('invoice_prefix', 'PG'));
    if ($prefix === '') {
        $prefix = 'PG';
    }
    $prefix = preg_replace('/[^A-Za-z0-9_-]/', '', $prefix) ?: 'PG';
    $dateCode = date('Ymd', strtotime($serviceDate) ?: time());
    $base = $prefix . '-' . $dateCode . '-';

    $stmt = db()->prepare('SELECT order_no FROM orders WHERE garage_id = ? AND order_no LIKE ? ORDER BY order_no DESC LIMIT 1');
    $stmt->execute([tenant_garage_id(), $base . '%']);
    $last = $stmt->fetchColumn();

    $sequence = 1;
    if (is_string($last) && str_starts_with($last, $base)) {
        $tail = substr($last, strlen($base));
        if (ctype_digit($tail)) {
            $sequence = (int) $tail + 1;
        }
    }

    return $base . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
}

/**
 * @return array<int, string>
 */
function distinct_mechanics(): array
{
    $stmt = db()->prepare("SELECT DISTINCT mechanic FROM orders WHERE garage_id = ? AND mechanic <> '' ORDER BY mechanic ASC");
    $stmt->execute([tenant_garage_id()]);
    return array_map(static fn (array $row): string => (string) $row['mechanic'], $stmt->fetchAll());
}

/**
 * Fetch a single row or return null.
 */
function fetch_one(string $sql, array $params = []): ?array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}
