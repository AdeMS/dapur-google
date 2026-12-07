<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google\Test;

use AdeMS\Dapur\Database\KonteksSkema;
use AdeMS\Dapur\Database\Pemasang;
use AdeMS\Dapur\Google\AksesGoogle;
use AdeMS\Dapur\Google\GagalGoogle;
use AdeMS\Dapur\Google\GoogleSkema;
use AdeMS\Dapur\Google\Handler\HubungkanHandler;
use AdeMS\Dapur\Google\Handler\KembaliHandler;
use AdeMS\Dapur\Google\KalenderGoogle;
use AdeMS\Dapur\Google\KlienHttp;
use AdeMS\Dapur\Google\OAuth;
use AdeMS\Dapur\Google\Pengaturan;
use AdeMS\Dapur\Google\Sambungan;
use AdeMS\Dapur\Google\Sandi;
use AdeMS\Dapur\User\DaftarUser;
use AdeMS\Dapur\User\NamaTabel;
use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\TokenCsrf;
use AdeMS\Dapur\User\User;
use AdeMS\Dapur\User\UserSkema;
use Laminas\Db\Adapter\Adapter;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;

/** Sambungan Google: OAuth dengan PKCE, token terenkripsi, pembaruan token, dan Google Calendar (HTTP tiruan). */
final class GoogleTest extends TestCase
{
    private const KEPERLUAN = 'uang.kalender';

    private Adapter $db;
    private Pengaturan $atur;
    private HttpTiruan $http;
    private Sambungan $sambungan;
    private AksesGoogle $akses;
    private OAuth $oauth;
    private User $user;

    protected function setUp(): void
    {
        $this->db = new Adapter(['driver' => 'Pdo_Sqlite', 'database' => ':memory:']);
        $p = new Pemasang(new KonteksSkema($this->db, 'uji_'), [new UserSkema(), new GoogleSkema()]);
        $p->jalankan($p->rencana());
        $daftar = new DaftarUser($this->db, new NamaTabel('uji_'));
        $this->user = $daftar->cariId($daftar->buat('ade@contoh.test', 'Ade', 'sandi-panjang-sekali')) ?? throw new \RuntimeException();

        $this->atur = new Pengaturan([
            'client_id' => 'klien.apps.googleusercontent.com', 'client_secret' => 'rahasia', 'kunci' => base64_encode(str_repeat('k', 32)),
            'keperluan' => [
                self::KEPERLUAN => ['judul' => 'Kalender Uang', 'cakupan' => [KalenderGoogle::CAKUPAN], 'sesi_pesan' => 'uang.pesan', 'sesi_galat' => 'uang.galat'],
                'Tidak Sah!'    => ['cakupan' => ['x']],
                'tanpa.cakupan' => ['cakupan' => []],
            ],
        ]);
        $this->http      = new HttpTiruan();
        $this->sambungan = new Sambungan($this->db, 'uji_');
        $this->oauth     = new OAuth($this->atur, $this->http);
        $this->akses     = new AksesGoogle($this->atur, $this->sambungan, $this->oauth, $this->http);
    }

    public function testPengaturanDanSandi(): void
    {
        self::assertTrue($this->atur->siap());
        self::assertSame([self::KEPERLUAN], array_keys($this->atur->keperluan));
        self::assertSame(['client_id', 'client_secret', 'kunci'], (new Pengaturan(['kunci' => 'pendek']))->kekurangan());

        $sandi = new Sandi($this->atur->kunci);
        $isi   = $sandi->kunci('token-rahasia');
        self::assertStringNotContainsString('token-rahasia', $isi);
        self::assertSame('token-rahasia', $sandi->buka($isi));
        $this->expectException(GagalGoogle::class);
        (new Sandi(str_repeat('x', 32)))->buka($isi);
    }

    public function testHubungkanLaluKembaliMenyimpanTokenTerenkripsi(): void
    {
        $sesi = new SesiUji();
        $csrf = (new TokenCsrf($sesi))->token();
        $hub  = new HubungkanHandler($this->atur, $this->oauth);
        $j = $hub->handle((new ServerRequest([], [], 'https://uang.contoh.test/google/hubungkan', 'POST'))
            ->withParsedBody([TokenCsrf::FIELD => $csrf, 'keperluan' => self::KEPERLUAN, 'kembali' => '/pengaturan-jadwal'])
            ->withAttribute(Sesi::class, $sesi));
        self::assertSame(302, $j->getStatusCode());
        parse_str((string) parse_url($j->getHeaderLine('Location'), PHP_URL_QUERY), $q);
        self::assertStringStartsWith(OAuth::ALAMAT_IZIN, $j->getHeaderLine('Location'));
        self::assertSame('https://uang.contoh.test/google/kembali', $q['redirect_uri']);
        self::assertSame('offline', $q['access_type']);
        self::assertSame('S256', $q['code_challenge_method']);
        self::assertStringContainsString(KalenderGoogle::CAKUPAN, $q['scope']);
        $alur = $sesi->ambil(HubungkanHandler::SESI);
        self::assertSame(OAuth::tantangan($alur['verifier']), $q['code_challenge']);

        // Alamat kembali dari luar situs ditolak; keperluan tidak dikenal 400.
        self::assertNull(HubungkanHandler::jalurSah('//jahat.test/x'));
        self::assertNull(HubungkanHandler::jalurSah('https://jahat.test/'));
        $salah = $hub->handle((new ServerRequest([], [], 'https://uang.contoh.test/google/hubungkan', 'POST'))
            ->withParsedBody([TokenCsrf::FIELD => $csrf, 'keperluan' => 'lain'])->withAttribute(Sesi::class, $sesi));
        self::assertSame(400, $salah->getStatusCode());
        $sesi->simpan(HubungkanHandler::SESI, $alur);

        // Google kembali dengan kode; state yang salah diabaikan.
        $kembali = new KembaliHandler($this->akses, $this->oauth);
        $minta = fn (array $q): ServerRequest => (new ServerRequest([], [], 'https://uang.contoh.test/google/kembali?' . http_build_query($q), 'GET'))
            ->withQueryParams($q)->withAttribute(Sesi::class, $sesi)->withAttribute(User::class, $this->user);

        $this->http->jawab('POST ' . OAuth::ALAMAT_TOKEN, 200, [
            'access_token' => 'akses-1', 'refresh_token' => 'segar-1', 'expires_in' => 3600,
            'scope' => 'openid ' . KalenderGoogle::CAKUPAN . ' https://www.googleapis.com/auth/userinfo.email',
            'id_token' => 'x.' . rtrim(strtr(base64_encode(json_encode(['email' => 'ade@gmail.test'])), '+/', '-_'), '=') . '.y',
        ]);
        $j = $kembali->handle($minta(['state' => $alur['state'], 'code' => 'kode-1']));
        self::assertSame('/pengaturan-jadwal', $j->getHeaderLine('Location'));
        self::assertSame('Google terhubung sebagai ade@gmail.test.', $sesi->ambil('uang.pesan'));
        $kirim = $this->http->kiriman[0];
        parse_str((string) $kirim['isi'], $isi);
        self::assertSame($alur['verifier'], $isi['code_verifier']);
        self::assertSame('https://uang.contoh.test/google/kembali', $isi['redirect_uri']);

        $s = $this->sambungan->ambil($this->user->id, self::KEPERLUAN);
        self::assertSame('ade@gmail.test', $s['email']);
        self::assertStringNotContainsString('segar-1', $s['token_segar']);
        self::assertSame('akses-1', $this->akses->tokenAkses($this->user->id, self::KEPERLUAN));
        // State dipakai sekali saja.
        self::assertNull($sesi->ambil(HubungkanHandler::SESI));
    }

    public function testIzinKurangDitolakDanDitolakUser(): void
    {
        $sesi = new SesiUji();
        $kembali = new KembaliHandler($this->akses, $this->oauth);
        $sesi->simpan(HubungkanHandler::SESI, ['state' => 's', 'verifier' => 'v', 'keperluan' => self::KEPERLUAN, 'kembali' => '/a', 'waktu' => time()]);
        $kembali->handle((new ServerRequest([], [], 'https://u.test/google/kembali', 'GET'))->withQueryParams(['state' => 's', 'error' => 'access_denied'])
            ->withAttribute(Sesi::class, $sesi)->withAttribute(User::class, $this->user));
        self::assertStringContainsString('izin tidak diberikan', (string) $sesi->ambil('uang.galat'));

        $sesi->simpan(HubungkanHandler::SESI, ['state' => 's', 'verifier' => 'v', 'keperluan' => self::KEPERLUAN, 'kembali' => '/a', 'waktu' => time()]);
        $this->http->jawab('POST ' . OAuth::ALAMAT_TOKEN, 200, ['access_token' => 'a', 'refresh_token' => 'r', 'scope' => 'openid email']);
        $kembali->handle((new ServerRequest([], [], 'https://u.test/google/kembali', 'GET'))->withQueryParams(['state' => 's', 'code' => 'k'])
            ->withAttribute(Sesi::class, $sesi)->withAttribute(User::class, $this->user));
        self::assertStringContainsString('centang semua izin', (string) $sesi->ambil('uang.galat'));
        self::assertNull($this->sambungan->ambil($this->user->id, self::KEPERLUAN));
    }

    public function testTokenDiperbaruiDanSambunganPutus(): void
    {
        $this->akses->simpan($this->user->id, self::KEPERLUAN, ['akses' => 'lama', 'segar' => 'segar-1', 'sampai' => time() - 10, 'cakupan' => KalenderGoogle::CAKUPAN, 'email' => 'a@gmail.test']);
        $this->http->jawab('POST ' . OAuth::ALAMAT_TOKEN, 200, ['access_token' => 'baru', 'expires_in' => 3600]);
        self::assertSame('baru', $this->akses->tokenAkses($this->user->id, self::KEPERLUAN));
        self::assertSame('baru', $this->akses->tokenAkses($this->user->id, self::KEPERLUAN));
        self::assertCount(1, $this->http->kiriman, 'token yang masih berlaku tidak diperbarui lagi');

        $this->akses->simpan($this->user->id, self::KEPERLUAN, ['akses' => 'lama', 'segar' => 'segar-1', 'sampai' => time() - 10, 'cakupan' => '', 'email' => 'a@gmail.test']);
        $this->http->jawab('POST ' . OAuth::ALAMAT_TOKEN, 400, ['error' => 'invalid_grant']);
        try {
            $this->akses->tokenAkses($this->user->id, self::KEPERLUAN);
            self::fail('seharusnya gagal');
        } catch (GagalGoogle $e) {
            self::assertTrue($e->putus);
        }
        self::assertSame(AksesGoogle::GALAT_PUTUS, $this->sambungan->ambil($this->user->id, self::KEPERLUAN)['galat']);

        // Putuskan: izin dicabut di Google dan baris dihapus.
        $this->akses->putuskan($this->user->id, self::KEPERLUAN);
        self::assertNull($this->sambungan->ambil($this->user->id, self::KEPERLUAN));
        self::assertSame('POST ' . OAuth::ALAMAT_CABUT, end($this->http->kiriman)['permintaan']);
    }

    public function testKalenderGoogle(): void
    {
        $this->akses->simpan($this->user->id, self::KEPERLUAN, ['akses' => 'akses', 'segar' => 'segar', 'sampai' => time() + 3600, 'cakupan' => KalenderGoogle::CAKUPAN, 'email' => 'a@gmail.test']);
        $kal = new KalenderGoogle($this->akses);
        $api = KalenderGoogle::API . '/calendars';

        $this->http->jawab('POST ' . $api, 200, ['id' => 'kal1@group.calendar.google.com']);
        self::assertSame('kal1@group.calendar.google.com', $kal->buatKalender($this->user->id, self::KEPERLUAN, 'Uang AdeMS', 'Asia/Jakarta'));
        self::assertSame('Bearer akses', $this->http->kiriman[0]['header']['Authorization']);

        $id = KalenderGoogle::idAcara('jadwal-abc-3');
        self::assertMatchesRegularExpression('/^[a-v0-9]{5,1024}$/', $id);
        $events = $api . '/' . rawurlencode('kal1@group.calendar.google.com') . '/events';
        // Acara belum ada: PUT 404 lalu dibuat dengan POST.
        $this->http->jawab('PUT ' . $events . '/' . $id, 404, ['error' => ['message' => 'Not Found']]);
        $this->http->jawab('POST ' . $events, 200, ['id' => $id]);
        $kal->simpanAcara($this->user->id, self::KEPERLUAN, 'kal1@group.calendar.google.com', $id, ['summary' => 'Kos']);
        self::assertSame($id, json_decode((string) end($this->http->kiriman)['isi'], true)['id']);

        $this->http->jawab('DELETE ' . $events . '/' . $id, 410, []);
        $kal->hapusAcara($this->user->id, self::KEPERLUAN, 'kal1@group.calendar.google.com', $id);

        $this->http->jawab('GET ' . $api . '/' . rawurlencode('kal1@group.calendar.google.com'), 404, []);
        self::assertFalse($kal->adaKalender($this->user->id, self::KEPERLUAN, 'kal1@group.calendar.google.com'));

        $this->http->jawab('PUT ' . $events . '/' . $id, 403, ['error' => ['message' => 'Rate Limit Exceeded']]);
        $this->expectException(GagalGoogle::class);
        $kal->simpanAcara($this->user->id, self::KEPERLUAN, 'kal1@group.calendar.google.com', $id, ['summary' => 'Kos']);
    }
}

/** KlienHttp tiruan: jawaban per "METODE url" (dipakai berulang), dan catatan semua kiriman. */
final class HttpTiruan implements KlienHttp
{
    /** @var array<string, array{status: int, isi: string}> */
    private array $jawaban = [];
    /** @var list<array{permintaan: string, header: array<string, string>, isi: ?string}> */
    public array $kiriman = [];

    /** @param array<mixed> $isi */
    public function jawab(string $permintaan, int $status, array $isi): void
    {
        $this->jawaban[$permintaan] = ['status' => $status, 'isi' => json_encode($isi)];
    }

    public function kirim(string $metode, string $url, array $header = [], ?string $isi = null): array
    {
        $kunci = $metode . ' ' . $url;
        $this->kiriman[] = ['permintaan' => $kunci, 'header' => $header, 'isi' => $isi];

        return $this->jawaban[$kunci] ?? throw new GagalGoogle('Tidak ada jawaban tiruan untuk ' . $kunci);
    }
}

final class SesiUji implements Sesi
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function ambil(string $kunci): mixed
    {
        return $this->data[$kunci] ?? null;
    }

    public function simpan(string $kunci, mixed $nilai): void
    {
        $this->data[$kunci] = $nilai;
    }

    public function hapus(string $kunci): void
    {
        unset($this->data[$kunci]);
    }

    public function gantiId(): void
    {
    }

    public function hancurkan(): void
    {
        $this->data = [];
    }
}
