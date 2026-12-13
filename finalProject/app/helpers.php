<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Security layer: CSRF tokens, input validation and whitespace trimming, rate limiting, login lockout, password rules, security headers.
 * - Database, mail and payment wrapper classes and routing.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Business rules decided with the owner (password policy, admin sign-in without an email code).
 * - Configuration (.env, Paystack test keys, APP_KEY), testing in the browser and on the school server.
 */
declare(strict_types=1); // I turn on strict types so PHP complains about a wrong type instead of guessing

/*
 * helpers.php is my toolbox of small reusable functions.
 * Every page needs them, so I wrote each one once here instead of repeating the same code in many files.
 */

// ===================== 1. SETTINGS (read from the .env file) =====================

/** I read one setting from .env and fall back to a default when it is missing. */
function env(string $key, ?string $default = null): ?string
{
    static $values = null;                                   // I keep the parsed file in memory so I read it only once per request
    if ($values === null) {                                  // this is the first call, so I load the file now
        $values = [];                                        // I start with an empty list of settings
        $file = BASE_PATH . '/.env';                         // the settings file always sits in the project folder
        $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : []; // I read it line by line, or nothing if it does not exist
        foreach ($lines as $line) {                          // I go through every line
            $line = trim($line);                             // I remove spaces around it
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) { // I skip comments and anything that is not KEY=VALUE
                continue;
            }
            [$name, $value] = explode('=', $line, 2);        // I split at the first equals sign
            $values[trim($name)] = trim(trim($value), "\"'"); // I store the value without spaces or quotes
        }
    }
    return $values[$key] ?? (getenv($key) !== false ? getenv($key) : $default); // .env first, then real environment variables, then my default
}

/** Debug mode shows real error messages. On a live site it must stay off so visitors never see technical details. */
function is_debug(): bool
{
    $setting = env('APP_DEBUG');                             // I check whether APP_DEBUG was set in .env
    if ($setting !== null && $setting !== '') {              // if I set it, my choice decides
        return strtolower($setting) === 'true';
    }
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true); // otherwise debug is on only for visitors on my own computer
}

// ===================== 2. ADDRESSES AND LINKS =====================

/** I check whether the visitor is using a secure (https) connection. */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')      // normal https
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';         // https behind a proxy
}

/** I work out the public address of the site, for example http://localhost/pamfet-glow */
function app_url(): string
{
    $configured = trim((string) env('APP_URL', ''));         // I prefer the address I wrote in .env
    if ($configured !== '') {                                // if I set one
        return rtrim($configured, '/');                      // I use it, without a trailing slash
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'); // otherwise I read the host name from the request
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) { // I reject anything that does not look like a normal host name
        $host = 'localhost';
    }
    $folder = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))); // the folder the site runs in
    $folder = rtrim(preg_replace('#/public$#', '', $folder), '/'); // visitors never see /public, so I remove it
    return (is_https() ? 'https' : 'http') . '://' . $host . $folder; // I join scheme, host and folder
}

/** I build a full link to a page of my site. */
function url(string $path = ''): string
{
    return app_url() . '/' . ltrim($path, '/');              // site address + the path without a leading slash
}

/** I build a link to a file in public/assets (css, js, images) with a cache-busting version. */
function asset(string $path): string
{
    $clean = ltrim($path, '/');
    $full = BASE_PATH . '/public/assets/' . $clean;
    $ver = is_file($full) ? '?v=' . filemtime($full) : '';
    return url('assets/' . $clean . $ver);
}

/** I build a link to an uploaded product photo, or null when the product has none. */
function product_image(?string $file): ?string
{
    return $file ? url('uploads/products/' . basename($file)) : null; // basename() stops anyone using ../ to reach other folders
}

/**
 * I build the link used inside emails that carry a secret token (password reset, email confirmation).
 * On a live site it must come from APP_URL, never from the request's Host header, because an
 * attacker could fake that header to point the emailed link at their own website.
 */
function trusted_url(string $path): string
{
    $configured = trim((string) env('APP_URL', ''));         // did I set the real address in .env?
    $onMyComputer = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true); // is this request from my own computer?
    if ($configured === '' && !$onMyComputer) {              // a live site without APP_URL is unsafe, so I refuse
        throw new RuntimeException('Set APP_URL in .env so emails can carry secure links.');
    }
    return url($path);
}

/** I return the page being viewed relative to the site folder, for example /shop or /account. */
function current_path(): string
{
    $path = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)); // the path part of the address
    $base = (string) parse_url(app_url(), PHP_URL_PATH);     // the folder part of my site address, for example /pamfet-glow
    if ($base !== '' && str_starts_with($path, $base)) {     // if the path starts with that folder
        $path = substr($path, strlen($base));                // I cut it off
    }
    return '/' . trim($path, '/');                           // I return it with exactly one leading slash
}

// ===================== 3. TEXT AND CONTACT DETAILS =====================

/** I escape text before printing it in HTML, which blocks script injection (XSS). */
function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** I format a price the way customers expect, for example GH₵ 85.00 */
function money(float|string $amount): string
{
    return 'GH₵ ' . number_format((float) $amount, 2);
}

/** The shop's town, shown in the header, footer and emails. */
function business_location(): string
{
    return (string) env('BUSINESS_LOCATION', 'Accra, Ghana');
}

/** Opening hours from .env. An empty value means I show nothing, so I never invent hours. */
function business_hours(): string
{
    return trim((string) env('BUSINESS_HOURS', ''));
}

/** The WhatsApp number with digits only, as wa.me links need it. */
function whatsapp_number(): string
{
    return preg_replace('/\D+/', '', (string) env('WHATSAPP_NUMBER', '233593252152'));
}

/** I turn 233593252152 into +233 59 325 2152 for display. */
function whatsapp_display(): string
{
    $n = whatsapp_number();                                  // digits only
    if (strlen($n) === 12 && str_starts_with($n, '233')) {   // a Ghana number with country code
        return '+233 ' . substr($n, 3, 2) . ' ' . substr($n, 5, 3) . ' ' . substr($n, 8, 4);
    }
    return $n !== '' ? '+' . $n : '';                        // any other number is shown as it is
}

/** A WhatsApp chat link, optionally with a ready-typed first message. */
function whatsapp_link(string $message = ''): string
{
    return 'https://wa.me/' . whatsapp_number() . ($message !== '' ? '?text=' . rawurlencode($message) : '');
}

function snapchat_handle(): string
{
    return (string) env('SNAPCHAT_HANDLE', 'pamfettt');
}

function snapchat_link(): string
{
    return 'https://www.snapchat.com/add/' . rawurlencode(snapchat_handle());
}

/** Customer-facing stock wording. It never exposes batches or expiry dates. */
function stock_state(int $available, int $lowThreshold): array
{
    if ($available <= 0) {                                   // nothing left
        return ['label' => 'Out of stock', 'class' => 'out'];
    }
    if ($available <= $lowThreshold) {                       // running low, so I show the exact count
        return ['label' => 'Only ' . $available . ' left', 'class' => 'low'];
    }
    return ['label' => 'In stock', 'class' => 'in'];
}

// ===================== 4. READING THE REQUEST =====================

/** I read a form field sent by POST. Passwords pass $trim = false because spaces can be part of them. */
function post(string $key, bool $trim = true): string
{
    $value = (string) ($_POST[$key] ?? '');                  // a missing field becomes an empty string
    return $trim ? trim($value) : $value;
}

/** I read a value from the address bar (?name=value). */
function query(string $key): string
{
    return trim((string) ($_GET[$key] ?? ''));
}

/** I read the page to return to after login (the "next" value) and keep it only if it is a safe path on my own site. */
function next_page(): string
{
    return Validator::localPath((string) ($_POST['next'] ?? $_GET['next'] ?? ''));
}

// ===================== 5. SESSION, MESSAGES AND RESPONSES =====================

/** I start the session with safe cookie settings. The session remembers the bag and who is logged in. */
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {           // already started, nothing to do
        return;
    }
    ini_set('session.use_strict_mode', '1');                 // PHP refuses session ids it did not create
    ini_set('session.use_only_cookies', '1');                // the session id travels only in a cookie, never in the address
    session_name('pg_session');                              // my own cookie name
    session_set_cookie_params([
        'lifetime' => 0,                                     // the cookie ends when the browser closes
        'path' => '/',                                       // valid on the whole site
        'secure' => is_https(),                              // https only when the site uses https
        'httponly' => true,                                  // JavaScript cannot read the cookie
        'samesite' => 'Lax',                                 // other websites cannot send it along with forms
    ]);
    session_start();
}

/** I send browser security headers on every page. */
function send_security_headers(): void
{
    header_remove('X-Powered-By');                           // do not tell attackers which PHP version runs the site
    header('X-Content-Type-Options: nosniff');               // browsers must trust the file type I declare
    header('X-Frame-Options: DENY');                         // nobody can show my pages inside a frame (clickjacking)
    header('Referrer-Policy: strict-origin-when-cross-origin'); // I share as little as possible with other sites
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()'); // the site does not need these features
    header('Cross-Origin-Opener-Policy: same-origin');       // a window I open cannot reach back into this page
    header('Cross-Origin-Resource-Policy: same-origin');     // other websites cannot embed my pages or files
    // I do not send Access-Control-Allow-Origin. This shop has no cross-origin API, so the browser's default (same site only) stays in force.
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; "
        . "style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; "
        . "script-src 'self'; connect-src 'self'; form-action 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'"); // only my own scripts, forms and Google Fonts are allowed
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000'); // on https, browsers must keep using https for a year
    }
}

/** I store a one-time message (success, info or error) to show on the next page. */
function flash(string $message, string $type = 'success'): void
{
    $_SESSION['_flash'] = ['message' => $message, 'type' => $type];
}

/** I take the stored message out of the session so it is shown only once. */
function pull_flash(): ?array
{
    $flash = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    return $flash;
}

/** I show a page: first the page's own template, then the shared layout around it. */
function render(string $view, array $data = [], array $meta = []): void
{
    extract($data, EXTR_SKIP);                               // I turn my data array into variables the template can use
    ob_start();                                              // I capture the template's output instead of printing it straight away
    require BASE_PATH . '/app/views/' . $view . '.php';      // I run the page's own template
    $content = ob_get_clean();                               // I keep what it produced
    // admin pages (except the login page) get the admin frame with the sidebar; every other page gets the shop frame
    $isAdminPage = str_starts_with($view, 'admin/') && $view !== 'admin/login';
    require BASE_PATH . '/app/views/' . ($isAdminPage ? 'admin/_layout.php' : 'layout.php'); // prints the frame and places $content inside
}

/** I show a page that search engines should not list (login, account and similar). */
function render_private(string $view, array $data, string $title): void
{
    render($view, $data, ['title' => $title, 'noindex' => true]);
}

/** I stop the request and show a friendly error page with the right status code. */
function abort(int $code, string $heading, string $message): never
{
    if (!headers_sent()) {
        http_response_code($code);                           // 404, 405, 419 or 500
    }
    render('error', compact('code', 'heading', 'message'), ['title' => $heading, 'noindex' => true]);
    exit;                                                    // nothing else may run after an error page
}

/** I send the visitor to another page of my site and stop. */
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/** I run a risky call and return a harmless fallback if it fails, so a side feature never breaks the page. */
function safely(callable $action, mixed $fallback): mixed
{
    try {
        return $action();                                    // I try the call
    } catch (Throwable $e) {
        return $fallback;                                    // if it fails I return my default
    }
}

// ===================== 6. HEADER MENU HELPERS =====================

/** How many items are in the visitor's bag, after a live stock check. A database problem must not take down the header. */
function cart_count(): int
{
    return (int) safely(static fn () => Bag::count(), array_sum(array_map('intval', is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [])));
}

/** Is this menu section the page being viewed? I use it to underline the current menu item. */
function nav_active(string $section): bool
{
    $path = current_path();                                  // the page being viewed
    $hasCategory = query('category') !== '';                 // is a category filter active?
    return match ($section) {
        'home' => $path === '/',
        'shop' => ($path === '/shop' && !$hasCategory) || str_starts_with($path, '/product/'),
        'categories' => $path === '/shop' && $hasCategory,
        'quiz' => $path === '/skin-quiz',
        'account' => str_starts_with($path, '/account') || in_array($path, ['/login', '/register'], true),
        default => false,
    };
}

/** HTML attributes for a menu link: the underline class and "current page" for screen readers. */
function nav_attrs(string $section): string
{
    return nav_active($section) ? ' class="is-active" aria-current="page"' : '';
}

// ===================== 7. REUSABLE PIECES OF HTML =====================

/** I draw a small inline icon. The paths come from the open-source Feather icon set. */
function icon(string $name, int $size = 22): string
{
    static $paths = [                                        // each icon is just a few SVG shapes
        'bag'     => '<path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'search'  => '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>',
        'pin'     => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'phone'   => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'menu'    => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'user'    => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'chevron' => '<path d="M6 9l6 6 6-6"/>',
        'clock'   => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'ghost'   => '<path d="M5 21V11a7 7 0 0 1 14 0v10l-2.33-1.8L14.33 21 12 19.2 9.67 21 7.33 19.2z"/><circle cx="9.5" cy="11" r=".6"/><circle cx="14.5" cy="11" r=".6"/>',
        // icons for the admin sidebar
        'grid'    => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'receipt' => '<path d="M5 2h14v20l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 7h6M9 11h6M9 15h4"/>',
        'box'     => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
        'folder'  => '<path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'tag'     => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><circle cx="7" cy="7" r="1.2"/>',
        'undo'    => '<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
        'users'   => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'store'   => '<path d="M3 9l1.5-5h15L21 9"/><path d="M3 9h18v2a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0z"/><path d="M5 13v8h14v-8"/>',
        'logout'  => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/>',
    ];
    if (!isset($paths[$name])) {                             // an unknown icon name draws nothing
        return '';
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" '
        . 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" '
        . 'aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>'; // aria-hidden because the icon is decoration only
}

/**
 * I print one labelled form field with its error message, so every form looks and behaves the same.
 * Keys: label, name (required); type, value, error, autocomplete, hint, required, maxlength, minlength, min, password_rules (optional).
 */
function form_field(array $field): void
{
    $name = $field['name'];                                  // used for the input name and its id
    $error = $field['error'] ?? null;                        // the error message, if there is one
    echo '<div class="field' . ($error ? ' has-error' : '') . '">';                       // wrapper, red border when there is an error
    echo '<label for="f-' . e($name) . '">' . e($field['label']) . '</label>';            // the visible label linked to the input
    echo '<input id="f-' . e($name) . '" name="' . e($name) . '" type="' . e($field['type'] ?? 'text') . '"'
        . ' value="' . e($field['value'] ?? '') . '" autocomplete="' . e($field['autocomplete'] ?? 'off') . '"'
        . (isset($field['maxlength']) ? ' maxlength="' . (int) $field['maxlength'] . '"' : '')
        . (isset($field['minlength']) ? ' minlength="' . (int) $field['minlength'] . '"' : '')
        . (isset($field['min']) ? ' min="' . e((string) $field['min']) . '"' : '')                   // for date fields: the earliest allowed date
        . (!empty($field['password_rules']) ? ' data-password-rules' : '')                 // script.js checks the same rules as the server
        . (!empty($field['required']) ? ' required' : '')                                  // browser stops empty required fields
        . ($error ? ' aria-invalid="true" aria-describedby="e-' . e($name) . '"' : '') . '>'; // screen readers hear the error
    if (!empty($field['hint'])) {                            // optional help text under the field
        echo '<p class="hint">' . e($field['hint']) . '</p>';
    }
    if ($error) {                                            // the error message itself
        echo '<p class="error" id="e-' . e($name) . '">' . e($error) . '</p>';
    }
    echo '</div>';
}

/** I print one product card for the grids on the home and shop pages. */
function product_card(array $p): void
{
    $image = product_image($p['image_path'] ?? null);        // the photo link, or null
    $price = ((float) $p['price_from'] === (float) $p['price_to'])  // one price, or a range when sizes differ
        ? money($p['price_from'])
        : 'From ' . money($p['price_from']);
    echo '<li class="card" data-reveal>';                    // data-reveal makes the card fade in on scroll
    echo '<a class="card-link" href="' . e(url('product/' . $p['slug'])) . '">';
    echo '<div class="card-media">';
    if ($image) {                                            // real photo, lazy-loaded so it does not slow the page
        echo '<img src="' . e($image) . '" alt="" width="400" height="500" loading="lazy">';
    } else {                                                 // no photo yet: I show the first letter instead
        echo '<span class="card-initial" aria-hidden="true">' . e(mb_substr((string) $p['name'], 0, 1)) . '</span>';
    }
    echo '</div>';
    echo '<p class="card-brand">' . e($p['brand']) . '</p>';
    echo '<h3 class="card-name">' . e($p['name']) . '</h3>';
    echo '<p class="card-price">' . e($price) . '</p>';
    if ((int) $p['available'] <= 0) {                        // I only flag cards that are sold out
        echo '<p class="badge badge-out">Out of stock</p>';
    }
    echo '</a></li>';
}
