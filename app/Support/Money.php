<?php

namespace App\Support;

/** Montants affichés dans la langue courante : « 25 000 FCFA » ou « XOF 25,000 ». */
final class Money
{
    public static function xof(int $amount): string
    {
        return app()->isLocale('fr')
            ? number_format($amount, 0, ',', "\u{00A0}")."\u{00A0}FCFA"
            : "XOF\u{00A0}".number_format($amount);
    }
}
