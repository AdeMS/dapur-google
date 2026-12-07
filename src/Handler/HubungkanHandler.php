<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google\Handler;

use AdeMS\Dapur\Google\OAuth;
use AdeMS\Dapur\Google\Pengaturan;
use AdeMS\Dapur\User\Sesi;
use AdeMS\Dapur\User\TokenCsrf;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * POST <alamat dashboard>/google/hubungkan (keperluan, kembali, token CSRF): menyimpan state dan code verifier PKCE di
 * session, lalu mengarahkan browser ke halaman persetujuan Google. Google kembali ke KembaliHandler di alamat yang sama
 * (…/google/kembali), yang harus terdaftar sebagai Authorized redirect URI di Google Cloud.
 */
final class HubungkanHandler implements RequestHandlerInterface
{
    public const SESI = 'google.oauth';

    public function __construct(
        private readonly Pengaturan $atur,
        private readonly OAuth $oauth,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $sesi = $request->getAttribute(Sesi::class);
        assert($sesi instanceof Sesi);
        $isi       = (array) $request->getParsedBody();
        $keperluan = is_string($isi['keperluan'] ?? null) ? $isi['keperluan'] : '';
        $kembali   = self::jalurSah($isi['kembali'] ?? null) ?? '/';
        if (! (new TokenCsrf($sesi))->sah($isi[TokenCsrf::FIELD] ?? null) || ! isset($this->atur->keperluan[$keperluan])) {
            return new EmptyResponse(400);
        }
        $k = $this->atur->keperluan[$keperluan];
        if (! $this->atur->siap()) {
            $sesi->simpan($k['sesi_galat'], 'Google belum diatur di server (' . implode(', ', $this->atur->kekurangan()) . ').');

            return new RedirectResponse($kembali);
        }

        $state    = OAuth::acak();
        $verifier = OAuth::acak(48);
        $sesi->simpan(self::SESI, ['state' => $state, 'verifier' => $verifier, 'keperluan' => $keperluan, 'kembali' => $kembali, 'waktu' => time()]);

        return new RedirectResponse($this->oauth->alamatIzin(self::alamatKembali($request), $k['cakupan'], $state, $verifier));
    }

    /** Alamat lengkap KembaliHandler: …/google/hubungkan diganti …/google/kembali. */
    public static function alamatKembali(ServerRequestInterface $request): string
    {
        $uri  = $request->getUri();
        $path = preg_replace('#/hubungkan$#', '/kembali', $uri->getPath()) ?? $uri->getPath();

        return $uri->getScheme() . '://' . $uri->getHost() . ($uri->getPort() !== null ? ':' . $uri->getPort() : '') . $path;
    }

    /** Jalur lokal saja (bukan alamat situs lain), boleh dengan query. */
    public static function jalurSah(mixed $jalur): ?string
    {
        return is_string($jalur) && preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $jalur) === 1 && strlen($jalur) <= 500 ? $jalur : null;
    }
}
