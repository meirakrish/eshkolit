<?php
/**
 * Module: cookie consent for Israeli stores (Privacy Protection Law, Amendment 13).
 *  - A banner with equal "accept all" / "reject non-essential" buttons and a preferences panel.
 *  - Analytics and marketing code is loaded only after the visitor agrees (paste it in the settings).
 *  - Tells Google (Consent Mode v2) and the WP Consent API what the visitor chose.
 *  - A small button and a shortcode [eshkolit_cookie_settings] let visitors change their mind.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Cookies {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'consent_mode_default' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_shortcode( 'eshkolit_cookie_settings', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer_link' ), 5 );
		add_filter( 'wp_get_consent_type', array( __CLASS__, 'consent_type' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_eshkolit_cookie_analytics', array( __CLASS__, 'raw_code' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_eshkolit_cookie_marketing', array( __CLASS__, 'raw_code' ), 10, 3 );
	}

	/* ---------- settings ---------- */

	public static function fields() {
		return array(
			array(
				'title' => __( 'Cookie consent', 'eshkolit' ),
				'type'  => 'title',
				'desc'  => __( 'A cookie banner for Israeli stores. Visitors choose what to allow, and your analytics and marketing code runs only after they agree.', 'eshkolit' ),
				'id'    => 'eshkolit_cookie_section',
			),
			array(
				'title'    => __( 'Banner text', 'eshkolit' ),
				'desc'     => __( 'Leave empty to use the default text. A link to your privacy policy is added automatically.', 'eshkolit' ),
				'id'       => 'eshkolit_cookie_text',
				'type'     => 'textarea',
				'css'      => 'min-width:400px;height:70px',
				'default'  => '',
				'desc_tip' => false,
			),
			array(
				'title'    => __( 'Analytics code', 'eshkolit' ),
				'desc'     => __( 'Paste your analytics snippet here (for example Google Analytics). It is loaded only after the visitor allows statistics. Do not also add it elsewhere on the site.', 'eshkolit' ),
				'id'       => 'eshkolit_cookie_analytics',
				'type'     => 'textarea',
				'css'      => 'min-width:400px;height:110px;font-family:monospace;direction:ltr',
				'default'  => '',
				'desc_tip' => false,
			),
			array(
				'title'    => __( 'Marketing code', 'eshkolit' ),
				'desc'     => __( 'Snippets for ads and social pixels (for example Meta, TikTok). Loaded only after the visitor allows marketing.', 'eshkolit' ),
				'id'       => 'eshkolit_cookie_marketing',
				'type'     => 'textarea',
				'css'      => 'min-width:400px;height:110px;font-family:monospace;direction:ltr',
				'default'  => '',
				'desc_tip' => false,
			),
			array(
				'title'   => __( 'Google Consent Mode', 'eshkolit' ),
				'desc'    => __( 'Tell Google tags what the visitor chose (Consent Mode v2). Needed if you use Google Tag Manager or Google Ads.', 'eshkolit' ),
				'id'      => 'eshkolit_cookie_gcm',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'   => __( 'Where visitors can change their choice', 'eshkolit' ),
				'desc'    => __( 'A visitor can always reopen the choices. You can also place the shortcode [eshkolit_cookie_settings], or a menu link to #ilc-cookies, wherever you like.', 'eshkolit' ),
				'id'      => 'eshkolit_cookie_reopen',
				'type'    => 'select',
				'default' => 'link',
				'options' => array(
					'link'   => __( 'A link at the bottom of every page', 'eshkolit' ),
					'button' => __( 'A small floating button', 'eshkolit' ),
					'none'   => __( 'Nowhere, I will place it myself', 'eshkolit' ),
				),
			),
			array(
				'title'             => __( 'Remember the choice (days)', 'eshkolit' ),
				'id'                => 'eshkolit_cookie_days',
				'type'              => 'number',
				'default'           => '180',
				'custom_attributes' => array(
					'min' => '1',
					'max' => '365',
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'eshkolit_cookie_section',
			),
		);
	}

	/** Keep script tags in the code boxes, but only when a user who may add scripts saves them. */
	public static function raw_code( $value, $option, $raw_value ) {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return is_string( $raw_value ) ? trim( wp_unslash( $raw_value ) ) : '';
		}
		return get_option( $option['id'], '' );
	}

	/* ---------- front end ---------- */

	public static function default_text() {
		return __( 'We use necessary cookies to run the site. Statistics and marketing cookies are used only if you agree. You can change your choice at any time.', 'eshkolit' );
	}

	public static function consent_mode_default() {
		if ( 'no' === get_option( 'eshkolit_cookie_gcm', 'yes' ) ) {
			return;
		}
		echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('consent','default',{ad_storage:'denied',analytics_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',wait_for_update:500});</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public static function consent_type() {
		return 'optin';
	}

	public static function assets() {
		if ( is_admin() ) {
			return;
		}
		wp_enqueue_style( 'eshkolit-cookies', ESHKOLIT_URL . 'assets/css/cookies.css', array(), ESHKOLIT_VERSION );
		wp_enqueue_script( 'eshkolit-cookies', ESHKOLIT_URL . 'assets/js/cookies.js', array(), ESHKOLIT_VERSION, true );
		$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
		$text    = trim( (string) get_option( 'eshkolit_cookie_text', '' ) );
		wp_localize_script(
			'eshkolit-cookies',
			'ESHKOLIT_COOKIES',
			array(
				'days'      => max( 1, (int) get_option( 'eshkolit_cookie_days', 180 ) ),
				'version'   => 1,
				'gcm'       => 'no' !== get_option( 'eshkolit_cookie_gcm', 'yes' ),
				'badge'     => 'button' === self::reopen_mode(),
				'text'      => '' !== $text ? $text : self::default_text(),
				'privacy'   => $privacy && 'publish' === get_post_status( $privacy ) ? get_permalink( $privacy ) : '',
				'analytics' => (string) get_option( 'eshkolit_cookie_analytics', '' ),
				'marketing' => (string) get_option( 'eshkolit_cookie_marketing', '' ),
				'i18n'      => array(
					'title'     => __( 'Cookies on this site', 'eshkolit' ),
					'acceptAll' => __( 'Accept all', 'eshkolit' ),
					'rejectAll' => __( 'Reject non-essential', 'eshkolit' ),
					'custom'    => __( 'Customize', 'eshkolit' ),
					'save'      => __( 'Save my choice', 'eshkolit' ),
					'privacy'   => __( 'Privacy policy', 'eshkolit' ),
					'necessary' => __( 'Necessary', 'eshkolit' ),
					'necDesc'   => __( 'Needed for the cart, checkout and login. Always on.', 'eshkolit' ),
					'stats'     => __( 'Statistics', 'eshkolit' ),
					'statsDesc' => __( 'Help us understand how the site is used.', 'eshkolit' ),
					'marketing' => __( 'Marketing', 'eshkolit' ),
					'mktDesc'   => __( 'Ads and social media measurement.', 'eshkolit' ),
					'settings'  => __( 'Cookie settings', 'eshkolit' ),
				),
			)
		);
	}

	/** link | button | none. Stores that had the old on/off switch keep what they chose. */
	private static function reopen_mode() {
		$v = get_option( 'eshkolit_cookie_reopen', '' );
		if ( in_array( $v, array( 'link', 'button', 'none' ), true ) ) {
			return $v;
		}
		return 'no' === get_option( 'eshkolit_cookie_badge', 'yes' ) ? 'none' : 'link';
	}

	public static function footer_link() {
		if ( 'link' !== self::reopen_mode() ) {
			return;
		}
		echo '<div class="ilc-ck-footerlink"><a href="#ilc-cookies" class="ilc-open-cookies">' . esc_html__( 'Cookie settings', 'eshkolit' ) . '</a></div>';
	}

	public static function shortcode() {
		return '<a href="#ilc-cookies" class="ilc-open-cookies">' . esc_html__( 'Cookie settings', 'eshkolit' ) . '</a>';
	}
}
