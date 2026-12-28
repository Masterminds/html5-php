<?php

namespace Masterminds\HTML5\Parser;

use Masterminds\HTML5\Entities;

/**
 * Manage entity references.
 *
 * This is a simple resolver for HTML5 character reference entitites. See Entities for the list of supported entities.
 */
class CharacterReference
{
    /**
     * Length of the longest named character reference (CounterClockwiseContourIntegral).
     */
    const MAX_NAME_LENGTH = 31;

    protected static $numeric_mask = array(
        0x0,
        0x10FFFF,
        0,
        0x1FFFFF,
    );

    /**
     * Replacements for C1 control code points, from the numeric character reference end state.
     *
     * @see https://html.spec.whatwg.org/multipage/parsing.html#numeric-character-reference-end-state
     */
    protected static $c1_replacements = array(
        0x80 => 0x20AC,
        0x82 => 0x201A,
        0x83 => 0x0192,
        0x84 => 0x201E,
        0x85 => 0x2026,
        0x86 => 0x2020,
        0x87 => 0x2021,
        0x88 => 0x02C6,
        0x89 => 0x2030,
        0x8A => 0x0160,
        0x8B => 0x2039,
        0x8C => 0x0152,
        0x8E => 0x017D,
        0x91 => 0x2018,
        0x92 => 0x2019,
        0x93 => 0x201C,
        0x94 => 0x201D,
        0x95 => 0x2022,
        0x96 => 0x2013,
        0x97 => 0x2014,
        0x98 => 0x02DC,
        0x99 => 0x2122,
        0x9A => 0x0161,
        0x9B => 0x203A,
        0x9C => 0x0153,
        0x9E => 0x017E,
        0x9F => 0x0178,
    );

    /**
     * Given a name (e.g. 'amp'), lookup the UTF-8 character ('&').
     *
     * @param string $name The name to look up.
     *
     * @return string The character sequence. In UTF-8 this may be more than one byte.
     */
    public static function lookupName($name)
    {
        // Do we really want to return NULL here? or FFFD
        return isset(Entities::$byName[$name]) ? Entities::$byName[$name] : null;
    }

    /**
     * Named character references that the WHATWG HTML standard defines
     * without a trailing semicolon (the legacy HTML4 subset).
     *
     * @see https://html.spec.whatwg.org/multipage/named-characters.html#named-character-references
     */
    protected static $legacy_names = array(
        'AElig', 'AMP', 'Aacute', 'Acirc', 'Agrave', 'Aring',
        'Atilde', 'Auml', 'COPY', 'Ccedil', 'ETH', 'Eacute',
        'Ecirc', 'Egrave', 'Euml', 'GT', 'Iacute', 'Icirc',
        'Igrave', 'Iuml', 'LT', 'Ntilde', 'Oacute', 'Ocirc',
        'Ograve', 'Oslash', 'Otilde', 'Ouml', 'QUOT', 'REG',
        'THORN', 'Uacute', 'Ucirc', 'Ugrave', 'Uuml', 'Yacute',
        'aacute', 'acirc', 'acute', 'aelig', 'agrave', 'amp',
        'aring', 'atilde', 'auml', 'brvbar', 'ccedil', 'cedil',
        'cent', 'copy', 'curren', 'deg', 'divide', 'eacute',
        'ecirc', 'egrave', 'eth', 'euml', 'frac12', 'frac14',
        'frac34', 'gt', 'iacute', 'icirc', 'iexcl', 'igrave',
        'iquest', 'iuml', 'laquo', 'lt', 'macr', 'micro',
        'middot', 'nbsp', 'not', 'ntilde', 'oacute', 'ocirc',
        'ograve', 'ordf', 'ordm', 'oslash', 'otilde', 'ouml',
        'para', 'plusmn', 'pound', 'quot', 'raquo', 'reg',
        'sect', 'shy', 'sup1', 'sup2', 'sup3', 'szlig',
        'thorn', 'times', 'uacute', 'ucirc', 'ugrave', 'uml',
        'uuml', 'yacute', 'yen', 'yuml',
    );

    /**
     * Whether a named character reference may be consumed without a
     * trailing semicolon.
     *
     * @param string $name The reference name without the leading '&'.
     *
     * @return bool
     */
    public static function isLegacyName($name)
    {
        return in_array($name, static::$legacy_names, true);
    }

    /**
     * Given a decimal number, return the UTF-8 character.
     *
     * @param $int
     *
     * @return false|string|string[]|null
     */
    public static function lookupDecimal($int)
    {
        $code = is_float($int) ? 0x110000 : (int) $int;

        if (0 === $code || $code > 0x10FFFF || ($code >= 0xD800 && $code <= 0xDFFF)) {
            $code = 0xFFFD;
        } elseif (isset(static::$c1_replacements[$code])) {
            $code = static::$c1_replacements[$code];
        }

        return mb_decode_numericentity('&#' . $code . ';', static::$numeric_mask, 'utf-8');
    }

    /**
     * Given a hexadecimal number, return the UTF-8 character.
     *
     * @param $hexdec
     *
     * @return false|string|string[]|null
     */
    public static function lookupHex($hexdec)
    {
        return static::lookupDecimal(hexdec($hexdec));
    }
}
