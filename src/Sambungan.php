<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

use Laminas\Db\Adapter\Adapter;
use Throwable;

/**
 * Baris google_sambungan: menyimpan dan membaca sambungan akun Google (token selalu terenkripsi).
 */
final class Sambungan
{
    private readonly string $tabel;
    private ?bool $tersedia = null;

    public function __construct(
        private readonly Adapter $db,
        string $awalan = '',
    ) {
        $this->tabel = $db->getPlatform()->quoteIdentifier($awalan . 'google_sambungan');
    }

    /** Tabel sudah dibuat (`php dapur pasang`). */
    public function tersedia(): bool
    {
        if ($this->tersedia === null) {
            try {
                $this->baris("SELECT id FROM {$this->tabel} WHERE 1 = 0");
                $this->tersedia = true;
            } catch (Throwable) {
                $this->tersedia = false;
            }
        }

        return $this->tersedia;
    }

    /**
     * @return array{id: int, user_id: int, keperluan: string, email: string, cakupan: string, token_segar: string, token_akses: ?string, akses_sampai: ?int, data: array<string, mixed>, galat: ?string, dibuat_pada: string}|null
     */
    public function ambil(int $userId, string $keperluan): ?array
    {
        if (! $this->tersedia()) {
            return null;
        }
        $r = $this->baris("SELECT * FROM {$this->tabel} WHERE user_id = ? AND keperluan = ?", [$userId, $keperluan])[0] ?? null;

        return $r === null ? null : self::bentuk($r);
    }

    /**
     * Semua sambungan untuk satu keperluan (perintah terjadwal).
     *
     * @return list<array<string, mixed>>
     */
    public function semua(string $keperluan): array
    {
        if (! $this->tersedia()) {
            return [];
        }

        return array_map(self::bentuk(...), $this->baris("SELECT * FROM {$this->tabel} WHERE keperluan = ? ORDER BY id", [$keperluan]));
    }

    /** Menyimpan sambungan baru (menggantikan yang lama untuk user dan keperluan itu). Token sudah terenkripsi. */
    public function simpan(int $userId, string $keperluan, string $email, string $cakupan, string $segar, string $akses, int $sampai): void
    {
        $kini = gmdate('Y-m-d H:i:s');
        $this->db->query("DELETE FROM {$this->tabel} WHERE user_id = ? AND keperluan = ?", [$userId, $keperluan]);
        $this->db->query(
            "INSERT INTO {$this->tabel} (user_id, keperluan, email, cakupan, token_segar, token_akses, akses_sampai, data, galat, dibuat_pada, diubah_pada)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?)",
            [$userId, $keperluan, substr($email, 0, 190), substr($cakupan, 0, 1000), $segar, $akses, gmdate('Y-m-d H:i:s', $sampai), $kini, $kini],
        );
    }

    public function simpanAkses(int $id, string $akses, int $sampai): void
    {
        $this->db->query("UPDATE {$this->tabel} SET token_akses = ?, akses_sampai = ?, galat = NULL, diubah_pada = ? WHERE id = ?", [$akses, gmdate('Y-m-d H:i:s', $sampai), gmdate('Y-m-d H:i:s'), $id]);
    }

    /** @param array<string, mixed> $data data milik modul pemakai (mis. id kalender); diganti seluruhnya */
    public function simpanData(int $id, array $data): void
    {
        $this->db->query("UPDATE {$this->tabel} SET data = ?, diubah_pada = ? WHERE id = ?", [json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), gmdate('Y-m-d H:i:s'), $id]);
    }

    public function catatGalat(int $id, ?string $galat): void
    {
        $this->db->query("UPDATE {$this->tabel} SET galat = ?, diubah_pada = ? WHERE id = ?", [$galat === null ? null : mb_strcut($galat, 0, 255, 'UTF-8'), gmdate('Y-m-d H:i:s'), $id]);
    }

    public function hapus(int $id): void
    {
        $this->db->query("DELETE FROM {$this->tabel} WHERE id = ?", [$id]);
    }

    /** @param array<string, mixed> $r */
    private static function bentuk(array $r): array
    {
        $data = is_string($r['data'] ?? null) ? json_decode($r['data'], true) : null;

        return [
            'id'           => (int) $r['id'],
            'user_id'      => (int) $r['user_id'],
            'keperluan'    => (string) $r['keperluan'],
            'email'        => (string) $r['email'],
            'cakupan'      => (string) $r['cakupan'],
            'token_segar'  => (string) $r['token_segar'],
            'token_akses'  => $r['token_akses'] === null ? null : (string) $r['token_akses'],
            'akses_sampai' => $r['akses_sampai'] === null ? null : (int) strtotime((string) $r['akses_sampai'] . ' UTC'),
            'data'         => is_array($data) ? $data : [],
            'galat'        => $r['galat'] === null ? null : (string) $r['galat'],
            'dibuat_pada'  => substr((string) $r['dibuat_pada'], 0, 19),
        ];
    }

    /**
     * @param list<mixed> $nilai
     * @return list<array<string, mixed>>
     */
    private function baris(string $sql, array $nilai = []): array
    {
        $hasil = [];
        foreach ($this->db->query($sql, $nilai === [] ? Adapter::QUERY_MODE_EXECUTE : $nilai) as $r) {
            $hasil[] = is_array($r) ? $r : (array) $r->getArrayCopy();
        }

        return $hasil;
    }
}
