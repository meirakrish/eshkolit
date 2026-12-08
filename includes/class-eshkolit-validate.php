<?php
/**
 * Israeli ID numbers and phone numbers: check and format.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Validate {

	/**
	 * Israeli ID (teudat zehut): up to 9 digits, padded with leading zeros, check digit by the Luhn-style rule.
	 * Returns the 9-digit ID, or null if invalid.
	 */
	public static function id_number( $value ) {
		$digits = preg_replace( '/\D/', '', (string) $value );
		if ( strlen( $digits ) < 5 || strlen( $digits ) > 9 ) {
			return null;
		}
		$id  = str_pad( $digits, 9, '0', STR_PAD_LEFT );
		$sum = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$v    = (int) $id[ $i ] * ( ( $i % 2 ) + 1 );
			$sum += $v > 9 ? $v - 9 : $v;
		}
		if ( 0 !== $sum % 10 || '000000000' === $id ) {
			return null;
		}
		return $id;
	}

	/**
	 * Israeli phone: accepts spaces, dashes, brackets and +972 / 972 / 00972.
	 * Returns the number in local format (054-1234567, 03-1234567, 1-800-123-456), or null if it isn't a valid Israeli number.
	 */
	public static function phone( $value ) {
		$p = preg_replace( '/[\s\-().\/]/', '', (string) $value );
		$p = preg_replace( '/^(\+|00)?972/', '0', $p );
		if ( ! preg_match( '/^\d+$/', $p ) ) {
			return null;
		}
		if ( preg_match( '/^0(5\d|7\d)(\d{7})$/', $p, $m ) ) {          // mobile 05X, VoIP/landline 07X
			return '0' . $m[1] . '-' . $m[2];
		}
		if ( preg_match( '/^0([23489])(\d{7})$/', $p, $m ) ) {           // landline 02/03/04/08/09
			return '0' . $m[1] . '-' . $m[2];
		}
		if ( preg_match( '/^1(500|599|700|800|801|809)(\d{3})(\d{3})$/', $p, $m ) ) { // 1-700 / 1-800 numbers
			return '1-' . $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		return null;
	}
}
