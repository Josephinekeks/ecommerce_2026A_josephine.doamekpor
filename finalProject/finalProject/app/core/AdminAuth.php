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
 * AdminAuth.php: separate authentication, role-based access control (owner vs staff),
 * and login lockout after too many wrong passwords, for the admin portal.
 */
final class AdminAuth
{
    private const MAX_FAILURES_PER_EMAIL = 5;
    private const MAX_FAILURES_PER_IP = 20;
    private const WINDOW_MINUTES = 15;

    private static ?array $admin = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = (int) ($_SESSION['admin_id'] ?? 0);
            if ($id > 0) {
                $row = safely(fn () => AdminUser::findById($id), null);
                if ($row !== null && (int) $row['is_active'] === 1) {
                    self::$admin = $row;
                } else {
                    unset($_SESSION['admin_id']);
                }
            }
        }
        return self::$admin;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isOwner(): bool
    {
        $u = self::user();
        return $u !== null && $u['role'] === 'owner';
    }

    public static function requireAdmin(array $roles = ['owner', 'staff']): array
    {
        $admin = self::user();
        if ($admin === null) {
            flash('Please log in to the admin portal.', 'info');
            redirect('admin/login');
        }
        if (!in_array($admin['role'], $roles, true)) {
            abort(403, 'Access denied', 'You do not have permission to view this page.');
        }
        return $admin;
    }

    public static function requireOwner(): array
    {
        return self::requireAdmin(['owner']);
    }

    public static function completeLogin(int $adminId): void
    {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $adminId;
        self::$loaded = false;
        self::$admin = null;
        Database::run('UPDATE admins SET last_login_at = NOW() WHERE id = :id', ['id' => $adminId]);
    }

    public static function logout(): void
    {
        unset($_SESSION['admin_id']);
        session_regenerate_id(true);
        self::$loaded = false;
        self::$admin = null;
    }

    public static function isLocked(string $email): bool
    {
        $key = 'admin:' . $email;
        $window = 'attempted_at > DATE_SUB(NOW(), INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)';
        $byEmail = Database::one("SELECT COUNT(*) AS n FROM login_attempts WHERE email = :email AND $window", ['email' => $key]);
        $byIp = Database::one("SELECT COUNT(*) AS n FROM login_attempts WHERE ip_address = :ip AND $window", ['ip' => self::ip()]);
        return (int) ($byEmail['n'] ?? 0) >= self::MAX_FAILURES_PER_EMAIL
            || (int) ($byIp['n'] ?? 0) >= self::MAX_FAILURES_PER_IP;
    }

    public static function recordFailure(string $email): void
    {
        Database::run(
            'INSERT INTO login_attempts (email, ip_address) VALUES (:email, :ip)',
            ['email' => 'admin:' . $email, 'ip' => self::ip()]
        );
    }

    public static function clearFailures(string $email): void
    {
        Database::run('DELETE FROM login_attempts WHERE email = :email', ['email' => 'admin:' . $email]);
    }

    private static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }
}
