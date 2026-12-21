<?php

namespace App\Core;

use PDO;
use PDOException;

class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;

    private function __construct()
    {
        $this->loadEnv();

        $host = getenv('DB_HOST') ?: 'mysql';
        $port = getenv('DB_PORT') ?: '3306';
        $dbname = getenv('DB_DATABASE') ?: 'turtle';
        $user = getenv('DB_USERNAME') ?: 'turtle';
        $pass = getenv('DB_PASSWORD') ?: 'turtle';
        $socket = getenv('DB_SOCKET') ?: '';

        $dsn = $socket
            ? "mysql:unix_socket={$socket};dbname={$dbname};charset=utf8mb4"
            : "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";

        try {
            $this->pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            \App\Core\Logger::error("Database connection failed: DSN={$dsn} user={$user} error=" . $e->getMessage());
            throw new PDOException("Database connection failed: " . $e->getMessage());
        }
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function loadEnv(): void
    {
        // Unified loader (single source of truth in functions.php)
        if (function_exists('loadEnvFile')) {
            loadEnvFile(__DIR__ . '/../../.env');
            return;
        }
        $envFile = __DIR__ . '/../../.env';
        if (!file_exists($envFile)) {
            return;
        }
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));
            if (strlen($value) >= 2 && (($value[0] === '"' && $value[-1] === '"') || ($value[0] === "'" && $value[-1] === "'"))) {
                $value = substr($value, 1, -1);
            }
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
    }

    public function getConnection(): PDO
    {
        return $this->pdo;
    }

    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::instance()->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $stmt = self::query($sql, $params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::query($sql, $params);
        return (int) self::instance()->pdo->lastInsertId();
    }

    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::query($sql, $params);
        return $stmt->rowCount();
    }

    /**
     * Split a SQL dump into statements, respecting quoted strings and comments.
     * Unlike explode(';') this does not break on semicolons inside data.
     *
     * @return list<string>
     */
    public static function splitSql(string $sql): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);
        $quote = null;
        $lineComment = false;
        $blockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($lineComment) {
                // Drop comment text so it never becomes part of a statement.
                if ($char === "\n") {
                    $current .= "\n";
                    $lineComment = false;
                }
                continue;
            }
            if ($blockComment) {
                if ($char === '*' && $next === '/') {
                    $i++;
                    $blockComment = false;
                }
                continue;
            }
            if ($quote !== null) {
                $current .= $char;
                if ($char === '\\' && $next !== '') {
                    $current .= $next;
                    $i++;
                } elseif ($char === $quote) {
                    if ($next === $quote) {
                        $current .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) {
                $lineComment = true;
                $i++;
                continue;
            }
            if ($char === '#') {
                $lineComment = true;
                continue;
            }
            if ($char === '/' && $next === '*') {
                $blockComment = true;
                $i++;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $current .= $char;
                continue;
            }
            if ($char === ';') {
                $statement = trim($current);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $current = '';
                continue;
            }
            $current .= $char;
        }

        $statement = trim($current);
        if ($statement !== '') {
            $statements[] = $statement;
        }
        return $statements;
    }

    /** Execute every statement in a dump, aborting on the first error. */
    public static function executeSql(string $sql): void
    {
        foreach (self::splitSql($sql) as $statement) {
            self::runSqlStatement($statement);
        }
    }

    private static function runSqlStatement(string $statement): void
    {
        $trimmed = ltrim($statement);
        if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
            return;
        }
        // query() + closeCursor() also consumes result sets from stray
        // SELECTs, so the connection is never left with an unbuffered
        // statement active (which would break the next query).
        $result = self::instance()->pdo->query($statement);
        $result->closeCursor();
    }

    /** Stream-execute a SQL dump file without loading the whole file into memory. */
    public static function executeSqlFile(string $path): void
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open SQL file.');
        }

        try {
            $current = '';
            $quote = null;
            $lineComment = false;
            $blockComment = false;
            $tail = '';

            while (!feof($handle)) {
                $chunk = fread($handle, 65536);
                if ($chunk === false) {
                    throw new \RuntimeException('Unable to read SQL file.');
                }
                if ($chunk === '') {
                    break;
                }
                $buf = $tail . $chunk;
                $tail = '';
                $len = strlen($buf);
                $i = 0;
                while ($i < $len) {
                    $char = $buf[$i];
                    $next = ($i + 1 < $len) ? $buf[$i + 1] : null;

                    if ($lineComment) {
                        if ($char === "\n") {
                            $current .= "\n";
                            $lineComment = false;
                        }
                        $i++;
                        continue;
                    }
                    if ($blockComment) {
                        if ($char === '*' && $next === null) {
                            $tail = '*';
                            break;
                        }
                        if ($char === '*' && $next === '/') {
                            $i += 2;
                            $blockComment = false;
                            continue;
                        }
                        $i++;
                        continue;
                    }
                    if ($quote !== null) {
                        if ($next === null) {
                            $tail = substr($buf, $i);
                            break;
                        }
                        $current .= $char;
                        if ($char === '\\') {
                            $current .= $next;
                            $i += 2;
                            continue;
                        }
                        if ($char === $quote) {
                            if ($next === $quote) {
                                $current .= $next;
                                $i += 2;
                                continue;
                            }
                            $quote = null;
                        }
                        $i++;
                        continue;
                    }

                    if (($char === '-' || $char === '/') && $next === null) {
                        $tail = $char;
                        break;
                    }

                    if ($char === '-' && $next === '-') {
                        $third = ($i + 2 < $len) ? $buf[$i + 2] : null;
                        if ($third === null) {
                            $tail = substr($buf, $i);
                            break;
                        }
                        if (ctype_space($third)) {
                            $lineComment = true;
                            $i += 2;
                            continue;
                        }
                    }
                    if ($char === '#') {
                        $lineComment = true;
                        $i++;
                        continue;
                    }
                    if ($char === '/' && $next === '*') {
                        $blockComment = true;
                        $i += 2;
                        continue;
                    }
                    if ($char === "'" || $char === '"' || $char === '`') {
                        $quote = $char;
                        $current .= $char;
                        $i++;
                        continue;
                    }
                    if ($char === ';') {
                        $statement = trim($current);
                        if ($statement !== '') {
                            self::runSqlStatement($statement);
                        }
                        $current = '';
                        $i++;
                        continue;
                    }

                    $current .= $char;
                    $i++;
                }
            }

            if ($tail !== '') {
                $buf = $tail;
                $len = strlen($buf);
                $i = 0;
                while ($i < $len) {
                    $char = $buf[$i];
                    $next = ($i + 1 < $len) ? $buf[$i + 1] : null;
                    if ($lineComment) {
                        if ($char === "\n") {
                            $current .= "\n";
                            $lineComment = false;
                        }
                        $i++;
                        continue;
                    }
                    if ($blockComment) {
                        if ($char === '*' && $next === '/') {
                            $i += 2;
                            $blockComment = false;
                            continue;
                        }
                        $i++;
                        continue;
                    }
                    if ($quote !== null) {
                        $current .= $char;
                        if ($char === '\\' && $next !== null) {
                            $current .= $next;
                            $i += 2;
                            continue;
                        }
                        if ($char === $quote) {
                            if ($next === $quote) {
                                $current .= $next;
                                $i += 2;
                                continue;
                            }
                            $quote = null;
                        }
                        $i++;
                        continue;
                    }
                    if ($char === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($buf[$i + 2]))) {
                        $lineComment = true;
                        $i += 2;
                        continue;
                    }
                    if ($char === '#') {
                        $lineComment = true;
                        $i++;
                        continue;
                    }
                    if ($char === '/' && $next === '*') {
                        $blockComment = true;
                        $i += 2;
                        continue;
                    }
                    if ($char === "'" || $char === '"' || $char === '`') {
                        $quote = $char;
                        $current .= $char;
                        $i++;
                        continue;
                    }
                    if ($char === ';') {
                        $statement = trim($current);
                        if ($statement !== '') {
                            self::runSqlStatement($statement);
                        }
                        $current = '';
                        $i++;
                        continue;
                    }
                    $current .= $char;
                    $i++;
                }
            }

            $statement = trim($current);
            if ($statement !== '') {
                self::runSqlStatement($statement);
            }
        } finally {
            fclose($handle);
        }
    }

    /** Stream a logical backup to a file without building the whole dump in memory. */
    public static function dumpSqlToFile(string $path): void
    {
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open SQL dump file for writing.');
        }

        try {
            $pdo = self::instance()->getConnection();
            $tables = $pdo->query("SHOW TABLES")->fetchAll(\PDO::FETCH_COLUMN);

            fwrite($handle, "-- Turtle Database Backup\n");
            fwrite($handle, "-- Generated: " . date('Y-m-d H:i:s') . "\n\n");
            fwrite($handle, "SET FOREIGN_KEY_CHECKS = 0;\n\n");

            foreach ($tables as $table) {
                $row = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(\PDO::FETCH_NUM);
                fwrite($handle, "DROP TABLE IF EXISTS `{$table}`;\n");
                fwrite($handle, $row[1] . ";\n\n");

                $stmt = $pdo->query("SELECT * FROM `{$table}`");
                $columns = null;
                $colList = '';
                while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
                    if ($columns === null) {
                        $columns = array_keys($row);
                        $colList = '`' . implode('`,`', $columns) . '`';
                    }
                    $values = [];
                    foreach ($columns as $column) {
                        $value = $row[$column];
                        $values[] = $value === null ? 'NULL' : $pdo->quote((string)$value);
                    }
                    fwrite($handle, "INSERT INTO `{$table}` ({$colList}) VALUES (" . implode(', ', $values) . ");\n");
                }
                $stmt->closeCursor();
                if ($columns !== null) {
                    fwrite($handle, "\n");
                }
            }

            fwrite($handle, "SET FOREIGN_KEY_CHECKS = 1;\n");
        } finally {
            fclose($handle);
        }
    }

    /** Logical backup of every table, reused by export and restore rollback. */
    public static function dumpSql(): string
    {
        $pdo = self::instance()->getConnection();
        $tables = $pdo->query("SHOW TABLES")->fetchAll(\PDO::FETCH_COLUMN);

        $sql = "-- Turtle Database Backup\n";
        $sql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

        foreach ($tables as $table) {
            $row = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(\PDO::FETCH_NUM);
            $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
            $sql .= $row[1] . ";\n\n";

            $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(\PDO::FETCH_ASSOC);
            if ($rows === []) {
                continue;
            }
            $columns = array_keys($rows[0]);
            $colList = '`' . implode('`,`', $columns) . '`';
            foreach ($rows as $row) {
                $values = [];
                foreach ($columns as $column) {
                    $value = $row[$column];
                    $values[] = $value === null ? 'NULL' : $pdo->quote((string)$value);
                }
                $sql .= "INSERT INTO `{$table}` ({$colList}) VALUES (" . implode(', ', $values) . ");\n";
            }
            $sql .= "\n";
        }

        $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";
        return $sql;
    }

    public static function beginTransaction(): void
    {
        self::instance()->pdo->beginTransaction();
    }

    public static function commit(): void
    {
        self::instance()->pdo->commit();
    }

    public static function rollback(): void
    {
        if (self::instance()->pdo->inTransaction()) {
            self::instance()->pdo->rollBack();
        }
    }

    /**
     * Run a callback inside a database transaction.
     *
     * Uses a SAVEPOINT when a transaction is already active (for example in
     * integration tests) so nested calls can roll back independently.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::instance()->pdo;
        if ($pdo->inTransaction()) {
            $savepoint = 'turtle_sp_' . bin2hex(random_bytes(8));
            $pdo->exec("SAVEPOINT {$savepoint}");
            try {
                $result = $callback();
                $pdo->exec("RELEASE SAVEPOINT {$savepoint}");
                return $result;
            } catch (\Throwable $e) {
                try {
                    $pdo->exec("ROLLBACK TO SAVEPOINT {$savepoint}");
                    $pdo->exec("RELEASE SAVEPOINT {$savepoint}");
                } catch (\Throwable $rollbackError) {
                    // Preserve the original failure.
                }
                throw $e;
            }
        }

        $pdo->beginTransaction();
        try {
            $result = $callback();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            self::rollback();
            throw $e;
        }
    }
}
