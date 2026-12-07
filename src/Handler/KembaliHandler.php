<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google\Handler;

use AdeMS\Dapur\Google\AksesGoogle;
use AdeMS\Dapur\Google\GagalGoogle;
use AdeMS\Dapur\Google\OAuth;
use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\User;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * GET <alamat dashboard>/google/kembali?code=…&state=… : alamat yang dituju Google sesudah user menyetujui (atau
 * menolak). State dicocokkan dengan session (mencegah CSRF), kode ditukar dengan token (dengan PKCE), token disimpan
 * terenkripsi, lalu user dikembalikan ke halaman asal dengan pesan di session ('sesi_pesan' atau 'sesi_galat'
 * keperluan itu).
 */
final class KembaliHandler implements RequestHandlerInterface
{
    /** State berlaku sekian detik. */
    private const UMUR_STATE = 900;

    public function __construct(
        private readonly AksesGoogle $akses,
        private readonly OAuth $oauth,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $sesi = $request->getAttribute(Sesi::class);
        $user = $request->getAttribute(User::class);
        assert($sesi instanceof Sesi && $user instanceof User);
        $q    = $request->getQueryParams();
        $alur = $sesi->ambil(HubungkanHandler::SESI);
        $sesi->hapus(HubungkanHandler::SESI);

        if (! is_array($alur) || ! is_string($q['state'] ?? null) || ! is_string($alur['state'] ?? null)
            || ! hash_equals($alur['state'], $q['state']) || time() - (int) ($alur['waktu'] ?? 0) > self::UMUR_STATE
            || ! isset($this->akses->atur->keperluan[$alur['keperluan'] ?? ''])) {
            return new RedirectResponse(HubungkanHandler::jalurSah($alur['kembali'] ?? null) ?? '/');
        }

        $keperluan = (string) $alur['keperluan'];
        $kunciPesan = $this->akses->atur->keperluan[$keperluan]['sesi_pesan'];
        $kunciGalat = $this->akses->atur->keperluan[$keperluan]['sesi_galat'];
        $kembali    = HubungkanHandler::jalurSah($alur['kembali']) ?? '/';

        if (! is_string($q['code'] ?? null)) {
            $sesi->simpan($kunciGalat, ($q['error'] ?? '') === 'access_denied'
                ? 'Google tidak dihubungkan karena izin tidak diberikan.'
                : 'Google tidak dihubungkan (' . (is_string($q['error'] ?? null) ? $q['error'] : 'tanpa kode') . ').');

            return new RedirectResponse($kembali);
        }

        try {
            $token = $this->oauth->tukarKode($q['code'], HubungkanHandler::alamatKembali($request), (string) $alur['verifier']);
            $minta = $this->akses->atur->keperluan[$keperluan]['cakupan'];
            $dapat = explode(' ', $token['cakupan']);
            if (array_diff($minta, $dapat) !== []) {
                $this->oauth->cabut($token['segar']);
                throw new GagalGoogle('Izin yang diperlukan tidak dicentang di halaman Google. Hubungkan lagi dan centang semua izin.');
            }
            $this->akses->simpan($user->id, $keperluan, $token);
        } catch (GagalGoogle $e) {
            error_log('dapur-google: menghubungkan gagal: ' . $e->getMessage());
            $sesi->simpan($kunciGalat, $e->getMessage());

            return new RedirectResponse($kembali);
        }

        $sesi->simpan($kunciPesan, 'Google terhubung' . ($token['email'] !== '' ? ' sebagai ' . $token['email'] : '') . '.');

        return new RedirectResponse($kembali);
    }
}
