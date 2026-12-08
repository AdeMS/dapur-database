<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

/**
 * Versi PHP dan ekstensi yang dibutuhkan. Kebutuhan ekstensi dibaca dari composer.json semua paket yang terpasang
 * (vendor/composer/installed.json, kunci require "ext-..."), ditambah driver database dari pengaturan 'db'.
 *
 * Yang diperiksa adalah PHP baris perintah yang menjalankan `php dapur periksa`; PHP web server bisa memakai berkas
 * php.ini lain. Bila ragu, bandingkan dengan halaman phpinfo() web server.
 */
final class PemeriksaanPhp implements Pemeriksaan
{
    public const BAGIAN = 'PHP';

    /** Driver laminas-db => ekstensi PHP. */
    private const DRIVER = [
        'pdo_pgsql'  => 'pdo_pgsql',
        'pdo_mysql'  => 'pdo_mysql',
        'pdo_sqlite' => 'pdo_sqlite',
        'mysqli'     => 'mysqli',
        'pgsql'      => 'pgsql',
        'sqlite'     => 'sqlite3',
    ];

    public function periksa(KonteksPeriksa $k): iterable
    {
        yield PHP_VERSION_ID >= 80200
            ? Hasil::ok(self::BAGIAN, 'PHP ' . PHP_VERSION . ' (baris perintah; PHP web server bisa memakai php.ini lain)')
            : Hasil::gagal(self::BAGIAN, 'PHP ' . PHP_VERSION . ' terlalu lama; Dapur butuh PHP 8.2 atau lebih baru.');

        $perlu  = $this->dariPaket($k->folderInti);
        $driver = strtolower((string) ($k->config['db']['driver'] ?? ''));
        if (isset(self::DRIVER[$driver])) {
            $perlu[self::DRIVER[$driver]][] = "pengaturan 'db' (driver {$k->config['db']['driver']})";
        }
        ksort($perlu);

        foreach ($perlu as $ext => $oleh) {
            $oleh = implode(', ', array_unique($oleh));
            yield extension_loaded($ext)
                ? Hasil::ok(self::BAGIAN, "ekstensi {$ext}")
                : Hasil::gagal(self::BAGIAN, "ekstensi {$ext} belum aktif (dibutuhkan {$oleh}).", "aktifkan extension={$ext} di php.ini PHP web server dan baris perintah");
        }
    }

    /**
     * @return array<string, list<string>> ekstensi => paket yang membutuhkannya
     */
    private function dariPaket(string $folderInti): array
    {
        $perlu = [];
        $tambah = static function (string $paket, mixed $require) use (&$perlu): void {
            foreach (is_array($require) ? array_keys($require) : [] as $nama) {
                if (is_string($nama) && str_starts_with($nama, 'ext-')) {
                    $perlu[strtolower(substr($nama, 4))][] = $paket;
                }
            }
        };

        $root = json_decode((string) @file_get_contents($folderInti . '/composer.json'), true);
        if (is_array($root)) {
            $tambah((string) ($root['name'] ?? 'inti'), $root['require'] ?? []);
        }
        $terpasang = json_decode((string) @file_get_contents($folderInti . '/vendor/composer/installed.json'), true);
        $paket     = is_array($terpasang) ? ($terpasang['packages'] ?? $terpasang) : [];
        foreach (is_array($paket) ? $paket : [] as $p) {
            // Hanya paket yang dipasang untuk dipakai (bukan alat pengembangan).
            if (is_array($p) && ($p['name'] ?? '') !== '' && ! in_array($p['name'], $terpasang['dev-package-names'] ?? [], true)) {
                $tambah((string) $p['name'], $p['require'] ?? []);
            }
        }

        return $perlu;
    }
}
