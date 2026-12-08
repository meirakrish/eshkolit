<?php
/**
 * Module: Israeli store checklist.
 * Scans the store's settings and lists what is missing for selling in Israel, each with a link to fix it.
 * Read-only: it never changes anything by itself.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Checklist {

	const PASS = 'pass';
	const WARN = 'warn';
	const FAIL = 'fail';

	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_setup' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'mail_failed' ) );
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'mail_sent' ) );
	}

	/** Remember the last email problem and the last success, to tell store owners when mail does not leave the site. */
	public static function mail_failed( $err ) {
		$msg = ( $err instanceof WP_Error ) ? $err->get_error_message() : '';
		update_option( 'eshkolit_mail_fail', array( 'time' => time(), 'msg' => mb_substr( wp_strip_all_tags( $msg ), 0, 160 ) ), false );
	}

	public static function mail_sent() {
		update_option( 'eshkolit_mail_ok', time(), false );
	}

	private static function mail_item() {
		$label = __( 'Store emails are being sent', 'eshkolit' );
		$fix   = admin_url( 'plugin-install.php?s=smtp&tab=search&type=term' );
		$fail  = get_option( 'eshkolit_mail_fail' );
		$ok    = (int) get_option( 'eshkolit_mail_ok', 0 );
		$ft    = is_array( $fail ) ? (int) $fail['time'] : 0;
		if ( $ft && $ft > $ok && $ft > time() - 14 * DAY_IN_SECONDS ) {
			return self::item( 'basics', $label, self::FAIL, sprintf( /* translators: %s: error text */ __( 'The last email could not be sent (%s). Customers may not receive order confirmations. An SMTP plugin usually fixes this.', 'eshkolit' ), $fail['msg'] ? $fail['msg'] : '?' ), $fix );
		}
		if ( $ok ) {
			return self::item( 'basics', $label, self::PASS, '', $fix );
		}
		return self::item( 'basics', $label, self::WARN, __( 'No email has been sent from this site yet, so it is not known whether email works. Place a test order and check that you receive the confirmation.', 'eshkolit' ), $fix );
	}

	public static function dashboard_setup() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'eshkolit_checklist',
			__( 'Eshkolit — Israeli store checklist', 'eshkolit' ),
			array( __CLASS__, 'dashboard_widget' )
		);
		wp_enqueue_style( 'eshkolit-admin', ESHKOLIT_URL . 'assets/css/admin.css', array(), ESHKOLIT_VERSION );
	}

	/** Short version for the WordPress dashboard: the summary and the items that need attention. */
	public static function dashboard_widget() {
		$checks = self::checks();
		$count  = array( self::PASS => 0, self::WARN => 0, self::FAIL => 0 );
		foreach ( $checks as $ch ) {
			$count[ $ch['status'] ]++;
		}
		self::summary( $count );

		// Must-fix first, then recommended.
		$todo = array_merge(
			array_values( array_filter( $checks, fn( $x ) => self::FAIL === $x['status'] ) ),
			array_values( array_filter( $checks, fn( $x ) => self::WARN === $x['status'] ) )
		);
		if ( ! $todo ) {
			echo '<p>' . esc_html__( 'All checks passed. Your store is ready for Israeli customers.', 'eshkolit' ) . '</p>';
		} else {
			$show = array_slice( $todo, 0, 5 );
			echo '<ul class="ilc-checks ilc-checks-compact">';
			foreach ( $show as $ch ) {
				self::row( $ch );
			}
			echo '</ul>';
			if ( count( $todo ) > count( $show ) ) {
				/* translators: %d: number of further items */
				echo '<p class="ilc-more">' . esc_html( sprintf( __( 'And %d more.', 'eshkolit' ), count( $todo ) - count( $show ) ) ) . '</p>';
			}
		}
		echo '<p><a href="' . esc_url( Eshkolit_Settings::url( 'checklist' ) ) . '">' . esc_html__( 'See the full checklist', 'eshkolit' ) . ' &larr;</a></p>';
	}

	private static function summary( $count ) {
		printf(
			'<p class="ilc-summary"><span class="ilc-pill is-pass">%1$s %2$d</span> <span class="ilc-pill is-warn">%3$s %4$d</span> <span class="ilc-pill is-fail">%5$s %6$d</span></p>',
			esc_html__( 'OK', 'eshkolit' ),
			(int) $count[ self::PASS ],
			esc_html__( 'Recommended', 'eshkolit' ),
			(int) $count[ self::WARN ],
			esc_html__( 'Must fix', 'eshkolit' ),
			(int) $count[ self::FAIL ]
		);
	}

	private static function row( $ch ) {
		$icons = array(
			self::PASS => '✔',
			self::WARN => '!',
			self::FAIL => '✖',
		);
		echo '<li class="ilc-check is-' . esc_attr( $ch['status'] ) . '">';
		echo '<span class="ilc-check-icon" aria-hidden="true">' . esc_html( $icons[ $ch['status'] ] ) . '</span>';
		echo '<div class="ilc-check-body"><strong>' . esc_html( $ch['label'] ) . '</strong>';
		if ( $ch['detail'] ) {
			echo '<span class="ilc-check-detail">' . esc_html( $ch['detail'] ) . '</span>';
		}
		echo '</div>';
		if ( self::PASS !== $ch['status'] && $ch['fix_url'] ) {
			echo '<a class="button button-small" href="' . esc_url( $ch['fix_url'] ) . '">' . esc_html__( 'Fix', 'eshkolit' ) . '</a>';
		}
		echo '</li>';
	}

	/** @return array[] Each: group, label, status, detail, fix_url */
	public static function checks() {
		$c = array();

		/* ---------- Store basics ---------- */
		$base = WC()->countries->get_base_country();
		$c[]  = self::item(
			'basics',
			__( 'Store country is Israel', 'eshkolit' ),
			'IL' === $base ? self::PASS : self::FAIL,
			'IL' === $base ? '' : sprintf( /* translators: %s: country code */ __( 'The store address is set to %s.', 'eshkolit' ), $base ),
			admin_url( 'admin.php?page=wc-settings&tab=general' )
		);

		$cur = get_woocommerce_currency();
		$c[] = self::item(
			'basics',
			__( 'Currency is the shekel (₪)', 'eshkolit' ),
			'ILS' === $cur ? self::PASS : self::FAIL,
			'ILS' === $cur ? '' : sprintf( /* translators: %s: currency code */ __( 'The store currency is %s.', 'eshkolit' ), $cur ),
			admin_url( 'admin.php?page=wc-settings&tab=general' )
		);

		$locale = get_locale();
		$c[]    = self::item(
			'basics',
			__( 'Site language is Hebrew', 'eshkolit' ),
			0 === strpos( $locale, 'he' ) ? self::PASS : self::WARN,
			0 === strpos( $locale, 'he' ) ? '' : __( 'Customers will see WordPress and WooCommerce texts in another language.', 'eshkolit' ),
			admin_url( 'options-general.php' )
		);

		$sells_il = self::sells_to_israel();
		$c[]      = self::item(
			'basics',
			__( 'The store sells to Israel', 'eshkolit' ),
			$sells_il ? self::PASS : self::FAIL,
			$sells_il ? '' : __( 'Israel is not in the list of countries you sell to.', 'eshkolit' ),
			admin_url( 'admin.php?page=wc-settings&tab=general' )
		);

		$addr_ok = '' !== trim( (string) get_option( 'woocommerce_store_address' ) ) && '' !== trim( (string) get_option( 'woocommerce_store_city' ) );
		$c[]     = self::item(
			'basics',
			__( 'Business address is filled in', 'eshkolit' ),
			$addr_ok ? self::PASS : self::WARN,
			$addr_ok ? '' : __( 'Consumer law requires the business name, address and contact details to be shown to customers.', 'eshkolit' ),
			admin_url( 'admin.php?page=wc-settings&tab=general' )
		);

		/* ---------- Prices and VAT ---------- */
		if ( wc_tax_enabled() ) {
			$incl = 'yes' === get_option( 'woocommerce_prices_include_tax' ) && 'incl' === get_option( 'woocommerce_tax_display_shop' );
			$c[]  = self::item(
				'prices',
				__( 'Prices are shown including VAT', 'eshkolit' ),
				$incl ? self::PASS : self::FAIL,
				$incl ? '' : __( 'In Israel, prices shown to consumers must include VAT.', 'eshkolit' ),
				admin_url( 'admin.php?page=wc-settings&tab=tax' )
			);
			$c[] = self::vat_rate_check();
		} else {
			$c[] = self::item(
				'prices',
				__( 'Prices are shown including VAT', 'eshkolit' ),
				self::PASS,
				__( 'WooCommerce taxes are off, so the prices you enter are the final prices. Make sure they include VAT.', 'eshkolit' ),
				''
			);
		}

		/* ---------- Checkout ---------- */
		$zone = self::israel_shipping();
		$c[]  = self::item(
			'checkout',
			__( 'Shipping is set up for Israel', 'eshkolit' ),
			$zone ? self::PASS : self::FAIL,
			$zone ? '' : __( 'No shipping zone with an active method covers Israel, so customers cannot complete an order.', 'eshkolit' ),
			admin_url( 'admin.php?page=wc-settings&tab=shipping' )
		);

		$gateways = array_filter( WC()->payment_gateways()->payment_gateways(), fn( $g ) => 'yes' === $g->enabled );
		$c[]      = self::item(
			'checkout',
			__( 'At least one payment method is on', 'eshkolit' ),
			$gateways ? self::PASS : self::FAIL,
			$gateways ? implode( ', ', array_map( fn( $g ) => wp_strip_all_tags( $g->get_title() ), $gateways ) ) : __( 'Customers have no way to pay.', 'eshkolit' ),
			admin_url( 'admin.php?page=wc-settings&tab=checkout' )
		);

		$https = 0 === strpos( home_url(), 'https://' );
		$c[]   = self::item(
			'checkout',
			__( 'The site uses HTTPS', 'eshkolit' ),
			$https ? self::PASS : self::FAIL,
			$https ? '' : __( 'Without HTTPS, browsers warn customers and payment providers will not work. (Fine on a local test site.)', 'eshkolit' ),
			admin_url( 'options-general.php' )
		);

		foreach ( array( 'address' => __( 'Israeli addresses module is on', 'eshkolit' ), 'phone' => __( 'Israeli phone check module is on', 'eshkolit' ) ) as $key => $label ) {
			$on  = Eshkolit_Modules::enabled( $key );
			$c[] = self::item( 'checkout', $label, $on ? self::PASS : self::WARN, '', Eshkolit_Settings::url() );
		}

		/* ---------- Legal pages ---------- */
		$terms = self::published_page( (int) get_option( 'woocommerce_terms_page_id' ) );
		$c[]   = self::item(
			'legal',
			__( 'Terms and conditions page', 'eshkolit' ),
			$terms ? self::PASS : self::FAIL,
			$terms ? '' : __( 'No published terms page is set in WooCommerce.', 'eshkolit' ),
			admin_url( 'admin.php?page=wc-settings&tab=advanced' )
		);

		$privacy = self::published_page( (int) get_option( 'wp_page_for_privacy_policy' ) );
		$c[]     = self::item(
			'legal',
			__( 'Privacy policy page', 'eshkolit' ),
			$privacy ? self::PASS : self::FAIL,
			$privacy ? '' : __( 'Israeli privacy law (Amendment 13) requires telling customers what personal data you collect and why.', 'eshkolit' ),
			admin_url( 'options-privacy.php' )
		);

		$c[] = self::page_item(
			__( 'Accessibility statement', 'eshkolit' ),
			self::find_page( array( 'הצהרת נגישות', 'נגישות', 'accessibility' ) ),
			__( 'Most Israeli businesses with a website must publish an accessibility statement. No page with that name was found.', 'eshkolit' ),
			admin_url( 'post-new.php?post_type=page' )
		);

		$c[] = self::page_item(
			__( 'Cancellation and returns policy', 'eshkolit' ),
			self::find_page( array( 'ביטול עסקה', 'מדיניות ביטול', 'החזרות', 'cancellation', 'returns', 'refund' ) ),
			__( 'Customers have a legal right to cancel online purchases; explain how on a dedicated page. No page with that name was found.', 'eshkolit' ),
			admin_url( 'post-new.php?post_type=page' )
		);

		$c[] = self::cookie_item();
		$c[] = self::a11y_tool_item();
		$c[] = self::mail_item();

		return $c;
	}

	/** An accessibility toolbar or plugin: looked for in the active plugins and in the home page scripts. */
	private static function a11y_tool_item() {
		$label = __( 'Accessibility tool', 'eshkolit' );
		$fix   = admin_url( 'plugin-install.php?s=accessibility&tab=search&type=term' );
		$found = array();
		$plugs = (array) get_option( 'active_plugins', array() );
		foreach ( $plugs as $p ) {
			if ( preg_match( '#accessib|a11y|nagish|userway|equalweb|one-click-accessibility|pojo-accessibility#i', (string) $p ) ) {
				$found[ $p ] = dirname( $p );
			}
		}
		$html = self::home_html();
		if ( null !== $html ) {
			$widgets = array(
				'userway.org'      => 'UserWay',
				'acsbapp.com'      => 'accessiBe',
				'accessibe.com'    => 'accessiBe',
				'equalweb.com'     => 'EqualWeb',
				'nagich.co.il'     => 'Nagich',
				'enable.co.il'     => 'Enable',
				'ilifeaccess'      => 'iLife',
				'pojo-accessibility' => 'Pojo Accessibility',
			);
			foreach ( $widgets as $needle => $name ) {
				if ( false !== stripos( $html, $needle ) ) {
					$found[ $name ] = $name;
				}
			}
		}
		if ( $found ) {
			return self::item( 'legal', $label, self::PASS, implode( ', ', array_values( $found ) ), $fix );
		}
		return self::item(
			'legal',
			$label,
			self::WARN,
			__( 'No accessibility tool found. A statement page is required, and a toolbar can help visitors, but it does not replace an accessible site.', 'eshkolit' ),
			$fix
		);
	}

	/** Tracking scripts on the home page, and whether anything asks visitors before they run. */
	private static function cookie_item() {
		$label = __( 'Cookie consent', 'eshkolit' );
		$link  = Eshkolit_Settings::url( 'cookies' );
		$html  = self::home_html();
		if ( null === $html ) {
			return self::item( 'legal', $label, self::PASS, '', $link );
		}
		$trackers = array(
			'googletagmanager.com' => 'Google Tag Manager',
			'google-analytics.com' => 'Google Analytics',
			'gtag/js'              => 'Google Analytics',
			'connect.facebook.net' => 'Meta Pixel',
			'analytics.tiktok.com' => 'TikTok Pixel',
			'static.hotjar.com'    => 'Hotjar',
			'clarity.ms'           => 'Microsoft Clarity',
			'snap.licdn.com'       => 'LinkedIn Insight',
		);
		$found = array();
		foreach ( $trackers as $needle => $name ) {
			if ( false !== stripos( $html, $needle ) ) {
				$found[ $name ] = $name;
			}
		}
		if ( ! $found ) {
			return self::item( 'legal', $label, self::PASS, '', $link );
		}
		$tools = Eshkolit_Modules::enabled( 'cookies' ) || (bool) preg_match( '/cookiebot|cookieyes|complianz|cookie-law-info|cookie-notice|cookie_notice|ilpramco|atr-cookie|onetrust|iubenda|ilc-ck/i', $html );
		if ( $tools ) {
			return self::item( 'legal', $label, self::PASS, '', $link );
		}
		return self::item(
			'legal',
			$label,
			self::WARN,
			sprintf(
				/* translators: %s: list of tools */
				__( 'The site loads tracking tools (%s) but no cookie consent tool was found. Under the Israeli privacy law, visitors should be told and asked before they are tracked. Turn on the cookie consent module, or use another consent plugin.', 'eshkolit' ),
				implode( ', ', $found )
			),
			$link
		);
	}

	/**
	 * The standard tax rate for Israel must be the current VAT rate (18% since 1.1.2025).
	 * If the rate ever changes, update it here or with the "eshkolit_vat_rate" filter.
	 */
	private static function vat_rate_check() {
		$expected = (float) apply_filters( 'eshkolit_vat_rate', 18 );
		$label    = sprintf( /* translators: %s: VAT rate, e.g. 18 */ __( 'VAT rate for Israel is %s%%', 'eshkolit' ), wc_format_localized_decimal( $expected ) );
		$fix      = admin_url( 'admin.php?page=wc-settings&tab=tax&section=standard' );
		$rates    = WC_Tax::find_rates(
			array(
				'country'   => 'IL',
				'state'     => '',
				'postcode'  => '',
				'city'      => '',
				'tax_class' => '',
			)
		);
		if ( ! $rates ) {
			return self::item( 'prices', $label, self::FAIL, __( 'Taxes are on, but there is no standard tax rate for Israel, so no VAT is calculated.', 'eshkolit' ), $fix );
		}
		$total = 0.0;
		foreach ( $rates as $r ) {
			$total += (float) $r['rate'];
		}
		if ( abs( $total - $expected ) > 0.001 ) {
			/* translators: %s: the tax rate currently set */
			return self::item( 'prices', $label, self::FAIL, sprintf( __( 'The standard tax rate for Israel is set to %s%%.', 'eshkolit' ), wc_format_localized_decimal( $total ) ), $fix );
		}
		return self::item( 'prices', $label, self::PASS, '', $fix );
	}

	private static function item( $group, $label, $status, $detail, $fix_url ) {
		return compact( 'group', 'label', 'status', 'detail', 'fix_url' );
	}

	private static function sells_to_israel() {
		$mode = get_option( 'woocommerce_allowed_countries', 'all' );
		if ( 'specific' === $mode ) {
			return in_array( 'IL', (array) get_option( 'woocommerce_specific_allowed_countries', array() ), true );
		}
		if ( 'all_except' === $mode ) {
			return ! in_array( 'IL', (array) get_option( 'woocommerce_all_except_countries', array() ), true );
		}
		return true;
	}

	private static function israel_shipping() {
		foreach ( WC_Shipping_Zones::get_zones() as $z ) {
			$zone      = new WC_Shipping_Zone( $z['id'] );
			$covers_il = false;
			foreach ( $zone->get_zone_locations() as $loc ) {
				if ( ( 'country' === $loc->type && 'IL' === $loc->code )
					|| ( 'state' === $loc->type && 0 === strpos( (string) $loc->code, 'IL:' ) )
					|| ( 'continent' === $loc->type && 'AS' === $loc->code ) ) {
					$covers_il = true;
				}
			}
			if ( $covers_il && array_filter( $zone->get_shipping_methods( true ) ) ) {
				return true;
			}
		}
		// "Locations not covered by your other zones".
		$rest = new WC_Shipping_Zone( 0 );
		return (bool) array_filter( $rest->get_shipping_methods( true ) );
	}

	private static function published_page( $id ) {
		return $id && 'publish' === get_post_status( $id );
	}

	/** ID of the first published page whose title contains one of the words, or 0. */
	private static function find_page( $words ) {
		foreach ( $words as $w ) {
			$found = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					's'              => $w,
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			foreach ( $found as $id ) {
				if ( false !== mb_stripos( get_the_title( $id ), $w ) ) {
					return (int) $id;
				}
			}
		}
		return 0;
	}

	/** The home page as visitors see it (menus, footer, widgets). null when it cannot be fetched. */
	private static function home_html() {
		static $html = false;
		if ( false !== $html ) {
			return $html;
		}
		$cached = get_transient( 'eshkolit_home_html' );
		if ( false !== $cached ) {
			$html = '' === $cached ? null : $cached;
			return $html;
		}
		$res  = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 8,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		$html = ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) ? wp_remote_retrieve_body( $res ) : null;
		set_transient( 'eshkolit_home_html', null === $html ? '' : $html, 60 );
		return $html;
	}

	/**
	 * Is a link to this page shown on the site's home page (menu, footer, widget)?
	 * true / false, or null when the home page could not be checked.
	 */
	private static function is_linked( $page_id ) {
		$html = self::home_html();
		if ( null === $html ) {
			return null;
		}
		$url  = get_permalink( $page_id );
		$path = wp_parse_url( $url, PHP_URL_PATH );
		$html = html_entity_decode( $html );
		$opts = array_filter( array( rtrim( $url, '/' ), $path && '/' !== $path ? rtrim( $path, '/' ) : '', '?page_id=' . $page_id ) );
		foreach ( $opts as $o ) {
			if ( preg_match( '/href\s*=\s*["\'][^"\']*' . preg_quote( $o, '/' ) . '\/?(?:["\'#?&])/u', $html ) ) {
				return true;
			}
		}
		return false;
	}

	/** PASS / WARN item for a legal page: it must exist and be linked from the site. */
	private static function page_item( $label, $page_id, $missing_msg, $link ) {
		if ( ! $page_id ) {
			return self::item( 'legal', $label, self::WARN, $missing_msg, $link );
		}
		if ( false === self::is_linked( $page_id ) ) {
			return self::item(
				'legal',
				$label,
				self::WARN,
				sprintf(
					/* translators: %s: page title */
					__( 'The page "%s" exists, but no link to it was found on the home page. Add it to the menu or the footer so customers can reach it.', 'eshkolit' ),
					get_the_title( $page_id )
				),
				admin_url( 'nav-menus.php' )
			);
		}
		return self::item( 'legal', $label, self::PASS, '', get_edit_post_link( $page_id, 'raw' ) );
	}

	/* ---------- screen ---------- */

	public static function render() {
		$GLOBALS['hide_save_button'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce core flag. // nothing to save on this screen

		$checks = self::checks();
		$count  = array( self::PASS => 0, self::WARN => 0, self::FAIL => 0 );
		foreach ( $checks as $ch ) {
			$count[ $ch['status'] ]++;
		}
		$groups = array(
			'basics'   => __( 'Store basics', 'eshkolit' ),
			'prices'   => __( 'Prices and VAT', 'eshkolit' ),
			'checkout' => __( 'Checkout', 'eshkolit' ),
			'legal'    => __( 'Legal pages', 'eshkolit' ),
		);
		echo '<h2>' . esc_html__( 'Israeli store checklist', 'eshkolit' ) . '</h2>';
		self::summary( $count );
		echo '<p class="description">' . esc_html__( 'This list is a practical guide, not legal advice. For legal requirements, check with a lawyer or accountant.', 'eshkolit' ) . '</p>';

		foreach ( $groups as $g => $title ) {
			$in = array_filter( $checks, fn( $x ) => $x['group'] === $g );
			if ( ! $in ) {
				continue;
			}
			echo '<h3 class="ilc-group">' . esc_html( $title ) . '</h3><ul class="ilc-checks">';
			foreach ( $in as $ch ) {
				self::row( $ch );
			}
			echo '</ul>';
		}
	}
}
