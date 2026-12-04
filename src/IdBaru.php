<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database;

use Laminas\Db\Adapter\AdapterInterface;

/**
 * Nomor baris yang baru saja dibuat oleh INSERT pada koneksi ini, untuk semua database yang didukung Dapur.
 *
 * Di MySQL/MariaDB dan SQLite cukup lastInsertId(). Di PostgreSQL, laminas-db mengembalikan null bila nama sequence
 * tidak disebut, jadi dipakai `SELECT lastval()` (nilai sequence terakhir yang dipakai sesi ini; aman selama
 * dipanggil tepat sesudah INSERT, sebelum INSERT lain pada koneksi yang sama).
 */
final class IdBaru
{
    public static function dari(AdapterInterface $db): int
    {
        if ($db->getPlatform()->getName() === KonteksSkema::POSTGRESQL) {
            $baris = $db->query('SELECT lastval() AS id', [])->current();

            return (int) ($baris['id'] ?? 0);
        }

        return (int) $db->getDriver()->getLastGeneratedValue();
    }
}
