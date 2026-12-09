<?php
/**
 * Module: simple store manager — a clear Hebrew screen on the front of the site (not wp-admin) for the daily work:
 * prices, sale prices, stock, hiding products, "featured" products, and moving orders along.
 * Shortcode [eshkolit_manager]; only people who can manage the shop see anything.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification -- every AJAX handler here starts with Eshkolit_Manager::guard(), which checks the nonce and the user's capability; the helper methods below are only called from those handlers.

class Eshkolit_Manager {

	public static function init() {
		add_shortcode( 'eshkolit_manager', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_create_page' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'noindex' ) );
		// Sold-out products the owner chose to hide, and the printable packing slip and tracking details.
		add_action( 'woocommerce_product_query', array( __CLASS__, 'hide_oos_in_query' ) );
		add_filter( 'woocommerce_shortcode_products_query', array( __CLASS__, 'hide_oos_in_shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'packing_slip' ), 1 );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'email_tracking' ), 25, 4 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'account_tracking' ) );
		// Ajax actions are registered on 'init', so add-ons hooked on plugins_loaded can add their own.
		add_action( 'init', array( __CLASS__, 'register_actions' ) );
	}

	/* ---------- extension point ---------- */

	/**
	 * Ajax actions of the store manager: name => callable. Add-ons extend the list with the
	 * 'eshkolit_mgr_actions' filter; each one is served as wp_ajax_eshkolit_mgr_<name> and
	 * should start with Eshkolit_Manager::guard().
	 */
	public static function register_actions() {
		$map = array();
		foreach ( array( 'products', 'save_product', 'orders', 'order_status', 'summary', 'categories', 'oos_rule', 'order_details', 'order_ship', 'order_note', 'sales' ) as $a ) {
			$map[ $a ] = array( __CLASS__, 'ajax_' . $a );
		}
		$map = apply_filters( 'eshkolit_mgr_actions', $map );
		foreach ( (array) $map as $name => $callback ) {
			if ( is_string( $name ) && preg_match( '/^[a-z0-9_]+$/', $name ) && is_callable( $callback ) ) {
				add_action( 'wp_ajax_eshkolit_mgr_' . $name, $callback );
			}
		}
	}

	/**
	 * Tabs of the store manager, in display order. Add-ons extend the list with the
	 * 'eshkolit_mgr_tabs' filter: array( 'key' => ..., 'label' => ..., 'order' => int, 'search' => bool ),
	 * and register the matching view in JavaScript with EshkolitMgr.register( key, fn ).
	 */
	public static function tabs() {
		$tabs = array(
			array( 'key' => 'sales', 'label' => __( 'Sales', 'eshkolit' ), 'order' => 10, 'search' => false ),
			array( 'key' => 'products', 'label' => __( 'Products', 'eshkolit' ), 'order' => 20, 'search' => true ),
			array( 'key' => 'orders', 'label' => __( 'Orders', 'eshkolit' ), 'order' => 40, 'search' => true ),
		);
		$tabs = apply_filters( 'eshkolit_mgr_tabs', $tabs );
		$out  = array();
		foreach ( array_values( (array) $tabs ) as $i => $t ) {
			if ( is_array( $t ) && ! empty( $t['key'] ) && ! empty( $t['label'] ) && preg_match( '/^[a-z0-9_-]+$/', (string) $t['key'] ) ) {
				$out[] = array(
					'key'    => (string) $t['key'],
					'label'  => (string) $t['label'],
					'order'  => isset( $t['order'] ) ? (int) $t['order'] : 100,
					'search' => ! empty( $t['search'] ),
					'i'      => $i,
				);
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $a['order'] === $b['order'] ? $a['i'] - $b['i'] : $a['order'] - $b['order'];
			}
		);
		foreach ( $out as &$t ) {
			unset( $t['order'], $t['i'] );
		}
		return $out;
	}

	/* ---------- settings ---------- */

	public static function fields() {
		return array(
			array(
				'title' => __( 'Simple store manager', 'eshkolit' ),
				'type'  => 'title',
				'desc'  => __( 'A clear screen on the front of the site for daily work: prices, stock, featured products and orders. Open it from the page below.', 'eshkolit' ),
				'id'    => 'eshkolit_mgr_section',
			),
			array(
				'title'   => __( 'Who can use it', 'eshkolit' ),
				'id'      => 'eshkolit_mgr_who',
				'type'    => 'select',
				'default' => 'manager',
				'options' => array(
					'manager' => __( 'Administrators and shop managers', 'eshkolit' ),
					'admin'   => __( 'Administrators only', 'eshkolit' ),
				),
			),
			array(
				'title'             => __( 'Products per page', 'eshkolit' ),
				'id'                => 'eshkolit_mgr_per_page',
				'type'              => 'number',
				'default'           => '20',
				'custom_attributes' => array(
					'min' => '5',
					'max' => '100',
				),
			),
			array(
				'title'    => __( 'Manager page', 'eshkolit' ),
				'desc'     => __( 'The page with the manager (shortcode [eshkolit_manager]). It is created for you when the module is switched on. Search engines are told not to index it.', 'eshkolit' ),
				'id'       => 'eshkolit_mgr_page_id',
				'type'     => 'single_select_page',
				'class'    => 'wc-enhanced-select-nostd',
				'css'      => 'min-width:300px',
				'default'  => '',
				'desc_tip' => false,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'eshkolit_mgr_section',
			),
		);
	}

	public static function can() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		return 'admin' === get_option( 'eshkolit_mgr_who', 'manager' ) ? current_user_can( 'manage_options' ) : current_user_can( 'manage_woocommerce' );
	}

	public static function page_id() {
		return (int) get_option( 'eshkolit_mgr_page_id', 0 );
	}

	public static function maybe_create_page() {
		if ( ( self::page_id() && get_post( self::page_id() ) ) || 'done' === get_option( 'eshkolit_mgr_page_created' ) ) {
			return;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'ניהול החנות',
				'post_name'    => 'store-manager',
				'post_content' => '<!-- wp:shortcode -->[eshkolit_manager]<!-- /wp:shortcode -->',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_option( 'eshkolit_mgr_page_id', $id );
		}
		update_option( 'eshkolit_mgr_page_created', 'done' );
	}

	private static function is_page() {
		$id = self::page_id();
		return $id && is_page( $id );
	}

	public static function noindex( $robots ) {
		if ( self::is_page() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	public static function assets() {
		if ( ! self::is_page() || ! self::can() ) {
			return;
		}
		wp_enqueue_style( 'eshkolit-manager', ESHKOLIT_URL . 'assets/css/manager.css', array(), ESHKOLIT_VERSION );
		wp_enqueue_script( 'eshkolit-manager', ESHKOLIT_URL . 'assets/js/manager.js', array(), ESHKOLIT_VERSION, true );
		wp_localize_script(
			'eshkolit-manager',
			'ESHKOLIT_MGR',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'eshkolit_mgr' ),
				'currency' => html_entity_decode( get_woocommerce_currency_symbol() ),
				'tabs'     => self::tabs(),
				'hideOos'  => self::oos_rule_on(),
				'i18n'     => array(
					'leftStock'     => __( 'in stock', 'eshkolit' ),
					'soldOut'       => __( 'Sold out', 'eshkolit' ),
					'inStockYes'    => __( 'In stock', 'eshkolit' ),
					'pToday'        => __( 'Today', 'eshkolit' ),
					'p7'            => __( 'Last 7 days', 'eshkolit' ),
					'p30'           => __( 'Last 30 days', 'eshkolit' ),
					'pMonth'        => __( 'This month', 'eshkolit' ),
					'revenue'       => __( 'Revenue', 'eshkolit' ),
					'ordersCount'   => __( 'Orders', 'eshkolit' ),
					'avgOrder'      => __( 'Average order', 'eshkolit' ),
					'itemsSold'     => __( 'Items sold', 'eshkolit' ),
					'vsPrev'        => __( 'vs. previous period', 'eshkolit' ),
					'topProducts'   => __( 'Top products', 'eshkolit' ),
					'noSales'       => __( 'No sales in this period.', 'eshkolit' ),
					'salesNote'     => __( 'Paid orders (processing and completed), minus refunds.', 'eshkolit' ),
					'search'        => __( 'Search by name or SKU', 'eshkolit' ),
					'all'           => __( 'All', 'eshkolit' ),
					'featured'      => __( 'Featured', 'eshkolit' ),
					'sale'          => __( 'On sale', 'eshkolit' ),
					'outofstock'    => __( 'Out of stock', 'eshkolit' ),
					'hidden'        => __( 'Hidden', 'eshkolit' ),
					'price'         => __( 'Price', 'eshkolit' ),
					'saleprice'     => __( 'Sale price', 'eshkolit' ),
					'stock'         => __( 'Stock', 'eshkolit' ),
					'instock'       => __( 'In stock', 'eshkolit' ),
					'soldout'       => __( 'Out of stock', 'eshkolit' ),
					'backorder'     => __( 'On backorder', 'eshkolit' ),
					'visible'       => __( 'Visible in the store', 'eshkolit' ),
					'feature'       => __( 'Featured product', 'eshkolit' ),
					'edit'          => __( 'Full editor', 'eshkolit' ),
					'saved'         => __( 'Saved', 'eshkolit' ),
					'saving'        => __( 'Saving…', 'eshkolit' ),
					'error'         => __( 'Could not save', 'eshkolit' ),
					'none'          => __( 'Nothing found.', 'eshkolit' ),
					'loading'       => __( 'Loading…', 'eshkolit' ),
					'more'          => __( 'Show more', 'eshkolit' ),
					'order'         => __( 'Order', 'eshkolit' ),
					'open'          => __( 'Open order', 'eshkolit' ),
					'newOrders'     => __( 'To handle', 'eshkolit' ),
					'lowStock'      => __( 'Out of stock', 'eshkolit' ),
					'categories'    => __( 'Categories', 'eshkolit' ),
					'allcats'       => __( 'All categories', 'eshkolit' ),
					'nocat'         => __( 'No category yet. Choose one so customers can find this product.', 'eshkolit' ),
					'choosecats'    => __( 'Choose categories', 'eshkolit' ),
					'close'         => __( 'Close', 'eshkolit' ),
					'addbtn'        => __( 'Add', 'eshkolit' ),
					'sold'          => __( 'sold', 'eshkolit' ),
					'hideoos'       => __( 'Hide sold-out products from the shop', 'eshkolit' ),
					'hideoosNote'   => __( 'Products marked "keep visible" stay in the shop.', 'eshkolit' ),
					'keepvis'       => __( 'Keep visible when sold out', 'eshkolit' ),
					'oosHidden'     => __( 'Sold out, hidden from the shop', 'eshkolit' ),
					'tabdetails'    => __( 'Details', 'eshkolit' ),
					'tabhistory'    => __( 'Notes and history', 'eshkolit' ),
					'refundedl'     => __( 'Refunded', 'eshkolit' ),
					'pickorder'     => __( 'Choose an order from the list.', 'eshkolit' ),
					'backlist'      => __( 'Back to the list', 'eshkolit' ),
					'statuslabel'   => __( 'Order status', 'eshkolit' ),
					'custlabel'     => __( 'Customer', 'eshkolit' ),
					'shipto'        => __( 'Ship to', 'eshkolit' ),
					'shipmethod'    => __( 'Shipping method', 'eshkolit' ),
					'paymethod'     => __( 'Payment', 'eshkolit' ),
					'custnote'      => __( 'Note from the customer', 'eshkolit' ),
					'itemsl'        => __( 'Items', 'eshkolit' ),
					'tracking'      => __( 'Tracking and shipping', 'eshkolit' ),
					'carrier'       => __( 'Carrier', 'eshkolit' ),
					'trackno'       => __( 'Tracking number', 'eshkolit' ),
					'tracklink'     => __( 'Tracking link (optional)', 'eshkolit' ),
					'shipmark'      => __( 'Save and mark as shipped', 'eshkolit' ),
					'shipnotify'    => __( 'Save and notify the customer', 'eshkolit' ),
					'noteslabel'    => __( 'Notes', 'eshkolit' ),
					'addnote'       => __( 'Add a note', 'eshkolit' ),
					'sendcust'      => __( 'Send to the customer', 'eshkolit' ),
					'printslip'     => __( 'Print packing slip', 'eshkolit' ),
					'shipped'       => __( 'Marked as shipped', 'eshkolit' ),
					'shipping'      => __( 'Shipping', 'eshkolit' ),
					'discount'      => __( 'Discount', 'eshkolit' ),
					'totall'        => __( 'Total', 'eshkolit' ),
				),
				'statuses' => self::order_statuses(),
			)
		);
	}

	/** Order statuses the manager can move an order to. */
	private static function order_statuses() {
		return array(
			'processing' => __( 'Processing', 'eshkolit' ),
			'on-hold'    => __( 'On hold', 'eshkolit' ),
			'completed'  => __( 'Completed', 'eshkolit' ),
			'cancelled'  => __( 'Cancelled', 'eshkolit' ),
		);
	}

	/* ---------- the page ---------- */

	public static function shortcode() {
		if ( ! is_user_logged_in() ) {
			return '<div class="ilc-mgr-msg" dir="rtl"><p>' . esc_html__( 'Log in to manage the store.', 'eshkolit' ) . '</p><p><a class="button" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log in', 'eshkolit' ) . '</a></p></div>';
		}
		if ( ! self::can() ) {
			return '<div class="ilc-mgr-msg" dir="rtl"><p>' . esc_html__( 'You do not have permission to manage this store.', 'eshkolit' ) . '</p></div>';
		}
		return '<div id="ilc-manager" class="ilc-mgr" dir="rtl"></div><noscript>' . esc_html__( 'The manager needs JavaScript.', 'eshkolit' ) . '</noscript>';
	}

	/* ---------- ajax helpers ---------- */

	public static function guard() {
		if ( ! self::can() || ! check_ajax_referer( 'eshkolit_mgr', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'eshkolit' ) ), 403 );
		}
	}

	public static function product_row( $p ) {
		$img = wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' );
		return array(
			'id'       => $p->get_id(),
			'name'     => $p->get_name(),
			'sku'      => $p->get_sku(),
			'image'    => $img ? $img : wc_placeholder_img_src( 'thumbnail' ),
			'simple'   => $p->is_type( 'simple' ),
			'type'     => $p->get_type(),
			'price'    => $p->is_type( 'simple' ) ? $p->get_regular_price() : '',
			'sale'     => $p->is_type( 'simple' ) ? $p->get_sale_price() : '',
			'price_html' => wp_strip_all_tags( html_entity_decode( $p->get_price_html() ) ),
			'status'   => $p->get_status(),
			'featured' => $p->is_featured(),
			'stock'    => $p->get_stock_status(),
			'manage'   => $p->get_manage_stock(),
			'qty'      => $p->get_manage_stock() ? (int) $p->get_stock_quantity() : null,
			'edit'     => get_edit_post_link( $p->get_id(), 'raw' ),
			'cats'     => array_map( 'intval', $p->get_category_ids() ),
			'keep'     => 'yes' === get_post_meta( $p->get_id(), '_eshkolit_keep_visible', true ),
			'pmin'     => $p->is_type( 'variable' ) ? (float) $p->get_variation_price( 'min' ) : '',
			'pmax'     => $p->is_type( 'variable' ) ? (float) $p->get_variation_price( 'max' ) : '',
			'sale_to'  => $p->get_date_on_sale_to() ? $p->get_date_on_sale_to()->date( 'Y-m-d' ) : '',
			'until'    => (string) get_post_meta( $p->get_id(), '_eshkolit_feature_until', true ),
			'uncat'    => self::is_uncategorized( $p ),
		);
	}

	/** True when the product has no category, or only the default "Uncategorized" one. */
	private static function is_uncategorized( $p ) {
		$ids = $p->get_category_ids();
		$def = (int) get_option( 'default_product_cat', 0 );
		return ! $ids || ( 1 === count( $ids ) && (int) $ids[0] === $def );
	}

	/** Product categories as a flat, ordered tree: id, name, depth and product count (children included). */
	public static function category_list() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$by = array();
		foreach ( $terms as $t ) {
			$by[ (int) $t->parent ][] = $t;
		}
		foreach ( $by as $k => $list ) {
			usort( $by[ $k ], array( __CLASS__, 'cmp_terms' ) );
		}
		$hid  = self::hidden_cats();
		$out  = array();
		$walk = function ( $parent, $depth ) use ( &$walk, &$by, &$out, $hid ) {
			foreach ( isset( $by[ $parent ] ) ? $by[ $parent ] : array() as $t ) {
				$n     = get_term_meta( $t->term_id, 'product_count_product_cat', true );
				$out[] = array(
					'id'     => (int) $t->term_id,
					'name'   => $t->name,
					'depth'  => $depth,
					'count'  => '' !== $n ? (int) $n : (int) $t->count,
					'parent' => (int) $t->parent,
					'hidden' => in_array( (int) $t->term_id, $hid, true ),
				);
				$walk( (int) $t->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	/* ---------- ajax ---------- */

	public static function ajax_categories() {
		self::guard();
		wp_send_json_success(
			array(
				'items'   => self::category_list(),
				'default' => (int) get_option( 'default_product_cat', 0 ),
			)
		);
	}

	/* ---------- category management ---------- */

	public static function cmp_terms( $a, $b ) {
		$oa = (int) get_term_meta( $a->term_id, 'order', true );
		$ob = (int) get_term_meta( $b->term_id, 'order', true );
		return $oa === $ob ? strnatcasecmp( $a->name, $b->name ) : $oa - $ob;
	}

	/** Ids of categories hidden from the shop. */
	public static function hidden_cats() {
		$ids = get_option( 'eshkolit_mgr_hidden_cats', array() );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'intval', $ids ) ) ) : array();
	}

	public static function cat_fail( $msg ) {
		wp_send_json_error( array( 'message' => $msg ) );
	}

	/* ---------- collections: on sale now, featured ---------- */

	/** Featured product ids, in the order the owner set (any status). */
	public static function feature_ids() {
		$q   = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => 'featured' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$ids = array_map( 'intval', $q->posts );
		$ord = array();
		foreach ( $ids as $id ) {
			$o         = get_post_meta( $id, '_eshkolit_feature_order', true );
			$ord[ $id ] = '' === $o ? PHP_INT_MAX : (int) $o;
		}
		usort(
			$ids,
			function ( $a, $b ) use ( $ord ) {
				return $ord[ $a ] === $ord[ $b ] ? strnatcasecmp( get_the_title( $a ), get_the_title( $b ) ) : ( $ord[ $a ] < $ord[ $b ] ? -1 : 1 );
			}
		);
		return $ids;
	}

	/** Published products that are on sale now; the ones ending soonest first. */
	public static function sale_ids() {
		// A direct query: WooCommerce's own on-sale list is cached and can lag behind a change.
		$out = array();
		$q   = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array( 'key' => '_sale_price', 'value' => '', 'compare' => '!=' ),
					array( 'key' => '_min_variation_sale_price', 'value' => '', 'compare' => '!=' ),
				),
			)
		);
		foreach ( $q->posts as $id ) {
			$p = wc_get_product( $id );
			if ( $p && $p->is_on_sale( 'edit' ) ) {
				$to        = $p->get_date_on_sale_to();
				$out[ $id ] = $to ? $to->getTimestamp() : PHP_INT_MAX;
			}
		}
		asort( $out );
		return array_keys( $out );
	}

	/* ---------- hand-picked lists ---------- */

	/* ---------- best sellers ---------- */

	/* ---------- sold-out products: hide automatically ---------- */

	/** On when the owner chose to hide sold-out products (ours, or WooCommerce's own setting). */
	public static function oos_rule_on() {
		return 'yes' === get_option( 'eshkolit_mgr_hide_oos', 'no' ) || 'yes' === get_option( 'woocommerce_hide_out_of_stock_items', 'no' );
	}

	public static function ajax_oos_rule() {
		self::guard();
		$on = 'yes' === ( $_POST['value'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		update_option( 'eshkolit_mgr_hide_oos', $on ? 'yes' : 'no' );
		// Ours replaces WooCommerce's all-or-nothing setting, so products marked "keep visible" can stay.
		update_option( 'woocommerce_hide_out_of_stock_items', 'no' );
		wp_send_json_success( array( 'hide_oos' => self::oos_rule_on() ) );
	}

	/** Ids of sold-out published products that should not show (the "keep visible" ones are left out). */
	private static function oos_hidden_ids() {
		if ( 'yes' !== get_option( 'eshkolit_mgr_hide_oos', 'no' ) ) {
			return array();
		}
		$q = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'AND',
					array( 'key' => '_stock_status', 'value' => 'outofstock' ),
					array(
						'relation' => 'OR',
						array( 'key' => '_eshkolit_keep_visible', 'compare' => 'NOT EXISTS' ),
						array( 'key' => '_eshkolit_keep_visible', 'value' => 'yes', 'compare' => '!=' ),
					),
				),
			)
		);
		return array_map( 'intval', $q->posts );
	}

	public static function hide_oos_in_query( $q ) {
		$ids = self::oos_hidden_ids();
		if ( $ids ) {
			$q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), $ids ) );
		}
	}

	public static function hide_oos_in_shortcode( $args ) {
		$ids = self::oos_hidden_ids();
		if ( $ids ) {
			$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $ids );
		}
		return $args;
	}

	/* ---------- order details, tracking and the packing slip ---------- */

	private static function money( $o, $n ) {
		return wp_strip_all_tags( html_entity_decode( wc_price( $n, array( 'currency' => $o->get_currency() ) ) ) );
	}

	private static function order_detail( $o ) {
		$items = array();
		foreach ( $o->get_items() as $item ) {
			$p       = $item->get_product();
			$img     = $p ? wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : '';
			$items[] = array(
				'name'  => $item->get_name(),
				'sku'   => $p ? $p->get_sku() : '',
				'qty'   => (int) $item->get_quantity(),
				'total' => self::money( $o, $item->get_total() ),
				'image' => $img ? $img : wc_placeholder_img_src( 'thumbnail' ),
			);
		}
		$addr = $o->get_formatted_shipping_address();
		if ( ! $addr ) {
			$addr = $o->get_formatted_billing_address();
		}
		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", wp_strip_all_tags( preg_replace( '#<br\s*/?>#i', "\n", (string) $addr ) ) ) ) ) );
		$notes = array();
		foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id(), 'limit' => 15 ) ) as $n ) {
			$notes[] = array(
				'text'     => trim( str_replace( "\xC2\xA0", ' ', html_entity_decode( wp_strip_all_tags( $n->content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ),
				'date'     => $n->date_created ? wp_date( 'd/m H:i', $n->date_created->getTimestamp() ) : '',
				'customer' => ! empty( $n->customer_note ),
				'system'   => 'system' === $n->added_by,
			);
		}
		return array(
			'id'       => $o->get_id(),
			'status'   => $o->get_status(),
			'label'    => wc_get_order_status_name( $o->get_status() ),
			'name'     => trim( $o->get_formatted_billing_full_name() ),
			'phone'    => $o->get_billing_phone(),
			'email'    => $o->get_billing_email(),
			'address'  => $lines,
			'method'   => $o->get_shipping_method(),
			'payment'  => $o->get_payment_method_title(),
			'note'     => $o->get_customer_note(),
			'items'    => $items,
			'subtotal' => self::money( $o, $o->get_subtotal() ),
			'shipping' => self::money( $o, $o->get_shipping_total() ),
			'discount' => $o->get_discount_total() > 0 ? self::money( $o, $o->get_discount_total() ) : '',
			'total'    => self::money( $o, $o->get_total() ),
			'notes'    => $notes,
			'carrier'  => (string) $o->get_meta( '_eshkolit_tracking_carrier' ),
			'number'   => (string) $o->get_meta( '_eshkolit_tracking_number' ),
			'link'     => (string) $o->get_meta( '_eshkolit_tracking_link' ),
			'slip'     => add_query_arg(
				array(
					'eshkolit_slip' => $o->get_id(),
					'n'        => wp_create_nonce( 'eshkolit_slip_' . $o->get_id() ),
				),
				home_url( '/' )
			),
		);
	}

	public static function ajax_order_details() {
		self::guard();
		$o = wc_get_order( absint( $_POST['id'] ?? 0 ) );
		if ( ! $o ) {
			self::cat_fail( __( 'Could not save', 'eshkolit' ) );
		}
		wp_send_json_success( self::order_detail( $o ) );
	}

	public static function ajax_order_ship() {
		self::guard();
		$o       = wc_get_order( absint( $_POST['id'] ?? 0 ) );
		$carrier = sanitize_text_field( wp_unslash( $_POST['carrier'] ?? '' ) );
		$number  = sanitize_text_field( wp_unslash( $_POST['number'] ?? '' ) );
		$link    = esc_url_raw( wp_unslash( $_POST['link'] ?? '' ) );
		if ( ! $o ) {
			self::cat_fail( __( 'Could not save', 'eshkolit' ) );
		}
		if ( '' === $number ) {
			self::cat_fail( __( 'Enter a tracking number.', 'eshkolit' ) );
		}
		$o->update_meta_data( '_eshkolit_tracking_carrier', $carrier );
		$o->update_meta_data( '_eshkolit_tracking_number', $number );
		$o->update_meta_data( '_eshkolit_tracking_link', $link );
		$o->save();
		if ( 'completed' !== $o->get_status() ) {
			// The "order completed" email the customer gets carries the tracking details.
			$o->update_status( 'completed', __( 'Marked as shipped from the store manager.', 'eshkolit' ) . ' ' );
		} else {
			$text = sprintf(
				/* translators: 1: carrier, 2: tracking number */
				__( 'Your order is on its way. Carrier: %1$s. Tracking number: %2$s.', 'eshkolit' ),
				'' !== $carrier ? $carrier : '-',
				$number
			);
			if ( '' !== $link ) {
				$text .= ' ' . $link;
			}
			$o->add_order_note( $text, 1, true );
		}
		wp_send_json_success( self::order_detail( wc_get_order( $o->get_id() ) ) );
	}

	public static function ajax_order_note() {
		self::guard();
		$o    = wc_get_order( absint( $_POST['id'] ?? 0 ) );
		$text = trim( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ) );
		if ( ! $o || '' === $text ) {
			self::cat_fail( __( 'Could not save', 'eshkolit' ) );
		}
		$o->add_order_note( $text, 'yes' === ( $_POST['customer'] ?? '' ) ? 1 : 0, true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		wp_send_json_success( self::order_detail( wc_get_order( $o->get_id() ) ) );
	}

	/** Tracking details in the customer's emails (the "completed" one) and in My Account. */
	private static function tracking_html( $o ) {
		$n = (string) $o->get_meta( '_eshkolit_tracking_number' );
		if ( '' === $n ) {
			return '';
		}
		$c    = (string) $o->get_meta( '_eshkolit_tracking_carrier' );
		$l    = (string) $o->get_meta( '_eshkolit_tracking_link' );
		$html = '<h2>' . esc_html__( 'Shipping details', 'eshkolit' ) . '</h2><p>';
		if ( '' !== $c ) {
			$html .= esc_html__( 'Carrier', 'eshkolit' ) . ': <strong>' . esc_html( $c ) . '</strong><br>';
		}
		$html .= esc_html__( 'Tracking number', 'eshkolit' ) . ': <strong>' . esc_html( $n ) . '</strong>';
		if ( '' !== $l ) {
			$html .= '<br><a href="' . esc_url( $l ) . '">' . esc_html__( 'Track your package', 'eshkolit' ) . '</a>';
		}
		return $html . '</p>';
	}

	public static function email_tracking( $order, $sent_to_admin, $plain_text, $email = null ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order || ! $email || 'customer_completed_order' !== $email->id ) {
			return;
		}
		if ( $plain_text ) {
			$n = (string) $order->get_meta( '_eshkolit_tracking_number' );
			if ( '' !== $n ) {
				echo "\n" . esc_html__( 'Tracking number', 'eshkolit' ) . ': ' . esc_html( $n ) . "\n";
			}
			return;
		}
		echo wp_kses_post( self::tracking_html( $order ) );
	}

	public static function account_tracking( $order ) {
		if ( $order instanceof WC_Order ) {
			echo wp_kses_post( self::tracking_html( $order ) );
		}
	}

	/** A clean printable packing slip (no prices): ?eshkolit_slip=ORDER_ID&n=NONCE */
	public static function packing_slip() {
		if ( empty( $_GET['eshkolit_slip'] ) ) {
			return;
		}
		$id = absint( $_GET['eshkolit_slip'] );
		if ( ! self::can() || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['n'] ?? '' ) ), 'eshkolit_slip_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'eshkolit' ), '', array( 'response' => 403 ) );
		}
		$o = wc_get_order( $id );
		if ( ! $o ) {
			wp_die( esc_html__( 'Not found.', 'eshkolit' ), '', array( 'response' => 404 ) );
		}
		$d = self::order_detail( $o );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="he" dir="rtl"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( sprintf( /* translators: %s: order number */ __( 'Packing slip #%s', 'eshkolit' ), $o->get_order_number() ) ) . '</title>';
		$css = 'body{font:15px/1.5 Arial,Helvetica,sans-serif;color:#111;margin:0;padding:28px}h1{font-size:24px;margin:0 0 4px}.m{color:#555;margin:0 0 18px}.box{border:1px solid #bbb;border-radius:6px;padding:12px 14px;margin:0 0 16px}.box h2{font-size:13px;color:#555;margin:0 0 6px;text-transform:uppercase}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #ccc;padding:9px 6px;text-align:start;vertical-align:middle}th{font-size:13px;color:#555}.q{font-weight:700;font-size:18px;text-align:center;width:60px}.c{width:34px}.ck{display:inline-block;width:16px;height:16px;border:2px solid #333;border-radius:3px}.note{background:#fff8e1;border-color:#e0b100}.sku{color:#666;font-size:12px}@media print{body{padding:0}button{display:none}}';
		wp_register_style( 'eshkolit-slip', false, array(), ESHKOLIT_VERSION );
		wp_add_inline_style( 'eshkolit-slip', $css );
		wp_print_styles( 'eshkolit-slip' );
		echo '</head><body>';
		echo '<h1>' . esc_html( get_bloginfo( 'name' ) ) . '</h1><p class="m">' . esc_html( sprintf( /* translators: %s: order number */ __( 'Packing slip #%s', 'eshkolit' ), $o->get_order_number() ) ) . ' · ' . esc_html( wp_date( 'd/m/Y H:i', $o->get_date_created() ? $o->get_date_created()->getTimestamp() : time() ) ) . '</p>';
		echo '<div class="box"><h2>' . esc_html__( 'Ship to', 'eshkolit' ) . '</h2><strong>' . esc_html( $d['name'] ) . '</strong><br>' . implode( '<br>', array_map( 'esc_html', $d['address'] ) );
		if ( $d['phone'] ) {
			echo '<br>' . esc_html( $d['phone'] );
		}
		if ( $d['method'] ) {
			echo '<br>' . esc_html__( 'Shipping method', 'eshkolit' ) . ': ' . esc_html( $d['method'] );
		}
		echo '</div>';
		if ( '' !== trim( (string) $d['note'] ) ) {
			echo '<div class="box note"><h2>' . esc_html__( 'Note from the customer', 'eshkolit' ) . '</h2>' . esc_html( $d['note'] ) . '</div>';
		}
		echo '<table><thead><tr><th class="c"></th><th>' . esc_html__( 'Items', 'eshkolit' ) . '</th><th class="q">' . esc_html__( 'Quantity', 'eshkolit' ) . '</th></tr></thead><tbody>';
		foreach ( $d['items'] as $it ) {
			echo '<tr><td class="c"><span class="ck"></span></td><td>' . esc_html( $it['name'] ) . ( $it['sku'] ? '<div class="sku">' . esc_html( $it['sku'] ) . '</div>' : '' ) . '</td><td class="q">' . (int) $it['qty'] . '</td></tr>';
		}
		echo '</tbody></table><p style="margin-top:20px"><button id="eshkolit-print">' . esc_html__( 'Print packing slip', 'eshkolit' ) . '</button></p>';
		wp_print_inline_script_tag( 'window.addEventListener("load",function(){document.getElementById("eshkolit-print").addEventListener("click",function(){window.print();});setTimeout(function(){window.print();},300);});' );
		echo '</body></html>';
		exit;
	}

	public static function ajax_sales() {
		self::guard();
		$p   = isset( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : '7'; // phpcs:ignore WordPress.Security.NonceVerification
		$tz  = wp_timezone();
		$now = time();
		$sod = ( new DateTimeImmutable( 'today', $tz ) )->getTimestamp();
		if ( 'today' === $p ) {
			$start = $sod;
			$prev  = $sod - DAY_IN_SECONDS;
		} elseif ( 'month' === $p ) {
			$start = ( new DateTimeImmutable( 'first day of this month 00:00', $tz ) )->getTimestamp();
			$prev  = ( new DateTimeImmutable( 'first day of last month 00:00', $tz ) )->getTimestamp();
		} else {
			$days  = ( '30' === $p ) ? 30 : 7;
			$start = $sod - ( $days - 1 ) * DAY_IN_SECONDS;
			$prev  = $start - $days * DAY_IN_SECONDS;
		}
		$fetch = function ( $from, $to ) {
			return wc_get_orders(
				array(
					'status'       => array( 'processing', 'completed' ),
					'type'         => 'shop_order',
					'limit'        => 5000,
					'date_created' => $from . '...' . $to,
					'return'       => 'objects',
				)
			);
		};
		$sum = function ( $orders ) {
			$t = 0.0;
			foreach ( $orders as $o ) {
				$t += (float) $o->get_total() - (float) $o->get_total_refunded();
			}
			return $t;
		};
		$orders = $fetch( $start, $now );
		$before = $fetch( $prev, 'month' === $p ? min( $prev + ( $now - $start ), $start - 1 ) : $start - 1 );
		$hourly = ( 'today' === $p );
		$series = array();
		if ( $hourly ) {
			for ( $h = 0; $h < 24; $h++ ) {
				$series[ sprintf( '%02d', $h ) ] = 0.0;
			}
		} else {
			for ( $t = $start; $t <= $now; $t += DAY_IN_SECONDS ) {
				$series[ wp_date( 'Y-m-d', $t, $tz ) ] = 0.0;
			}
		}
		$qty = array();
		$rev = array();
		$cnt = 0;
		foreach ( $orders as $o ) {
			$net = (float) $o->get_total() - (float) $o->get_total_refunded();
			$ts  = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : $now;
			$k   = $hourly ? wp_date( 'H', $ts, $tz ) : wp_date( 'Y-m-d', $ts, $tz );
			if ( isset( $series[ $k ] ) ) {
				$series[ $k ] += $net;
			}
			foreach ( $o->get_items() as $item ) {
				$pid = (int) $item->get_product_id();
				$q   = (int) $item->get_quantity();
				$cnt += $q;
				if ( $pid ) {
					$qty[ $pid ] = ( isset( $qty[ $pid ] ) ? $qty[ $pid ] : 0 ) + $q;
					$rev[ $pid ] = ( isset( $rev[ $pid ] ) ? $rev[ $pid ] : 0 ) + (float) $item->get_total();
				}
			}
		}
		arsort( $rev );
		$top = array();
		foreach ( array_slice( $rev, 0, 8, true ) as $pid => $r ) {
			$pr    = wc_get_product( $pid );
			$top[] = array(
				'id'    => (int) $pid,
				'name'  => $pr ? $pr->get_name() : '#' . $pid,
				'image' => $pr ? wp_get_attachment_image_url( $pr->get_image_id(), 'thumbnail' ) : '',
				'qty'   => (int) $qty[ $pid ],
				'rev'   => (float) $r,
				'stock' => $pr ? ( $pr->managing_stock() ? (string) (int) $pr->get_stock_quantity() : $pr->get_stock_status() ) : '',
			);
		}
		$bars = array();
		foreach ( $series as $k => $v ) {
			$bars[] = array(
				'k' => $hourly ? $k . ':00' : wp_date( 'j/n', strtotime( $k ), $tz ),
				'v' => round( $v, 2 ),
			);
		}
		$revenue = $sum( $orders );
		wp_send_json_success(
			array(
				'revenue' => round( $revenue, 2 ),
				'prev'    => round( $sum( $before ), 2 ),
				'orders'  => count( $orders ),
				'items'   => $cnt,
				'avg'     => count( $orders ) ? round( $revenue / count( $orders ), 2 ) : 0,
				'bars'    => $bars,
				'top'     => $top,
			)
		);
	}

	/* ---------- bulk prices ---------- */

	public static function ajax_summary() {
		self::guard();
		$orders = wc_get_orders(
			array(
				'status' => array( 'processing', 'on-hold' ),
				'limit'  => -1,
				'return' => 'ids',
			)
		);
		$out = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'   => '_stock_status',
						'value' => 'outofstock',
					),
				),
			)
		);
		wp_send_json_success(
			apply_filters(
				'eshkolit_mgr_summary',
				array(
					'hide_oos'    => self::oos_rule_on(),
					'open_orders' => count( $orders ),
					'outofstock'  => (int) $out->found_posts,
				)
			)
		);
	}

	public static function ajax_products() {
		self::guard();
		$page     = max( 1, absint( $_POST['page'] ?? 1 ) );
		$search   = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );
		$filter   = sanitize_key( wp_unslash( $_POST['filter'] ?? 'all' ) );
		$per_page = max( 5, min( 100, (int) get_option( 'eshkolit_mgr_per_page', 20 ) ) );

		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( '' !== $search ) {
			$by_sku = wc_get_product_id_by_sku( $search );
			if ( $by_sku ) {
				$args['post__in'] = array( $by_sku );
			} else {
				$args['s'] = $search;
			}
		}
		if ( 'outofstock' === $filter ) {
			$args['meta_query'] = array( array( 'key' => '_stock_status', 'value' => 'outofstock' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		} elseif ( 'featured' === $filter ) {
			$args['tax_query'] = array( array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => 'featured' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		} elseif ( 'sale' === $filter ) {
			$ids              = self::sale_ids();
			$args['post__in'] = $ids ? $ids : array( 0 );
		} elseif ( 'hidden' === $filter ) {
			$args['post_status'] = array( 'draft', 'private' );
		}

		$cat = absint( $_POST['cat'] ?? 0 );
		if ( $cat ) {
			$tax                = isset( $args['tax_query'] ) ? $args['tax_query'] : array();
			$tax[]              = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'term_id',
				'terms'            => array( $cat ),
				'include_children' => true,
			);
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery
		}

		$q    = new WP_Query( $args );
		$rows = array();
		foreach ( $q->posts as $post ) {
			$p = wc_get_product( $post );
			if ( $p ) {
				$rows[] = self::product_row( $p );
			}
		}
		wp_send_json_success(
			array(
				'items' => $rows,
				'total' => (int) $q->found_posts,
				'pages' => (int) $q->max_num_pages,
			)
		);
	}

	public static function ajax_save_product() {
		self::guard();
		$p = wc_get_product( absint( $_POST['id'] ?? 0 ) );
		if ( ! $p || ! current_user_can( 'edit_post', $p->get_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'Product not found.', 'eshkolit' ) ) );
		}
		$field = sanitize_key( wp_unslash( $_POST['field'] ?? '' ) );
		$value = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';

		switch ( $field ) {
			case 'price':
			case 'sale':
				if ( ! $p->is_type( 'simple' ) ) {
					wp_send_json_error( array( 'message' => __( 'Edit variable products in the full editor.', 'eshkolit' ) ) );
				}
				$value = str_replace( ',', '.', trim( $value ) );
				if ( '' !== $value && ( ! is_numeric( $value ) || (float) $value < 0 ) ) {
					wp_send_json_error( array( 'message' => __( 'Enter a valid price.', 'eshkolit' ) ) );
				}
				if ( 'price' === $field ) {
					if ( '' === $value ) {
						wp_send_json_error( array( 'message' => __( 'Enter a valid price.', 'eshkolit' ) ) );
					}
					if ( '' !== $p->get_sale_price() && (float) $value <= (float) $p->get_sale_price() ) {
						wp_send_json_error( array( 'message' => __( 'The sale price must be lower than the price.', 'eshkolit' ) ) );
					}
					$p->set_regular_price( wc_format_decimal( $value ) );
				} else {
					if ( '' !== $value && (float) $value >= (float) $p->get_regular_price() ) {
						wp_send_json_error( array( 'message' => __( 'The sale price must be lower than the price.', 'eshkolit' ) ) );
					}
					$p->set_sale_price( '' === $value ? '' : wc_format_decimal( $value ) );
				}
				break;
			case 'stock_status':
				if ( ! in_array( $value, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
					wp_send_json_error( array( 'message' => __( 'Could not save', 'eshkolit' ) ) );
				}
				$p->set_stock_status( $value );
				break;
			case 'qty':
				if ( ! is_numeric( $value ) || (int) $value < 0 ) {
					wp_send_json_error( array( 'message' => __( 'Could not save', 'eshkolit' ) ) );
				}
				$p->set_manage_stock( true );
				$p->set_stock_quantity( (int) $value );
				break;
			case 'visible':
				$p->set_status( 'yes' === $value ? 'publish' : 'draft' );
				break;
			case 'featured':
				$p->set_featured( 'yes' === $value );
				if ( 'yes' === $value ) {
					// Number the products already featured, so the new one goes last.
					$n = 0;
					foreach ( self::feature_ids() as $fid ) {
						if ( $fid !== $p->get_id() ) {
							update_post_meta( $fid, '_eshkolit_feature_order', $n++ );
						}
					}
					update_post_meta( $p->get_id(), '_eshkolit_feature_order', $n );
				} else {
					delete_post_meta( $p->get_id(), '_eshkolit_feature_order' );
					delete_post_meta( $p->get_id(), '_eshkolit_feature_until' );
				}
				break;
			case 'keep':
				if ( 'yes' === $value ) {
					update_post_meta( $p->get_id(), '_eshkolit_keep_visible', 'yes' );
				} else {
					delete_post_meta( $p->get_id(), '_eshkolit_keep_visible' );
				}
				break;
			case 'cats':
				$ids = array();
				foreach ( explode( ',', $value ) as $id ) {
					$id = absint( $id );
					if ( $id && term_exists( $id, 'product_cat' ) ) {
						$ids[] = $id;
					}
				}
				$ids = array_values( array_unique( $ids ) );
				if ( ! $ids ) {
					$ids = array( (int) get_option( 'default_product_cat', 0 ) );
				}
				$p->set_category_ids( $ids );
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'Could not save', 'eshkolit' ) ) );
		}
		$p->save();
		wc_delete_product_transients( $p->get_id() );
		wp_send_json_success( self::product_row( wc_get_product( $p->get_id() ) ) );
	}

	public static function ajax_orders() {
		self::guard();
		$page   = max( 1, absint( $_POST['page'] ?? 1 ) );
		$filter = sanitize_key( wp_unslash( $_POST['filter'] ?? 'open' ) );
		$search  = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );
		$status  = array( 'processing', 'on-hold' );
		if ( 'all' === $filter || '' !== $search ) {
			$status = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded' );
		} elseif ( in_array( $filter, array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded' ), true ) ) {
			$status = array( $filter );
		}
		$res    = wc_get_orders(
			array(
				'status'   => $status,
				'type'      => 'shop_order',
				's'         => $search,
				'limit'    => 20,
				'paged'    => $page,
				'paginate' => true,
				'orderby'  => 'date',
				'order'    => 'DESC',
			)
		);
		$rows = array();
		foreach ( $res->orders as $o ) {
			if ( ! $o instanceof WC_Order ) { continue; }
			try {
			$rows[] = array(
				'id'      => $o->get_id(),
				'number'  => $o->get_order_number(),
				'date'    => wp_date( 'd/m H:i', $o->get_date_created() ? $o->get_date_created()->getTimestamp() : time() ),
				'name'    => trim( $o->get_formatted_billing_full_name() ),
				'phone'   => $o->get_billing_phone(),
				'city'    => $o->get_shipping_city() ? $o->get_shipping_city() : $o->get_billing_city(),
				'total'   => self::money( $o, (float) $o->get_total() - (float) $o->get_total_refunded() ),
				'refunded' => (float) $o->get_total_refunded() > 0 ? self::money( $o, $o->get_total_refunded() ) : '',
				'items'   => $o->get_item_count(),
				'status'  => $o->get_status(),
				'label'   => wc_get_order_status_name( $o->get_status() ),
				'edit'    => $o->get_edit_order_url(),
			);
		} catch ( \Throwable $e ) { continue; }
		}
		wp_send_json_success(
			array(
				'items' => $rows,
				'pages' => (int) $res->max_num_pages,
				'total' => (int) $res->total,
			)
		);
	}

	public static function ajax_order_status() {
		self::guard();
		$o      = wc_get_order( absint( $_POST['id'] ?? 0 ) );
		$status = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
		if ( ! $o || ! isset( self::order_statuses()[ $status ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not save', 'eshkolit' ) ) );
		}
		$o->update_status( $status, __( 'Changed from the store manager.', 'eshkolit' ) . ' ' );
		wp_send_json_success(
			array(
				'status' => $o->get_status(),
				'label'  => wc_get_order_status_name( $o->get_status() ),
			)
		);
	}
}
