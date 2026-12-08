<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

use AdeMS\Dapur\Google\Handler\HubungkanHandler;
use AdeMS\Dapur\Google\Handler\KembaliHandler;

/**
 * Sambungan akun Google untuk modul lain (Uang AdeMS, Kabel AdeMS, ...). Modul pemakai menyertakan kelas ini di
 * ConfigProvider-nya dan mendaftarkan keperluannya di 'google' => ['keperluan' => [...]].
 *
 * Dua halaman dipasang lewat adems/dapur-dashboard (wajib login), di alamat dasar dashboard website itu:
 * POST /google/hubungkan dan GET /google/kembali. Alamat kedua harus didaftarkan sebagai Authorized redirect URI
 * di Google Cloud, mis. https://uang.contoh.com/google/kembali.
 *
 * Sengaja TIDAK memberi nilai bawaan untuk client_id dan sebagainya (lihat Pengaturan).
 */
final class ConfigProvider
{
    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        return [
            'dapur'        => ['skema' => [GoogleSkema::class], 'periksa' => [PemeriksaanGoogle::class]],
            'dashboard'    => [
                'halaman' => [
                    ['rute' => 'google.hubungkan', 'jalur' => '/google/hubungkan', 'handler' => HubungkanHandler::class, 'metode' => ['POST']],
                    ['rute' => 'google.kembali', 'jalur' => '/google/kembali', 'handler' => KembaliHandler::class],
                ],
            ],
            'dependencies' => [
                'factories' => array_fill_keys([
                    Pengaturan::class,
                    KlienHttp::class,
                    OAuth::class,
                    Sambungan::class,
                    AksesGoogle::class,
                    KalenderGoogle::class,
                    HubungkanHandler::class,
                    KembaliHandler::class,
                ], PabrikLayanan::class),
            ],
        ];
    }
}
