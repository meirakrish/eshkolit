<?php
/**
 * The official list of Israeli localities, and turning whatever a customer typed into the official name.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Cities {

	/** @var array|null normalized name or alias => official name */
	private static $index = null;

	/**
	 * Normalize for comparison: no quotes/gershayim, dashes as spaces, "קריית" as "קרית", lower case.
	 * Must stay identical to normalize() in assets/js/address-autocomplete.js.
	 */
	public static function normalize( $s ) {
		$s = mb_strtolower( (string) $s, 'UTF-8' );
		$s = str_replace( array( '"', "'", '`', '״', '׳', '’', '‘', '”', '“' ), '', $s );
		$s = str_replace( array( '-', '–', '—', '־', '.', ',' ), ' ', $s );
		$s = preg_replace( '/קריית/u', 'קרית', $s );
		$s = preg_replace( '/\s+/u', ' ', $s );
		return trim( $s );
	}

	private static function index() {
		if ( null !== self::$index ) {
			return self::$index;
		}
		self::$index = array();
		$file        = ESHKOLIT_DIR . '/data/cities.json';
		if ( ! file_exists( $file ) ) {
			return self::$index;
		}
		$cities = json_decode( file_get_contents( $file ), true );
		foreach ( (array) $cities as $c ) {
			self::$index[ self::normalize( $c['n'] ) ] = $c['n'];
		}
		// Aliases second, so an official name always wins over an alias.
		foreach ( (array) $cities as $c ) {
			foreach ( $c['a'] as $alias ) {
				$k = self::normalize( $alias );
				if ( ! isset( self::$index[ $k ] ) ) {
					self::$index[ $k ] = $c['n'];
				}
			}
		}
		return self::$index;
	}

	/** Official name for what was typed, or null if it's not a known locality or alias. */
	public static function official( $typed ) {
		$idx = self::index();
		$k   = self::normalize( $typed );
		return $idx[ $k ] ?? null;
	}

	/** @var array|null official name => city id (for the streets file) */
	private static $ids = null;

	/** All official locality names. */
	public static function names() {
		self::load_ids();
		return array_keys( self::$ids );
	}

	private static function load_ids() {
		if ( null !== self::$ids ) {
			return;
		}
		self::$ids = array();
		$file      = ESHKOLIT_DIR . '/data/cities.json';
		if ( file_exists( $file ) ) {
			foreach ( (array) json_decode( file_get_contents( $file ), true ) as $c ) {
				self::$ids[ $c['n'] ] = (int) $c['i'];
			}
		}
	}

	/** CBS district number (1-7) of a locality, 0 if unknown. */
	public static function district( $official ) {
		static $map = null;
		if ( null === $map ) {
			$map  = array();
			$file = ESHKOLIT_DIR . '/data/cities.json';
			if ( file_exists( $file ) ) {
				foreach ( (array) json_decode( file_get_contents( $file ), true ) as $c ) {
					if ( ! empty( $c['d'] ) ) {
						$map[ $c['n'] ] = (int) $c['d'];
					}
				}
			}
		}
		return $map[ $official ] ?? 0;
	}

	/** Official street names of a locality ([] for localities without a street list). */
	public static function streets( $official ) {
		self::load_ids();
		$id = self::$ids[ $official ] ?? 0;
		if ( ! $id ) {
			return array();
		}
		$file = ESHKOLIT_DIR . '/data/streets/' . $id . '.json';
		return file_exists( $file ) ? (array) json_decode( file_get_contents( $file ), true ) : array();
	}

	public static function data_url() {
		return ESHKOLIT_URL . 'data/';
	}
}
