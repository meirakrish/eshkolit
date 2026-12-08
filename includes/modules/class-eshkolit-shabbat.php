<?php
/**
 * Module: close ordering on Shabbat and holidays.
 *
 * From candle lighting (sunset minus 18/30/40 minutes, by city) until the end of Shabbat or the
 * holiday (sunset plus N minutes), the store does not take orders:
 *  - a banner tells customers when ordering reopens,
 *  - products cannot be added to the cart,
 *  - checkout is refused on the server (classic checkout and Store API), so hidden buttons can't be bypassed.
 * Shabbat and a holiday next to it are one closure ("Shabbat + Rosh Hashana" closes once, reopens once).
 * Sunset comes from PHP's own astronomical calculation for the store's city; holidays from data/holidays.json.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Shabbat {

	/** City => [lat, lng, minutes before sunset for candle lighting by local custom]. */
	public static function cities() {
		return array(
			'jerusalem'     => array( 'ירושלים', 31.778, 35.235, 40 ),
			'tel-aviv'      => array( 'תל אביב - יפו', 32.0853, 34.7818, 18 ),
			'haifa'         => array( 'חיפה', 32.794, 34.9896, 30 ),
			'beer-sheva'    => array( 'באר שבע', 31.2518, 34.7913, 18 ),
			'rishon'        => array( 'ראשון לציון', 31.973, 34.7925, 18 ),
			'petah-tikva'   => array( 'פתח תקווה', 32.0871, 34.8875, 18 ),
			'ashdod'        => array( 'אשדוד', 31.8044, 34.6553, 18 ),
			'netanya'       => array( 'נתניה', 32.3215, 34.8532, 18 ),
			'bnei-brak'     => array( 'בני ברק', 32.0807, 34.8338, 18 ),
			'holon'         => array( 'חולון', 32.0158, 34.7874, 18 ),
			'rehovot'       => array( 'רחובות', 31.8928, 34.8113, 18 ),
			'ashkelon'      => array( 'אשקלון', 31.6688, 34.5743, 18 ),
			'modiin'        => array( 'מודיעין-מכבים-רעות', 31.8969, 35.0095, 18 ),
			'beit-shemesh'  => array( 'בית שמש', 31.747, 34.9881, 18 ),
			'herzliya'      => array( 'הרצליה', 32.1663, 34.8433, 18 ),
			'kfar-saba'     => array( 'כפר סבא', 32.1782, 34.9076, 18 ),
			'hadera'        => array( 'חדרה', 32.434, 34.9196, 18 ),
			'afula'         => array( 'עפולה', 32.6078, 35.2897, 18 ),
			'nazareth'      => array( 'נצרת', 32.6996, 35.3035, 18 ),
			'tiberias'      => array( 'טבריה', 32.7922, 35.5312, 18 ),
			'safed'         => array( 'צפת', 32.9646, 35.496, 18 ),
			'kiryat-shmona' => array( 'קרית שמונה', 33.2075, 35.5697, 18 ),
			'eilat'         => array( 'אילת', 29.5577, 34.9519, 18 ),
		);
	}

	public static function init() {
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 50 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'cart_notice' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_block' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'store_api_block' ), 1 );
		add_action( 'wp_body_open', array( __CLASS__, 'banner' ) );
		add_action( 'wp_footer', array( __CLASS__, 'banner_fallback' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/* ---------- settings ---------- */

	public static function fields() {
		$options = array();
		foreach ( self::cities() as $key => $c ) {
			$options[ $key ] = $c[0];
		}
		return array(
			array(
				'title' => __( 'Closing on Shabbat and holidays', 'eshkolit' ),
				'type'  => 'title',
				'desc'  => __( 'From candle lighting until the end of Shabbat or the holiday, customers cannot add products to the cart or place orders, and a notice says when ordering reopens.', 'eshkolit' ),
				'id'    => 'eshkolit_shabbat_section',
			),
			array(
				'title'   => __( 'City for Shabbat times', 'eshkolit' ),
				'desc'    => __( 'The nearest city to your business. Sunset is calculated for its location.', 'eshkolit' ),
				'id'      => 'eshkolit_shabbat_city',
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'default' => 'tel-aviv',
				'options' => $options,
			),
			array(
				'title'             => __( 'Close before sunset (minutes)', 'eshkolit' ),
				'desc'              => __( 'Candle lighting. Leave empty for the city custom: Jerusalem 40, Haifa 30, elsewhere 18.', 'eshkolit' ),
				'id'                => 'eshkolit_shabbat_before',
				'type'              => 'number',
				'default'           => '',
				'custom_attributes' => array( 'min' => 0, 'max' => 120 ),
				'css'               => 'width:80px',
			),
			array(
				'title'             => __( 'Reopen after sunset (minutes)', 'eshkolit' ),
				'desc'              => __( 'End of Shabbat or the holiday. 40 minutes after sunset is a common, safe choice.', 'eshkolit' ),
				'id'                => 'eshkolit_shabbat_after',
				'type'              => 'number',
				'default'           => '40',
				'custom_attributes' => array( 'min' => 0, 'max' => 120 ),
				'css'               => 'width:80px',
			),
			array(
				'title'   => __( 'Close on holidays too', 'eshkolit' ),
				'desc'    => __( 'Rosh Hashana, Yom Kippur, Sukkot, Shemini Atzeret, Pesach (first and seventh day), Shavuot', 'eshkolit' ),
				'id'      => 'eshkolit_shabbat_holidays',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'eshkolit_shabbat_section',
			),
		);
	}

	/** Shown under the settings: the next closures, so the owner can check the times. */
	public static function preview() {
		$now  = self::now();
		$list = array();
		$t    = $now;
		for ( $i = 0; $i < 4; $i++ ) {
			$w = self::next_window( $t );
			if ( ! $w ) {
				break;
			}
			$list[] = $w;
			$t      = $w['to']->modify( '+1 minute' );
		}
		echo '<h3>' . esc_html__( 'Upcoming closures', 'eshkolit' ) . '</h3><ul class="ilc-checks">';
		foreach ( $list as $w ) {
			printf(
				'<li class="ilc-check is-pass"><div class="ilc-check-body"><strong>%s</strong><span class="ilc-check-detail">%s</span></div></li>',
				esc_html( $w['name'] ),
				esc_html( self::fmt( $w['from'] ) . ' — ' . self::fmt( $w['to'] ) )
			);
		}
		echo '</ul>';
	}

	/* ---------- times ---------- */

	private static function city() {
		$all = self::cities();
		$key = get_option( 'eshkolit_shabbat_city', 'tel-aviv' );
		return $all[ $key ] ?? $all['tel-aviv'];
	}

	/** "Now", which an admin can override for testing: ?eshkolit_now=2026-12-11T17:00 */
	public static function now() {
		$tz = wp_timezone();
		// phpcs:ignore WordPress.Security.NonceVerification -- read-only preview for store managers.
		if ( isset( $_GET['eshkolit_now'] ) && current_user_can( 'manage_woocommerce' ) ) {
			try {
				return new DateTimeImmutable( sanitize_text_field( wp_unslash( $_GET['eshkolit_now'] ) ), $tz ); // phpcs:ignore WordPress.Security.NonceVerification
			} catch ( Exception $e ) {
				unset( $e );
			}
		}
		return new DateTimeImmutable( 'now', $tz );
	}

	private static function sunset( DateTimeImmutable $day ) {
		$c    = self::city();
		$noon = $day->setTime( 12, 0 );
		$info = date_sun_info( $noon->getTimestamp(), $c[1], $c[2] );
		return ( new DateTimeImmutable( '@' . (int) $info['sunset'] ) )->setTimezone( wp_timezone() );
	}

	private static function before_minutes() {
		$v = get_option( 'eshkolit_shabbat_before', '' );
		return '' === $v || null === $v ? self::city()[3] : (int) $v;
	}

	private static function closed_day( DateTimeImmutable $d ) {
		if ( '6' === $d->format( 'w' ) ) {
			return true;
		}
		return 'yes' === get_option( 'eshkolit_shabbat_holidays', 'yes' ) && Eshkolit_Calendar::is_closed( $d );
	}

	private static function day_name( DateTimeImmutable $d ) {
		$h = Eshkolit_Calendar::holiday( $d );
		return ( $h && 'closed' === $h['t'] ) ? $h['n'] : 'שבת';
	}

	/**
	 * The closure that contains $at, or the next one after it.
	 *
	 * @return array{from: DateTimeImmutable, to: DateTimeImmutable, name: string}|null
	 */
	public static function next_window( DateTimeImmutable $at ) {
		$day = $at->setTime( 0, 0 )->modify( '-7 days' ); // far enough back to catch a run of closed days already in progress
		for ( $i = 0; $i < 40; $i++, $day = $day->modify( '+1 day' ) ) {
			if ( ! self::closed_day( $day ) || self::closed_day( $day->modify( '-1 day' ) ) ) {
				continue; // only the first day of a run of closed days
			}
			$last  = $day;
			$names = array( self::day_name( $day ) );
			while ( self::closed_day( $last->modify( '+1 day' ) ) ) {
				$last    = $last->modify( '+1 day' );
				$names[] = self::day_name( $last );
			}
			$from = self::sunset( $day->modify( '-1 day' ) )->modify( '-' . self::before_minutes() . ' minutes' );
			$to   = self::sunset( $last )->modify( '+' . (int) get_option( 'eshkolit_shabbat_after', 40 ) . ' minutes' );
			if ( $to > $at ) {
				return array(
					'from' => $from,
					'to'   => $to,
					'name' => implode( ' + ', array_values( array_unique( $names ) ) ),
				);
			}
		}
		return null;
	}

	/** @return array|null the closure in effect right now */
	public static function current() {
		static $cache = false;
		if ( false === $cache ) {
			$now   = self::now();
			$w     = self::next_window( $now );
			$cache = ( $w && $w['from'] <= $now && $now < $w['to'] ) ? $w : null;
		}
		return $cache;
	}

	private static function fmt( DateTimeImmutable $d ) {
		return Eshkolit_Calendar::day( $d ) . ' ' . $d->format( 'H:i' );
	}

	public static function message() {
		$w = self::current();
		if ( ! $w ) {
			return '';
		}
		/* translators: 1: Shabbat or holiday name, 2: day, date and time ordering reopens */
		return sprintf( __( 'The store is closed for %1$s. Ordering reopens on %2$s.', 'eshkolit' ), $w['name'], self::fmt( $w['to'] ) );
	}

	/* ---------- store behaviour ---------- */

	public static function purchasable( $purchasable ) {
		return self::current() ? false : $purchasable;
	}

	public static function cart_notice() {
		if ( self::current() ) {
			wc_add_notice( self::message(), 'error' );
		}
	}

	public static function classic_block( $data, $errors ) {
		if ( self::current() ) {
			$errors->add( 'eshkolit_closed', self::message() );
		}
	}

	public static function store_api_block() {
		if ( self::current() ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'eshkolit_closed', wp_kses( self::message(), array() ), 403 );
		}
	}

	private static $banner_done = false;

	public static function banner() {
		$msg = self::message();
		if ( ! $msg || self::$banner_done ) {
			return;
		}
		self::$banner_done = true;
		echo '<div class="ilc-closed-banner" role="status" dir="rtl">' . esc_html( $msg ) . '</div>';
	}

	/** Themes without wp_body_open still get the banner. */
	public static function banner_fallback() {
		self::banner();
	}

	public static function assets() {
		if ( self::current() ) {
			wp_enqueue_style( 'eshkolit-delivery', ESHKOLIT_URL . 'assets/css/delivery.css', array(), ESHKOLIT_VERSION );
		}
	}
}
