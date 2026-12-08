<?php
/**
 * Plugin Name: Eshkolit
 * Plugin URI: https://eshkolit.com
 * Description: WooCommerce for Israeli stores: Israeli city and street autocomplete at checkout (official data.gov.il list, with common spellings like ת"א corrected), Israeli ID number field with check-digit validation, and Israeli phone validation and formatting.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: eshkolit
 * Domain Path: /languages
 * Author: Eshkolit
 * Author URI: https://eshkolit.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ESHKOLIT_VERSION', '1.0.0' );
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

/**
 * My account: no dashboard or downloads, and a separate "change password" page.
 */
add_filter(
	'woocommerce_get_query_vars',
	function ( $vars ) {
		$vars['eshkolit-password'] = 'change-password';
		return $vars;
	}
);

add_action(
	'init',
	function () {
		if ( '1' !== get_option( 'eshkolit_pw_endpoint' ) ) {
			flush_rewrite_rules( false );
			update_option( 'eshkolit_pw_endpoint', '1' );
		}
	},
	99
);

add_filter(
	'woocommerce_account_menu_items',
	function ( $items ) {
		unset( $items['dashboard'], $items['downloads'], $items['customer-logout'] );
		$out = array();
		foreach ( $items as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'edit-account' === $key ) {
				$out['eshkolit-password'] = 'החלפת סיסמה';
			}
		}
		return $out;
	},
	99
);

add_filter(
	'woocommerce_endpoint_eshkolit-password_title',
	function () {
		return 'החלפת סיסמה';
	}
);

add_action(
	'woocommerce_account_eshkolit-password_endpoint',
	function () {
		?>
		<form method="post" class="woocommerce-EditAccountForm ilc-pw-form">
			<p class="woocommerce-form-row form-row">
				<label for="eshkolit_pw_cur">סיסמה נוכחית&nbsp;<span class="required">*</span></label>
				<input type="password" class="woocommerce-Input input-text" name="eshkolit_pw_cur" id="eshkolit_pw_cur" autocomplete="current-password" required>
			</p>
			<p class="woocommerce-form-row form-row">
				<label for="eshkolit_pw_new">סיסמה חדשה (לפחות 8 תווים)&nbsp;<span class="required">*</span></label>
				<input type="password" class="woocommerce-Input input-text" name="eshkolit_pw_new" id="eshkolit_pw_new" autocomplete="new-password" minlength="8" required>
			</p>
			<p class="woocommerce-form-row form-row">
				<label for="eshkolit_pw_rep">אימות סיסמה חדשה&nbsp;<span class="required">*</span></label>
				<input type="password" class="woocommerce-Input input-text" name="eshkolit_pw_rep" id="eshkolit_pw_rep" autocomplete="new-password" minlength="8" required>
			</p>
			<?php wp_nonce_field( 'eshkolit_pw', 'eshkolit_pw_nonce' ); ?>
			<p><button type="submit" class="button" name="eshkolit_pw_save" value="1">שמירת סיסמה</button></p>
		</form>
		<?php
	}
);

add_action(
	'template_redirect',
	function () {
		if ( empty( $_POST['eshkolit_pw_save'] ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['eshkolit_pw_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['eshkolit_pw_nonce'] ) ), 'eshkolit_pw' ) ) {
			return;
		}
		$user = wp_get_current_user();
		$cur  = (string) wp_unslash( $_POST['eshkolit_pw_cur'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered.
		$new  = (string) wp_unslash( $_POST['eshkolit_pw_new'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered.
		$rep  = (string) wp_unslash( $_POST['eshkolit_pw_rep'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered.
		$err  = '';
		if ( ! wp_check_password( $cur, $user->user_pass, $user->ID ) ) {
			$err = 'הסיסמה הנוכחית שגויה.';
		} elseif ( strlen( $new ) < 8 ) {
			$err = 'הסיסמה החדשה חייבת להכיל לפחות 8 תווים.';
		} elseif ( $new !== $rep ) {
			$err = 'אימות הסיסמה אינו תואם לסיסמה החדשה.';
		}
		if ( '' !== $err ) {
			wc_add_notice( $err, 'error' );
			return;
		}
		wp_set_password( $new, $user->ID );
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true );
		wc_add_notice( 'הסיסמה עודכנה.' );
		wp_safe_redirect( wc_get_account_endpoint_url( 'eshkolit-password' ) );
		exit;
	},
	5
);

add_action(
	'template_redirect',
	function () {
		if ( ! is_user_logged_in() || ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		if ( is_wc_endpoint_url() || ! empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only checks whether a form was posted; nothing is read or saved.
			return;
		}
		wp_safe_redirect( wc_get_account_endpoint_url( 'orders' ) );
		exit;
	}
);

add_action(
	'wp_footer',
	function () {
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'edit-account' ) ) {
			return;
		}
		echo '<script>(function(){var p=document.getElementById("password_current");if(p){var f=p.closest("fieldset");if(f){f.remove();}}})();</script>';
	},
	99
);

/**
 * Header user icon: dropdown with "my account" and "log out".
 */
add_filter(
	'nav_menu_link_attributes',
	function ( $atts, $item ) {
		if ( in_array( 'ils-logout', (array) $item->classes, true ) && function_exists( 'wc_logout_url' ) ) {
			$atts['href'] = wc_logout_url( home_url( '/' ) );
		}
		return $atts;
	},
	10,
	2
);

add_filter(
	'wp_nav_menu_objects',
	function ( $items ) {
		if ( is_user_logged_in() ) {
			return $items;
		}
		return array_values(
			array_filter(
				$items,
				function ( $item ) {
					return ! array_intersect( array( 'ils-sub', 'ils-logout' ), (array) $item->classes );
				}
			)
		);
	}
);

/**
 * My account > addresses: one address by default (used for delivery and billing).
 * A checkbox turns on a separate billing address; both are shown only then.
 */
function eshkolit_addr_get( $uid, $type ) {
	$out = array();
	foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $f ) {
		$out[ $f ] = trim( (string) get_user_meta( $uid, $type . '_' . $f, true ) );
	}
	return $out;
}

function eshkolit_addr_empty( $a ) {
	return '' === trim( $a['address_1'] . $a['city'] . $a['postcode'] );
}

function eshkolit_separate_billing( $uid ) {
	$m = get_user_meta( $uid, 'eshkolit_separate_billing', true );
	if ( 'yes' === $m || 'no' === $m ) {
		return 'yes' === $m;
	}
	$b = eshkolit_addr_get( $uid, 'billing' );
	$s = eshkolit_addr_get( $uid, 'shipping' );
	return ! eshkolit_addr_empty( $b ) && ! eshkolit_addr_empty( $s ) && $b !== $s;
}

function eshkolit_addr_copy( $uid, $from, $to ) {
	foreach ( eshkolit_addr_get( $uid, $from ) as $k => $v ) {
		update_user_meta( $uid, $to . '_' . $k, $v );
	}
}

add_filter(
	'woocommerce_my_account_get_addresses',
	function ( $addrs, $uid ) {
		if ( eshkolit_separate_billing( $uid ) ) {
			return $addrs;
		}
		$shipping_empty = eshkolit_addr_empty( eshkolit_addr_get( $uid, 'shipping' ) );
		$billing_empty  = eshkolit_addr_empty( eshkolit_addr_get( $uid, 'billing' ) );
		if ( $shipping_empty && ! $billing_empty ) {
			unset( $addrs['shipping'] );
			$addrs['billing'] = 'כתובת למשלוח ולחיוב';
		} else {
			unset( $addrs['billing'] );
			if ( isset( $addrs['shipping'] ) ) {
				$addrs['shipping'] = 'כתובת למשלוח ולחיוב';
			}
		}
		return $addrs;
	},
	10,
	2
);

add_action(
	'woocommerce_customer_save_address',
	function ( $uid, $type ) {
		if ( 'shipping' === $type && 'no' === get_user_meta( $uid, 'eshkolit_separate_billing', true ) ) {
			eshkolit_addr_copy( $uid, 'shipping', 'billing' );
		}
	},
	10,
	2
);

add_action(
	'woocommerce_account_edit-address_endpoint',
	function ( $type ) {
		if ( ! empty( $type ) ) {
			return;
		}
		$sep = eshkolit_separate_billing( get_current_user_id() );
		?>
		<form method="post" class="ilc-addr-toggle">
			<label>
				<input type="checkbox" name="eshkolit_sep" value="1" <?php checked( $sep ); ?> onchange="this.form.submit()">
				<span>שימוש בכתובת נפרדת לחיוב</span>
			</label>
			<small>כברירת מחדל כתובת המשלוח משמשת גם לחיוב. ביטול הסימון יחליף את כתובת החיוב בכתובת המשלוח.</small>
			<?php wp_nonce_field( 'eshkolit_addr', 'eshkolit_addr_nonce' ); ?>
			<input type="hidden" name="eshkolit_addr_toggle" value="1">
			<noscript><button type="submit" class="button">עדכון</button></noscript>
		</form>
		<?php
	},
	5
);

add_action(
	'template_redirect',
	function () {
		if ( empty( $_POST['eshkolit_addr_toggle'] ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['eshkolit_addr_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['eshkolit_addr_nonce'] ) ), 'eshkolit_addr' ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! empty( $_POST['eshkolit_sep'] ) ) {
			update_user_meta( $uid, 'eshkolit_separate_billing', 'yes' );
		} else {
			update_user_meta( $uid, 'eshkolit_separate_billing', 'no' );
			if ( eshkolit_addr_empty( eshkolit_addr_get( $uid, 'shipping' ) ) && ! eshkolit_addr_empty( eshkolit_addr_get( $uid, 'billing' ) ) ) {
				eshkolit_addr_copy( $uid, 'billing', 'shipping' );
			} else {
				eshkolit_addr_copy( $uid, 'shipping', 'billing' );
			}
		}
		wp_safe_redirect( wc_get_endpoint_url( 'edit-address', '', wc_get_page_permalink( 'myaccount' ) ) );
		exit;
	},
	5
);


/* eshkolit_view_order_addr: single address card on view-order when billing == shipping */
add_action('wp_footer', function () {
	if ( ! function_exists('is_wc_endpoint_url') || ! is_wc_endpoint_url('view-order') ) return;
	?>
	<script>
	(function(){
		var s=document.querySelector('.woocommerce-customer-details .woocommerce-columns--addresses');
		if(!s) return;
		var b=s.querySelector('.woocommerce-column--billing-address'), h=s.querySelector('.woocommerce-column--shipping-address');
		if(!b||!h) return;
		var norm=function(el){var c=el.cloneNode(true);var t=c.querySelector('h2,h3');if(t)t.remove();
			c.querySelectorAll('.woocommerce-customer-details--phone,.woocommerce-customer-details--email').forEach(function(x){x.remove();});
			return c.textContent.replace(/\s+/g,' ').trim();};
		var contact=b.querySelectorAll('.woocommerce-customer-details--phone,.woocommerce-customer-details--email');
		if(norm(b)===norm(h)){
			var t=b.querySelector('h2,h3'); if(t) t.textContent='כתובת למשלוח ולחיוב';
			h.remove(); s.classList.add('ilc-single-addr');
		}
	})();
	</script>
	<?php
}, 50);
