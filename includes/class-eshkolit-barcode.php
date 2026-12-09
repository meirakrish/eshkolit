<?php
/**
 * Code 128 barcode (character set B) as an inline SVG, drawn by this plugin: no outside service or library.
 *
 * @package Eshkolit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Barcode {

	const START_B = 104;
	const STOP    = '1100011101011';
	const QUIET   = 10; // Empty modules on each side, as the standard asks.

	/** Bar/space pattern of each symbol, 11 modules (1 = bar), indexed by symbol value 0-105. */
	private static $symbols = array(
		'11011001100', '11001101100', '11001100110',
		'10010011000', '10010001100', '10001001100',
		'10011001000', '10011000100', '10001100100',
		'11001001000', '11001000100', '11000100100',
		'10110011100', '10011011100', '10011001110',
		'10111001100', '10011101100', '10011100110',
		'11001110010', '11001011100', '11001001110',
		'11011100100', '11001110100', '11101101110',
		'11101001100', '11100101100', '11100100110',
		'11101100100', '11100110100', '11100110010',
		'11011011000', '11011000110', '11000110110',
		'10100011000', '10001011000', '10001000110',
		'10110001000', '10001101000', '10001100010',
		'11010001000', '11000101000', '11000100010',
		'10110111000', '10110001110', '10001101110',
		'10111011000', '10111000110', '10001110110',
		'11101110110', '11010001110', '11000101110',
		'11011101000', '11011100010', '11011101110',
		'11101011000', '11101000110', '11100010110',
		'11101101000', '11101100010', '11100011010',
		'11101111010', '11001000010', '11110001010',
		'10100110000', '10100001100', '10010110000',
		'10010000110', '10000101100', '10000100110',
		'10110010000', '10110000100', '10011010000',
		'10011000010', '10000110100', '10000110010',
		'11000010010', '11001010000', '11110111010',
		'11000010100', '10001111010', '10100111100',
		'10010111100', '10010011110', '10111100100',
		'10011110100', '10011110010', '11110100100',
		'11110010100', '11110010010', '11011011110',
		'11011110110', '11110110110', '10101111000',
		'10100011110', '10001011110', '10111101000',
		'10111100010', '11110101000', '11110100010',
		'10111011110', '10111101110', '11101011110',
		'11110101110', '11010000100', '11010010000',
		'11010011100',
	);

	/** Keeps the characters Code 128 B can carry (printable ASCII). */
	public static function clean( $text ) {
		return preg_replace( '/[^\x20-\x7E]/', '', (string) $text );
	}

	/** The bar pattern as a string of 0 and 1, quiet zones included. Empty when there is nothing to encode. */
	public static function modules( $text ) {
		$text = self::clean( $text );
		if ( '' === $text ) {
			return '';
		}
		$sum  = self::START_B;
		$bits = self::$symbols[ self::START_B ];
		$len  = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$value = ord( $text[ $i ] ) - 32;
			$sum  += $value * ( $i + 1 );
			$bits .= self::$symbols[ $value ];
		}
		$bits .= self::$symbols[ $sum % 103 ] . self::STOP;
		$quiet = str_repeat( '0', self::QUIET );
		return $quiet . $bits . $quiet;
	}

	/**
	 * Inline SVG for the text, or '' when it cannot be drawn.
	 *
	 * @param string $text   The value to encode.
	 * @param int    $height Height in pixels.
	 * @param int    $module Width of one module in pixels.
	 */
	public static function svg( $text, $height = 36, $module = 2 ) {
		$bits = self::modules( $text );
		if ( '' === $bits ) {
			return '';
		}
		$total  = strlen( $bits );
		$height = max( 10, (int) $height );
		$module = max( 1, (int) $module );
		$path   = '';
		$x      = 0;
		while ( $x < $total ) {
			if ( '1' === $bits[ $x ] ) {
				$start = $x;
				while ( $x < $total && '1' === $bits[ $x ] ) {
					$x++;
				}
				$path .= 'M' . $start . ' 0h' . ( $x - $start ) . 'v1h-' . ( $x - $start ) . 'z';
			} else {
				$x++;
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" class="es-bc" role="img" aria-label="' . esc_attr( self::clean( $text ) ) . '" width="' . (int) ( $total * $module ) . '" height="' . $height . '" viewBox="0 0 ' . (int) $total . ' 1" preserveAspectRatio="none" shape-rendering="crispEdges"><path d="' . esc_attr( $path ) . '" fill="#000"/></svg>';
	}
}
