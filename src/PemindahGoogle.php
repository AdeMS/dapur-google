<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

use AdeMS\Dapur\User\Gabung\KonteksGabung;
use AdeMS\Dapur\User\Gabung\PemindahAkun;

/**
 * Memindahkan sambungan Google saat dua akun digabungkan (adems/dapur-user 2.15). Bila kedua akun punya sambungan untuk
 * keperluan yang sama, milik akun yang dipertahankan yang dipakai.
 */
final class PemindahGoogle implements PemindahAkun
{
    public function nama(): string
    {
        return 'Google';
    }

    public function tabel(): array
    {
        return ['google_sambungan'];
    }

    public function alasanDitolak(KonteksGabung $k): ?string
    {
        return null;
    }

    public function ringkasan(KonteksGabung $k): array
    {
        $n = count($this->pindahan($k));

        return $n === 0 ? [] : ["{$n} sambungan ke akun Google."];
    }

    public function pindah(KonteksGabung $k): void
    {
        $tabel = $k->tabel('google_sambungan');
        foreach ($this->pindahan($k) as $id) {
            $k->jalankan("UPDATE {$tabel} SET user_id = ? WHERE id = ?", [$k->a->id, $id]);
        }
        $k->jalankan("DELETE FROM {$tabel} WHERE user_id = ?", [$k->b->id]);
    }

    /** @return list<int> sambungan B yang keperluannya belum dimiliki A */
    private function pindahan(KonteksGabung $k): array
    {
        $tabel  = $k->tabel('google_sambungan');
        $milikA = array_column($k->baris("SELECT keperluan FROM {$tabel} WHERE user_id = ?", [$k->a->id]), 'keperluan');
        $hasil  = [];
        foreach ($k->baris("SELECT id, keperluan FROM {$tabel} WHERE user_id = ? ORDER BY id", [$k->b->id]) as $s) {
            if (! in_array($s['keperluan'], $milikA, true)) {
                $hasil[] = (int) $s['id'];
            }
        }

        return $hasil;
    }
}
