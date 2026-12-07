<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

/** KlienHttp dengan ekstensi curl (TLS diperiksa, batas waktu dari pengaturan). */
final class KlienCurl implements KlienHttp
{
    public function __construct(private readonly int $batasWaktu = 15)
    {
    }

    public function kirim(string $metode, string $url, array $header = [], ?string $isi = null): array
    {
        $c = curl_init($url);
        $baris = [];
        foreach ($header as $nama => $nilai) {
            $baris[] = $nama . ': ' . $nilai;
        }
        curl_setopt_array($c, [
            CURLOPT_CUSTOMREQUEST  => $metode,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $baris,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->batasWaktu),
            CURLOPT_TIMEOUT        => $this->batasWaktu,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT      => 'Dapur-AdeMS-Google/1.0',
        ]);
        if ($isi !== null) {
            curl_setopt($c, CURLOPT_POSTFIELDS, $isi);
        }
        $jawaban = curl_exec($c);
        $status  = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $galat   = curl_error($c);
        curl_close($c);
        if (! is_string($jawaban)) {
            throw new GagalGoogle('Google tidak bisa dihubungi: ' . $galat);
        }

        return ['status' => $status, 'isi' => $jawaban];
    }
}
