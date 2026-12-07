<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

/**
 * Sambungan Google milik user untuk satu keperluan: menyimpan hasil OAuth, memberi token akses yang masih berlaku
 * (diperbarui otomatis dari refresh token), memanggil API Google, dan memutuskan sambungan.
 *
 * Sambungan yang ditolak Google (izin dicabut, mode uji 7 hari habis) ditandai galat 'putus' dan dibiarkan, agar
 * halaman modul bisa meminta user menghubungkan ulang.
 */
final class AksesGoogle
{
    /** Token akses diperbarui bila sisa umurnya kurang dari ini (detik). */
    private const SISA_MIN = 120;

    public const GALAT_PUTUS = 'Sambungan Google terputus. Hubungkan Google lagi.';

    public function __construct(
        public readonly Pengaturan $atur,
        private readonly Sambungan $sambungan,
        private readonly OAuth $oauth,
        private readonly KlienHttp $http,
    ) {
    }

    public function siap(): bool
    {
        return $this->atur->siap() && $this->sambungan->tersedia();
    }

    /** @return array<string, mixed>|null */
    public function sambungan(int $userId, string $keperluan): ?array
    {
        return $this->sambungan->ambil($userId, $keperluan);
    }

    /** Menyimpan hasil OAuth yang baru. */
    public function simpan(int $userId, string $keperluan, array $token): void
    {
        $sandi = new Sandi($this->atur->kunci);
        $lama  = $this->sambungan->ambil($userId, $keperluan);
        $this->sambungan->simpan($userId, $keperluan, $token['email'], $token['cakupan'], $sandi->kunci($token['segar']), $sandi->kunci($token['akses']), $token['sampai']);
        // Data modul (mis. id kalender) dipertahankan bila akun Google yang sama dihubungkan ulang.
        $baru = $this->sambungan->ambil($userId, $keperluan);
        if ($lama !== null && $baru !== null && $lama['data'] !== [] && strcasecmp($lama['email'], $token['email']) === 0) {
            $this->sambungan->simpanData($baru['id'], $lama['data']);
        }
    }

    /** @param array<string, mixed> $data */
    public function simpanData(int $userId, string $keperluan, array $data): void
    {
        $s = $this->sambungan->ambil($userId, $keperluan) ?? throw new GagalGoogle('Google belum terhubung.');
        $this->sambungan->simpanData($s['id'], $data);
    }

    public function catatGalat(int $userId, string $keperluan, ?string $galat): void
    {
        $s = $this->sambungan->ambil($userId, $keperluan);
        if ($s !== null && $s['galat'] !== $galat) {
            $this->sambungan->catatGalat($s['id'], $galat);
        }
    }

    /** Memutuskan sambungan: izin di Google dicabut (bila bisa) dan baris dihapus. */
    public function putuskan(int $userId, string $keperluan): void
    {
        $s = $this->sambungan->ambil($userId, $keperluan);
        if ($s === null) {
            return;
        }
        try {
            $this->oauth->cabut((new Sandi($this->atur->kunci))->buka($s['token_segar']));
        } catch (GagalGoogle) {
        }
        $this->sambungan->hapus($s['id']);
    }

    /**
     * Memanggil API Google (JSON) atas nama user. Mengembalikan isi jawaban (array) dan status. Status 401 sekali
     * dicoba lagi dengan token akses baru.
     *
     * @param array<string, mixed>|null $isi
     * @return array{status: int, isi: array<mixed>}
     */
    public function panggil(int $userId, string $keperluan, string $metode, string $url, ?array $isi = null): array
    {
        for ($coba = 0; $coba < 2; $coba++) {
            $akses = $this->tokenAkses($userId, $keperluan, $coba > 0);
            $j = $this->http->kirim($metode, $url, ['Authorization' => 'Bearer ' . $akses, 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
                $isi === null ? null : json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            if ($j['status'] !== 401) {
                break;
            }
        }
        $data = $j['isi'] === '' ? [] : json_decode($j['isi'], true);

        return ['status' => $j['status'], 'isi' => is_array($data) ? $data : []];
    }

    /** Token akses yang masih berlaku, diperbarui dari refresh token bila perlu. */
    public function tokenAkses(int $userId, string $keperluan, bool $paksaBaru = false): string
    {
        $s = $this->sambungan->ambil($userId, $keperluan) ?? throw new GagalGoogle('Google belum terhubung.', true);
        $sandi = new Sandi($this->atur->kunci);
        if (! $paksaBaru && $s['token_akses'] !== null && ($s['akses_sampai'] ?? 0) > time() + self::SISA_MIN) {
            return $sandi->buka($s['token_akses']);
        }
        try {
            $baru = $this->oauth->segarkan($sandi->buka($s['token_segar']));
        } catch (GagalGoogle $e) {
            if ($e->putus) {
                $this->sambungan->catatGalat($s['id'], self::GALAT_PUTUS);
            }
            throw $e;
        }
        $this->sambungan->simpanAkses($s['id'], $sandi->kunci($baru['akses']), $baru['sampai']);

        return $baru['akses'];
    }
}
