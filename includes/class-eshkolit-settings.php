<?php
/**
 * Settings: WooCommerce → Settings → Eshkolit.
 * Sections: Modules (cards with on/off switches) · Addresses · ID number and phone.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Settings {

	const TAB = 'eshkolit';

	public static function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'tab' ), 50 );
		add_action( 'woocommerce_sections_' . self::TAB, array( __CLASS__, 'sections' ) );
		add_action( 'woocommerce_settings_tabs_' . self::TAB, array( __CLASS__, 'output' ) );
		add_action( 'woocommerce_update_options_' . self::TAB, array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'dismiss_pro_note' ) );
	}

	public static function tab( $tabs ) {
		$tabs[ self::TAB ] = __( 'Eshkolit', 'eshkolit' );
		return $tabs;
	}

	public static function url( $section = '' ) {
		return admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB . ( $section ? '&section=' . $section : '' ) );
	}

	private static function current() {
		global $current_section;
		return $current_section ? sanitize_key( $current_section ) : '';
	}

	public static function assets( $hook ) {
		if ( 'woocommerce_page_wc-settings' === $hook && isset( $_GET['tab'] ) && self::TAB === $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_enqueue_style( 'eshkolit-admin', ESHKOLIT_URL . 'assets/css/admin.css', array(), ESHKOLIT_VERSION );
		}
	}

	/* ---------- section links ---------- */

	public static function section_list() {
		$list = array( '' => __( 'Modules', 'eshkolit' ) );
		foreach ( Eshkolit_Modules::all() as $key => $m ) {
			if ( 'available' === $m['status'] && ! empty( $m['section'] ) && Eshkolit_Modules::enabled( $key ) ) {
				$list[ $m['section'] ] = $m['title'];
			}
		}
		return $list;
	}

	public static function sections() {
		$current = self::current();
		$links   = array();
		foreach ( self::section_list() as $id => $label ) {
			$links[] = sprintf(
				'<li><a href="%s" class="%s">%s</a></li>',
				esc_url( self::url( $id ) ),
				$current === $id ? 'current' : '',
				esc_html( $label )
			);
		}
		echo '<ul class="subsubsub">' . implode( ' | ', $links ) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		echo '<br class="clear" />';
	}

	/* ---------- settings per section ---------- */

	public static function fields( $section ) {
		if ( 'address' === $section ) {
			return array(
				array(
					'title' => __( 'Israeli addresses', 'eshkolit' ),
					'type'  => 'title',
					'desc'  => __( 'City and street suggestions at checkout, from the official data.gov.il list of localities and streets.', 'eshkolit' ),
					'id'    => 'eshkolit_address_section',
				),
				array(
					'title'   => __( 'City before street', 'eshkolit' ),
					'desc'    => __( 'Show the city field above the street field for Israeli addresses, so streets can be suggested for the chosen city', 'eshkolit' ),
					'id'      => 'eshkolit_city_first',
					'type'    => 'checkbox',
					'default' => 'yes',
				),
				array(
					'title'   => __( 'Fix city spellings', 'eshkolit' ),
					'desc'    => __( 'Save the official city name when the customer types a common variant (ת"א → תל אביב - יפו, פ"ת → פתח תקווה)', 'eshkolit' ),
					'id'      => 'eshkolit_normalize_city',
					'type'    => 'checkbox',
					'default' => 'yes',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'eshkolit_address_section',
				),
			);
		}
		if ( 'id' === $section ) {
			return array(
				array(
					'title' => __( 'Israeli ID number check', 'eshkolit' ),
					'type'  => 'title',
					'id'    => 'eshkolit_id_section',
				),
				array(
					'title'   => __( 'ID number field', 'eshkolit' ),
					'desc'    => __( 'Optional: customers may leave it empty, but if they fill it in it must be valid. Required: no order without a valid ID number.', 'eshkolit' ),
					'id'      => 'eshkolit_id_mode',
					'type'    => 'select',
					'default' => 'optional',
					'options' => array(
						'optional' => __( 'Optional', 'eshkolit' ),
						'required' => __( 'Required', 'eshkolit' ),
					),
				),
				array(
					'type' => 'sectionend',
					'id'   => 'eshkolit_id_section',
				),
			);
		}
		if ( 'shabbat' === $section ) {
			return Eshkolit_Shabbat::fields();
		}
		if ( 'cancel' === $section ) {
			return Eshkolit_Cancel::fields();
		}
		if ( 'manager' === $section ) {
			return Eshkolit_Manager::fields();
		}
		if ( 'slip' === $section ) {
			return Eshkolit_Slip::fields();
		}
		if ( 'cookies' === $section ) {
			return Eshkolit_Cookies::fields();
		}
		// Add-ons (Eshkolit Pro) supply the fields of their own sections.
		return apply_filters( 'eshkolit_settings_fields', array(), $section );
	}

	public static function output() {
		$section = self::current();
		if ( '' === $section ) {
			self::modules_page();
			return;
		}
		if ( 'checklist' === $section ) {
			if ( Eshkolit_Modules::enabled( 'checklist' ) ) {
				Eshkolit_Checklist::render();
			}
			return;
		}
		woocommerce_admin_fields( self::fields( $section ) );
		if ( 'shabbat' === $section && Eshkolit_Modules::enabled( 'shabbat' ) ) {
			Eshkolit_Shabbat::preview();
		}
	}

	public static function save() {
		// WooCommerce checks this token too; it is checked here as well so this method is safe on its own.
		check_admin_referer( 'woocommerce-settings' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$section = self::current();
		if ( '' !== $section ) {
			woocommerce_update_options( self::fields( $section ) );
			return;
		}
		// Modules page: one switch per available module.
		$posted = isset( $_POST['eshkolit_module'] ) ? array_map( 'sanitize_key', array_keys( (array) map_deep( wp_unslash( $_POST['eshkolit_module'] ), 'sanitize_text_field' ) ) ) : array();
		foreach ( Eshkolit_Modules::all() as $key => $m ) {
			if ( 'available' === $m['status'] && ! empty( $m['option'] ) ) {
				update_option( $m['option'], in_array( $key, $posted, true ) ? 'yes' : 'no' );
			}
		}
	}

	/* ---------- Pro note on the modules page ---------- */

	const PRO_NOTE_META = 'eshkolit_pro_note_dismissed';

	private static function show_pro_note() {
		return ! defined( 'ESHKOLIT_PRO_VERSION' ) && ! get_user_meta( get_current_user_id(), self::PRO_NOTE_META, true );
	}

	public static function dismiss_pro_note() {
		if ( ! isset( $_GET['eshkolit_dismiss_pro'] ) || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		check_admin_referer( 'eshkolit_dismiss_pro' );
		update_user_meta( get_current_user_id(), self::PRO_NOTE_META, '1' );
		wp_safe_redirect( self::url() );
		exit;
	}

	/* ---------- modules page ---------- */

	private static function modules_page() {
		$modules = Eshkolit_Modules::all();
		$groups  = array(
			'free'    => __( 'Included', 'eshkolit' ),
			'pro'     => 'Eshkolit Pro',
			'service' => __( 'Online service', 'eshkolit' ),
		);
		/* translators: %s: plugin version number */
		$version = sprintf( __( 'Version %s', 'eshkolit' ), ESHKOLIT_VERSION );
		echo '<h2>' . esc_html__( 'Eshkolit modules', 'eshkolit' ) . ' <span style="display:inline-block;margin:0 10px;padding:2px 10px;border-radius:12px;background:#e0e7ff;color:#1d2fa3;font-size:13px;font-weight:600;vertical-align:middle;">' . esc_html( $version ) . '</span></h2>';
		echo '<p>' . esc_html__( 'Turn each module on or off. Changes apply after you save.', 'eshkolit' ) . '</p>';
		if ( self::show_pro_note() ) {
			printf(
				'<div class="ilc-pro-note"><p>%1$s <a href="%2$s" target="_blank" rel="noopener">%3$s</a></p><a class="ilc-pro-note-x" href="%4$s" aria-label="%5$s">&times;</a></div>',
				esc_html__( 'Eshkolit Pro, a separate add-on, adds full address validation, Shabbat-aware delivery dates, privacy requests and more tabs in the store manager.', 'eshkolit' ),
				esc_url( 'https://eshkolit.com' ),
				esc_html__( 'Learn more', 'eshkolit' ),
				esc_url( wp_nonce_url( add_query_arg( 'eshkolit_dismiss_pro', '1', self::url() ), 'eshkolit_dismiss_pro' ) ),
				esc_attr__( 'Dismiss', 'eshkolit' )
			);
		}

		foreach ( $groups as $tier => $label ) {
			$in = array_filter( $modules, fn( $m ) => $m['tier'] === $tier );
			if ( ! $in ) {
				continue;
			}
			echo '<h3 class="ilc-group">' . esc_html( $label ) . '</h3><div class="ilc-cards">';
			foreach ( $in as $key => $m ) {
				$available = 'available' === $m['status'];
				$on        = $available && Eshkolit_Modules::enabled( $key );
				printf( '<div class="ilc-card%s">', $available ? '' : ' is-soon' );
				echo '<div class="ilc-card-head"><h4>' . esc_html( $m['title'] ) . '</h4>';
				if ( $available ) {
					printf(
						'<label class="ilc-switch"><input type="checkbox" name="eshkolit_module[%1$s]" value="1" %2$s aria-label="%3$s" /><span></span></label>',
						esc_attr( $key ),
						checked( $on, true, false ),
						esc_attr( $m['title'] )
					);
				} else {
					$badge = 'pro' === $m['tier'] ? 'Pro' : ( 'service' === $m['tier'] ? __( 'Service', 'eshkolit' ) : '' );
					echo '<span class="ilc-badges">';
					if ( $badge ) {
						echo '<span class="ilc-badge ilc-badge-pro">' . esc_html( $badge ) . '</span>';
					}
					echo '<span class="ilc-badge">' . esc_html__( 'Coming soon', 'eshkolit' ) . '</span></span>';
				}
				echo '</div><p>' . esc_html( $m['desc'] ) . '</p>';
				if ( $available && ! empty( $m['section'] ) ) {
					echo '<a class="ilc-card-link" href="' . esc_url( self::url( $m['section'] ) ) . '">' . esc_html__( 'Settings', 'eshkolit' ) . '</a>';
				}
				echo '</div>';
			}
			echo '</div>';
		}
	}
}
