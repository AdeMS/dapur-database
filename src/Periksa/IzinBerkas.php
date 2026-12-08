<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

/**
 * Menilai izin berkas dan folder untuk web server dari grup dan bit izinnya (tanpa benar-benar menjadi user web
 * server). Pemilik berkas tidak dianggap web server, kecuali izin untuk "lainnya" juga mengizinkan.
 */
final class IzinBerkas
{
    /** Izin dalam bentuk oktal yang biasa ditulis, mis. '640' atau '2770'. */
    public static function teks(string $path): string
    {
        $mode = @fileperms($path);

        if ($mode === false) {
            return '?';
        }
        $teks = ltrim(sprintf('%04o', $mode & 07777), '0');

        return $teks === '' ? '0' : $teks;
    }

    public static function namaGrup(int $gid): string
    {
        if (function_exists('posix_getgrgid')) {
            $g = posix_getgrgid($gid);
            if (is_array($g) && is_string($g['name'] ?? null)) {
                return $g['name'];
            }
        }

        return (string) $gid;
    }

    public static function gidDariNama(string $nama): ?int
    {
        if (ctype_digit($nama)) {
            return (int) $nama;
        }
        if (function_exists('posix_getgrnam')) {
            $g = posix_getgrnam($nama);
            if (is_array($g) && is_int($g['gid'] ?? null)) {
                return $g['gid'];
            }
        }

        return null;
    }

    /** Apakah grup $gid (atau semua orang) boleh membaca berkas ini. */
    public static function dibacaGrup(string $path, int $gid): bool
    {
        return self::boleh($path, $gid, 04);
    }

    /** Apakah grup $gid (atau semua orang) boleh membuka dan membaca isi folder ini. */
    public static function folderDibacaGrup(string $path, int $gid): bool
    {
        return self::boleh($path, $gid, 04) && self::boleh($path, $gid, 01);
    }

    /** Apakah grup $gid (atau semua orang) boleh membuat berkas di folder ini. */
    public static function folderDitulisGrup(string $path, int $gid): bool
    {
        return self::boleh($path, $gid, 02) && self::boleh($path, $gid, 01);
    }

    /** Apakah semua orang (bukan hanya pemilik dan grup) boleh membaca berkas ini. */
    public static function dibacaSemua(string $path): bool
    {
        $mode = @fileperms($path);

        return $mode !== false && ($mode & 04) !== 0;
    }

    /** @param int $bit 04 baca, 02 tulis, 01 jalankan/masuk */
    private static function boleh(string $path, int $gid, int $bit): bool
    {
        clearstatcache(true, $path);
        $mode = @fileperms($path);
        $grup = @filegroup($path);
        if ($mode === false || $grup === false) {
            return false;
        }

        return ($mode & $bit) !== 0 || ($grup === $gid && ($mode & ($bit << 3)) !== 0);
    }
}
