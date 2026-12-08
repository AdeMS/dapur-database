<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

/**
 * Pembantu pemeriksaan folder yang ditulis web server (data/cache, data/log, data/berkas, lokasi unggahan modul, ...).
 * Dipakai PemeriksaanBerkas dan pemeriksaan modul, agar pesan dan saran perbaikannya seragam.
 *
 * Saran perbaikan hanya mengubah folder itu sendiri (chgrp + chmod 2770), tidak pernah isinya: berkas buatan web server
 * (mis. session 600) tidak boleh diubah pemiliknya.
 */
final class FolderData
{
    /**
     * @param string $bagian judul bagian laporan
     * @param string $path   folder yang diperiksa
     * @param bool   $wajib  true: belum ada atau tidak bisa ditulis = gagal; false: peringatan, dan boleh belum ada
     *                       selama induknya bisa ditulis web server (folder dibuat saat dibutuhkan)
     * @param string $guna   keterangan singkat kegunaan folder, ditulis di laporan (mis. "foto profil")
     */
    public static function periksa(KonteksPeriksa $k, string $bagian, string $path, bool $wajib = true, string $guna = ''): Hasil
    {
        $path = rtrim($path, '/');
        $nama = $k->pendek($path);
        $judul = $nama . '/' . ($guna === '' ? '' : " ({$guna})");
        $gid  = $k->grupWeb;
        $grup = $k->namaGrupWeb;

        if (! is_dir($path)) {
            $induk = dirname($path);
            if (! $wajib && is_dir($induk) && ($gid === null || IzinBerkas::folderDitulisGrup($induk, $gid))) {
                return Hasil::ok($bagian, "{$judul} belum ada; dibuat web server saat dibutuhkan.");
            }

            return ($wajib ? Hasil::gagal(...) : Hasil::peringatan(...))(
                $bagian,
                "{$judul} belum ada" . ($wajib ? '.' : ' dan tidak bisa dibuat web server.'),
                "mkdir -p {$nama} && chgrp {$grup} {$nama} && chmod 2770 {$nama}",
            );
        }

        $info = sprintf('grup %s, izin %s', IzinBerkas::namaGrup((int) filegroup($path)), IzinBerkas::teks($path));
        if ($gid === null) {
            // Grup web server tidak dikenal: sudah dilaporkan PemeriksaanBerkas; izin tidak bisa dinilai.
            return Hasil::ok($bagian, "{$judul} ada ({$info})");
        }
        if (! IzinBerkas::folderDitulisGrup($path, $gid)) {
            return ($wajib ? Hasil::gagal(...) : Hasil::peringatan(...))(
                $bagian,
                "{$judul} tidak bisa ditulis web server ({$info}).",
                "chgrp {$grup} {$nama} && chmod 2770 {$nama}",
            );
        }

        return Hasil::ok($bagian, "{$judul} ({$info})");
    }
}
