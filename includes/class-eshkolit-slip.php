<?php
/**
 * The printable delivery note (packing slip): three black-and-white layouts and a few switches.
 * Prices are never shown on it.
 *
 * @package Eshkolit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Slip {

	/**
	 * @param bool $buttons Add the print buttons to the WooCommerce order screens (the Delivery notes module).
	 *                      The print page itself also serves the store manager, so it is always registered.
	 */
	public static function init( $buttons ) {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 1 );
		if ( $buttons ) {
			add_filter( 'woocommerce_admin_order_actions', array( __CLASS__, 'list_action' ), 10, 2 );
			add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		}
	}

	/** Address of the delivery note for an order, with its security token. */
	public static function url( $order_id ) {
		return add_query_arg(
			array(
				'eshkolit_slip' => (int) $order_id,
				'n'             => wp_create_nonce( 'eshkolit_slip_' . (int) $order_id ),
			),
			home_url( '/' )
		);
	}

	/** ?eshkolit_slip=ORDER_ID&n=TOKEN */
	public static function handle() {
		if ( empty( $_GET['eshkolit_slip'] ) ) {
			return;
		}
		$id = absint( $_GET['eshkolit_slip'] );
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['n'] ?? '' ) ), 'eshkolit_slip_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'eshkolit' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $id );
		if ( ! $order instanceof WC_Order ) {
			wp_die( esc_html__( 'Not found.', 'eshkolit' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		self::render( $order, self::data( $order ) );
		exit;
	}

	/** What the slip shows: no prices. */
	public static function data( $o ) {
		$items = array();
		foreach ( $o->get_items() as $item ) {
			$product = $item->get_product();
			$items[] = array(
				'name' => $item->get_name(),
				'sku'  => $product ? (string) $product->get_sku() : '',
				'qty'  => (int) $item->get_quantity(),
			);
		}
		$address = $o->get_formatted_shipping_address();
		if ( ! $address ) {
			$address = $o->get_formatted_billing_address();
		}
		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", wp_strip_all_tags( preg_replace( '#<br\s*/?>#i', "\n", (string) $address ) ) ) ) ) );
		$name  = trim( $o->get_formatted_shipping_full_name() );
		if ( '' === $name ) {
			$name = trim( $o->get_formatted_billing_full_name() );
		}
		$phone = (string) $o->get_shipping_phone();
		if ( '' === $phone ) {
			$phone = (string) $o->get_billing_phone();
		}
		return array(
			'name'    => $name,
			'address' => $lines,
			'phone'   => $phone,
			'method'  => $o->get_shipping_method(),
			'note'    => $o->get_customer_note(),
			'items'   => $items,
		);
	}

	/* ---------- print buttons in WooCommerce ---------- */

	/** A button in the Actions column of the orders list. */
	public static function list_action( $actions, $order ) {
		$actions['eshkolit-print'] = array(
			'url'    => self::url( $order->get_id() ),
			'name'   => __( 'Print', 'eshkolit' ),
			'action' => 'eshkolit-print',
		);
		return $actions;
	}

	private static function order_screens() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		return $screens;
	}

	/** A box on the order screen with the print button. */
	public static function metabox() {
		add_meta_box( 'eshkolit_slip', __( 'Delivery note', 'eshkolit' ), array( __CLASS__, 'metabox_box' ), self::order_screens(), 'side', 'default' );
	}

	public static function metabox_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		echo '<p><a class="button eshkolit-print" href="' . esc_url( self::url( $order->get_id() ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Print delivery note', 'eshkolit' ) . '</a></p>';
	}

	/** Script and style for the orders list and the order screen only. */
	public static function admin_assets() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array_merge( self::order_screens(), array( 'edit-shop_order' ) ), true ) ) {
			return;
		}
		wp_enqueue_style( 'eshkolit-slip-admin', ESHKOLIT_URL . 'assets/css/slip-admin.css', array(), ESHKOLIT_VERSION );
		wp_enqueue_script( 'eshkolit-slip-print', ESHKOLIT_URL . 'assets/js/slip-print.js', array(), ESHKOLIT_VERSION, true );
	}

	/** Layout keys and their labels. */
	public static function layouts() {
		return array(
			'ledger' => __( 'Clean ledger', 'eshkolit' ),
			'band'   => __( 'Black band', 'eshkolit' ),
			'label'  => __( 'Slip with address label', 'eshkolit' ),
		);
	}

	/** Settings, shown in the store manager section of the Eshkolit settings. */
	public static function fields() {
		return array(
			array(
				'title' => __( 'Delivery note', 'eshkolit' ),
				'type'  => 'title',
				'desc'  => __( 'The printable slip for packing an order. It never shows prices.', 'eshkolit' ),
				'id'    => 'eshkolit_slip_section',
			),
			array(
				'title'   => __( 'Layout', 'eshkolit' ),
				'id'      => 'eshkolit_slip_layout',
				'type'    => 'select',
				'default' => 'label',
				'options' => self::layouts(),
			),
			array(
				'title'         => __( 'Show on the delivery note', 'eshkolit' ),
				'desc'          => __( 'Product SKU', 'eshkolit' ),
				'id'            => 'eshkolit_slip_sku',
				'type'          => 'checkbox',
				'default'       => 'yes',
				'checkboxgroup' => 'start',
			),
			array(
				'desc'          => __( 'Note from the customer', 'eshkolit' ),
				'id'            => 'eshkolit_slip_note',
				'type'          => 'checkbox',
				'default'       => 'yes',
				'checkboxgroup' => '',
			),
			array(
				'desc'          => __( 'Store logo (the logo set in your theme)', 'eshkolit' ),
				'id'            => 'eshkolit_slip_logo',
				'type'          => 'checkbox',
				'default'       => 'no',
				'checkboxgroup' => '',
			),
			array(
				'desc'          => __( 'Order number as a barcode (for a barcode scanner)', 'eshkolit' ),
				'id'            => 'eshkolit_slip_barcode',
				'type'          => 'checkbox',
				'default'       => 'no',
				'checkboxgroup' => 'end',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'eshkolit_slip_section',
			),
		);
	}

	private static function on( $key, $default ) {
		return 'yes' === get_option( 'eshkolit_slip_' . $key, $default );
	}

	private static function layout() {
		$layout = get_option( 'eshkolit_slip_layout', 'label' );
		return isset( self::layouts()[ $layout ] ) ? $layout : 'label';
	}

	private static function logo_url() {
		$id = (int) get_theme_mod( 'custom_logo' );
		return $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
	}

	private static function css() {
		return '
@page{size:A4;margin:0}
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{margin:0;background:#fff;color:#111;font:15px/1.5 Arial,Helvetica,sans-serif}
.es-page{width:210mm;min-height:296mm;margin:0 auto;padding:13mm;display:flex;flex-direction:column;gap:14px}
.es-head{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;padding-bottom:12px;border-bottom:3px solid #111}
.es-id{display:flex;align-items:center;gap:14px}
.es-logo{display:block;max-height:52px;max-width:140px;filter:grayscale(1)}
.es-kind,.es-lbl{font-size:13px;font-weight:700;color:#444}
.es-head h1{margin:2px 0 0;font-size:26px;line-height:1.1;font-weight:800}
.es-ord{text-align:left}
.es-num{font-size:44px;font-weight:800;line-height:1;direction:ltr}
.es-ord .es-bc{display:block;margin-top:6px}
.es-meta{display:flex;gap:24px;font-size:14px;color:#333}
.es-cards{display:flex;gap:14px}
.es-card{flex:1;border:1px solid #111;border-radius:6px;padding:12px 14px}
.es-card h2{margin:0 0 6px;font-size:13px;color:#444}
.es-name{font-size:19px;font-weight:700}
.es-ltr{direction:ltr;unicode-bidi:isolate}
.es-note{border:1px solid #111;background:#f0f0f0;border-radius:6px;padding:10px 14px}
table{width:100%;border-collapse:collapse}
th{font-size:13px;color:#444;text-align:start;padding:6px;border-bottom:2px solid #111}
td{padding:9px 6px;border-bottom:1px solid #bbb;vertical-align:middle}
.c{width:34px}
.ck{display:block;width:18px;height:18px;border:2px solid #111;border-radius:4px}
.q{width:64px;text-align:center;font-size:20px;font-weight:700}
th.q{font-size:13px;color:#444}
.n{font-size:16px}
.sku{font-size:12px;color:#444;direction:ltr;text-align:right}
.es-sign{margin-top:auto;display:flex;gap:16px;font-size:13px;color:#333}
.es-sign div{flex:1;border-top:1px solid #111;padding-top:6px}
.es-band{padding-top:0}
.es-band .es-head{margin:0 -13mm;padding:10mm 13mm;background:#111;color:#fff;border:0;align-items:center}
.es-band .es-kind{color:#fff}
.es-band .es-logo{background:#fff;padding:6px;border-radius:6px}
.es-band .es-ord{background:#fff;color:#111;border-radius:10px;padding:8px 18px;text-align:center}
.es-band .es-ord .es-bc{margin:6px auto 0}
.es-band .es-card{background:#f0f0f0;border-color:#f0f0f0}
.es-band th{background:#111;color:#fff;border:0;padding:8px 10px}
.es-label .es-head{border-bottom-width:2px}
.es-cut{margin-top:auto;display:flex;align-items:center;gap:12px;font-size:13px;font-weight:700;color:#444}
.es-cut:before,.es-cut:after{content:"";flex:1;border-top:2px dashed #777}
.es-tag{border:3px solid #111;border-radius:12px;padding:22px 26px;display:flex;gap:24px;min-height:62mm}
.es-to{flex:1;display:flex;flex-direction:column;gap:6px}
.es-to-name{font-size:34px;font-weight:800;line-height:1.1}
.es-to-addr{font-size:24px;line-height:1.3}
.es-to-phone{margin-top:auto;font-size:22px;font-weight:700;direction:ltr;text-align:right}
.es-side{width:190px;border-right:2px solid #111;padding-right:22px;display:flex;flex-direction:column;justify-content:space-between;gap:8px}
.es-side .es-num{font-size:36px;text-align:right}
.es-side .es-bc{display:block;margin-top:6px}
.es-from{font-size:13px;color:#444}
.es-tools{text-align:center;padding:14px}
@media print{.es-tools{display:none}.es-page{min-height:0;height:296mm}}
';
	}

	/**
	 * Prints the whole page.
	 *
	 * @param WC_Order $o Order.
	 * @param array    $d Order details (see Eshkolit_Manager::order_detail()).
	 */
	public static function render( $o, $d ) {
		$layout   = self::layout();
		$store    = get_bloginfo( 'name' );
		$number   = (string) $o->get_order_number();
		$title    = sprintf( /* translators: %s: order number */ __( 'Delivery note #%s', 'eshkolit' ), $number );
		$created  = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : time();
		$show_sku = self::on( 'sku', 'yes' );
		$show_note = self::on( 'note', 'yes' ) && '' !== trim( (string) $d['note'] );
		$logo     = self::on( 'logo', 'no' ) ? self::logo_url() : '';
		$units    = 0;
		foreach ( $d['items'] as $it ) {
			$units += (int) $it['qty'];
		}
		$barcode = '';
		if ( self::on( 'barcode', 'no' ) ) {
			$code    = Eshkolit_Barcode::clean( $number );
			$barcode = Eshkolit_Barcode::svg( '' !== $code ? $code : (string) $o->get_id(), 34, 2 );
		}

		echo '<!DOCTYPE html><html lang="he" dir="rtl"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( $title ) . '</title>';
		wp_register_style( 'eshkolit-slip', false, array(), ESHKOLIT_VERSION );
		wp_add_inline_style( 'eshkolit-slip', self::css() );
		wp_print_styles( 'eshkolit-slip' );
		echo '</head><body><div class="es-page es-' . esc_attr( $layout ) . '">';

		// Header.
		echo '<div class="es-head"><div class="es-id">';
		if ( '' !== $logo ) {
			echo '<img class="es-logo" src="' . esc_url( $logo ) . '" alt="">';
		}
		echo '<div><div class="es-kind">' . esc_html__( 'Delivery note', 'eshkolit' ) . '</div><h1>' . esc_html( $store ) . '</h1></div></div>';
		echo '<div class="es-ord"><div class="es-lbl">' . esc_html__( 'Order', 'eshkolit' ) . '</div><div class="es-num">#' . esc_html( $number ) . '</div>' . $barcode . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- the barcode is built and escaped in Eshkolit_Barcode.

		// Date and totals.
		echo '<div class="es-meta"><span>' . esc_html__( 'Date', 'eshkolit' ) . ': <strong>' . esc_html( wp_date( 'd/m/Y H:i', $created ) ) . '</strong></span><span>' . esc_html__( 'Lines', 'eshkolit' ) . ': <strong>' . (int) count( $d['items'] ) . '</strong></span><span>' . esc_html__( 'Units', 'eshkolit' ) . ': <strong>' . (int) $units . '</strong></span></div>';

		// Ship to and delivery details (the address label layout carries them on the label).
		if ( 'label' !== $layout ) {
			echo '<div class="es-cards"><div class="es-card"><h2>' . esc_html__( 'Ship to', 'eshkolit' ) . '</h2><div class="es-name">' . esc_html( $d['name'] ) . '</div>' . implode( '<br>', array_map( 'esc_html', $d['address'] ) ) . '</div>';
			echo '<div class="es-card"><h2>' . esc_html__( 'Delivery', 'eshkolit' ) . '</h2>';
			if ( $d['method'] ) {
				echo esc_html( $d['method'] ) . '<br>';
			}
			if ( $d['phone'] ) {
				echo '<span class="es-ltr">' . esc_html( $d['phone'] ) . '</span>';
			}
			echo '</div></div>';
		}

		if ( $show_note ) {
			echo '<div class="es-note"><strong>' . esc_html__( 'Note from the customer', 'eshkolit' ) . ':</strong> ' . esc_html( $d['note'] ) . '</div>';
		}

		// Items.
		echo '<table><thead><tr><th class="c"></th><th>' . esc_html__( 'Items', 'eshkolit' ) . '</th><th class="q">' . esc_html__( 'Quantity', 'eshkolit' ) . '</th></tr></thead><tbody>';
		foreach ( $d['items'] as $it ) {
			$sku = ( $show_sku && '' !== (string) $it['sku'] ) ? '<div class="sku">' . esc_html( $it['sku'] ) . '</div>' : '';
			echo '<tr><td class="c"><span class="ck"></span></td><td><div class="n">' . esc_html( $it['name'] ) . '</div>' . $sku . '</td><td class="q">' . (int) $it['qty'] . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $sku is escaped above.
		}
		echo '</tbody></table>';

		// Bottom: sign-off lines, or the address label to cut and stick on the parcel.
		if ( 'label' === $layout ) {
			echo '<div class="es-cut">' . esc_html__( 'Cut and stick on the parcel', 'eshkolit' ) . '</div>';
			echo '<div class="es-tag"><div class="es-to"><div class="es-lbl">' . esc_html__( 'To', 'eshkolit' ) . '</div><div class="es-to-name">' . esc_html( $d['name'] ) . '</div><div class="es-to-addr">' . implode( '<br>', array_map( 'esc_html', $d['address'] ) ) . '</div>';
			if ( $d['phone'] ) {
				echo '<div class="es-to-phone">' . esc_html( $d['phone'] ) . '</div>';
			}
			echo '</div><div class="es-side"><div><div class="es-lbl">' . esc_html__( 'Order', 'eshkolit' ) . '</div><div class="es-num">#' . esc_html( $number ) . '</div>' . $barcode . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- the barcode is built and escaped in Eshkolit_Barcode.
			echo '<div>';
			if ( $d['method'] ) {
				echo '<div class="es-lbl">' . esc_html__( 'Delivery', 'eshkolit' ) . '</div><strong>' . esc_html( $d['method'] ) . '</strong>';
			}
			echo '</div><div class="es-from">' . esc_html__( 'From', 'eshkolit' ) . ': ' . esc_html( $store ) . '</div></div></div>';
		} else {
			echo '<div class="es-sign"><div>' . esc_html__( 'Picked by', 'eshkolit' ) . '</div><div>' . esc_html__( 'Checked by', 'eshkolit' ) . '</div><div>' . esc_html__( 'Packed on', 'eshkolit' ) . '</div></div>';
		}

		echo '</div><div class="es-tools"><button id="eshkolit-print">' . esc_html__( 'Print delivery note', 'eshkolit' ) . '</button></div>';
		wp_print_inline_script_tag( 'window.addEventListener("load",function(){document.getElementById("eshkolit-print").addEventListener("click",function(){window.print();});setTimeout(function(){window.print();},300);});' );
		echo '</body></html>';
	}
}
