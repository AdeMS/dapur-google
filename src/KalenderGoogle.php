<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

/**
 * Google Calendar API v3 untuk kalender yang DIBUAT aplikasi ini (izin calendar.app.created: aplikasi tidak bisa membaca
 * atau mengubah kalender lain milik user). https://developers.google.com/workspace/calendar/api/v3/reference
 */
final class KalenderGoogle
{
    public const CAKUPAN = 'https://www.googleapis.com/auth/calendar.app.created';
    public const API     = 'https://www.googleapis.com/calendar/v3';

    public function __construct(private readonly AksesGoogle $akses)
    {
    }

    /** Membuat kalender baru milik user; mengembalikan id-nya. */
    public function buatKalender(int $userId, string $keperluan, string $nama, string $zona, string $keterangan = ''): string
    {
        $j = $this->periksa($this->akses->panggil($userId, $keperluan, 'POST', self::API . '/calendars', [
            'summary' => $nama, 'description' => $keterangan, 'timeZone' => $zona,
        ]));
        if (! is_string($j['id'] ?? null)) {
            throw new GagalGoogle('Google tidak memberi id kalender.');
        }

        return $j['id'];
    }

    /** Menghapus kalender buatan aplikasi ini (beserta acaranya); yang sudah tidak ada dianggap berhasil. */
    public function hapusKalender(int $userId, string $keperluan, string $kalender): void
    {
        $j = $this->akses->panggil($userId, $keperluan, 'DELETE', self::API . '/calendars/' . rawurlencode($kalender));
        if (! in_array($j['status'], [404, 410], true)) {
            $this->periksa($j);
        }
    }

    /** Kalender masih ada (tidak dihapus user dari Google Calendar). */
    public function adaKalender(int $userId, string $keperluan, string $kalender): bool
    {
        $j = $this->akses->panggil($userId, $keperluan, 'GET', self::API . '/calendars/' . rawurlencode($kalender));
        if ($j['status'] === 404 || $j['status'] === 410) {
            return false;
        }
        $this->periksa($j);

        return true;
    }

    /**
     * Membuat atau mengganti acara dengan id tetap (lihat idAcara()).
     *
     * @param array<string, mixed> $acara isi Event Google (summary, description, start, end, ...), tanpa 'id'
     */
    public function simpanAcara(int $userId, string $keperluan, string $kalender, string $id, array $acara): void
    {
        $url = self::API . '/calendars/' . rawurlencode($kalender) . '/events';
        $j   = $this->akses->panggil($userId, $keperluan, 'PUT', $url . '/' . rawurlencode($id), $acara);
        if ($j['status'] === 404) {
            $j = $this->akses->panggil($userId, $keperluan, 'POST', $url, ['id' => $id] + $acara);
            if ($j['status'] === 409) {
                // Id pernah dipakai lalu dihapus (Google menyimpannya sebagai 'cancelled'): pulihkan lewat PUT.
                $j = $this->akses->panggil($userId, $keperluan, 'PUT', $url . '/' . rawurlencode($id), ['status' => 'confirmed'] + $acara);
            }
        }
        $this->periksa($j);
    }

    /** Menghapus acara; acara yang sudah tidak ada dianggap berhasil. */
    public function hapusAcara(int $userId, string $keperluan, string $kalender, string $id): void
    {
        $j = $this->akses->panggil($userId, $keperluan, 'DELETE', self::API . '/calendars/' . rawurlencode($kalender) . '/events/' . rawurlencode($id));
        if (! in_array($j['status'], [404, 410], true)) {
            $this->periksa($j);
        }
    }

    /** Id acara Google yang tetap untuk satu kunci (huruf a-v dan angka, sesuai aturan Google). */
    public static function idAcara(string $kunci): string
    {
        return 'adems' . hash('sha256', $kunci);
    }

    /**
     * @param array{status: int, isi: array<mixed>} $j
     * @return array<mixed>
     */
    private function periksa(array $j): array
    {
        if ($j['status'] >= 200 && $j['status'] < 300) {
            return $j['isi'];
        }
        $pesan = is_string($j['isi']['error']['message'] ?? null) ? $j['isi']['error']['message'] : 'HTTP ' . $j['status'];

        throw new GagalGoogle('Google Calendar menolak: ' . $pesan, $j['status'] === 401 || $j['status'] === 403 && str_contains($pesan, 'insufficient'), $j['status']);
    }
}
