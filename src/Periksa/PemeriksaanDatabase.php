<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

use AdeMS\Dapur\Database\PabrikPemasang;
use Laminas\Db\Adapter\Adapter;
use Throwable;

/**
 * Konfigurasi bisa dimuat, database bisa disambungkan, dan tidak ada perubahan `php dapur pasang` yang tertunda.
 */
final class PemeriksaanDatabase implements Pemeriksaan
{
    public const BAGIAN = 'Konfigurasi dan database';

    public function periksa(KonteksPeriksa $k): iterable
    {
        if ($k->container === null) {
            yield Hasil::gagal(self::BAGIAN, 'Konfigurasi tidak bisa dimuat: ' . self::pesan($k->galatContainer));

            return;
        }
        yield Hasil::ok(self::BAGIAN, 'konfigurasi dimuat');

        if (! $k->container->has(Adapter::class) || ($k->config['db'] ?? []) === []) {
            yield Hasil::peringatan(self::BAGIAN, "Database belum diatur ('db' di config/autoload/database.local.php).");

            return;
        }
        try {
            $db = $k->container->get(Adapter::class);
            assert($db instanceof Adapter);
            $db->getDriver()->getConnection()->connect();
            yield Hasil::ok(self::BAGIAN, sprintf('database tersambung (%s, %s)', (string) ($k->config['db']['driver'] ?? '?'), (string) ($k->config['db']['database'] ?? '?')));
        } catch (Throwable $e) {
            yield Hasil::gagal(self::BAGIAN, 'Database tidak bisa disambungkan: ' . self::pesan($e), 'periksa pengaturan db di config/autoload/database.local.php');

            return;
        }

        try {
            $rencana = PabrikPemasang::dariContainer($k->container)->rencana();
            $jumlah  = count($rencana);
            yield $jumlah === 0
                ? Hasil::ok(self::BAGIAN, 'tabel semua modul sudah terbaru')
                : Hasil::peringatan(self::BAGIAN, "{$jumlah} perubahan tabel belum dijalankan.", 'php dapur pasang' . $k->opsiWebsite());
        } catch (Throwable $e) {
            yield Hasil::peringatan(self::BAGIAN, 'Rencana pasang tidak bisa dibaca: ' . self::pesan($e));
        }
    }

    private static function pesan(?Throwable $e): string
    {
        if ($e === null) {
            return 'galat tidak diketahui';
        }
        while ($e->getPrevious() !== null) {
            $e = $e->getPrevious();
        }

        return trim(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '');
    }
}
