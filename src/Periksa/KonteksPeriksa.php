<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Apa yang diperiksa: inti atau satu website, folder-foldernya, grup web server, dan container aplikasi (null bila
 * konfigurasi gagal dimuat; galatnya di $galatContainer).
 */
final class KonteksPeriksa
{
    /**
     * @param list<string> $folderConfig folder berisi berkas pengaturan PHP (config/, config/autoload/, ...)
     * @param string|null $website host website, null untuk inti
     * @param int|null $grupWeb gid grup web server; null bila tidak diketahui
     * @param array<mixed> $config konfigurasi gabungan (kosong bila container gagal dimuat)
     */
    public function __construct(
        public readonly string $folderInti,
        public readonly ?string $website,
        public readonly array $folderConfig,
        public readonly string $folderData,
        public readonly ?int $grupWeb,
        public readonly string $namaGrupWeb,
        public readonly string $sumberGrupWeb,
        public readonly array $config = [],
        public readonly ?ContainerInterface $container = null,
        public readonly ?Throwable $galatContainer = null,
    ) {
    }

    /** Opsi --website=<host> untuk perintah saran, atau '' untuk inti. */
    public function opsiWebsite(): string
    {
        return $this->website === null ? '' : ' --website=' . $this->website;
    }

    /** Path ditulis relatif terhadap folder inti bila berada di dalamnya (lebih pendek untuk dibaca). */
    public function pendek(string $path): string
    {
        $inti = rtrim($this->folderInti, '/') . '/';

        return str_starts_with($path, $inti) ? substr($path, strlen($inti)) : $path;
    }
}
