<?php

declare(strict_types=1);

namespace Dealerweb\EInvoice\Pdf;

/**
 * The characters of the encodings of simple fonts (ISO 32000-1, annex D) and of the names of glyphs: those of the Latin
 * alphabets and of the signs of an invoice, "uni20AC" and "u20AC" for any other.
 *
 * @internal
 */
final class Encoding
{
    /** The characters of StandardEncoding that are not those of ASCII. */
    private const STANDARD = [
        0x27 => "\u{2019}", 0x60 => "\u{2018}", 0xA1 => "\u{A1}", 0xA2 => "\u{A2}", 0xA3 => "\u{A3}", 0xA4 => "\u{2044}",
        0xA5 => "\u{A5}", 0xA6 => "\u{192}", 0xA7 => "\u{A7}", 0xA8 => "\u{A4}", 0xA9 => "'", 0xAA => "\u{201C}",
        0xAB => "\u{AB}", 0xAC => "\u{2039}", 0xAD => "\u{203A}", 0xAE => 'fi', 0xAF => 'fl', 0xB1 => "\u{2013}",
        0xB2 => "\u{2020}", 0xB3 => "\u{2021}", 0xB4 => "\u{B7}", 0xB6 => "\u{B6}", 0xB7 => "\u{2022}", 0xB8 => "\u{201A}",
        0xB9 => "\u{201E}", 0xBA => "\u{201D}", 0xBB => "\u{BB}", 0xBC => "\u{2026}", 0xBD => "\u{2030}", 0xBF => "\u{BF}",
        0xC1 => '`', 0xC2 => "\u{B4}", 0xC3 => "\u{2C6}", 0xC4 => "\u{2DC}", 0xC5 => "\u{AF}", 0xC6 => "\u{2D8}",
        0xC7 => "\u{2D9}", 0xC8 => "\u{A8}", 0xCA => "\u{2DA}", 0xCB => "\u{B8}", 0xCD => "\u{2DD}", 0xCE => "\u{2DB}",
        0xCF => "\u{2C7}", 0xD0 => "\u{2014}", 0xE1 => 'Æ', 0xE3 => "\u{AA}", 0xE8 => 'Ł', 0xE9 => 'Ø', 0xEA => 'Œ',
        0xEB => "\u{BA}", 0xF1 => 'æ', 0xF5 => 'ı', 0xF8 => 'ł', 0xF9 => 'ø', 0xFA => 'œ', 0xFB => 'ß',
    ];

    /** The characters of MacRomanEncoding from 0x80 on. */
    private const MAC_ROMAN = 'ÄÅÇÉÑÖÜáàâäãåçéèêëíìîïñóòôöõúùûü'
        . "\u{2020}\u{B0}\u{A2}\u{A3}\u{A7}\u{2022}\u{B6}ß\u{AE}\u{A9}\u{2122}\u{B4}\u{A8}\u{2260}ÆØ"
        . "\u{221E}\u{B1}\u{2264}\u{2265}\u{A5}\u{B5}\u{2202}\u{2211}\u{220F}\u{3C0}\u{222B}\u{AA}\u{BA}\u{3A9}æø"
        . "\u{BF}\u{A1}\u{AC}\u{221A}\u{192}\u{2248}\u{2206}\u{AB}\u{BB}\u{2026}\u{A0}ÀÃÕŒœ"
        . "\u{2013}\u{2014}\u{201C}\u{201D}\u{2018}\u{2019}\u{F7}\u{25CA}ÿŸ\u{2044}\u{A4}\u{2039}\u{203A}\u{FB01}\u{FB02}"
        . "\u{2021}\u{B7}\u{201A}\u{201E}\u{2030}ÂÊÁËÈÍÎÏÌÓÔ\u{F8FF}ÒÚÛÙı\u{2C6}\u{2DC}\u{AF}\u{2D8}\u{2D9}\u{2DA}\u{B8}\u{2DD}\u{2DB}\u{2C7}";

    /** The names of glyphs other than letters with an accent. */
    private const NAMES = [
        'space' => ' ', 'nbspace' => ' ', 'nonbreakingspace' => ' ', 'exclam' => '!', 'quotedbl' => '"', 'numbersign' => '#',
        'dollar' => '$', 'percent' => '%', 'ampersand' => '&', 'quotesingle' => "'", 'parenleft' => '(', 'parenright' => ')',
        'asterisk' => '*', 'plus' => '+', 'comma' => ',', 'hyphen' => '-', 'sfthyphen' => '-', 'softhyphen' => '-',
        'period' => '.', 'slash' => '/', 'zero' => '0', 'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4',
        'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9', 'colon' => ':', 'semicolon' => ';',
        'less' => '<', 'equal' => '=', 'greater' => '>', 'question' => '?', 'at' => '@', 'bracketleft' => '[',
        'backslash' => '\\', 'bracketright' => ']', 'asciicircum' => '^', 'underscore' => '_', 'grave' => '`',
        'braceleft' => '{', 'bar' => '|', 'braceright' => '}', 'asciitilde' => '~', 'exclamdown' => "\u{A1}",
        'cent' => "\u{A2}", 'sterling' => "\u{A3}", 'currency' => "\u{A4}", 'yen' => "\u{A5}", 'brokenbar' => "\u{A6}",
        'section' => "\u{A7}", 'dieresis' => "\u{A8}", 'copyright' => "\u{A9}", 'ordfeminine' => "\u{AA}",
        'guillemotleft' => "\u{AB}", 'logicalnot' => "\u{AC}", 'registered' => "\u{AE}", 'macron' => "\u{AF}",
        'degree' => "\u{B0}", 'plusminus' => "\u{B1}", 'onesuperior' => "\u{B9}", 'twosuperior' => "\u{B2}",
        'threesuperior' => "\u{B3}", 'acute' => "\u{B4}", 'mu' => "\u{B5}", 'paragraph' => "\u{B6}",
        'periodcentered' => "\u{B7}", 'middot' => "\u{B7}", 'cedilla' => "\u{B8}", 'ordmasculine' => "\u{BA}",
        'guillemotright' => "\u{BB}", 'onequarter' => "\u{BC}", 'onehalf' => "\u{BD}", 'threequarters' => "\u{BE}",
        'questiondown' => "\u{BF}", 'AE' => 'Æ', 'ae' => 'æ', 'OE' => 'Œ', 'oe' => 'œ', 'Eth' => 'Ð', 'eth' => 'ð',
        'Dcroat' => 'Đ', 'dcroat' => 'đ', 'Thorn' => 'Þ', 'thorn' => 'þ', 'germandbls' => 'ß', 'Oslash' => 'Ø', 'oslash' => 'ø',
        'Lslash' => 'Ł', 'lslash' => 'ł', 'dotlessi' => 'ı', 'multiply' => "\u{D7}", 'divide' => "\u{F7}", 'minus' => "\u{2212}",
        'fraction' => "\u{2044}", 'florin' => "\u{192}", 'Euro' => "\u{20AC}", 'euro' => "\u{20AC}", 'trademark' => "\u{2122}",
        'endash' => "\u{2013}", 'emdash' => "\u{2014}", 'quoteleft' => "\u{2018}", 'quoteright' => "\u{2019}",
        'quotesinglbase' => "\u{201A}", 'quotedblleft' => "\u{201C}", 'quotedblright' => "\u{201D}", 'quotedblbase' => "\u{201E}",
        'guilsinglleft' => "\u{2039}", 'guilsinglright' => "\u{203A}", 'dagger' => "\u{2020}", 'daggerdbl' => "\u{2021}",
        'bullet' => "\u{2022}", 'ellipsis' => "\u{2026}", 'perthousand' => "\u{2030}", 'circumflex' => "\u{2C6}",
        'tilde' => "\u{2DC}", 'breve' => "\u{2D8}", 'dotaccent' => "\u{2D9}", 'ring' => "\u{2DA}", 'ogonek' => "\u{2DB}",
        'hungarumlaut' => "\u{2DD}", 'caron' => "\u{2C7}", 'ff' => 'ff', 'fi' => 'fi', 'fl' => 'fl', 'ffi' => 'ffi', 'ffl' => 'ffl',
        'numero' => "\u{2116}", 'notequal' => "\u{2260}", 'lessequal' => "\u{2264}", 'greaterequal' => "\u{2265}",
    ];

    /** The letters with an accent by the name of the accent: the letter and the one with the accent, in turn. */
    private const ACCENTS = [
        'acute' => 'AÁaáCĆcćEÉeéIÍiíLĹlĺNŃnńOÓoóRŔrŕSŚsśUÚuúYÝyýZŹzź',
        'breve' => 'AĂaăEĔeĕGĞgğIĬiĭOŎoŏUŬuŭ',
        'caron' => 'CČcčDĎdďEĚeěLĽlľNŇnňRŘrřSŠsšTŤtťZŽzž',
        'cedilla' => 'CÇcçSŞsşTŢtţ',
        'circumflex' => 'AÂaâCĈcĉEÊeêGĜgĝHĤhĥIÎiîJĴjĵOÔoôSŜsŝUÛuûWŴwŵYŶyŷ',
        'commaaccent' => 'GĢgģKĶkķLĻlļNŅnņRŖrŗSȘsșTȚtț',
        'dieresis' => 'AÄaäEËeëIÏiïOÖoöUÜuüYŸyÿ',
        'dotaccent' => 'CĊcċEĖeėGĠgġIİZŻzż',
        'grave' => 'AÀaàEÈeèIÌiìOÒoòUÙuù',
        'hungarumlaut' => 'OŐoőUŰuű',
        'macron' => 'AĀaāEĒeēIĪiīOŌoōUŪuū',
        'ogonek' => 'AĄaąEĘeęIĮiįUŲuų',
        'ring' => 'AÅaåUŮuů',
        'tilde' => 'AÃaãIĨiĩNÑnñOÕoõUŨuũ',
    ];

    /** @var array<string, string>|null the letters with an accent by the names of their glyphs */
    private static ?array $letters = null;

    /** @var list<string>|null the characters of MacRomanEncoding from 0x80 on */
    private static ?array $macRoman = null;

    /**
     * The character of a code in an encoding - WinAnsiEncoding, MacRomanEncoding, or StandardEncoding for any other -,
     * null where it has none.
     */
    public static function character(string $encoding, int $code): ?string
    {
        // A tab or the end of a line has no glyph; what stands around it are words.
        if ($code === 0x09 || $code === 0x0A || $code === 0x0D) {
            return ' ';
        }
        if ($code < 0x20 || $code > 0xFF || $code === 0x7F) {
            return null;
        }
        if ($encoding === 'WinAnsiEncoding') {
            // The codes of Windows-1252 without a character show a bullet.
            return in_array($code, [0x81, 0x8D, 0x8F, 0x90, 0x9D], true) ? "\u{2022}" : mb_convert_encoding(chr($code), 'UTF-8', 'Windows-1252');
        }
        if ($encoding === 'MacRomanEncoding' && $code >= 0x80) {
            self::$macRoman ??= mb_str_split(self::MAC_ROMAN, 1, 'UTF-8');

            return self::$macRoman[$code - 0x80];
        }
        if ($encoding === 'MacRomanEncoding') {
            return chr($code);
        }

        return self::STANDARD[$code] ?? ($code < 0x7F ? chr($code) : null);
    }

    /**
     * The characters of a glyph by its name ("Adieresis", "uni20AC", "f_i", "one.tab"), null for a name that says none.
     */
    public static function named(string $name): ?string
    {
        // What follows a point names a form of the glyph (".notdef" is no glyph of a character).
        $name = explode('.', $name, 2)[0];
        if (str_contains($name, '_')) {
            // A ligature: of a few letters, not of any number.
            $parts = explode('_', $name, 9);
            $parts = isset($parts[8]) ? [null] : array_map(self::named(...), $parts);

            return in_array(null, $parts, true) ? null : implode('', $parts);
        }
        if (strlen($name) === 1) {
            return ctype_alpha($name) ? $name : null;
        }
        $known = self::NAMES[$name] ?? self::letters()[$name] ?? null;
        if ($known !== null || strlen($name) > 64) {
            return $known;
        }
        if (preg_match('/^uni((?:[0-9A-F]{4})+)$/', $name, $match) === 1) {
            return mb_convert_encoding((string) hex2bin($match[1]), 'UTF-8', 'UTF-16BE');
        }
        if (preg_match('/^u([0-9A-F]{4,6})$/', $name, $match) === 1) {
            return self::codePoint((int) hexdec($match[1]));
        }
        if (preg_match('/^(zero|one|two|three|four|five|six|seven|eight|nine)(?:oldstyle|inferior|fitted)$/', $name, $match) === 1) {
            return self::NAMES[$match[1]];
        }

        return null;
    }

    /**
     * The character of a code point of Unicode, null for one that has none.
     */
    public static function codePoint(int $code): ?string
    {
        return $code >= 0 && $code <= 0x10FFFF && ($code < 0xD800 || $code > 0xDFFF) ? mb_chr($code, 'UTF-8') : null;
    }

    /**
     * @return array<string, string>
     */
    private static function letters(): array
    {
        if (self::$letters === null) {
            self::$letters = [];
            foreach (self::ACCENTS as $accent => $letters) {
                foreach (array_chunk(mb_str_split($letters, 1, 'UTF-8'), 2) as [$letter, $accented]) {
                    self::$letters[$letter . $accent] = $accented;
                }
            }
        }

        return self::$letters;
    }
}
