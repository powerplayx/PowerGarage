<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
| Interface language (English / Thai)
| ---------------------------------------------------------------------- */

function supported_languages(): array
{
    return [
        'en' => 'English',
        'th' => 'ไทย',
    ];
}

function normalize_language(?string $language): ?string
{
    $language = strtolower(trim((string) $language));
    return isset(supported_languages()[$language]) ? $language : null;
}

/**
 * The selected interface language. The preference is stored in the session and
 * in a long-lived cookie, and falls back to English.
 */
function current_language(): string
{
    static $language = null;
    if ($language !== null) {
        return $language;
    }

    $sessionLanguage = normalize_language(isset($_SESSION['language']) && is_string($_SESSION['language']) ? $_SESSION['language'] : null);
    if ($sessionLanguage !== null) {
        return $language = $sessionLanguage;
    }

    $cookieLanguage = normalize_language(isset($_COOKIE['pg_lang']) && is_string($_COOKIE['pg_lang']) ? $_COOKIE['pg_lang'] : null);
    if ($cookieLanguage !== null) {
        return $language = $cookieLanguage;
    }

    return $language = 'en';
}

function request_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function language_cookie_path(): string
{
    return PG_BASE_PATH !== '' ? PG_BASE_PATH . '/' : '/';
}

function set_language(string $language): void
{
    $language = normalize_language($language);
    if ($language === null) {
        return;
    }

    $_SESSION['language'] = $language;
    if (!headers_sent()) {
        setcookie('pg_lang', $language, [
            'expires' => time() + 31536000,
            'path' => language_cookie_path(),
            'secure' => request_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

function language_switch_url(string $language, ?string $next = null): string
{
    $next = $next ?? (string) ($_SERVER['REQUEST_URI'] ?? '/');
    return '/language.php?lang=' . rawurlencode($language) . '&next=' . rawurlencode($next);
}

function safe_language_next(?string $next): string
{
    $next = trim((string) $next);
    if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//')) {
        return '/';
    }
    if (str_contains($next, '\\') || str_contains($next, "\0") || preg_match('/[\r\n]/', $next)) {
        return '/';
    }
    $parts = parse_url($next);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
        return '/';
    }
    return $next;
}

/**
 * English => Thai UI dictionary.
 */
function thai_translations(): array
{
    static $translations = null;
    if ($translations !== null) {
        return $translations;
    }

    $file = __DIR__ . '/lang_th.php';
    $loaded = is_file($file) ? require $file : [];
    $translations = is_array($loaded) ? $loaded : [];
    return $translations;
}

function thai_plain_dictionary(): array
{
    return thai_translations();
}

function translate_plain_text(string $text, ?string $language = null): string
{
    $language = $language !== null ? normalize_language($language) : current_language();
    if ($language !== 'th' || $text === '') {
        return $text;
    }
    return strtr($text, thai_plain_dictionary());
}


/**
 * Escape a user/data value and mark it so the HTML translation pass leaves it
 * untouched. The marker characters are stripped during output.
 */
function data_text(?string $value): string
{
    if (current_language() !== 'th') {
        return e((string) $value);
    }
    return "\x1c" . e((string) $value) . "\x1d";
}

/**
 * Mark a raw value for protection before it is escaped by the caller.
 */
function data_marker(string $value): string
{
    if (current_language() !== 'th') {
        return $value;
    }
    return "\x1c" . $value . "\x1d";
}

/**
 * Add HTML-escaped versions of the English keys so phrases rendered through
 * e() (which encodes quotes and ampersands) are still found in the response.
 */
function thai_dictionary_variants(): array
{
    static $dictionary = null;
    if ($dictionary !== null) {
        return $dictionary;
    }

    $dictionary = [];
    foreach (thai_translations() as $english => $thai) {
        if (!is_string($english) || $english === '' || !is_string($thai)) {
            continue;
        }

        $variants = [
            $english,
            htmlspecialchars($english, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($english, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ];
        foreach ($variants as $variant) {
            if ($variant !== '' && !isset($dictionary[$variant])) {
                $dictionary[$variant] = $thai;
            }
        }
    }
    return $dictionary;
}

function thai_exact_dictionary(): array
{
    static $exact = null;
    if ($exact !== null) {
        return $exact;
    }
    $exact = [];
    foreach (thai_dictionary_variants() as $english => $thai) {
        $trimmed = trim($english);
        if ($trimmed !== '' && !isset($exact[$trimmed])) {
            $exact[$trimmed] = $thai;
        }
    }
    return $exact;
}

/**
 * Phrases (not single words) that may be translated inside a longer text run.
 * Single words are only translated when they are the entire text node, which
 * keeps customer names, notes and item descriptions from being rewritten.
 */
function thai_partial_dictionary(): array
{
    static $partial = null;
    if ($partial !== null) {
        return $partial;
    }
    $partial = [];
    foreach (thai_dictionary_variants() as $english => $thai) {
        if (preg_match('/\s/u', $english) || preg_match('/^[a-z][a-z’\']*$/u', $english)) {
            $partial[$english] = $thai;
        }
    }
    return $partial;
}

/**
 * Trimmed partial phrases and their replacements. Keys are sorted by length so
 * longer phrases win inside the combined regex.
 *
 * @return array<string, string>
 */
function thai_partial_replacements(): array
{
    static $replacements = null;
    if ($replacements !== null) {
        return $replacements;
    }
    $replacements = [];
    foreach (thai_partial_dictionary() as $english => $thai) {
        $english = trim($english);
        $thai = trim($thai);
        if ($english === '' || $thai === '') {
            continue;
        }
        if (!isset($replacements[$english])) {
            $replacements[$english] = $thai;
        }
    }
    uksort($replacements, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
    return $replacements;
}

/**
 * PCRE rejects one huge alternation, so partial phrases are matched in chunks.
 * Keys are sorted longest-first before chunking; this preserves phrase priority.
 *
 * @return array<int, string>
 */
function thai_partial_patterns(): array
{
    static $patterns = null;
    if ($patterns !== null) {
        return $patterns;
    }

    $branches = [];
    foreach (array_keys(thai_partial_replacements()) as $english) {
        $startBoundary = preg_match('/^[A-Za-z0-9]/', $english) === 1 ? '(?<![A-Za-z0-9])' : '';
        $endBoundary = preg_match('/[A-Za-z0-9]$/', $english) === 1 ? '(?![A-Za-z0-9])' : '';
        $branches[] = $startBoundary . preg_quote($english, '~') . $endBoundary;
    }

    $patterns = [];
    foreach (array_chunk($branches, 250) as $chunk) {
        $patterns[] = '~' . implode('|', $chunk) . '~u';
    }
    return $patterns;
}

function apply_partial_translation(string $text): string
{
    $replacements = thai_partial_replacements();
    foreach (thai_partial_patterns() as $pattern) {
        $text = preg_replace_callback(
            $pattern,
            static fn (array $matches): string => $replacements[$matches[0]] ?? $matches[0],
            $text
        ) ?? $text;
    }
    return $text;
}

/**
 * Translate one text run. Exact labels are translated first; multi-word phrases
 * and fragments are then translated inside sentences. A middle-dot separated
 * label (for example "Customers · PowerGarage") is handled segment by segment.
 */
function pg_translate_text_value(string $text): string
{
    if ($text === '') {
        return '';
    }

    if (!preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $matches)) {
        return apply_partial_translation($text);
    }

    $leading = $matches[1];
    $core = $matches[2];
    $trailing = $matches[3];
    if ($core === '') {
        return $text;
    }

    $exact = thai_exact_dictionary();
    if (isset($exact[$core])) {
        return $leading . $exact[$core] . $trailing;
    }

    if (str_contains($core, ' · ')) {
        $parts = array_map(
            static function (string $part): string {
                $part = trim($part);
                if ($part === '') {
                    return '';
                }
                $exact = thai_exact_dictionary();
                if (isset($exact[$part])) {
                    return $exact[$part];
                }
                return apply_partial_translation($part);
            },
            explode(' · ', $core)
        );
        return $leading . implode(' · ', $parts) . $trailing;
    }

    return apply_partial_translation($text);
}

/**
 * Build a JSON object mapping English JS strings to the current UI language.
 *
 * @param array<int, string> $labels
 */
function js_translation_data(array $labels): string
{
    $map = [];
    foreach ($labels as $label) {
        $map[$label] = translate_plain_text($label);
    }
    $json = json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $json === false ? '{}' : $json;
}

/**
 * Translate a rendered HTML page for Thai.
 *
 * Only visible text nodes and text-bearing attributes are translated. Script,
 * style, textarea and pre content is left untouched, so form values, user
 * notes, line-item descriptions and email bodies keep their original language.
 */
function pg_translate_html(string $html): string
{
    if (current_language() !== 'th' || $html === '') {
        return $html;
    }

    $protected = [];
    $mask = static function (string $value) use (&$protected): string {
        $key = "\x1e" . count($protected) . "\x1f";
        $protected[$key] = $value;
        return $key;
    };

    // Values wrapped by data_text() are user data and must never be rewritten.
    $html = preg_replace_callback(
        '/\x1c(.*?)\x1d/s',
        static fn (array $matches): string => $mask($matches[1]),
        $html
    ) ?? $html;

    // Never translate email addresses (local parts such as "manager" must stay intact).
    $html = preg_replace_callback(
        '~[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}~',
        static fn (array $matches): string => $mask($matches[0]),
        $html
    ) ?? $html;

    // Never translate elements explicitly marked translate="no".
    $html = preg_replace_callback(
        '~<([a-zA-Z][a-zA-Z0-9:-]*)\b[^>]*\btranslate\s*=\s*(["\'])no\2[^>]*>.*?</\1>~is',
        static fn (array $matches): string => $mask($matches[0]),
        $html
    ) ?? $html;

    // Never translate scripts, styles, editable text, preformatted blocks or comments.
    $html = preg_replace_callback(
        '~<!--.*?-->|<(script|style|textarea|pre)\b[^>]*>.*?</\1>~is',
        static fn (array $matches): string => $mask($matches[0]),
        $html
    ) ?? $html;

    // Translate selected attributes inside tags. URLs, form values, classes and
    // all other application attributes are left alone.
    $translatableAttributes = ['title', 'placeholder', 'aria-label', 'alt', 'data-confirm'];
    $html = preg_replace_callback(
        '~<[^>]*>~s',
        static function (array $tagMatches) use ($translatableAttributes): string {
            $tag = $tagMatches[0];
            if (!str_contains($tag, '=')) {
                return $tag;
            }
            return preg_replace_callback(
                '~(\s)([a-zA-Z_:][-a-zA-Z0-9_:.]*)(\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'>]+)~',
                static function (array $attributeMatches) use ($translatableAttributes): string {
                    if (!in_array(strtolower($attributeMatches[2]), $translatableAttributes, true)) {
                        return $attributeMatches[0];
                    }
                    $value = $attributeMatches[4];
                    $quote = '';
                    if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
                        $quote = $value[0];
                        $value = substr($value, 1, -1);
                    }
                    return $attributeMatches[1] . $attributeMatches[2] . $attributeMatches[3] . $quote . pg_translate_text_value($value) . $quote;
                },
                $tag
            ) ?? $tag;
        },
        $html
    ) ?? $html;

    // Translate only HTML text between tags.
    $html = preg_replace_callback(
        '~>([^<]*)<~s',
        static fn (array $matches): string => '>' . pg_translate_text_value($matches[1]) . '<',
        $html
    ) ?? $html;

    // Restore protected content. strtr with an array does not rescan replacements.
    return strtr($html, $protected);
}

/**
 * Final HTML response pass: translate first (for Thai), then rewrite root-relative
 * URLs for a subdirectory mount. Keeping both in one buffer avoids holding two
 * full response strings for large pages.
 */
function pg_finalize_html(string $html): string
{
    if (current_language() === 'th') {
        $html = pg_translate_html($html);
    }
    return pg_rewrite_html_urls($html);
}

/**
 * Localise English month and weekday names used by the date helpers.
 */
function localize_date_string(string $value): string
{
    if (current_language() !== 'th' || $value === '') {
        return $value;
    }

    static $months = [
        'January' => 'มกราคม',
        'February' => 'กุมภาพันธ์',
        'March' => 'มีนาคม',
        'April' => 'เมษายน',
        'May' => 'พฤษภาคม',
        'June' => 'มิถุนายน',
        'July' => 'กรกฎาคม',
        'August' => 'สิงหาคม',
        'September' => 'กันยายน',
        'October' => 'ตุลาคม',
        'November' => 'พฤศจิกายน',
        'December' => 'ธันวาคม',
        'Jan' => 'ม.ค.',
        'Feb' => 'ก.พ.',
        'Mar' => 'มี.ค.',
        'Apr' => 'เม.ย.',
        'May' => 'พ.ค.',
        'Jun' => 'มิ.ย.',
        'Jul' => 'ก.ค.',
        'Aug' => 'ส.ค.',
        'Sep' => 'ก.ย.',
        'Oct' => 'ต.ค.',
        'Nov' => 'พ.ย.',
        'Dec' => 'ธ.ค.',
        'Monday' => 'วันจันทร์',
        'Tuesday' => 'วันอังคาร',
        'Wednesday' => 'วันพุธ',
        'Thursday' => 'วันพฤหัสบดี',
        'Friday' => 'วันศุกร์',
        'Saturday' => 'วันเสาร์',
        'Sunday' => 'วันอาทิตย์',
        'Mon' => 'จ.',
        'Tue' => 'อ.',
        'Wed' => 'พ.',
        'Thu' => 'พฤ.',
        'Fri' => 'ศ.',
        'Sat' => 'ส.',
        'Sun' => 'อา.',
    ];

    return strtr($value, $months);
}
