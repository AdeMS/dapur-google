<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google\Test;

use AdeMS\Dapur\Database\Periksa\Hasil;
use AdeMS\Dapur\Database\Periksa\KonteksPeriksa;
use AdeMS\Dapur\Google\PemeriksaanGoogle;
use AdeMS\Dapur\Google\Pengaturan;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/** `php dapur periksa`: Google belum diatur, belum lengkap, kunci tidak sah, dan siap. */
final class PemeriksaanGoogleTest extends TestCase
{
    /**
     * @param array<string, mixed> $google
     * @return array<string, array{0: string, 1: ?string}> uraian => [status, saran]
     */
    private function periksa(array $google): array
    {
        $c = new class (new Pengaturan($google)) implements ContainerInterface {
            public function __construct(private Pengaturan $p)
            {
            }

            public function get(string $id): mixed
            {
                return $this->p;
            }

            public function has(string $id): bool
            {
                return $id === Pengaturan::class;
            }
        };
        $f = sys_get_temp_dir();
        $k = new KonteksPeriksa($f, null, [], $f, null, 'uji', 'uji', ['google' => $google], $c);
        $hasil = [];
        foreach ((new PemeriksaanGoogle())->periksa($k) as $h) {
            $hasil[$h->uraian] = [$h->status, $h->saran];
        }

        return $hasil;
    }

    public function testPengaturan(): void
    {
        self::assertSame(Hasil::OK, array_values($this->periksa([]))[0][0], 'Google tidak wajib');

        $hasil = $this->periksa(['client_id' => 'abc.apps.googleusercontent.com', 'kunci' => 'bukan-kunci']);
        self::assertSame(Hasil::GAGAL, $hasil['Pengaturan Google belum lengkap: client_secret kosong, kunci tidak sah (harus base64 dari 32 byte acak).'][0]);
        self::assertStringContainsString('random_bytes(32)', (string) $hasil['Pengaturan Google belum lengkap: client_secret kosong, kunci tidak sah (harus base64 dari 32 byte acak).'][1]);

        $siap = ['client_id' => 'abc.apps.googleusercontent.com', 'client_secret' => 'rahasia-client', 'kunci' => base64_encode(random_bytes(32))];
        self::assertSame(Hasil::PERINGATAN, $this->periksa($siap)['Google sudah diatur, tetapi belum ada modul di website ini yang memakainya.'][0]);

        $siap['keperluan'] = ['uang.kalender' => ['judul' => 'Google Calendar', 'cakupan' => ['https://www.googleapis.com/auth/calendar.app.created']]];
        $hasil = $this->periksa($siap);
        self::assertSame([Hasil::OK, null], $hasil['Google siap untuk: Google Calendar']);
        foreach (array_keys($hasil) as $uraian) {
            self::assertStringNotContainsString('rahasia-client', $uraian);
            self::assertStringNotContainsString($siap['kunci'], $uraian);
        }

        $salah = $this->periksa(['client_id' => 'bukan-id', 'client_secret' => 'x', 'kunci' => base64_encode(random_bytes(32))]);
        self::assertSame(Hasil::PERINGATAN, $salah['client_id tidak tampak seperti Client ID OAuth Google (…apps.googleusercontent.com).'][0]);
    }
}
