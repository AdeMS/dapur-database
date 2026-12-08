<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Periksa;

/**
 * Perintah `php dapur periksa [--website=<host>] [--semua] [--gagal]`: memeriksa apa yang dibutuhkan agar Dapur dan
 * modulnya berjalan (izin berkas dan folder, PHP, database, kebutuhan modul). Hanya membaca, tidak mengubah apa pun.
 *
 * Berwarna bila keluaran ke terminal (✓ hijau, ⚠ kuning, ✗ merah); polos bila dialihkan ke berkas atau ada variabel
 * lingkungan NO_COLOR. --warna dan --tanpa-warna memaksa salah satunya.
 *
 * Kode keluar: 0 = semua baik, 1 = ada peringatan, 2 = ada yang gagal.
 */
final class PerintahPeriksa
{
    public const KELUAR_BAIK       = 0;
    public const KELUAR_PERINGATAN = 1;
    public const KELUAR_GAGAL      = 2;

    private const TANDA = [Hasil::OK => '✓', Hasil::PERINGATAN => '⚠', Hasil::GAGAL => '✗'];

    /** Kode warna ANSI per status. */
    private const WARNA = [Hasil::OK => '32', Hasil::PERINGATAN => '33', Hasil::GAGAL => '31'];

    private bool $warna = false;

    public function __construct(private readonly Pemeriksa $pemeriksa = new Pemeriksa())
    {
    }

    /** @param list<string> $argv argumen sesudah "periksa" */
    public function jalankan(KonteksPeriksa $k, array $argv = []): int
    {
        $hanyaMasalah = in_array('--gagal', $argv, true);
        $this->warna  = self::pakaiWarna($argv);
        $hasil        = $this->pemeriksa->jalankan($k);

        printf("%s (%s)\n", $this->tebal('Periksa ' . ($k->website === null ? 'inti' : 'website ' . $k->website)), $k->website === null ? $k->folderInti : $k->pendek($k->folderData));
        printf("Grup web server: %s (%s)\n", $this->tebal($k->namaGrupWeb), $k->sumberGrupWeb);
        echo $this->redup('Perintah "perbaiki" dijalankan dari folder inti.') . "\n";

        $bagian = null;
        $hitung = [Hasil::OK => 0, Hasil::PERINGATAN => 0, Hasil::GAGAL => 0];
        foreach ($hasil as $h) {
            $hitung[$h->status]++;
            if ($hanyaMasalah && $h->status === Hasil::OK) {
                continue;
            }
            if ($h->bagian !== $bagian) {
                $bagian = $h->bagian;
                echo "\n" . $this->tebal($bagian) . "\n";
            }
            $uraian = $h->status === Hasil::OK ? $h->uraian : $this->warnai($h->status, $h->uraian);
            printf("  %s %s\n", $this->warnai($h->status, self::TANDA[$h->status]), $uraian);
            if ($h->saran !== null) {
                printf("      %s %s\n", $this->redup('perbaiki:'), $h->saran);
            }
        }
        printf(
            "\nHasil: %s, %s, %s.\n",
            $this->warnai(Hasil::OK, $hitung[Hasil::OK] . ' baik'),
            $hitung[Hasil::PERINGATAN] > 0 ? $this->warnai(Hasil::PERINGATAN, $hitung[Hasil::PERINGATAN] . ' peringatan') : '0 peringatan',
            $hitung[Hasil::GAGAL] > 0 ? $this->warnai(Hasil::GAGAL, $hitung[Hasil::GAGAL] . ' gagal') : '0 gagal',
        );

        return $hitung[Hasil::GAGAL] > 0 ? self::KELUAR_GAGAL : ($hitung[Hasil::PERINGATAN] > 0 ? self::KELUAR_PERINGATAN : self::KELUAR_BAIK);
    }

    /** @param list<string> $argv */
    private static function pakaiWarna(array $argv): bool
    {
        if (in_array('--tanpa-warna', $argv, true)) {
            return false;
        }
        if (in_array('--warna', $argv, true)) {
            return true;
        }
        if (getenv('NO_COLOR') !== false && getenv('NO_COLOR') !== '') {
            return false;
        }

        return defined('STDOUT') && function_exists('stream_isatty') && @stream_isatty(STDOUT);
    }

    private function warnai(string $status, string $teks): string
    {
        return $this->warna ? "\033[" . self::WARNA[$status] . 'm' . $teks . "\033[0m" : $teks;
    }

    private function tebal(string $teks): string
    {
        return $this->warna ? "\033[1m{$teks}\033[0m" : $teks;
    }

    private function redup(string $teks): string
    {
        return $this->warna ? "\033[2m{$teks}\033[0m" : $teks;
    }
}
