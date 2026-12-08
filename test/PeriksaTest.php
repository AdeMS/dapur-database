<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Database\Test;

use AdeMS\Dapur\Database\Periksa\FolderData;
use AdeMS\Dapur\Database\Periksa\Hasil;
use AdeMS\Dapur\Database\Periksa\IzinBerkas;
use AdeMS\Dapur\Database\Periksa\KonteksPeriksa;
use AdeMS\Dapur\Database\Periksa\PabrikPeriksa;
use AdeMS\Dapur\Database\Periksa\Pemeriksa;
use AdeMS\Dapur\Database\Periksa\Pemeriksaan;
use AdeMS\Dapur\Database\Periksa\PemeriksaanBerkas;
use AdeMS\Dapur\Database\Periksa\PemeriksaanPhp;
use AdeMS\Dapur\Database\Periksa\PerintahPeriksa;
use PHPUnit\Framework\TestCase;

/**
 * `php dapur periksa`: izin berkas pengaturan dan folder data dinilai dari grup dan bit izin, grup web server dari
 * pengaturan lalu dari data/cache, kebutuhan ekstensi dari paket terpasang, dan kode keluar.
 */
final class PeriksaTest extends TestCase
{
    private string $inti;
    private int $gid;

    protected function setUp(): void
    {
        $this->inti = sys_get_temp_dir() . '/periksa-' . bin2hex(random_bytes(4));
        mkdir($this->inti . '/config/autoload', 0777, true);
        mkdir($this->inti . '/data/cache', 0777, true);
        $this->gid = (int) filegroup($this->inti);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->inti));
    }

    private function berkas(string $nama, string $isi, int $mode): void
    {
        file_put_contents($this->inti . '/' . $nama, $isi);
        chmod($this->inti . '/' . $nama, $mode);
    }

    /** @return array<string, string> uraian awal => status */
    private function hasil(KonteksPeriksa $k): array
    {
        $hasil = [];
        foreach ((new PemeriksaanBerkas())->periksa($k) as $h) {
            $hasil[$h->uraian] = $h->status;
        }

        return $hasil;
    }

    public function testBerkasPengaturanDanFolderData(): void
    {
        chmod($this->inti . '/config', 0775);
        chmod($this->inti . '/config/autoload', 0775);
        chmod($this->inti . '/data', 0775);
        chmod($this->inti . '/data/cache', 02770);
        $this->berkas('config/config.php', '<?php return [];', 0664);
        $this->berkas('config/autoload/db.local.php', "<?php return ['db' => ['password' => 'rahasia']];", 0640);
        $this->berkas('config/autoload/bocor.local.php', "<?php return ['email' => ['sandi' => 'rahasia']];", 0644);
        $this->berkas('config/autoload/tertutup.local.php', '<?php return [];', 0600);
        $this->berkas('config/autoload/contoh.local.php.dist', '<?php return [];', 0600);

        $k     = PabrikPeriksa::konteks($this->inti);
        $hasil = $this->hasil($k);
        $cari  = static fn (string $awal): ?string => array_values(array_filter($hasil, static fn (string $u): bool => str_starts_with($u, $awal), ARRAY_FILTER_USE_KEY))[0] ?? null;

        self::assertSame('dari grup pemilik data/cache', $k->sumberGrupWeb);
        self::assertSame(Hasil::OK, $cari('config/config.php'));
        self::assertSame(Hasil::OK, $cari('config/autoload/db.local.php'), 'rahasia 640 untuk grup web server');
        self::assertSame(Hasil::PERINGATAN, $cari('config/autoload/bocor.local.php'), 'rahasia dibaca semua orang');
        self::assertSame(Hasil::GAGAL, $cari('config/autoload/tertutup.local.php'), 'tidak terbaca grup web server');
        self::assertNull($cari('config/autoload/contoh.local.php.dist'), '.dist tidak dimuat aplikasi');
        self::assertSame(Hasil::OK, $cari('data/cache/'));
        self::assertSame(Hasil::OK, $cari('data/log/ belum ada'), 'bisa dibuat karena data/ ditulis grup');

        // data/ tidak bisa ditulis grup dan data/log belum ada: peringatan dengan perintah perbaikan.
        chmod($this->inti . '/data', 0755);
        self::assertSame(Hasil::PERINGATAN, $this->hasil($k)['data/log/ belum ada dan tidak bisa dibuat web server.'] ?? null);
        chmod($this->inti . '/data/cache', 0750);
        $baru = $this->hasil($k);
        self::assertSame([Hasil::GAGAL], array_values(array_filter($baru, static fn (string $u): bool => str_starts_with($u, 'data/cache/'), ARRAY_FILTER_USE_KEY)), 'data/cache tidak bisa ditulis grup');
    }

    public function testGrupWebDariPengaturanLaluDataCache(): void
    {
        self::assertSame([$this->gid, IzinBerkas::namaGrup($this->gid), 'dari grup pemilik data/cache'], PabrikPeriksa::grupWeb($this->inti, []));
        [$gid, , $sumber] = PabrikPeriksa::grupWeb($this->inti, ['server' => ['grup_web' => 12345]]);
        self::assertSame([12345, "dari pengaturan 'server' => ['grup_web']"], [$gid, $sumber]);
        [$gid, $nama] = PabrikPeriksa::grupWeb($this->inti, ['server' => ['grup_web' => 'grup-yang-tidak-ada-xyz']]);
        self::assertSame([null, 'grup-yang-tidak-ada-xyz'], [$gid, $nama]);
        exec('rm -rf ' . escapeshellarg($this->inti . '/data'));
        self::assertNull(PabrikPeriksa::grupWeb($this->inti, [])[0]);
    }

    public function testEkstensiDariPaketTerpasang(): void
    {
        mkdir($this->inti . '/vendor/composer', 0777, true);
        file_put_contents($this->inti . '/composer.json', json_encode(['name' => 'contoh/inti', 'require' => ['php' => '^8.2', 'ext-json' => '*']]));
        file_put_contents($this->inti . '/vendor/composer/installed.json', json_encode([
            'packages' => [
                ['name' => 'contoh/modul', 'require' => ['ext-ekstensi-tidak-ada-xyz' => '*']],
                ['name' => 'contoh/alat-uji', 'require' => ['ext-alat-tidak-ada-xyz' => '*']],
            ],
            'dev-package-names' => ['contoh/alat-uji'],
        ]));
        $k     = PabrikPeriksa::konteks($this->inti);
        $hasil = [];
        foreach ((new PemeriksaanPhp())->periksa($k) as $h) {
            $hasil[] = $h->status . ' ' . $h->uraian;
        }
        self::assertContains('ok ekstensi json', $hasil);
        self::assertContains('gagal ekstensi ekstensi-tidak-ada-xyz belum aktif (dibutuhkan contoh/modul).', $hasil);
        self::assertSame([], array_filter($hasil, static fn (string $h): bool => str_contains($h, 'alat-tidak-ada')), 'paket dev diabaikan');
    }

    public function testKodeKeluarDanPemeriksaanModul(): void
    {
        $modul = new class implements Pemeriksaan {
            public function periksa(KonteksPeriksa $k): iterable
            {
                yield Hasil::peringatan('Contoh', 'kurs belum diambil', 'php vendor/bin/dunia kurs');
            }
        };
        $k = new KonteksPeriksa($this->inti, null, [], $this->inti . '/data', $this->gid, 'uji', 'uji', ['dapur' => ['periksa' => [$modul::class, 'Kelas\\TidakAda']]]);

        ob_start();
        $kode = (new PerintahPeriksa(new Pemeriksa([])))->jalankan($k);
        $teks = (string) ob_get_clean();
        self::assertSame(PerintahPeriksa::KELUAR_GAGAL, $kode, 'kelas pemeriksaan yang tidak ada = gagal');
        self::assertStringContainsString('⚠ kurs belum diambil', $teks);
        self::assertStringContainsString('perbaiki: php vendor/bin/dunia kurs', $teks);
        self::assertStringContainsString('Hasil: 0 baik, 1 peringatan, 1 gagal.', $teks);

        $baik = new KonteksPeriksa($this->inti, null, [], $this->inti . '/data', $this->gid, 'uji', 'uji', ['dapur' => ['periksa' => [$modul::class]]]);
        ob_start();
        self::assertSame(PerintahPeriksa::KELUAR_PERINGATAN, (new PerintahPeriksa(new Pemeriksa([])))->jalankan($baik, ['--gagal']));
        ob_end_clean();

        // Kelas yang terdaftar dua kali (mis. modul yang ikut dimuat modul lain) hanya diperiksa sekali.
        $ganda = new KonteksPeriksa($this->inti, null, [], $this->inti . '/data', $this->gid, 'uji', 'uji', ['dapur' => ['periksa' => [$modul::class, $modul::class]]]);
        ob_start();
        (new PerintahPeriksa(new Pemeriksa([])))->jalankan($ganda);
        self::assertStringContainsString('Hasil: 0 baik, 1 peringatan, 0 gagal.', (string) ob_get_clean());
    }

    public function testFolderData(): void
    {
        $k = new KonteksPeriksa($this->inti, null, [], $this->inti . '/data', $this->gid, 'uji', 'uji');
        chmod($this->inti . '/data', 02770);
        chmod($this->inti . '/data/cache', 02770);

        $ok = FolderData::periksa($k, 'Contoh', $this->inti . '/data/cache', true, 'cache');
        self::assertSame(Hasil::OK, $ok->status);
        self::assertStringStartsWith('data/cache/ (cache) (grup ', $ok->uraian);

        // Belum ada: boleh selama induknya bisa ditulis (pilihan), gagal bila wajib.
        self::assertSame(Hasil::OK, FolderData::periksa($k, 'Contoh', $this->inti . '/data/berkas', false)->status);
        $wajib = FolderData::periksa($k, 'Contoh', $this->inti . '/data/berkas', true);
        self::assertSame(Hasil::GAGAL, $wajib->status);
        self::assertSame('mkdir -p data/berkas && chgrp uji data/berkas && chmod 2770 data/berkas', $wajib->saran);

        // Tidak bisa ditulis grup: saran hanya untuk folder itu sendiri.
        mkdir($this->inti . '/data/asset', 0750);
        $baca = FolderData::periksa($k, 'Contoh', $this->inti . '/data/asset', false);
        self::assertSame(Hasil::PERINGATAN, $baca->status);
        self::assertSame('chgrp uji data/asset && chmod 2770 data/asset', $baca->saran);

        // Grup web server tidak dikenal: izin tidak dinilai.
        $tanpaGrup = new KonteksPeriksa($this->inti, null, [], $this->inti . '/data', null, 'www', 'tidak dikenal');
        self::assertSame(Hasil::OK, FolderData::periksa($tanpaGrup, 'Contoh', $this->inti . '/data/asset')->status);
    }
}
