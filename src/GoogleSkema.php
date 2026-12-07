<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

use AdeMS\Dapur\Database\KonteksSkema;
use AdeMS\Dapur\Database\SkemaModul;

/**
 * Tabel modul google untuk `php dapur pasang`:
 *
 * - google_sambungan: sambungan akun Google milik user untuk satu keperluan (mis. 'uang.kalender'): email Google,
 *   cakupan izin, refresh token dan access token TERENKRIPSI (Sandi), data milik modul pemakai (JSON, mis. id kalender),
 *   dan galat terakhir. Satu baris per user per keperluan.
 */
final class GoogleSkema implements SkemaModul
{
    public const NAMA = 'google';

    public function nama(): string
    {
        return self::NAMA;
    }

    public function paket(): string
    {
        return 'adems/dapur-google';
    }

    public function butuh(): array
    {
        return ['user'];
    }

    public function tabel(KonteksSkema $k): array
    {
        $mysql = $k->platform !== KonteksSkema::SQLITE;
        $id    = $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $ref   = $mysql ? 'BIGINT UNSIGNED' : 'INTEGER';
        $akhir = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $t     = $k->awalan . 'google_sambungan';
        $q     = static fn (string $n): string => $k->kutip($n);

        return [
            $t => $k->tabelSql("CREATE TABLE {$q($t)} (
                id {$id},
                user_id {$ref} NOT NULL,
                keperluan VARCHAR(50) NOT NULL,
                email VARCHAR(190) NOT NULL DEFAULT '',
                cakupan VARCHAR(1000) NOT NULL DEFAULT '',
                token_segar TEXT NOT NULL,
                token_akses TEXT NULL,
                akses_sampai DATETIME NULL,
                data TEXT NULL,
                galat VARCHAR(255) NULL,
                dibuat_pada DATETIME NOT NULL,
                diubah_pada DATETIME NOT NULL,
                CONSTRAINT {$q($t . '_unik')} UNIQUE (user_id, keperluan),
                CONSTRAINT {$q($t . '_user_fk')} FOREIGN KEY (user_id) REFERENCES {$q($k->awalan . 'user')} (id) ON DELETE CASCADE
            ){$akhir}"),
        ];
    }

    public function kolom(KonteksSkema $k): array
    {
        return [];
    }

    public function indeks(KonteksSkema $k): array
    {
        return [];
    }

    public function langkah(KonteksSkema $k): array
    {
        return [];
    }
}
