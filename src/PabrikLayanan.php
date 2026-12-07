<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

use AdeMS\Dapur\Database\PabrikPemasang;
use AdeMS\Dapur\Google\Handler\HubungkanHandler;
use AdeMS\Dapur\Google\Handler\KembaliHandler;
use Laminas\Db\Adapter\Adapter;
use Psr\Container\ContainerInterface;

/** Satu factory untuk semua layanan Google; berupa kelas agar konfigurasi tetap bisa di-cache. */
final class PabrikLayanan
{
    public function __invoke(ContainerInterface $c, string $nama): object
    {
        $config = $c->has('config') ? (array) $c->get('config') : [];

        return match ($nama) {
            Pengaturan::class     => new Pengaturan(is_array($config['google'] ?? null) ? $config['google'] : []),
            KlienHttp::class      => new KlienCurl($c->get(Pengaturan::class)->batasWaktu),
            OAuth::class          => new OAuth($c->get(Pengaturan::class), $c->get(KlienHttp::class)),
            Sambungan::class      => new Sambungan($c->get(Adapter::class), PabrikPemasang::awalan($config)),
            AksesGoogle::class    => new AksesGoogle($c->get(Pengaturan::class), $c->get(Sambungan::class), $c->get(OAuth::class), $c->get(KlienHttp::class)),
            KalenderGoogle::class => new KalenderGoogle($c->get(AksesGoogle::class)),
            HubungkanHandler::class => new HubungkanHandler($c->get(Pengaturan::class), $c->get(OAuth::class)),
            KembaliHandler::class => new KembaliHandler($c->get(AksesGoogle::class), $c->get(OAuth::class)),
        };
    }
}
