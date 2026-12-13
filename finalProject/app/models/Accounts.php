<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Database queries and the rules for stock, orders, returns, dashboard and skin quiz.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Business rules and skin quiz rules agreed with the owner.
 * - Changes needed for the school server database (no views), product data and testing.
 */
declare(strict_types=1);

/*
 * Accounts.php: the two classes behind customer accounts.
 *   Customer    reads and writes the customers table
 *   AuthToken   the one-time tokens inside password-reset and email-confirmation links
 */

// ---------------------------------------------------------------------------------------------
final class Customer
{
    public static function findByEmail(string $email): ?array
    {
        return Database::one('SELECT * FROM customers WHERE email = :email', ['email' => $email]);
    }

    public static function findById(int $id): ?array
    {
        return Database::one('SELECT * FROM customers WHERE id = :id', ['id' => $id]);
    }

    /** I create the account and return its id, or 0 when that email already has one. */
    public static function create(string $name, string $email, ?string $phone, string $passwordHash, bool $marketing): int
    {
        try {
            Database::run(
                'INSERT INTO customers (name, email, phone, password_hash, marketing_opt_in) VALUES (:name, :email, :phone, :hash, :marketing)',
                ['name' => $name, 'email' => $email, 'phone' => $phone ?: null, 'hash' => $passwordHash, 'marketing' => $marketing ? 1 : 0]
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {                 // 23000 means the unique email index refused a duplicate
                return 0;
            }
            throw $e;                                        // any other database problem is a real error
        }
        return (int) Database::pdo()->lastInsertId();
    }

    public static function updatePassword(int $id, string $hash): void
    {
        Database::run('UPDATE customers SET password_hash = :hash WHERE id = :id', ['hash' => $hash, 'id' => $id]);
    }

    public static function markVerified(int $id): void
    {
        Database::run('UPDATE customers SET email_verified_at = NOW() WHERE id = :id AND email_verified_at IS NULL', ['id' => $id]);
    }

    public static function touchLogin(int $id): void
    {
        Database::run('UPDATE customers SET last_login_at = NOW() WHERE id = :id', ['id' => $id]);
    }

    /** The customer's own orders, newest first, for the account page. */
    public static function recentOrders(int $id, int $limit = 20): array
    {
        return Database::all(
            'SELECT public_ref, status, total_charged, created_at FROM orders WHERE customer_id = :id ORDER BY created_at DESC, id DESC LIMIT :limit',
            ['id' => $id, 'limit' => $limit]
        );
    }
}

// ---------------------------------------------------------------------------------------------
/**
 * The email carries the raw token and the database keeps only its SHA-256 hash,
 * so even a leaked database cannot be used to reset anyone's password.
 */
final class AuthToken
{
    /** I create a token (cancelling any unused one of the same kind) and return the raw value for the email link. */
    public static function create(string $accountType, int $accountId, string $purpose, int $minutesValid): string
    {
        self::revoke($accountType, $accountId, $purpose);    // only one live token of each kind per account
        $raw = bin2hex(random_bytes(32));                    // 64 random characters
        Database::run(
            'INSERT INTO auth_tokens (account_type, account_id, purpose, token_hash, expires_at)
             VALUES (:type, :account, :purpose, :hash, DATE_ADD(NOW(), INTERVAL :minutes MINUTE))',
            ['type' => $accountType, 'account' => $accountId, 'purpose' => $purpose, 'hash' => hash('sha256', $raw), 'minutes' => $minutesValid]
        );
        return $raw;                                         // the raw value goes in the email and is never stored
    }

    /** True when the token exists, is unused and has not expired. This does not use it up. */
    public static function isValid(string $accountType, string $purpose, string $raw): bool
    {
        return self::find($accountType, $purpose, $raw) !== null;
    }

    /** The account id a valid token belongs to, without using the token up (so a rejected password keeps the link working). */
    public static function accountId(string $accountType, string $purpose, string $raw): ?int
    {
        $row = self::find($accountType, $purpose, $raw);
        return $row === null ? null : (int) $row['account_id'];
    }

    /** I use the token up and return the account id, or null when it is invalid, already used or expired. */
    public static function consume(string $accountType, string $purpose, string $raw): ?int
    {
        $row = self::find($accountType, $purpose, $raw);
        if ($row === null) {
            return null;
        }
        $used = Database::run('UPDATE auth_tokens SET used_at = NOW() WHERE id = :id AND used_at IS NULL', ['id' => $row['id']]); // "used_at IS NULL" means two requests cannot both use one token
        return $used->rowCount() === 1 ? (int) $row['account_id'] : null;
    }

    /** I cancel every unused token of one kind for an account. */
    public static function revoke(string $accountType, int $accountId, string $purpose): void
    {
        Database::run(
            'UPDATE auth_tokens SET used_at = NOW() WHERE account_type = :type AND account_id = :account AND purpose = :purpose AND used_at IS NULL',
            ['type' => $accountType, 'account' => $accountId, 'purpose' => $purpose]
        );
    }

    /** Was a token of this kind created in the last few minutes? I use it to stop someone requesting a flood of emails. */
    public static function recentlyIssued(string $accountType, int $accountId, string $purpose, int $minutes): bool
    {
        $row = Database::one(
            'SELECT COUNT(*) AS n FROM auth_tokens WHERE account_type = :type AND account_id = :account AND purpose = :purpose
                AND created_at > DATE_SUB(NOW(), INTERVAL :minutes MINUTE)',
            ['type' => $accountType, 'account' => $accountId, 'purpose' => $purpose, 'minutes' => $minutes]
        );
        return (int) ($row['n'] ?? 0) > 0;
    }

    /** I look the raw token up by its hash. A badly shaped token is rejected before touching the database. */
    private static function find(string $accountType, string $purpose, string $raw): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $raw)) {
            return null;
        }
        return Database::one(
            'SELECT id, account_id FROM auth_tokens
              WHERE account_type = :type AND purpose = :purpose AND token_hash = :hash AND used_at IS NULL AND expires_at > NOW()',
            ['type' => $accountType, 'purpose' => $purpose, 'hash' => hash('sha256', $raw)]
        );
    }
}
