<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

/**
 * Berkas pengaturan dan folder data yang harus bisa dipakai web server:
 *
 * - setiap berkas PHP di folder pengaturan (config/, config/autoload/, dan milik website) bisa DIBACA grup web server;
 *   berkas yang berisi kata sandi atau kunci tidak boleh dibaca semua orang;
 * - folder data/cache dan data/log bisa DITULIS grup web server (data/log boleh belum ada bila foldernya bisa dibuat).
 *
 * Satu berkas pengaturan yang tidak terbaca membuat SEMUA halaman gagal (500) begitu cache konfigurasi dibuat ulang.
 */
final class PemeriksaanBerkas implements Pemeriksaan
{
    public const BAGIAN_PENGATURAN = 'Berkas pengaturan';
    public const BAGIAN_DATA       = 'Folder data';

    /** Kunci yang menandai berkas berisi rahasia bila nilainya tidak kosong. */
    private const POLA_RAHASIA = '/[\'"](password|sandi|secret|client_secret|kunci|token|api_key)[\'"]\s*=>\s*[\'"][^\'"]+[\'"]/i';

    public function periksa(KonteksPeriksa $k): iterable
    {
        if ($k->grupWeb === null) {
            yield Hasil::peringatan(
                self::BAGIAN_PENGATURAN,
                "Grup web server '{$k->namaGrupWeb}' tidak dikenal; izin berkas tidak bisa dinilai.",
                "Atur 'server' => ['grup_web' => '<nama grup web server>'] di config/autoload/*.php",
            );

            return;
        }

        yield from $this->pengaturan($k, $k->grupWeb);
        yield from $this->data($k, $k->grupWeb);
    }

    /** @return iterable<Hasil> */
    private function pengaturan(KonteksPeriksa $k, int $gid): iterable
    {
        $grup = $k->namaGrupWeb;
        foreach ($k->folderConfig as $folder) {
            if (! is_dir($folder)) {
                continue;
            }
            if (! IzinBerkas::folderDibacaGrup($folder, $gid)) {
                yield Hasil::gagal(
                    self::BAGIAN_PENGATURAN,
                    sprintf('%s/ tidak bisa dibuka grup %s (grup %s, izin %s).', $k->pendek($folder), $grup, IzinBerkas::namaGrup((int) filegroup($folder)), IzinBerkas::teks($folder)),
                    sprintf('chgrp %s %s && chmod g+rx %s', $grup, $k->pendek($folder), $k->pendek($folder)),
                );
                continue;
            }

            $berkas = glob(rtrim($folder, '/') . '/*.php') ?: [];
            sort($berkas);
            foreach ($berkas as $path) {
                $nama  = $k->pendek($path);
                $info  = sprintf('grup %s, izin %s', IzinBerkas::namaGrup((int) filegroup($path)), IzinBerkas::teks($path));
                if (! IzinBerkas::dibacaGrup($path, $gid)) {
                    yield Hasil::gagal(
                        self::BAGIAN_PENGATURAN,
                        "{$nama} tidak bisa dibaca web server ({$info}).",
                        "chgrp {$grup} {$nama} && chmod g+r {$nama}",
                    );
                    continue;
                }
                if ($this->berisiRahasia($path) && IzinBerkas::dibacaSemua($path)) {
                    yield Hasil::peringatan(
                        self::BAGIAN_PENGATURAN,
                        "{$nama} berisi kata sandi atau kunci, tetapi bisa dibaca semua orang ({$info}).",
                        "chgrp {$grup} {$nama} && chmod 640 {$nama}",
                    );
                    continue;
                }
                yield Hasil::ok(self::BAGIAN_PENGATURAN, "{$nama} ({$info})");
            }
        }
    }

    /** @return iterable<Hasil> */
    private function data(KonteksPeriksa $k, int $gid): iterable
    {
        $grup = $k->namaGrupWeb;
        $data = rtrim($k->folderData, '/');
        foreach ([$data . '/cache' => true, $data . '/log' => false] as $folder => $wajib) {
            $nama = $k->pendek($folder);
            if (! is_dir($folder)) {
                $induk = dirname($folder);
                if (! $wajib && is_dir($induk) && IzinBerkas::folderDitulisGrup($induk, $gid)) {
                    yield Hasil::ok(self::BAGIAN_DATA, "{$nama}/ belum ada; dibuat web server saat dibutuhkan.");
                    continue;
                }
                yield ($wajib ? Hasil::gagal(...) : Hasil::peringatan(...))(
                    self::BAGIAN_DATA,
                    "{$nama}/ belum ada dan tidak bisa dibuat web server.",
                    "mkdir -p {$nama} && chgrp {$grup} {$nama} && chmod 2770 {$nama}",
                );
                continue;
            }
            $info = sprintf('grup %s, izin %s', IzinBerkas::namaGrup((int) filegroup($folder)), IzinBerkas::teks($folder));
            if (! IzinBerkas::folderDitulisGrup($folder, $gid)) {
                yield ($wajib ? Hasil::gagal(...) : Hasil::peringatan(...))(
                    self::BAGIAN_DATA,
                    "{$nama}/ tidak bisa ditulis web server ({$info}).",
                    // Hanya folder itu sendiri: isi buatan web server (mis. session 600) tidak boleh diubah.
                    "chgrp {$grup} {$nama} && chmod 2770 {$nama}",
                );
                continue;
            }
            yield Hasil::ok(self::BAGIAN_DATA, "{$nama}/ ({$info})");
        }
    }

    private function berisiRahasia(string $path): bool
    {
        $isi = @file_get_contents($path);

        return is_string($isi) && preg_match(self::POLA_RAHASIA, $isi) === 1;
    }
}
