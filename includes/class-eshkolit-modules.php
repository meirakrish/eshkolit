<?php
/**
 * The list of Eshkolit modules: free ones in this plugin, Pro ones in the (future) Pro add-on.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Modules {

	/**
	 * key => [
	 *   title, desc,
	 *   tier:    free | pro | service,
	 *   status:  available | soon,
	 *   option:  option name that switches it on (available modules only),
 *   default: yes | no — whether it's on before the store owner saves anything,
	 *   section: settings section with its options (optional),
	 * ]
	 */
	public static function all() {
		$modules = array(
			'address'        => array(
				'title'   => __( 'Israeli addresses', 'eshkolit' ),
				'desc'    => __( 'City and street suggestions at checkout from the official list, with common spellings (ת"א, פ"ת) corrected.', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_address_enabled',
				'default' => 'yes',
				'section' => 'address',
			),
			'phone'          => array(
				'title'   => __( 'Israeli phone check', 'eshkolit' ),
				'desc'    => __( 'Checks Israeli phone numbers at checkout and saves them in one format (054-1234567, 03-1234567).', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_phone_enabled',
				'default' => 'yes',
			),
			'id_number'      => array(
				'title'   => __( 'Israeli ID number check', 'eshkolit' ),
				'desc'    => __( 'Adds an Israeli ID number field at checkout, optional or required, with check-digit validation.', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_id_enabled',
				'default' => 'no',
				'section' => 'id',
			),
			'checklist'      => array(
				'title'   => __( 'Israeli store checklist', 'eshkolit' ),
				'desc'    => __( 'Scans the store and lists what is missing for selling in Israel.', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_checklist_enabled',
				'default' => 'yes',
				'section' => 'checklist',
			),
			'shabbat'        => array(
				'title'   => __( 'Closing on Shabbat and holidays', 'eshkolit' ),
				'desc'    => __( 'No orders from candle lighting until the end of Shabbat or the holiday, with times for your city and a notice saying when ordering reopens.', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_shabbat_enabled',
				'default' => 'no',
				'section' => 'shabbat',
			),
			'admin'          => array(
				'title'   => __( 'Simple store manager', 'eshkolit' ),
				'desc'    => __( 'A clear Hebrew screen for daily work: prices, stock and featured products.', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_mgr_enabled',
				'default' => 'no',
				'section' => 'manager',
			),
			'delivery_note'  => array(
				'title'   => __( 'Delivery notes', 'eshkolit' ),
				'desc'    => __( 'A printable delivery note for packing orders, with three black-and-white layouts and an optional order barcode. Print it from the order screen or the orders list.', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_slip_enabled',
				'default' => 'yes',
				'section' => 'slip',
			),
			'cancellations'  => array(
				'title'   => __( 'Cancel transaction (ביטול עסקה)', 'eshkolit' ),
				'desc'    => __( 'A cancellation form under Israeli consumer law: cancellation window, fee calculation and a request log.', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_cancel_enabled',
				'default' => 'no',
				'section' => 'cancel',
			),
			'hebrew_search'  => array(
				'title'   => __( 'Hebrew product search', 'eshkolit' ),
				'desc'    => __( 'Product search that understands Hebrew prefixes and plurals: "השוקולד", "בחלב" and "עוגיה" find the right products.', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_search_enabled',
				'default' => 'yes',
			),
			'cookies'        => array(
				'title'   => __( 'Cookie consent', 'eshkolit' ),
				'desc'    => __( 'A cookie banner with a real choice. Analytics and marketing code runs only after the visitor agrees; Google Consent Mode is supported.', 'eshkolit' ),
				'tier'    => 'free',
				'status'  => 'available',
				'option'  => 'eshkolit_cookies_enabled',
				'default' => 'no',
				'section' => 'cookies',
			),
		);
		/**
		 * Lets the Pro add-on mark its modules as available.
		 */
		return apply_filters( 'eshkolit_modules', $modules );
	}

	/**
	 * Which modules exist and how they are switched on — without any translated text, so it can be
	 * used early (plugins_loaded), before translations are loaded. Calling __() that early makes
	 * WordPress give up on the plugin's translations for the rest of the request.
	 */
	public static function switches() {
		return apply_filters(
			'eshkolit_module_switches',
			array(
				'address'   => array( 'option' => 'eshkolit_address_enabled', 'default' => 'yes' ),
				'phone'     => array( 'option' => 'eshkolit_phone_enabled', 'default' => 'yes' ),
				'id_number' => array( 'option' => 'eshkolit_id_enabled', 'default' => 'no' ),
				'checklist' => array( 'option' => 'eshkolit_checklist_enabled', 'default' => 'yes' ),
				'hebrew_search' => array( 'option' => 'eshkolit_search_enabled', 'default' => 'yes' ),
				'shabbat'        => array( 'option' => 'eshkolit_shabbat_enabled', 'default' => 'no' ),
				'cancellations'  => array( 'option' => 'eshkolit_cancel_enabled', 'default' => 'no' ),
				'delivery_note'  => array( 'option' => 'eshkolit_slip_enabled', 'default' => 'yes' ),
				'admin'          => array( 'option' => 'eshkolit_mgr_enabled', 'default' => 'no' ),
				'cookies'        => array( 'option' => 'eshkolit_cookies_enabled', 'default' => 'no' ),
			)
		);
	}

	public static function enabled( $key ) {
		$sw = self::switches();
		if ( empty( $sw[ $key ] ) ) {
			return false;
		}
		return 'yes' === get_option( $sw[ $key ]['option'], $sw[ $key ]['default'] );
	}
}
