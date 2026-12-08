<?php
/**
 * Module: Israeli address autocomplete.
 *  - City and street suggestions (classic checkout, block checkout, My Account → Addresses).
 *  - City field before the street field for Israel.
 *  - Saves the official city name when a known variant was typed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Address {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );

		if ( 'yes' === get_option( 'eshkolit_city_first', 'yes' ) ) {
			add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'city_first' ) );
		}

		if ( 'yes' === get_option( 'eshkolit_normalize_city', 'yes' ) ) {
			// Classic checkout.
			add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'normalize_posted' ) );
			// Block checkout (Store API).
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'normalize_order' ), 10, 1 );
			// My Account → Addresses.
			add_filter( 'woocommerce_process_myaccount_field_billing_city', array( __CLASS__, 'normalize_myaccount_billing' ) );
			add_filter( 'woocommerce_process_myaccount_field_shipping_city', array( __CLASS__, 'normalize_myaccount_shipping' ) );
		}
	}

	public static function assets() {
		if ( ! ( is_checkout() || is_wc_endpoint_url( 'edit-address' ) ) ) {
			return;
		}
		wp_enqueue_style( 'eshkolit-address', ESHKOLIT_URL . 'assets/css/address-autocomplete.css', array(), ESHKOLIT_VERSION );
		wp_enqueue_script( 'eshkolit-address', ESHKOLIT_URL . 'assets/js/address-autocomplete.js', array(), ESHKOLIT_VERSION, true );
		wp_localize_script(
			'eshkolit-address',
			'eshkolitAddress',
			array(
				'dataUrl'        => Eshkolit_Cities::data_url(),
				// Changes whenever the data is rebuilt, so browsers never mix old and new data files.
				'version'        => ESHKOLIT_VERSION . '-' . (int) ( file_exists( ESHKOLIT_DIR . '/data/cities.json' ) ? filemtime( ESHKOLIT_DIR . '/data/cities.json' ) : 0 ),
				'defaultCountry' => WC()->countries->get_base_country(),
				'i18n'           => array(
					'noCity'   => __( 'No matching city', 'eshkolit' ),
					'noStreet' => __( 'No matching street in this city', 'eshkolit' ),
					'pickCity' => __( 'Choose a city first to get street suggestions', 'eshkolit' ),
				),
			)
		);
	}

	/** Israel: city above street (WooCommerce's default puts it below). */
	public static function city_first( $locale ) {
		// Both checkouts read "priority" (the block checkout turns it into its own order index),
		// but their default numbers differ, so set both fields: city 45, street right after it.
		$locale['IL']['city']['priority']      = 45;
		$locale['IL']['address_1']['priority'] = 46;
		return $locale;
	}

	public static function fix( $city ) {
		$official = Eshkolit_Cities::official( $city );
		return $official ? $official : $city;
	}

	public static function normalize_posted( $data ) {
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( ( $data[ "{$type}_country" ] ?? '' ) === 'IL' && ! empty( $data[ "{$type}_city" ] ) ) {
				$data[ "{$type}_city" ] = self::fix( $data[ "{$type}_city" ] );
			}
		}
		return $data;
	}

	/** @param WC_Order $order */
	public static function normalize_order( $order ) {
		$changed = false;
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( 'IL' !== $order->{"get_{$type}_country"}() ) {
				continue;
			}
			$city  = $order->{"get_{$type}_city"}();
			$fixed = self::fix( $city );
			if ( $fixed !== $city ) {
				$order->{"set_{$type}_city"}( $fixed );
				$changed = true;
			}
		}
		if ( $changed ) {
			$order->save();
		}
	}

	public static function normalize_myaccount_billing( $value ) {
		return ( sanitize_text_field( wp_unslash( $_POST['billing_country'] ?? '' ) ) === 'IL' ) ? self::fix( $value ) : $value; // phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce verifies the form nonce.
	}

	public static function normalize_myaccount_shipping( $value ) {
		return ( sanitize_text_field( wp_unslash( $_POST['shipping_country'] ?? '' ) ) === 'IL' ) ? self::fix( $value ) : $value; // phpcs:ignore WordPress.Security.NonceVerification
	}
}
