<?php

declare(strict_types=1);

namespace Kaleta\Core;

/**
 * Windows-1250 or Windows-1252 (4.2.0)? Excel saves a CSV in the encoding of its Windows and says nowhere which one: the byte E8
 * is č in Czech and è in French. The letters of the whole file decide: they are read as Windows-1250 as long as they fit a
 * Central European language, and in doubt; as Windows-1252 only when they fit none of those and do fit a Western one.
 */
final class WindowsEncoding
{
    /** Letters and signs of Windows-1250 at the bytes where Windows-1252 has another one. */
    private const string CENTRAL = 'ŚŤŹśťźŁĄŞŻłąşĽľżŔĂĹĆČĘĚĎĐŃŇŐŘŮŰŢŕăĺćčęěďđńňőřůűţˇ˘˛˝˙';

    /** The same letters both have at the same byte. */
    private const string SHARED = 'ÁÂÄÇÉËÍÎÓÔÖÚÜÝßáâäçéëíîóôöúüý';

    /**
     * What a Central European file may contain of the letters above. Czech, Slovak and Slovenian come with any shared letter (Citroën,
     * façade in a Czech price list); Slovak ŕ and ĺ stand only between consonants (vŕtačka, stĺp), unlike à (qualità, à la);
     * a Polish ń never stands before a vowel, unlike ñ (niño).
     */
    private const array CENTRAL_LANGUAGES = [
        '[čďěňřťůľ' . self::SHARED . ']|(?<=[bcčdfghjklmnprsštvzž])[ŕĺ](?=[bcčdďfghjklmnňprsštťvzž])',
        '[ąćęłóśźż]|ń(?![aeiouyó])',
        '[áéíóöőúüű]',
        '[čćđ]',
        '[ăâîşţ]',
    ];

    /** The letters of French, Spanish, Portuguese, Italian, German and the Nordic languages. */
    private const array WESTERN_LANGUAGES = [
        '[àâæçéèêëîïôœùûüÿ]',
        '[áéíóúü¿¡ªº]|ñ(?=[aeiouáéíóú])',
        '[áâãàçéêíóôõúüªº]',
        '[àèéìíîòóùú]',
        '[äöüßé]',
        '[åäöæøé]',
    ];

    /** Is this text, which is not UTF-8, written in Windows-1252? */
    public static function isWestern(string $text): bool
    {
        if (!function_exists('iconv') || preg_match('/[\x81\x8D\x8F\x90\x9D]/', $text) === 1) {
            return false; // bytes Windows-1252 does not have (ť, Ť, Ź)
        }
        $central = @iconv('Windows-1250', 'UTF-8//IGNORE', $text);
        if (!is_string($central) || self::fits($central, self::CENTRAL . self::SHARED, self::CENTRAL_LANGUAGES)) {
            return false;
        }

        return self::fits((string) mb_convert_encoding($text, 'UTF-8', 'Windows-1252'), '\x{A1}-\x{A3}\x{A5}\x{AA}\x{B2}\x{B3}\x{B9}\x{BA}\x{BC}-\x{D6}\x{D8}-\x{F6}\x{F8}-\x{FF}ŒœŠšŽžŸƒ', self::WESTERN_LANGUAGES);
    }

    /**
     * @param string $letters characters that must belong to the language (a regex class)
     * @param list<string> $languages the ones that do, as a regex per language
     */
    private static function fits(string $text, string $letters, array $languages): bool
    {
        foreach ($languages as $language) {
            // m² and m³ belong to every Western price list; Windows-1250 has neither
            if (preg_match('/(?!' . $language . '|(?<=m)[²³](?!\p{L}))[' . $letters . ']/iu', $text) === 0) {
                return true;
            }
        }

        return false;
    }
}
