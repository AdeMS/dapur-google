<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

/** Permintaan HTTP ke Google. Antarmuka agar uji bisa memakai tiruan tanpa jaringan. */
interface KlienHttp
{
    /**
     * @param array<string, string> $header
     * @return array{status: int, isi: string}
     * @throws GagalGoogle bila Google tidak bisa dihubungi
     */
    public function kirim(string $metode, string $url, array $header = [], ?string $isi = null): array;
}
