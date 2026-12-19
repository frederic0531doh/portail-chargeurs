<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Texte saisi par un chargeur et cité dans un e-mail de l'OIC : ni lien, ni image, ni mise en forme Markdown. */
final class MailText
{
    private const MAX_LENGTH = 120;

    public static function plain(string $text): string
    {
        $text = strtr($text, ['[' => '(', ']' => ')', '<' => '', '>' => '', '`' => '’', '*' => '', '://' => ' ']);

        return Str::limit(Str::squish($text), self::MAX_LENGTH, '…');
    }
}
