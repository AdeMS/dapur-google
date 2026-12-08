<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

use AdeMS\Dapur\Database\Periksa\Hasil;
use AdeMS\Dapur\Database\Periksa\KonteksPeriksa;
use AdeMS\Dapur\Database\Periksa\Pemeriksaan;

/**
 * Pemeriksaan Google untuk `php dapur periksa` (adems/dapur-database 1.3): pengaturan 'google' lengkap dan sah
 * (client, rahasia client, kunci enkripsi 32 byte) dan ada modul yang memakainya. Pengaturan kosong bukan kesalahan
 * (Google tidak wajib). Keadaan sambungan tiap akun diperiksa modul pemakainya (mis. Uang AdeMS). Hanya membaca, dan
 * tidak menampilkan rahasia client maupun kunci.
 */
final class PemeriksaanGoogle implements Pemeriksaan
{
    public const BAGIAN = 'Google';

    public function periksa(KonteksPeriksa $k): iterable
    {
        $c = $k->container;
        if ($c === null || ! $c->has(Pengaturan::class)) {
            return;
        }
        $atur   = $c->get(Pengaturan::class);
        $mentah = is_array($k->config['google'] ?? null) ? $k->config['google'] : [];
        $kurang = $atur->kekurangan();

        if ($kurang === ['client_id', 'client_secret', 'kunci'] && trim((string) ($mentah['kunci'] ?? '')) === '') {
            yield Hasil::ok(self::BAGIAN, 'Google belum diatur (tidak wajib); tombol "Hubungkan Google" tidak tampil');

            return;
        }

        $alasan = [];
        foreach ($kurang as $nama) {
            $alasan[] = $nama === 'kunci' && trim((string) ($mentah['kunci'] ?? '')) !== ''
                ? 'kunci tidak sah (harus base64 dari 32 byte acak)'
                : "{$nama} kosong";
        }
        if ($alasan !== []) {
            yield Hasil::gagal(
                self::BAGIAN,
                'Pengaturan Google belum lengkap: ' . implode(', ', $alasan) . '.',
                in_array('kunci', $kurang, true)
                    ? "isi 'google' => ['kunci' => ...] dengan hasil: php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'"
                    : 'cp vendor/adems/dapur-google/config/google.local.php.dist config/autoload/google.local.php  # lalu isi dan chmod 640',
            );

            return;
        }

        if (! str_ends_with($atur->clientId, '.apps.googleusercontent.com')) {
            yield Hasil::peringatan(self::BAGIAN, "client_id tidak tampak seperti Client ID OAuth Google (…apps.googleusercontent.com).", 'salin Client ID dari Google Cloud > APIs & Services > Credentials');
        }

        yield $atur->keperluan === []
            ? Hasil::peringatan(self::BAGIAN, 'Google sudah diatur, tetapi belum ada modul di website ini yang memakainya.')
            : Hasil::ok(self::BAGIAN, 'Google siap untuk: ' . implode(', ', array_column($atur->keperluan, 'judul')));
    }
}
