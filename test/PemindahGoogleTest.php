<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google\Test;

use AdeMS\Dapur\Database\KonteksSkema;
use AdeMS\Dapur\Database\Pemasang;
use AdeMS\Dapur\Google\GoogleSkema;
use AdeMS\Dapur\Google\PemindahGoogle;
use AdeMS\Dapur\User\DaftarUser;
use AdeMS\Dapur\User\GabungAkun;
use AdeMS\Dapur\User\NamaTabel;
use AdeMS\Dapur\User\UserSkema;
use Laminas\Db\Adapter\Adapter;
use PHPUnit\Framework\TestCase;

final class PemindahGoogleTest extends TestCase
{
    public function testSambunganPindahKecualiKeperluanYangSudahAda(): void
    {
        $db = new Adapter(['driver' => 'Pdo_Sqlite', 'database' => ':memory:']);
        $p  = new Pemasang(new KonteksSkema($db, 'uji_'), [new UserSkema(), new GoogleSkema()]);
        $p->jalankan($p->rencana());
        $t = new NamaTabel('uji_');
        $d = new DaftarUser($db, $t);
        $a = $d->cariId($d->buat('a@contoh.test', 'A', 'sandi-panjang-sekali'));
        $b = $d->cariId($d->buat('b@contoh.test', 'B', 'sandi-panjang-sekali'));
        foreach ([[$a->id, 'kalender', 'ga'], [$b->id, 'kalender', 'gb'], [$b->id, 'kontak', 'gb']] as [$user, $perlu, $email]) {
            $db->query('INSERT INTO uji_google_sambungan (user_id, keperluan, email, token_segar, dibuat_pada, diubah_pada) VALUES (?, ?, ?, ?, ?, ?)', [$user, $perlu, $email, 'x', '2026-01-01 00:00:00', '2026-01-01 00:00:00']);
        }

        $g = new GabungAkun($db, $d, $t, pemindah: [new PemindahGoogle()]);
        self::assertNull($g->alasanDitolak($a, $b, false));
        self::assertSame(['1 sambungan ke akun Google.'], $g->ringkasan($a, $b)['modul']);
        $g->gabung($a, $b);

        $hasil = $db->query('SELECT user_id, keperluan, email FROM uji_google_sambungan ORDER BY keperluan', [])->toArray();
        self::assertSame(['kalender' => 'ga', 'kontak' => 'gb'], array_column($hasil, 'email', 'keperluan'));
        self::assertSame([$a->id, $a->id], array_map(intval(...), array_column($hasil, 'user_id')));
    }
}
