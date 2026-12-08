<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

use Throwable;

/**
 * Menjalankan pemeriksaan bawaan (berkas dan folder, PHP, konfigurasi dan database) lalu pemeriksaan modul dari
 * `'dapur' => ['periksa' => [...]]`. Pemeriksaan yang melempar galat dilaporkan sebagai gagal, yang lain tetap jalan.
 */
final class Pemeriksa
{
    /** @param list<Pemeriksaan>|null $bawaan */
    public function __construct(private readonly ?array $bawaan = null)
    {
    }

    /** @return list<Hasil> */
    public function jalankan(KonteksPeriksa $k): array
    {
        $hasil = [];
        foreach ($this->bawaan ?? [new PemeriksaanBerkas(), new PemeriksaanPhp(), new PemeriksaanDatabase()] as $p) {
            $this->tambah($hasil, $p, $k);
        }
        foreach ($this->modul($k, $hasil) as $p) {
            $this->tambah($hasil, $p, $k);
        }

        return $hasil;
    }

    /**
     * @param list<Hasil> $hasil
     * @return list<Pemeriksaan>
     */
    private function modul(KonteksPeriksa $k, array &$hasil): array
    {
        $daftar = $k->config['dapur']['periksa'] ?? [];
        $modul  = [];
        foreach (is_array($daftar) ? $daftar : [] as $kelas) {
            try {
                if (! is_string($kelas) || ! class_exists($kelas)) {
                    throw new \RuntimeException('kelas tidak ditemukan');
                }
                $p = $k->container?->has($kelas) ? $k->container->get($kelas) : new $kelas();
                if (! $p instanceof Pemeriksaan) {
                    throw new \RuntimeException('bukan ' . Pemeriksaan::class);
                }
                $modul[] = $p;
            } catch (Throwable $e) {
                $hasil[] = Hasil::gagal('Modul', 'Pemeriksaan ' . (is_string($kelas) ? $kelas : '?') . ' tidak bisa dibuat: ' . $e->getMessage());
            }
        }

        return $modul;
    }

    /** @param list<Hasil> $hasil */
    private function tambah(array &$hasil, Pemeriksaan $p, KonteksPeriksa $k): void
    {
        try {
            foreach ($p->periksa($k) as $h) {
                $hasil[] = $h;
            }
        } catch (Throwable $e) {
            $hasil[] = Hasil::gagal('Modul', 'Pemeriksaan ' . $p::class . ' gagal: ' . $e->getMessage());
        }
    }
}
