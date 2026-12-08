<?php
/**
 * Module: Hebrew-aware product search.
 *
 * WooCommerce searches for the exact text, so "השוקולד", "שוקולדים" or "בחלב" find nothing
 * when the product is called "שוקולד ..." or "חלב ...". This module expands each Hebrew search
 * word into the forms it could appear in, and matches any of them:
 *  - without prefix letters (ו ה ב ל מ ש כ, up to four: "וכשה…") — only when the word as typed finds nothing,
 *  - in its other number/state forms (שוקולדים → שוקולד, בירות → בירה, עוגיה → עוגיות, גבינה → גבינת),
 * Each form must appear at the start of a word, so "ביר" finds "בירה" but not "דביר".
 * Products whose title contains the word exactly as typed are listed first.
 * Works for the shop search, the product search block and the Store API (block checkout/search).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Search {

	const PREFIXES = 'והבלמשכ';
	const MIN_STEM = 3;

	public static function init() {
		// Shop search, product search block, WP_Query with "s".
		add_filter( 'posts_search', array( __CLASS__, 'search_sql' ), 20, 2 );
		add_filter( 'posts_search_orderby', array( __CLASS__, 'orderby_sql' ), 20, 2 );
		// Store API (block themes, product collection search): WooCommerce uses its own "search" query var
		// and adds "title LIKE %text% (OR sku LIKE %text%)" in posts_clauses at priority 10.
		add_filter( 'posts_clauses', array( __CLASS__, 'store_api_clauses' ), 20, 2 );
	}

	/**
	 * Every form a Hebrew word could be looking for. Non-Hebrew words come back unchanged.
	 *
	 * @return string[]
	 */
	public static function variants( $word, $strip_prefixes = true ) {
		$word = self::clean( $word );
		if ( ! preg_match( '/\p{Hebrew}/u', $word ) || mb_strlen( $word ) < 2 ) {
			return array( $word );
		}

		// 1. The word itself, and the word with 1–3 prefix letters removed.
		$bases = array( $word );
		$w     = $word;
		for ( $i = 0; $strip_prefixes && $i < 4; $i++ ) {
			$first = mb_substr( $w, 0, 1 );
			if ( false === mb_strpos( self::PREFIXES, $first ) || mb_strlen( $w ) - 1 < self::MIN_STEM ) {
				break;
			}
			$w       = mb_substr( $w, 1 );
			$bases[] = $w;
		}

		// 2. For each base, the other number/state forms (not just a cut-off stem, which matches too much):
		//    שוקולדים → שוקולד · בירות → בירה/בירת · עוגיה → עוגיות/עוגית · גבינת → גבינה/גבינות.
		$rules = array(
			'ים' => array( '' ),
			'ות' => array( 'ה', 'ת' ),
			'ה'  => array( 'ות', 'ת' ),
			'ת'  => array( 'ה', 'ות' ),
		);
		$out   = array();
		foreach ( $bases as $b ) {
			$out[] = $b;
			foreach ( $rules as $suffix => $replacements ) {
				$len = mb_strlen( $suffix );
				if ( mb_substr( $b, -$len ) !== $suffix || mb_strlen( $b ) - $len < self::MIN_STEM - ( '' === $replacements[0] ? 0 : 1 ) ) {
					continue;
				}
				$stem = mb_substr( $b, 0, -$len );
				foreach ( $replacements as $r ) {
					$out[] = $stem . $r;
				}
				break; // "ות" also ends in "ת": use the longest ending only
			}
		}

		// Final letters: a stem that now ends the word should also match the non-final form mid-word, and vice versa.
		$final = array(
			'ך' => 'כ',
			'ם' => 'מ',
			'ן' => 'נ',
			'ף' => 'פ',
			'ץ' => 'צ',
		);
		$to_final = array_flip( $final );
		foreach ( $out as $v ) {
			$last = mb_substr( $v, -1 );
			if ( isset( $final[ $last ] ) ) {          // מיץ → מיצ (as in "מיצים")
				$out[] = mb_substr( $v, 0, -1 ) . $final[ $last ];
			} elseif ( isset( $to_final[ $last ] ) ) { // מיצ (from "מיצים") → מיץ
				$out[] = mb_substr( $v, 0, -1 ) . $to_final[ $last ];
			}
		}

		$out = array_values( array_unique( array_filter( $out, fn( $v ) => mb_strlen( $v ) >= 2 ) ) );
		/**
		 * Lets synonyms or brand spellings be added: eshkolit_search_variants( $variants, $word ).
		 */
		return apply_filters( 'eshkolit_search_variants', $out, $word );
	}

	/** Remove niqqud, geresh/gershayim and quotes, so "צ'יפס" and "ציפס" match the same way. */
	public static function clean( $s ) {
		$s = preg_replace( '/[\x{0591}-\x{05C7}]/u', '', (string) $s ); // niqqud and cantillation
		$s = str_replace( array( '"', "'", '״', '׳', '`' ), '', $s );
		return trim( $s );
	}

	private static function is_product_search( $query ) {
		if ( ! $query instanceof WP_Query || '' === (string) $query->get( 's' ) ) {
			return false;
		}
		$pt = $query->get( 'post_type' );
		return 'product' === $pt || ( is_array( $pt ) && in_array( 'product', $pt, true ) );
	}

	/** Words to search for, as WordPress split them. */
	private static function terms( $query ) {
		$terms = (array) $query->get( 'search_terms' );
		if ( ! $terms ) {
			$terms = preg_split( '/\s+/u', trim( (string) $query->get( 's' ) ) );
		}
		return array_values( array_filter( array_map( array( __CLASS__, 'clean' ), $terms ), 'strlen' ) );
	}

	/**
	 * Replace WordPress's search condition for product searches that contain Hebrew:
	 * every word must match (as WordPress does), but each word may match any of its forms.
	 */
	public static function search_sql( $search, $query ) {
		if ( ! self::is_product_search( $query ) || ! preg_match( '/\p{Hebrew}/u', (string) $query->get( 's' ) ) ) {
			return $search;
		}
		global $wpdb;
		$terms = self::terms( $query );
		if ( ! $terms ) {
			return $search;
		}

		// Pass 1: the words with their endings varied. Pass 2 (only if pass 1 finds nothing): also without prefix letters.
		$sql = self::condition( $terms, false );
		$hit = $wpdb->get_var( "SELECT 1 FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' {$sql} LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built with prepare() in condition(); runs inside the search query filter.
		if ( ! $hit ) {
			$sql = self::condition( $terms, true );
		}
		if ( ! is_user_logged_in() ) {
			$sql .= " AND ({$wpdb->posts}.post_password = '')";
		}
		return $sql;
	}

	/** Replace the Store API's exact-text search condition with the Hebrew-aware one (SKU match kept). */
	public static function store_api_clauses( $args, $query ) {
		$typed = (string) $query->get( 'search' );
		if ( '' === $typed || ! preg_match( '/\p{Hebrew}/u', $typed ) || '' !== (string) $query->get( 's' ) ) {
			return $args;
		}
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $typed ) . '%';
		$wc   = function_exists( 'wc_product_sku_enabled' ) && wc_product_sku_enabled()
			? $wpdb->prepare( " AND ( $wpdb->posts.post_title LIKE %s OR wc_product_meta_lookup.sku LIKE %s ) ", $like, $like )
			: $wpdb->prepare( " AND $wpdb->posts.post_title LIKE %s ", $like );
		if ( false === strpos( $args['where'], $wc ) ) {
			return $args; // WooCommerce changed its query; leave it alone rather than guess.
		}
		$terms = array_values( array_filter( array_map( array( __CLASS__, 'clean' ), preg_split( '/\s+/u', $typed ) ), 'strlen' ) );
		// Titles only, like WooCommerce's own Store API search.
		$cond = self::condition( $terms, false, array( 'post_title' ) );
		$hit  = $wpdb->get_var( "SELECT 1 FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' {$cond} LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built with prepare() in condition().
		if ( ! $hit ) {
			$cond = self::condition( $terms, true, array( 'post_title' ) );
		}
		$mine = false !== strpos( $wc, 'wc_product_meta_lookup.sku' )
			? ' AND ( (1=1 ' . $cond . ') OR ' . $wpdb->prepare( 'wc_product_meta_lookup.sku LIKE %s', $like ) . ' ) '
			: $cond;
		$args['where'] = str_replace( $wc, $mine, $args['where'] );
		return $args;
	}

	/** " AND (word1 forms) AND (word2 forms)" — each form matched at the start of a word in title, excerpt or content. */
	private static function condition( $terms, $strip_prefixes, $columns = array( 'post_title', 'post_excerpt', 'post_content' ) ) {
		global $wpdb;
		$columns = array_values( array_intersect( (array) $columns, array( 'post_title', 'post_excerpt', 'post_content' ) ) ); // fixed column names only
		$and     = array();
		foreach ( $terms as $term ) {
			$or = array();
			// The word as typed matches anywhere, exactly like WooCommerce, so results are never fewer than before.
			foreach ( $columns as $col ) {
				$or[] = $wpdb->prepare( "{$wpdb->posts}.{$col} LIKE %s", '%' . $wpdb->esc_like( $term ) . '%' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $col comes from a fixed whitelist.
			}
			// Generated forms must start a word, so "בירה" finds "בירה" but not "דבירה".
			foreach ( array_slice( self::variants( $term, $strip_prefixes ), 1 ) as $v ) {
				$start = $wpdb->esc_like( $v ) . '%';
				$mid   = '% ' . $wpdb->esc_like( $v ) . '%';
				foreach ( $columns as $col ) {
					$or[] = $wpdb->prepare( "{$wpdb->posts}.{$col} LIKE %s OR {$wpdb->posts}.{$col} LIKE %s", $start, $mid ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $col comes from a fixed whitelist.
				}
			}
			$and[] = '(' . implode( ' OR ', $or ) . ')';
		}
		return ' AND (' . implode( ' AND ', $and ) . ')';
	}

	/** Exact title matches first, then title matches of any form, then everything else. */
	public static function orderby_sql( $orderby, $query ) {
		if ( ! self::is_product_search( $query ) || ! preg_match( '/\p{Hebrew}/u', (string) $query->get( 's' ) ) ) {
			return $orderby;
		}
		global $wpdb;
		$typed = self::clean( $query->get( 's' ) );
		$cases = array( $wpdb->prepare( "WHEN {$wpdb->posts}.post_title LIKE %s THEN 0", '%' . $wpdb->esc_like( $typed ) . '%' ) );
		foreach ( self::terms( $query ) as $term ) {
			foreach ( self::variants( $term ) as $v ) {
				$cases[] = $wpdb->prepare( "WHEN {$wpdb->posts}.post_title LIKE %s THEN 1", '%' . $wpdb->esc_like( $v ) . '%' );
			}
		}
		return '(CASE ' . implode( ' ', $cases ) . ' ELSE 2 END), ' . ( $orderby ? $orderby : "{$wpdb->posts}.post_title ASC" );
	}
}
