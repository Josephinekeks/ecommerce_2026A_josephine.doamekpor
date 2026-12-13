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
 * Database.php: my one connection to MySQL.
 * Every query in the project goes through run(), so values are always bound as parameters
 * (prepared statements) and can never be pasted into the SQL text. That is what stops SQL injection.
 */
final class Database
{
    private static ?PDO $pdo = null;                         // the connection, created once and reused

    /** I open the connection the first time it is needed. */
    public static function pdo(): PDO
    {
        if (self::$pdo === null) {                           // not connected yet
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306'), env('DB_NAME', 'pamfet_glow')); // where and which database
            self::$pdo = new PDO($dsn, (string) env('DB_USER', 'root'), (string) env('DB_PASS', ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,        // problems throw exceptions instead of failing silently
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,   // rows come back as named arrays
                PDO::ATTR_EMULATE_PREPARES => false,                // MySQL itself prepares the statement, which is the safer way
            ]);
        }
        return self::$pdo;
    }

    /** I run one query with its values bound as parameters. */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        $statement = self::pdo()->prepare($sql);             // MySQL checks the SQL shape first
        foreach ($params as $name => $value) {               // then I attach each value separately
            $type = is_int($value) ? PDO::PARAM_INT : (is_null($value) ? PDO::PARAM_NULL : PDO::PARAM_STR); // I tell MySQL what kind of value it is
            $statement->bindValue(is_int($name) ? $name + 1 : $name, $value, $type);
        }
        $statement->execute();                               // run it
        return $statement;
    }

    /** I return every row of a query. */
    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /** I return the first row of a query, or null when there is none. */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }
}
