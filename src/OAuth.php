<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

/**
 * Alur OAuth 2.0 Google untuk aplikasi web (authorization code + PKCE, akses offline agar mendapat refresh token).
 * https://developers.google.com/identity/protocols/oauth2/web-server
 */
final class OAuth
{
    public const ALAMAT_IZIN  = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const ALAMAT_TOKEN = 'https://oauth2.googleapis.com/token';
    public const ALAMAT_CABUT = 'https://oauth2.googleapis.com/revoke';

    public function __construct(
        private readonly Pengaturan $atur,
        private readonly KlienHttp $http,
    ) {
    }

    /**
     * Alamat halaman persetujuan Google.
     *
     * @param list<string> $cakupan
     */
    public function alamatIzin(string $kembali, array $cakupan, string $state, string $verifier, string $petunjukEmail = ''): string
    {
        $q = [
            'client_id'              => $this->atur->clientId,
            'redirect_uri'           => $kembali,
            'response_type'          => 'code',
            'scope'                  => implode(' ', array_unique(['openid', 'email', ...$cakupan])),
            'state'                  => $state,
            'access_type'            => 'offline',
            // Selalu tampilkan persetujuan agar Google memberi refresh token lagi saat menghubungkan ulang.
            'prompt'                 => 'consent',
            'include_granted_scopes' => 'false',
            'code_challenge'         => self::tantangan($verifier),
            'code_challenge_method'  => 'S256',
        ];
        if ($petunjukEmail !== '') {
            $q['login_hint'] = $petunjukEmail;
        }

        return self::ALAMAT_IZIN . '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Menukar kode dari Google dengan token.
     *
     * @return array{akses: string, segar: string, sampai: int, cakupan: string, email: string}
     */
    public function tukarKode(string $kode, string $kembali, string $verifier): array
    {
        $t = $this->token([
            'code'          => $kode,
            'client_id'     => $this->atur->clientId,
            'client_secret' => $this->atur->clientSecret,
            'redirect_uri'  => $kembali,
            'grant_type'    => 'authorization_code',
            'code_verifier' => $verifier,
        ]);
        if (! is_string($t['refresh_token'] ?? null) || $t['refresh_token'] === '') {
            throw new GagalGoogle('Google tidak memberi izin akses jangka panjang. Coba hubungkan lagi.');
        }

        return [
            'akses'   => (string) $t['access_token'],
            'segar'   => $t['refresh_token'],
            'sampai'  => time() + (int) ($t['expires_in'] ?? 3600),
            'cakupan' => (string) ($t['scope'] ?? ''),
            'email'   => self::emailDari((string) ($t['id_token'] ?? '')),
        ];
    }

    /**
     * Token akses baru dari refresh token.
     *
     * @return array{akses: string, sampai: int}
     */
    public function segarkan(string $segar): array
    {
        $t = $this->token([
            'client_id'     => $this->atur->clientId,
            'client_secret' => $this->atur->clientSecret,
            'refresh_token' => $segar,
            'grant_type'    => 'refresh_token',
        ]);

        return ['akses' => (string) $t['access_token'], 'sampai' => time() + (int) ($t['expires_in'] ?? 3600)];
    }

    /** Mencabut izin di sisi Google (dipanggil saat user memutuskan sambungan). Kegagalan diabaikan. */
    public function cabut(string $token): void
    {
        try {
            $this->http->kirim('POST', self::ALAMAT_CABUT, ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query(['token' => $token]));
        } catch (GagalGoogle) {
        }
    }

    public static function tantangan(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** Teks acak aman untuk URL (state, code verifier PKCE). */
    public static function acak(int $byte = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($byte)), '+/', '-_'), '=');
    }

    /**
     * Email dari id_token. Token ini diterima langsung dari endpoint token Google lewat TLS, jadi isinya boleh dibaca
     * tanpa memeriksa tanda tangan (OpenID Connect Core 3.1.3.7).
     */
    private static function emailDari(string $idToken): string
    {
        $bagian = explode('.', $idToken);
        $isi    = isset($bagian[1]) ? json_decode((string) base64_decode(strtr($bagian[1], '-_', '+/'), true), true) : null;

        return is_array($isi) && is_string($isi['email'] ?? null) ? $isi['email'] : '';
    }

    /**
     * @param array<string, string> $isi
     * @return array<string, mixed>
     */
    private function token(array $isi): array
    {
        $j = $this->http->kirim('POST', self::ALAMAT_TOKEN, ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query($isi));
        $t = json_decode($j['isi'], true);
        $t = is_array($t) ? $t : [];
        if ($j['status'] !== 200 || ! is_string($t['access_token'] ?? null)) {
            $kode = is_string($t['error'] ?? null) ? $t['error'] : 'http_' . $j['status'];
            // invalid_grant: refresh token dicabut, kedaluwarsa (mode uji: 7 hari), atau kode sudah dipakai.
            throw new GagalGoogle('Google menolak: ' . $kode, $kode === 'invalid_grant', $j['status']);
        }

        return $t;
    }
}
