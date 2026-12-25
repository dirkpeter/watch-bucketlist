<?php

declare(strict_types=1);

use Flimmer\Db;
use Flimmer\Migrator;
use Flimmer\Paths;

/** Db on a freshly migrated test database. */
$db = static function (): Db {
    $pdo = test_db();
    reset_test_db($pdo);
    (new Migrator($pdo, Paths::detect()->migrations()))->migrate();

    return new Db($pdo);
};

return [
    'identifiers are checked' => function (): void {
        assert_same('`list_members`', Db::identifier('list_members'));
        foreach (['users; DROP TABLE users', 'a`b', 'Name', '', 'x y'] as $bad) {
            assert_throws(InvalidArgumentException::class, fn () => Db::identifier($bad), "$bad:");
        }
    },

    'insert, read, update and delete with bound values' => function () use ($db): void {
        $db = $db();
        $hostile = "Kino'); DROP TABLE lists; -- 🍿";
        $id = $db->insert('lists', ['name' => $hostile]);
        assert_true($id > 0);

        $row = $db->one('SELECT name, created_by FROM lists WHERE id = ?', [$id]);
        assert_same(['name' => $hostile, 'created_by' => null], $row);
        assert_same(1, (int) $db->value('SELECT COUNT(*) FROM lists WHERE name = :name', ['name' => $hostile]));

        assert_true($db->update('lists', $id, ['name' => 'neu', 'created_by' => null]));
        assert_true($db->update('lists', $id, ['name' => 'neu']), 'unchanged row must still count as found');
        assert_true(!$db->update('lists', 999999, ['name' => 'x']), 'missing row reported as updated');

        assert_true($db->delete('lists', $id));
        assert_true(!$db->delete('lists', $id));
        assert_same(null, $db->one('SELECT * FROM lists WHERE id = ?', [$id]));
    },

    'booleans and nulls bind correctly' => function () use ($db): void {
        $db = $db();
        $id = $db->insert('users', ['username' => 'dirk', 'display_name' => null, 'password_hash' => 'x', 'is_admin' => false]);
        assert_same(['is_admin' => 0, 'display_name' => null], $db->one('SELECT is_admin, display_name FROM users WHERE id = ?', [$id]));
    },

    'transaction rolls back on error' => function () use ($db): void {
        $db = $db();
        assert_throws(RuntimeException::class, fn () => $db->transaction(function (Db $db): void {
            $db->insert('lists', ['name' => 'Rollback']);
            throw new RuntimeException('stop');
        }));
        assert_same(0, (int) $db->value('SELECT COUNT(*) FROM lists'));
        assert_same(7, $db->transaction(fn (): int => 7));
    },
];
