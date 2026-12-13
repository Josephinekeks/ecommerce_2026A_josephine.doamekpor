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
declare(strict_types=1);

/*
 * Security.php: the three classes that protect my forms and my customers' accounts.
 *   Csrf       stops other websites from submitting my forms for a logged-in customer
 *   Validator  checks everything a visitor types before I trust it
 *   Auth       knows who is logged in, and slows down password guessing
 */

// ---------------------------------------------------------------------------------------------
// CSRF: every form carries a secret token that only my own pages know
// ---------------------------------------------------------------------------------------------
final class Csrf
{
    /** I return this visitor's token and create it the first time. */
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {                     // no token yet
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));  // 64 random characters nobody can guess
        }
        return $_SESSION['_csrf'];
    }

    /** I print the hidden input that goes inside every POST form. */
    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    /** I compare the submitted token with the one in the session. */
    public static function verify(mixed $submitted): bool
    {
        return is_string($submitted)
            && isset($_SESSION['_csrf'])
            && hash_equals($_SESSION['_csrf'], $submitted);  // hash_equals compares in constant time
    }
}

// ---------------------------------------------------------------------------------------------
// Validator: each check returns an error message, or null when the value is fine
// ---------------------------------------------------------------------------------------------
final class Validator
{
    /** I store emails in lowercase so Ama@x.com and ama@x.com are the same account. */
    public static function cleanEmail(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    public static function email(string $value): ?string
    {
        if ($value === '') {                                 // nothing typed
            return 'Enter your email address.';
        }
        if (strlen($value) > 190 || !filter_var($value, FILTER_VALIDATE_EMAIL)) { // too long or not a real email shape
            return 'Enter a valid email address.';
        }
        return null;                                         // fine
    }

    /** I collapse repeated spaces and drop control characters before a name is stored. */
    public static function cleanName(string $value): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '';
        return preg_replace('/\s+/u', ' ', trim($value)) ?? '';
    }

    public static function name(string $value): ?string
    {
        $value = self::cleanName($value);
        if ($value === '') {                                 // blank, or only spaces
            return 'Enter your name. Spaces alone are not a name.';
        }
        $length = mb_strlen($value);                         // mb_ functions count letters like é correctly
        return ($length < 2 || $length > 100) ? 'Enter your name (2 to 100 characters).' : null;
    }

    /** The phone number is optional. When it is given it needs 9 to 15 digits. */
    public static function phone(string $value): ?string
    {
        if ($value === '') {                                 // optional, so empty is fine
            return null;
        }
        $digits = preg_replace('/\D+/', '', $value);         // I count only the digits
        if (!preg_match('/^[0-9+()\-\s]+$/', $value) || strlen($digits) < 9 || strlen($digits) > 15) {
            return 'Enter a valid phone number, or leave it blank.';
        }
        return null;
    }

    /** A required phone number (used at checkout so the courier can call on arrival). */
    public static function phoneRequired(string $value): ?string
    {
        $value = self::cleanText($value, 30);
        if ($value === '') {
            return 'Enter a phone number. Spaces alone are not valid.';
        }
        $digits = preg_replace('/\D+/', '', $value);
        if (!preg_match('/^[0-9+()\-\s]+$/', $value) || strlen($digits) < 9 || strlen($digits) > 15) {
            return 'Enter a valid phone number (9 to 15 digits).';
        }
        return null;
    }

    /** Strip control characters, collapse repeated spaces, and trim to max length. */
    public static function cleanText(string $value, int $maxLength = 500): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';
        return mb_substr($value, 0, $maxLength);
    }

    /** Validate a required text field so whitespace-only inputs are always rejected. */
    public static function requiredText(string $value, string $label, int $min = 2, int $max = 255): ?string
    {
        $cleaned = self::cleanText($value, $max + 1);
        if ($cleaned === '') {
            return 'Enter ' . $label . '. Spaces alone are not valid.';
        }
        $length = mb_strlen($cleaned);
        if ($length < $min || $length > $max) {
            return 'Enter ' . $label . ' (' . $min . ' to ' . $max . ' characters).';
        }
        return null;
    }

    /** Shown under every "new password" field so the rule on the page matches the check on the server. */
    public const PASSWORD_MIN = 12;                          // agreed policy: 12 to 64 characters
    public const PASSWORD_MAX = 64;
    public const PASSWORD_HINT = '12 to 64 characters, with an uppercase letter, a lowercase letter, a number and a symbol. No space at the start or end.';

    /**
     * 12 to 64 characters (counted with mb_strlen so letters like é count once).
     * Also at most 72 bytes, because bcrypt, PHP's default hashing, ignores anything longer.
     * A password must mix character types. Spaces by themselves, or a space at either end, are rejected.
     */
    public static function password(string $password, string $confirm, ?string $email = null, ?string $name = null): ?string
    {
        if ($password === '' || trim($password) === '') {
            return 'Enter a password. Spaces alone are not a password.';
        }
        if ($password !== trim($password)) {
            return 'Do not start or end the password with a space.';
        }
        $length = mb_strlen($password, 'UTF-8');
        if ($length < self::PASSWORD_MIN) {
            return 'Use at least ' . self::PASSWORD_MIN . ' characters.';
        }
        if ($length > self::PASSWORD_MAX || strlen($password) > 72) {
            return 'Use ' . self::PASSWORD_MAX . ' characters or fewer.';
        }
        $hasLower = preg_match('/[a-z]/', $password) === 1;
        $hasUpper = preg_match('/[A-Z]/', $password) === 1;
        $hasDigit = preg_match('/[0-9]/', $password) === 1;
        $hasSymbol = preg_match('/[^A-Za-z0-9]/', $password) === 1;
        if (!$hasLower || !$hasUpper || !$hasDigit || !$hasSymbol) {
            return 'Use an uppercase letter, a lowercase letter, a number and a symbol.';
        }
        $lower = strtolower($password);
        $common = ['password1!', 'password123!', 'pamfetglow1!', 'qwerty123!', 'changeme1!', 'admin1234!', 'welcome123!'];
        if (in_array($lower, $common, true) || str_contains($lower, 'pamfet')) {
            return 'Choose a less predictable password.';
        }
        if ($email !== null && $email !== '') {
            $local = strtolower(explode('@', $email)[0]);
            if (strlen($local) >= 4 && str_contains($lower, $local)) {
                return 'Do not include your email address inside your password.';
            }
        }
        if ($name !== null && $name !== '') {
            foreach (preg_split('/\s+/', strtolower(trim($name))) ?: [] as $part) {
                if (strlen($part) >= 4 && str_contains($lower, $part)) {
                    return 'Do not include your name inside your password.';
                }
            }
        }
        return $password === $confirm ? null : 'The two passwords do not match.';
    }

    /**
     * A whole number typed into a form, or null when it is blank, spaced, decimal or not a number.
     * $max stops an absurd value before it is used.
     */
    public static function wholeNumber(string $value, int $max): ?int
    {
        if ($value === '' || !preg_match('/^[1-9][0-9]{0,6}$/', $value)) {
            return null;
        }
        $number = (int) $value;
        return ($number >= 1 && $number <= $max) ? $number : null;
    }

    /**
     * I only accept plain paths inside my own site as the page to return to after login.
     * This stops a crafted link from sending customers to another website (open redirect).
     * It returns the path without a leading slash, or '' when it is not acceptable.
     */
    public static function localPath(string $value): string
    {
        $path = ltrim($value, '/');                          // leading slashes removed so //evil.com cannot act like a full address
        return preg_match('#^[A-Za-z0-9_\-/]*(\?[A-Za-z0-9_\-=&%.]*)?$#', $path) ? $path : ''; // letters, numbers and a few symbols only
    }
}

// ---------------------------------------------------------------------------------------------
// Auth: who is logged in, and protection against password guessing
// ---------------------------------------------------------------------------------------------
final class Auth
{
    private const MAX_FAILURES_PER_EMAIL = 5;                // wrong passwords allowed for one email...
    private const MAX_FAILURES_PER_IP = 20;                  // ...and for one device address, inside the time window below
    private const WINDOW_MINUTES = 15;

    private static ?array $customer = null;                  // the logged-in customer, loaded once per request
    private static bool $loaded = false;                     // have I looked yet?

    /** I return the logged-in customer, or null for a guest. */
    public static function customer(): ?array
    {
        if (!self::$loaded) {                                // first time in this request
            self::$loaded = true;
            $id = (int) ($_SESSION['customer_id'] ?? 0);     // the session only stores the id
            if ($id > 0) {
                $customer = safely(fn () => Customer::findById($id), null); // if the database is down I treat the visitor as a guest
                if ($customer !== null && (int) $customer['is_active'] === 1) {
                    self::$customer = $customer;             // a valid, active account
                } else {
                    unset($_SESSION['customer_id']);         // the account was removed or switched off
                }
            }
        }
        return self::$customer;
    }

    public static function check(): bool
    {
        return self::customer() !== null;
    }

    /** I log a customer in. */
    public static function login(int $customerId): void
    {
        session_regenerate_id(true);                         // a brand-new session id stops session-fixation attacks
        $_SESSION['customer_id'] = $customerId;              // remember who this is
        self::$loaded = false;                               // force a fresh lookup
        self::$customer = null;
        Customer::touchLogin($customerId);                   // record the login time
    }

    public static function logout(): void
    {
        unset($_SESSION['customer_id']);                     // forget who this was
        session_regenerate_id(true);                         // new session id again
        self::$loaded = false;
        self::$customer = null;
    }

    /** I use this at the top of pages that need an account. Guests go to login and come back afterwards. */
    public static function requireLogin(string $returnTo): void
    {
        if (!self::check()) {
            flash('Please log in to continue.', 'info');
            redirect('login?next=' . rawurlencode($returnTo));
        }
    }

    // ----- Login throttling: slows down someone guessing passwords -----

    /** Too many recent failures for this email or from this device? */
    public static function isLocked(string $email): bool
    {
        $window = 'attempted_at > DATE_SUB(NOW(), INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)'; // only recent failures count
        $byEmail = Database::one("SELECT COUNT(*) AS n FROM login_attempts WHERE email = :email AND $window", ['email' => $email]);
        $byIp = Database::one("SELECT COUNT(*) AS n FROM login_attempts WHERE ip_address = :ip AND $window", ['ip' => self::ip()]);
        return (int) $byEmail['n'] >= self::MAX_FAILURES_PER_EMAIL || (int) $byIp['n'] >= self::MAX_FAILURES_PER_IP;
    }

    public static function recordFailure(string $email): void
    {
        Database::run('INSERT INTO login_attempts (email, ip_address) VALUES (:email, :ip)', ['email' => $email, 'ip' => self::ip()]);
        Database::run('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)'); // I tidy up old rows so the table stays small
    }

    public static function clearFailures(string $email): void
    {
        Database::run('DELETE FROM login_attempts WHERE email = :email', ['email' => $email]); // a successful login resets the count
    }

    private static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); // 45 characters is the longest IPv6 address
    }
}

// ---------------------------------------------------------------------------------------------
// RateLimit: slows repeated actions from this browser session (bag updates, and later checkout)
// ---------------------------------------------------------------------------------------------
final class RateLimit
{
    /** I return true when this action is still inside its limit, and false when it should be refused. */
    public static function allow(string $bucket, int $max, int $windowSeconds): bool
    {
        $bucket = preg_replace('/[^a-z0-9_-]/i', '', $bucket) ?? '';
        if ($bucket === '' || $max < 1 || $windowSeconds < 1) {
            return false;
        }
        $now = time();
        $key = '_rate_' . $bucket;
        $hits = $_SESSION[$key] ?? [];
        if (!is_array($hits)) {
            $hits = [];
        }
        $hits = array_values(array_filter(
            $hits,
            static fn ($at) => is_int($at) && $at > $now - $windowSeconds
        ));
        if (count($hits) >= $max) {
            $_SESSION[$key] = $hits;
            return false;
        }
        $hits[] = $now;
        $_SESSION[$key] = $hits;
        return true;
    }
}
