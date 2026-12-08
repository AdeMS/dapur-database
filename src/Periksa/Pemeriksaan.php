<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

/**
 * Pemeriksaan untuk `php dapur periksa`. Modul mendaftarkan pemeriksaannya di ConfigProvider:
 *
 *     'dapur' => ['periksa' => [PemeriksaanModulSaya::class]],
 *
 * Kelas diambil dari container bila terdaftar, selain itu dibuat tanpa argumen. Pemeriksaan hanya MEMBACA: tidak
 * boleh mengubah berkas, izin, atau database.
 */
interface Pemeriksaan
{
    /** @return iterable<Hasil> */
    public function periksa(KonteksPeriksa $konteks): iterable;
}
