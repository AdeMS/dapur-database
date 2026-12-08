<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Menyusun KonteksPeriksa untuk inti atau satu website.
 *
 * Grup web server: dari pengaturan `'server' => ['grup_web' => '<nama atau nomor grup>']` lebih dulu; bila belum
 * diatur (atau konfigurasi gagal dimuat), dari grup pemilik folder data/cache inti.
 */
final class PabrikPeriksa
{
    /**
     * @param string|null $website host website, null untuk inti
     * @param string|null $folderConfigWebsite folder config website (berisi website.php dan autoload/)
     * @param string|null $folderDataWebsite folder data website
     * @param (callable(): ContainerInterface)|null $buatContainer
     */
    public static function konteks(
        string $folderInti,
        ?string $website = null,
        ?string $folderConfigWebsite = null,
        ?string $folderDataWebsite = null,
        ?callable $buatContainer = null,
    ): KonteksPeriksa {
        $folderInti = rtrim($folderInti, '/');
        $container  = null;
        $galat      = null;
        $config     = [];
        if ($buatContainer !== null) {
            try {
                $container = $buatContainer();
                $c         = $container->get('config');
                $config    = is_array($c) ? $c : [];
            } catch (Throwable $e) {
                $container = null;
                $galat     = $e;
            }
        }

        [$gid, $nama, $sumber] = self::grupWeb($folderInti, $config);

        $folderConfig = [$folderInti . '/config', $folderInti . '/config/autoload'];
        if ($folderConfigWebsite !== null) {
            $folderConfig[] = rtrim($folderConfigWebsite, '/');
            $folderConfig[] = rtrim($folderConfigWebsite, '/') . '/autoload';
        }

        return new KonteksPeriksa(
            $folderInti,
            $website,
            $folderConfig,
            $folderDataWebsite !== null ? rtrim($folderDataWebsite, '/') : $folderInti . '/data',
            $gid,
            $nama,
            $sumber,
            $config,
            $container,
            $galat,
        );
    }

    /**
     * @param array<mixed> $config
     * @return array{0: int|null, 1: string, 2: string} gid, nama, sumber
     */
    public static function grupWeb(string $folderInti, array $config): array
    {
        $atur = $config['server']['grup_web'] ?? null;
        if (is_int($atur) || (is_string($atur) && $atur !== '')) {
            $gid = is_int($atur) ? $atur : IzinBerkas::gidDariNama($atur);

            return [$gid, $gid === null ? (string) $atur : IzinBerkas::namaGrup($gid), "dari pengaturan 'server' => ['grup_web']"];
        }
        $cache = $folderInti . '/data/cache';
        $gid   = is_dir($cache) ? @filegroup($cache) : false;
        if ($gid === false) {
            return [null, '?', 'tidak diketahui: data/cache tidak ada dan grup_web belum diatur'];
        }

        return [$gid, IzinBerkas::namaGrup($gid), 'dari grup pemilik data/cache'];
    }
}
