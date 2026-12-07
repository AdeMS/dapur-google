<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

/**
 * Pengaturan 'google' (biasanya di config/autoload/google.local.php inti, diisi sendiri oleh pengelola server):
 *
 *     'google' => [
 *         'client_id'     => '....apps.googleusercontent.com',
 *         'client_secret' => '...',
 *         // Kunci enkripsi token (32 byte, base64). Buat dengan: php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
 *         'kunci'         => '...',
 *     ],
 *
 * Keperluan (izin apa yang diminta dan untuk modul mana) didaftarkan modul pemakai lewat 'google' => ['keperluan' =>
 * [...]]; lihat README. Nilai bawaan ada di kelas ini, bukan di ConfigProvider, agar pengaturan inti tidak tertimpa.
 */
final class Pengaturan
{
    public readonly string $clientId;
    public readonly string $clientSecret;
    /** Kunci enkripsi token (32 byte mentah), atau '' bila belum diatur atau tidak sah. */
    public readonly string $kunci;
    /** Batas waktu satu permintaan ke Google (detik). */
    public readonly int $batasWaktu;

    /**
     * Keperluan yang didaftarkan modul: nama => [judul, cakupan (list), sesi_pesan dan sesi_galat (kunci session untuk
     * pesan berhasil dan galat sesudah kembali dari Google, mis. 'uang.pesan' dan 'uang.galat')].
     *
     * @var array<string, array{judul: string, cakupan: list<string>, sesi_pesan: string, sesi_galat: string}>
     */
    public readonly array $keperluan;

    /** @param array<mixed> $config isi kunci 'google' */
    public function __construct(array $config)
    {
        $this->clientId     = is_string($config['client_id'] ?? null) ? trim($config['client_id']) : '';
        $this->clientSecret = is_string($config['client_secret'] ?? null) ? trim($config['client_secret']) : '';
        $kunci              = is_string($config['kunci'] ?? null) ? base64_decode(trim($config['kunci']), true) : false;
        $this->kunci        = is_string($kunci) && strlen($kunci) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ? $kunci : '';
        $this->batasWaktu   = is_int($config['batas_waktu'] ?? null) && $config['batas_waktu'] > 0 ? $config['batas_waktu'] : 15;

        $keperluan = [];
        foreach (is_array($config['keperluan'] ?? null) ? $config['keperluan'] : [] as $nama => $k) {
            if (! is_string($nama) || preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)*$/', $nama) !== 1 || strlen($nama) > 50 || ! is_array($k)) {
                continue;
            }
            $cakupan = array_values(array_filter(is_array($k['cakupan'] ?? null) ? $k['cakupan'] : [], 'is_string'));
            if ($cakupan === []) {
                continue;
            }
            $keperluan[$nama] = [
                'judul'      => is_string($k['judul'] ?? null) ? $k['judul'] : $nama,
                'cakupan'    => $cakupan,
                'sesi_pesan' => is_string($k['sesi_pesan'] ?? null) ? $k['sesi_pesan'] : 'google.pesan',
                'sesi_galat' => is_string($k['sesi_galat'] ?? null) ? $k['sesi_galat'] : 'google.galat',
            ];
        }
        $this->keperluan = $keperluan;
    }

    /** Client dan kunci sudah diatur: tombol "Hubungkan Google" bisa dipakai. */
    public function siap(): bool
    {
        return $this->kekurangan() === [];
    }

    /** @return list<string> nama pengaturan yang belum diisi atau tidak sah */
    public function kekurangan(): array
    {
        return array_keys(array_filter([
            'client_id'     => $this->clientId === '',
            'client_secret' => $this->clientSecret === '',
            'kunci'         => $this->kunci === '',
        ]));
    }
}
