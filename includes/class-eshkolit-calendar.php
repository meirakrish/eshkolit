<?php
/**
 * The Hebrew calendar data shared by Shabbat closing (this plugin) and delivery dates (Eshkolit Pro):
 * which days are Shabbat, Yom Tov or a short day. Dates: data/holidays.json (2026-2036).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Calendar {

	private static $holidays = null;

	public static function holidays() {
		if ( null === self::$holidays ) {
			$file           = ESHKOLIT_DIR . '/data/holidays.json';
			self::$holidays = file_exists( $file ) ? (array) json_decode( file_get_contents( $file ), true ) : array();
		}
		return self::$holidays;
	}

	/** The holiday entry for a day ({t: closed|erev, n: name}), or null. */
	public static function holiday( DateTimeImmutable $d ) {
		return self::holidays()[ $d->format( 'Y-m-d' ) ] ?? null;
	}

	/** Shabbat, Yom Tov or Independence Day. */
	public static function is_closed( DateTimeImmutable $d ) {
		$h = self::holidays()[ $d->format( 'Y-m-d' ) ] ?? null;
		return '6' === $d->format( 'w' ) || ( $h && 'closed' === $h['t'] );
	}

	/** Friday or a holiday eve. */
	public static function is_short( DateTimeImmutable $d ) {
		$h = self::holidays()[ $d->format( 'Y-m-d' ) ] ?? null;
		return '5' === $d->format( 'w' ) || ( $h && 'erev' === $h['t'] );
	}

	public static function day( DateTimeImmutable $d ) {
		$letters = array( 'א׳', 'ב׳', 'ג׳', 'ד׳', 'ה׳', 'ו׳', 'שבת' );
		$w       = (int) $d->format( 'w' );
		$prefix  = 6 === $w ? $letters[6] : sprintf( /* translators: %s: Hebrew weekday letter */ __( 'day %s', 'eshkolit' ), $letters[ $w ] );
		return $prefix . ' ' . $d->format( 'j/n' );
	}
}
