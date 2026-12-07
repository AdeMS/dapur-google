<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

/**
 * Enkripsi token Google di database (libsodium secretbox: XSalsa20-Poly1305). Isi tersimpan = base64(nonce + sandi).
 * Tanpa kunci dari pengaturan, token tidak pernah disimpan. Bila kunci diganti, token lama tidak bisa dibuka lagi dan
 * user perlu menghubungkan Google ulang.
 */
final class Sandi
{
    public function __construct(private readonly string $kunci)
    {
        if (strlen($kunci) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new GagalGoogle('Kunci enkripsi Google belum diatur.');
        }
    }

    public function kunci(string $teks): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($teks, $nonce, $this->kunci));
    }

    public function buka(string $tersimpan): string
    {
        $mentah = base64_decode($tersimpan, true);
        if (! is_string($mentah) || strlen($mentah) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new GagalGoogle('Token Google tersimpan rusak. Hubungkan Google lagi.', true);
        }
        $teks = sodium_crypto_secretbox_open(
            substr($mentah, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($mentah, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->kunci,
        );
        if ($teks === false) {
            throw new GagalGoogle('Token Google tidak bisa dibuka (kunci enkripsi berubah?). Hubungkan Google lagi.', true);
        }

        return $teks;
    }
}
