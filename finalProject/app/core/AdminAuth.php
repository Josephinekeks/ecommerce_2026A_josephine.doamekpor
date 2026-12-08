<?php
declare(strict_types=1);

/*
 * AdminAuth.php: separate authentication, role-based access control (owner vs staff),
 * login lockout, and 6-digit email MFA codes for the admin portal.
 */
final class AdminAuth
{
    private const MAX_FAILURES_PER_EMAIL = 5;
    private const MAX_FAILURES_PER_IP = 20;
    private const WINDOW_MINUTES = 15;
    private const MFA_TTL_SECONDS = 600;
    private const MFA_MAX_ATTEMPTS = 5;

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

    /** Step 1 passed: issue a 6-digit email MFA code and hold pending MFA state in session. */
    public static function startMfa(array $admin): string
    {
        session_regenerate_id(true);
        $adminId = (int) $admin['id'];

        // Cancel any previous unused admin login codes
        Database::run(
            "UPDATE auth_tokens SET used_at = NOW()
              WHERE account_type = 'admin' AND account_id = :id AND purpose = 'login_code' AND used_at IS NULL",
            ['id' => $adminId]
        );

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Database::run(
            "INSERT INTO auth_tokens (account_type, account_id, purpose, token_hash, expires_at)
             VALUES ('admin', :id, 'login_code', :hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))",
            ['id' => $adminId, 'hash' => hash('sha256', $code)]
        );

        $_SESSION['_admin_mfa'] = [
            'admin_id' => $adminId,
            'expires_at' => time() + self::MFA_TTL_SECONDS,
        ];
        return $code;
    }

    public static function pendingAdmin(): ?array
    {
        $pending = $_SESSION['_admin_mfa'] ?? null;
        if (!is_array($pending) || (int) ($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['_admin_mfa']);
            return null;
        }
        $admin = AdminUser::findById((int) ($pending['admin_id'] ?? 0));
        if ($admin === null || (int) $admin['is_active'] !== 1) {
            unset($_SESSION['_admin_mfa']);
            return null;
        }
        return $admin;
    }

    /** Step 2: verify the 6-digit MFA code, enforcing a 5-attempt cap per issued code. */
    public static function verifyMfaCode(int $adminId, string $code): array
    {
        if (!preg_match('/^\d{6}$/', $code)) {
            return ['ok' => false, 'error' => 'Enter the 6-digit code sent to your email.'];
        }

        $row = Database::one(
            "SELECT id, token_hash, attempts FROM auth_tokens
              WHERE account_type = 'admin' AND account_id = :id AND purpose = 'login_code'
                AND used_at IS NULL AND expires_at > NOW()
              ORDER BY id DESC LIMIT 1",
            ['id' => $adminId]
        );
        if ($row === null) {
            unset($_SESSION['_admin_mfa']);
            return ['ok' => false, 'expired' => true, 'error' => 'Your login code has expired. Please log in again.'];
        }
        if ((int) $row['attempts'] >= self::MFA_MAX_ATTEMPTS) {
            Database::run('UPDATE auth_tokens SET used_at = NOW() WHERE id = :id', ['id' => (int) $row['id']]);
            unset($_SESSION['_admin_mfa']);
            return ['ok' => false, 'expired' => true, 'error' => 'Too many wrong codes. Please log in again to get a new code.'];
        }

        $hash = hash('sha256', $code);
        if (!hash_equals((string) $row['token_hash'], $hash)) {
            Database::run('UPDATE auth_tokens SET attempts = attempts + 1 WHERE id = :id', ['id' => (int) $row['id']]);
            $left = self::MFA_MAX_ATTEMPTS - ((int) $row['attempts'] + 1);
            if ($left <= 0) {
                Database::run('UPDATE auth_tokens SET used_at = NOW() WHERE id = :id', ['id' => (int) $row['id']]);
                unset($_SESSION['_admin_mfa']);
                return ['ok' => false, 'expired' => true, 'error' => 'Too many wrong codes. Please log in again to get a new code.'];
            }
            return ['ok' => false, 'error' => 'That code is not correct. ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' left.'];
        }

        $used = Database::run('UPDATE auth_tokens SET used_at = NOW() WHERE id = :id AND used_at IS NULL', ['id' => (int) $row['id']]);
        if ($used->rowCount() !== 1) {
            return ['ok' => false, 'expired' => true, 'error' => 'That code has already been used. Please log in again.'];
        }

        unset($_SESSION['_admin_mfa']);
        self::completeLogin($adminId);
        return ['ok' => true];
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
        unset($_SESSION['admin_id'], $_SESSION['_admin_mfa']);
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
