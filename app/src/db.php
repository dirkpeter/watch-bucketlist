<?php

declare(strict_types=1);

namespace Flimmer;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use Throwable;

/**
 * Thin layer over PDO. Values always travel as bound parameters, never as SQL
 * text. Table and column names in insert/update/delete come from code, not
 * from users, and are additionally checked against a strict pattern.
 */
final class Db
{
    public function __construct(public readonly PDO $pdo)
    {
    }

    /**
     * @param array<int|string, mixed> $params positional (?) or named (:name) values
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /** First column of the first row, or null. */
    public function value(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /** Runs a statement and returns the number of affected rows. */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /** @param array<string, mixed> $row column => value */
    public function insert(string $table, array $row): int
    {
        if ($row === []) {
            throw new InvalidArgumentException('Nothing to insert');
        }
        $columns = array_map(self::identifier(...), array_keys($row));
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            self::identifier($table),
            implode(', ', $columns),
            implode(', ', array_fill(0, count($row), '?')),
        );
        $this->run($sql, array_values($row));

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Updates one row by id. Returns true if the row exists (even when no value changed).
     *
     * @param array<string, mixed> $row column => value
     */
    public function update(string $table, int $id, array $row): bool
    {
        if ($row === []) {
            return $this->exists($table, $id);
        }
        $set = implode(', ', array_map(static fn (string $c): string => self::identifier($c) . ' = ?', array_keys($row)));
        $this->run(sprintf('UPDATE %s SET %s WHERE id = ?', self::identifier($table), $set), [...array_values($row), $id]);

        // rowCount() is 0 when the values did not change, so check existence separately.
        return $this->exists($table, $id);
    }

    public function delete(string $table, int $id): bool
    {
        return $this->execute(sprintf('DELETE FROM %s WHERE id = ?', self::identifier($table)), [$id]) > 0;
    }

    public function exists(string $table, int $id): bool
    {
        return $this->value(sprintf('SELECT 1 FROM %s WHERE id = ?', self::identifier($table)), [$id]) !== null;
    }

    /**
     * Runs $fn inside a transaction; rolls back and rethrows on any error.
     * Nested calls join the outer transaction.
     *
     * @template T
     * @param callable(self): T $fn
     * @return T
     */
    public function transaction(callable $fn): mixed
    {
        // Inside a running transaction (e.g. the import) join it:
        // the outer one commits or rolls back everything.
        if ($this->pdo->inTransaction()) {
            return $fn($this);
        }
        $this->pdo->beginTransaction();
        try {
            $result = $fn($this);
            $this->pdo->commit();

            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Quotes a table or column name that comes from code. */
    public static function identifier(string $name): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]{0,63}$/', $name)) {
            throw new InvalidArgumentException("Invalid SQL identifier: $name");
        }

        return "`$name`";
    }

    /** @param array<int|string, mixed> $params */
    private function run(string $sql, array $params): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_bool($value) => PDO::PARAM_BOOL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            };
            $stmt->bindValue(is_int($key) ? $key + 1 : $key, is_bool($value) ? (int) $value : $value, is_bool($value) ? PDO::PARAM_INT : $type);
        }
        $stmt->execute();

        return $stmt;
    }
}
