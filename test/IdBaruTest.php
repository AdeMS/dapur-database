<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Test;

use AdeMS\Dapur\Database\IdBaru;
use Laminas\Db\Adapter\Adapter;
use PHPUnit\Framework\TestCase;

final class IdBaruTest extends TestCase
{
    public function testNomorBarisBaru(): void
    {
        $db = new Adapter(['driver' => 'Pdo_Sqlite', 'database' => ':memory:']);
        $db->query('CREATE TABLE t (id INTEGER PRIMARY KEY AUTOINCREMENT, nama TEXT)', Adapter::QUERY_MODE_EXECUTE);
        $db->query('INSERT INTO t (nama) VALUES (?)', ['a']);
        $db->query('INSERT INTO t (nama) VALUES (?)', ['b']);

        self::assertSame(2, IdBaru::dari($db));
    }
}
