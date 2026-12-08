<?php

namespace App\Services;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

class DataEmissaoDps
{
    private const FUSO = 'America/Sao_Paulo';
    private const TOLERANCIA_RELOGIO = 'PT3M';

    public static function agora(): DateTimeImmutable
    {
        return self::aPartirDe(new DateTimeImmutable('now'));
    }

    public static function aPartirDe(DateTimeImmutable $momento): DateTimeImmutable
    {
        return $momento
            ->setTimezone(new DateTimeZone(self::FUSO))
            ->sub(new DateInterval(self::TOLERANCIA_RELOGIO));
    }
}
