<?php

declare(strict_types=1);

namespace AdeMS\Dapur\Google;

use RuntimeException;

/**
 * Kegagalan berbicara dengan Google. $putus = sambungan tidak bisa dipakai lagi (izin dicabut user, token kedaluwarsa
 * di mode uji, atau kata sandi Google diganti): user harus menekan "Hubungkan Google" lagi.
 */
final class GagalGoogle extends RuntimeException
{
    public function __construct(string $pesan, public readonly bool $putus = false, public readonly int $status = 0)
    {
        parent::__construct($pesan);
    }
}
