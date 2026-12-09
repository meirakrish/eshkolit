<?php
/**
 * Plugin Name: Eshkolit
 * Plugin URI: https://eshkolit.com
 * Description: WooCommerce for Israeli stores: Israeli city and street autocomplete at checkout (official data.gov.il list, with common spellings like ת"א corrected), Israeli ID number field with check-digit validation, and Israeli phone validation and formatting.
 * Version: 1.2.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: eshkolit
 * Domain Path: /languages
 * Author: Eshkolit
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ESHKOLIT_VERSION', '1.2.1' );
define( 'ESHKOLIT_FILE', __FILE__ );
define( 'ESHKOLIT_DIR', __DIR__ );
define( 'ESHKOLIT_URL', plugin_dir_url( __FILE__ ) );


require_once ESHKOLIT_DIR . '/includes/class-eshkolit-cities.php';
require_once ESHKOLIT_DIR . '/includes/class-eshkolit-validate.php';
require_once ESHKOLIT_DIR . '/includes/class-eshkolit-modules.php';
require_once ESHKOLIT_DIR . '/includes/class-eshkolit-settings.php';
require_once ESHKOLIT_DIR . '/includes/modules/class-eshkolit-address.php';
require_once ESHKOLIT_DIR . '/includes/modules/class-eshkolit-identity.php';
require_once ESHKOLIT_DIR . '/includes/modules/class-eshkolit-checklist.php';
require_once ESHKOLIT_DIR . '/includes/modules/class-eshkolit-search.php';
require_once ESHKOLIT_DIR . '/includes/class-eshkolit-calendar.php';
require_once ESHKOLIT_DIR . '/includes/modules/class-eshkolit-shabbat.php';
require_once ESHKOLIT_DIR . '/includes/modules/class-eshkolit-cancel.php';
require_once ESHKOLIT_DIR . '/includes/class-eshkolit-barcode.php';
require_once ESHKOLIT_DIR . '/includes/class-eshkolit-slip.php';
require_once ESHKOLIT_DIR . '/includes/modules/class-eshkolit-manager.php';
require_once ESHKOLIT_DIR . '/includes/modules/class-eshkolit-cookies.php';

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ESHKOLIT_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ESHKOLIT_FILE, true );
		}
	}
);

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'eshkolit', false, dirname( plugin_basename( ESHKOLIT_FILE ) ) . '/languages' );
	},
	-10 // before WooCommerce's own init (priority 0), where the block checkout field is registered
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		eshkolit_migrate();
		Eshkolit_Settings::init();
		if ( Eshkolit_Modules::enabled( 'address' ) ) {
			Eshkolit_Address::init();
		}
		if ( Eshkolit_Modules::enabled( 'phone' ) ) {
			Eshkolit_Identity::init_phone();
		}
		if ( Eshkolit_Modules::enabled( 'id_number' ) ) {
			Eshkolit_Identity::init_id();
		}
		if ( Eshkolit_Modules::enabled( 'checklist' ) ) {
			Eshkolit_Checklist::init();
		}
		if ( Eshkolit_Modules::enabled( 'hebrew_search' ) ) {
			Eshkolit_Search::init();
		}
		if ( Eshkolit_Modules::enabled( 'shabbat' ) ) {
			Eshkolit_Shabbat::init();
		}
		if ( Eshkolit_Modules::enabled( 'cancellations' ) ) {
			Eshkolit_Cancel::init();
		}
		if ( Eshkolit_Modules::enabled( 'delivery_note' ) || Eshkolit_Modules::enabled( 'admin' ) ) {
			Eshkolit_Slip::init( Eshkolit_Modules::enabled( 'delivery_note' ) );
		}
		if ( Eshkolit_Modules::enabled( 'admin' ) ) {
			Eshkolit_Manager::init();
		}
		if ( Eshkolit_Modules::enabled( 'cookies' ) ) {
			Eshkolit_Cookies::init();
		}
	}
);

/**
 * One-time settings upgrades.
 * v2: "ID number and phone" split into two modules.
 */
function eshkolit_migrate() {
	if ( (int) get_option( 'eshkolit_db_version', 1 ) >= 2 ) {
		return;
	}
	$old_id = get_option( 'eshkolit_id_field', null ); // none | optional | required
	if ( null !== $old_id ) {
		update_option( 'eshkolit_id_enabled', 'none' === $old_id ? 'no' : 'yes' );
		update_option( 'eshkolit_id_mode', 'required' === $old_id ? 'required' : 'optional' );
	}
	$old_phone = get_option( 'eshkolit_phone_validate', null );
	if ( null !== $old_phone ) {
		update_option( 'eshkolit_phone_enabled', 'no' === $old_phone ? 'no' : 'yes' );
	}
	foreach ( array( 'eshkolit_id_field', 'eshkolit_phone_validate', 'eshkolit_identity_enabled' ) as $gone ) {
		delete_option( $gone );
	}
	update_option( 'eshkolit_db_version', 2 );
}
