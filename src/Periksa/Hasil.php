<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

/**
 * Satu baris hasil `php dapur periksa`: status, bagian (judul kelompok), uraian, dan saran perbaikan (perintah yang
 * bisa dijalankan, mis. `chgrp www-data config/autoload/db.local.php`).
 */
final class Hasil
{
    public const OK         = 'ok';
    public const PERINGATAN = 'peringatan';
    public const GAGAL      = 'gagal';

    public function __construct(
        public readonly string $status,
        public readonly string $bagian,
        public readonly string $uraian,
        public readonly ?string $saran = null,
    ) {
    }

    public static function ok(string $bagian, string $uraian): self
    {
        return new self(self::OK, $bagian, $uraian);
    }

    public static function peringatan(string $bagian, string $uraian, ?string $saran = null): self
    {
        return new self(self::PERINGATAN, $bagian, $uraian, $saran);
    }

    public static function gagal(string $bagian, string $uraian, ?string $saran = null): self
    {
        return new self(self::GAGAL, $bagian, $uraian, $saran);
    }
}
