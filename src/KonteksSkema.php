<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database;

use InvalidArgumentException;
use Laminas\Db\Adapter\Adapter;
use Laminas\Db\Adapter\Driver\ResultInterface;
use Laminas\Db\ResultSet\ResultSetInterface;

/** Database yang sedang dipasang: koneksi, jenis database, dan awalan nama tabel. */
final class KonteksSkema
{
    public const MYSQL      = 'MySQL';
    public const SQLITE     = 'SQLite';
    public const POSTGRESQL = 'PostgreSQL';

    /** Jenis database menurut laminas-db: 'MySQL' (juga MariaDB), 'SQLite', atau 'PostgreSQL'. */
    public readonly string $platform;

    public function __construct(
        public readonly Adapter $db,
        public readonly string $awalan = '',
    ) {
        if (preg_match('/^[A-Za-z0-9_]{0,32}$/', $awalan) !== 1) {
            throw new InvalidArgumentException('Awalan tabel hanya boleh huruf, angka, dan garis bawah (maksimal 32).');
        }

        $this->platform = $db->getPlatform()->getName();
    }

    /**
     * CREATE TABLE yang ditulis gaya MySQL/MariaDB, disesuaikan dengan database ini: di PostgreSQL diterjemahkan
     * (DdlPostgres), di database lain dikembalikan apa adanya.
     */
    public function tabelSql(string $sqlMysql): string
    {
        return $this->platform === self::POSTGRESQL ? DdlPostgres::tabel($sqlMysql) : $sqlMysql;
    }

    /** Definisi kolom gaya MySQL/MariaDB (mis. 'BIGINT UNSIGNED NULL'), disesuaikan dengan database ini. */
    public function kolomSql(string $definisiMysql): string
    {
        return $this->platform === self::POSTGRESQL ? DdlPostgres::kolom($definisiMysql) : $definisiMysql;
    }

    /** Nama tabel lengkap dengan awalan, mis. tabel('user_akses') = 'adems_user_akses'. */
    public function tabel(string $nama): string
    {
        return $this->awalan . $nama;
    }

    /** Nama tabel, kolom, atau indeks yang diberi tanda kutip sesuai jenis database. */
    public function kutip(string $nama): string
    {
        return $this->db->getPlatform()->quoteIdentifier($nama);
    }

    /**
     * Menjalankan satu perintah SQL dengan parameter. Hasil tabelSql() di PostgreSQL bisa berisi beberapa perintah
     * (CREATE TABLE + CREATE INDEX); tanpa parameter, perintah-perintah itu dijalankan berurutan.
     *
     * @param list<mixed> $parameter
     */
    public function jalankan(string $sql, array $parameter = []): ResultInterface|ResultSetInterface
    {
        if ($parameter === [] && $this->platform === self::POSTGRESQL && str_contains($sql, DdlPostgres::PEMISAH)) {
            $perintah = DdlPostgres::pecah($sql);
            $akhir    = array_pop($perintah);
            foreach ($perintah as $satu) {
                $this->db->query($satu, Adapter::QUERY_MODE_EXECUTE);
            }
            $sql = (string) $akhir;
        }

        return $parameter === []
            ? $this->db->query($sql, Adapter::QUERY_MODE_EXECUTE)
            : $this->db->query($sql, $parameter);
    }

    /**
     * Baris hasil SELECT.
     *
     * @param list<mixed> $parameter
     * @return list<array<string, mixed>>
     */
    public function baris(string $sql, array $parameter = []): array
    {
        $hasil = [];
        foreach ($this->jalankan($sql, $parameter) as $baris) {
            $hasil[] = is_array($baris) ? $baris : (array) $baris->getArrayCopy();
        }

        return $hasil;
    }
}
