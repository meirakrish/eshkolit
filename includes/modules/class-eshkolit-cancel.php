<?php
/**
 * Module: "ביטול עסקה" — a cancellation form under the Israeli Consumer Protection Law.
 *  - Form (shortcode [eshkolit_cancel_form]) where the customer picks the order and the products to cancel.
 *  - Checks the cancellation window (default 14 days from delivery / order completion).
 *  - Calculates the cancellation fee: the lower of 5% and ₪100, or none.
 *  - Sends a confirmation to the customer and a notice to the store, and keeps every request in a log
 *    (WooCommerce → Cancellation requests) with status, fee and a one-click refund record.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Cancel {

	const CPT = 'eshkolit_cancel';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_shortcode( 'eshkolit_cancel_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_create_page' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'account_action' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );

		// Admin: list columns, details box, save, refund.
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_eshkolit_cancel_refund', array( __CLASS__, 'refund' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
	}

	/* ---------- settings ---------- */

	public static function fields() {
		return array(
			array(
				'title' => __( 'Order cancellation', 'eshkolit' ),
				'type'  => 'title',
				'desc'  => __( 'A cancellation form for online purchases, as the Israeli Consumer Protection Law requires. Customers can cancel within the window and you get a log of every request.', 'eshkolit' ),
				'id'    => 'eshkolit_cancel_section',
			),
			array(
				'title'             => __( 'Cancellation window (days)', 'eshkolit' ),
				'desc'              => __( 'The law gives 14 days from receiving the product.', 'eshkolit' ),
				'id'                => 'eshkolit_cancel_days',
				'type'              => 'number',
				'default'           => '14',
				'custom_attributes' => array(
					'min' => '1',
					'max' => '365',
				),
			),
			array(
				'title'   => __( 'Window starts from', 'eshkolit' ),
				'desc'    => __( 'When the order is marked "Completed" is the closest to the delivery date. If it was never completed, the order date is used.', 'eshkolit' ),
				'id'      => 'eshkolit_cancel_from',
				'type'    => 'select',
				'default' => 'completed',
				'options' => array(
					'completed' => __( 'Order completed (delivery)', 'eshkolit' ),
					'created'   => __( 'Order date', 'eshkolit' ),
				),
			),
			array(
				'title'   => __( 'Requests after the window', 'eshkolit' ),
				'desc'    => __( 'The window is longer for new immigrants, people with disabilities and customers aged 65+ (up to 4 months after a conversation with the store). "Mark as late" accepts the request and marks it so you can decide.', 'eshkolit' ),
				'id'      => 'eshkolit_cancel_late',
				'type'    => 'select',
				'default' => 'flag',
				'options' => array(
					'flag'  => __( 'Accept and mark as late', 'eshkolit' ),
					'block' => __( 'Do not accept', 'eshkolit' ),
				),
			),
			array(
				'title'   => __( 'Cancellation fee', 'eshkolit' ),
				'desc'    => __( 'Charge the legal maximum: 5% of the cancelled products or ₪100, whichever is lower. You can waive it per request, for example for a defective product.', 'eshkolit' ),
				'id'      => 'eshkolit_cancel_fee',
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'title'   => __( 'Send notices to', 'eshkolit' ),
				'desc'    => __( 'Email address that gets a message for every new request.', 'eshkolit' ),
				'id'      => 'eshkolit_cancel_email',
				'type'    => 'email',
				'default' => '',
				'css'     => 'min-width:300px',
			),
			array(
				'title'    => __( 'Cancellation page', 'eshkolit' ),
				'desc'     => __( 'The page with the form (shortcode [eshkolit_cancel_form]). It is created for you when the module is switched on.', 'eshkolit' ),
				'id'       => 'eshkolit_cancel_page_id',
				'type'     => 'single_select_page',
				'class'    => 'wc-enhanced-select-nostd',
				'css'      => 'min-width:300px',
				'default'  => '',
				'desc_tip' => false,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'eshkolit_cancel_section',
			),
		);
	}

	/* ---------- data type ---------- */

	public static function register() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => __( 'Cancellation requests', 'eshkolit' ),
					'singular_name' => __( 'Cancellation request', 'eshkolit' ),
					'edit_item'     => __( 'Cancellation request', 'eshkolit' ),
					'search_items'  => __( 'Search requests', 'eshkolit' ),
					'not_found'     => __( 'No cancellation requests yet.', 'eshkolit' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'woocommerce',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array(
					'edit_post'          => 'manage_woocommerce',
					'read_post'          => 'manage_woocommerce',
					'delete_post'        => 'manage_woocommerce',
					'edit_posts'         => 'manage_woocommerce',
					'edit_others_posts'  => 'manage_woocommerce',
					'delete_posts'       => 'manage_woocommerce',
					'publish_posts'      => 'manage_woocommerce',
					'read_private_posts' => 'manage_woocommerce',
					'create_posts'       => 'do_not_allow',
				),
				'map_meta_cap'    => false,
			)
		);
	}

	public static function statuses() {
		return array(
			'new'      => __( 'New', 'eshkolit' ),
			'approved' => __( 'Approved', 'eshkolit' ),
			'refunded' => __( 'Refunded', 'eshkolit' ),
			'rejected' => __( 'Rejected', 'eshkolit' ),
		);
	}

	/* ---------- the page ---------- */

	public static function page_id() {
		return (int) get_option( 'eshkolit_cancel_page_id', 0 );
	}

	public static function page_url( $order_id = 0 ) {
		$id  = self::page_id();
		$url = $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : '';
		if ( $url && $order_id ) {
			$url = add_query_arg( 'order', (int) $order_id, $url );
		}
		return $url;
	}

	/** Creates the cancellation page once, the first time the module is on. */
	public static function maybe_create_page() {
		if ( self::page_id() && get_post( self::page_id() ) ) {
			return;
		}
		if ( 'done' === get_option( 'eshkolit_cancel_page_created' ) ) {
			return;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Cancel transaction', 'eshkolit' ),
				'post_name'    => 'cancel-order',
				'post_content' => '<!-- wp:paragraph --><p>' . esc_html( self::policy_text() ) . '</p><!-- /wp:paragraph --><!-- wp:shortcode -->[eshkolit_cancel_form]<!-- /wp:shortcode -->',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_option( 'eshkolit_cancel_page_id', $id );
		}
		update_option( 'eshkolit_cancel_page_created', 'done' );
	}

	public static function policy_text() {
		$days = max( 1, (int) get_option( 'eshkolit_cancel_days', 14 ) );
		return sprintf(
			/* translators: %d: number of days */
			__( 'You can cancel an online purchase within %d days of receiving the product. Fill in the form below with your order number and email. If a cancellation fee applies, it will not exceed 5%% of the price of the cancelled products or ₪100, whichever is lower. The refund is made within 14 days of your notice.', 'eshkolit' ),
			$days
		);
	}

	public static function assets() {
		if ( ! self::is_form_page() ) {
			return;
		}
		wp_enqueue_style( 'eshkolit-cancel', ESHKOLIT_URL . 'assets/css/cancel.css', array(), ESHKOLIT_VERSION );
	}

	/** Admin script for the request screen only. */
	public static function admin_assets() {
		$screen = get_current_screen();
		if ( $screen && self::CPT === $screen->post_type ) {
			wp_enqueue_script( 'eshkolit-cancel-admin', ESHKOLIT_URL . 'assets/js/cancel-admin.js', array(), ESHKOLIT_VERSION, true );
		}
	}

	private static function is_form_page() {
		$id = self::page_id();
		return $id && is_page( $id );
	}

	/** "Request cancellation" button next to each order in My Account. */
	public static function account_action( $actions, $order ) {
		$url = self::page_url( $order->get_id() );
		if ( $url && ! in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) && time() <= self::window_end( $order ) ) {
			$actions['eshkolit_cancel'] = array(
				'url'  => $url,
				'name' => __( 'Cancel transaction', 'eshkolit' ),
			);
		}
		return $actions;
	}

	/* ---------- the order ---------- */

	/** Finds the order for a number + email; null when they do not match (the same answer for both, to not leak orders). */
	private static function find_order( $number, $email ) {
		$order = wc_get_order( absint( preg_replace( '/\D/', '', (string) $number ) ) );
		if ( ! $order || ! is_a( $order, 'WC_Order' ) || 'shop_order_refund' === $order->get_type() ) {
			return null;
		}
		if ( strtolower( trim( $order->get_billing_email() ) ) !== strtolower( trim( (string) $email ) ) || '' === trim( $order->get_billing_email() ) ) {
			return null;
		}
		return $order;
	}

	/** Start of the window for this order, as a timestamp. */
	public static function window_start( $order ) {
		if ( 'completed' === get_option( 'eshkolit_cancel_from', 'completed' ) && $order->get_date_completed() ) {
			return $order->get_date_completed()->getTimestamp();
		}
		return $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
	}

	public static function window_end( $order ) {
		return self::window_start( $order ) + max( 1, (int) get_option( 'eshkolit_cancel_days', 14 ) ) * DAY_IN_SECONDS;
	}

	/** Cancellation fee: 5% of the amount, at most ₪100. */
	public static function fee( $amount ) {
		if ( 'no' === get_option( 'eshkolit_cancel_fee', 'yes' ) ) {
			return 0.0;
		}
		return round( min( $amount * 0.05, 100 ), 2 );
	}

	/** Items of an order that can be cancelled: id => [name, total with tax]. */
	private static function items( $order ) {
		$out = array();
		foreach ( $order->get_items() as $id => $item ) {
			$out[ $id ] = array(
				'name'  => $item->get_name(),
				'qty'   => $item->get_quantity(),
				'total' => (float) $item->get_total() + (float) $item->get_total_tax(),
			);
		}
		return $out;
	}

	/* ---------- the form ---------- */

	public static function shortcode() {
		$msg   = '';
		$state = isset( $_GET['eshkolit_c'] ) ? sanitize_key( wp_unslash( $_GET['eshkolit_c'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		ob_start();
		echo '<div class="ilc-cancel" dir="rtl">';

		if ( 'sent' === $state ) {
			$ref = isset( $_GET['ref'] ) ? absint( $_GET['ref'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="ilc-cancel-ok"><strong>' . esc_html__( 'Your cancellation request was received.', 'eshkolit' ) . '</strong>';
			if ( $ref ) {
				echo '<br>' . esc_html( sprintf( /* translators: %d: request number */ __( 'Request number: %d. A confirmation was sent to your email.', 'eshkolit' ), $ref ) );
			}
			echo '</div></div>';
			return ob_get_clean();
		}

		$err = get_transient( 'eshkolit_cancel_err_' . self::visitor_key() );
		if ( $err ) {
			echo '<div class="ilc-cancel-err" role="alert">' . esc_html( $err ) . '</div>';
			delete_transient( 'eshkolit_cancel_err_' . self::visitor_key() );
		}

		// Step 2: the order was found, choose the products.
		$order = null;
		if ( isset( $_GET['order'], $_GET['eshkolit_k'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$order = self::order_from_key( absint( $_GET['order'] ), sanitize_text_field( wp_unslash( $_GET['eshkolit_k'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( $order ) {
			self::items_form( $order );
		} else {
			self::lookup_form();
		}
		echo '</div>';
		return ob_get_clean();
	}

	private static function lookup_form() {
		$number = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$user   = wp_get_current_user();
		$email  = $user && $user->exists() ? $user->user_email : '';
		?>
		<form method="post" class="ilc-cancel-form">
			<?php wp_nonce_field( 'eshkolit_cancel_lookup', 'eshkolit_nonce' ); ?>
			<input type="hidden" name="eshkolit_cancel_step" value="lookup">
			<p><?php echo esc_html( self::policy_text() ); ?></p>
			<p>
				<label for="eshkolit_order"><?php esc_html_e( 'Order number', 'eshkolit' ); ?></label>
				<input type="text" id="eshkolit_order" name="eshkolit_order" value="<?php echo esc_attr( $number ); ?>" inputmode="numeric" required>
			</p>
			<p>
				<label for="eshkolit_email"><?php esc_html_e( 'Email used for the order', 'eshkolit' ); ?></label>
				<input type="email" id="eshkolit_email" name="eshkolit_email" value="<?php echo esc_attr( $email ); ?>" required>
			</p>
			<p class="ilc-hp" aria-hidden="true"><input type="text" name="eshkolit_website" tabindex="-1" autocomplete="off"></p>
			<p><button type="submit" class="button"><?php esc_html_e( 'Continue', 'eshkolit' ); ?></button></p>
		</form>
		<?php
	}

	private static function items_form( $order ) {
		$end    = self::window_end( $order );
		$late   = time() > $end;
		$items  = self::items( $order );
		$locale = get_locale();
		?>
		<form method="post" class="ilc-cancel-form">
			<?php wp_nonce_field( 'eshkolit_cancel_submit', 'eshkolit_nonce' ); ?>
			<input type="hidden" name="eshkolit_cancel_step" value="submit">
			<input type="hidden" name="eshkolit_order" value="<?php echo esc_attr( $order->get_id() ); ?>">
			<input type="hidden" name="eshkolit_k" value="<?php echo esc_attr( self::key( $order ) ); ?>">
			<h3><?php echo esc_html( sprintf( /* translators: %d: order number */ __( 'Order #%d', 'eshkolit' ), $order->get_order_number() ) ); ?></h3>
			<?php if ( $late ) : ?>
				<p class="ilc-cancel-err"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'The cancellation window for this order ended on %s.', 'eshkolit' ), wp_date( get_option( 'date_format' ), $end ) ) ); ?>
				<?php if ( 'flag' === get_option( 'eshkolit_cancel_late', 'flag' ) ) : ?>
					<br><?php esc_html_e( 'You can still send a request. The store will review it, and a longer window applies to new immigrants, people with disabilities and customers aged 65 and over.', 'eshkolit' ); ?>
				<?php endif; ?></p>
			<?php endif; ?>
			<?php if ( ! $late || 'flag' === get_option( 'eshkolit_cancel_late', 'flag' ) ) : ?>
				<fieldset>
					<legend><?php esc_html_e( 'Products to cancel', 'eshkolit' ); ?></legend>
					<?php foreach ( $items as $id => $it ) : ?>
						<label class="ilc-cancel-item">
							<input type="checkbox" name="eshkolit_items[]" value="<?php echo esc_attr( $id ); ?>" checked>
							<?php echo esc_html( $it['name'] . ' × ' . $it['qty'] ); ?>
							<span><?php echo wp_kses_post( wc_price( $it['total'], array( 'currency' => $order->get_currency() ) ) ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<p>
					<label for="eshkolit_reason"><?php esc_html_e( 'Reason (optional)', 'eshkolit' ); ?></label>
					<textarea id="eshkolit_reason" name="eshkolit_reason" rows="3"></textarea>
				</p>
				<?php if ( 'no' !== get_option( 'eshkolit_cancel_fee', 'yes' ) ) : ?>
					<p class="ilc-cancel-note"><?php esc_html_e( 'A cancellation fee of up to 5% of the cancelled products, not more than ₪100, may be charged.', 'eshkolit' ); ?></p>
				<?php endif; ?>
				<p><button type="submit" class="button"><?php esc_html_e( 'Send cancellation request', 'eshkolit' ); ?></button></p>
			<?php endif; ?>
		</form>
		<?php
		unset( $locale );
	}

	/** A signed key so that step 2 does not need the email in the URL. */
	private static function key( $order ) {
		return substr( wp_hash( 'eshkolit_cancel|' . $order->get_id() . '|' . $order->get_billing_email() ), 0, 20 );
	}

	private static function order_from_key( $order_id, $key ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! hash_equals( self::key( $order ), $key ) ) {
			return null;
		}
		return $order;
	}

	private static function visitor_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return md5( $ip . '|' . get_current_user_id() );
	}

	private static function fail( $message ) {
		set_transient( 'eshkolit_cancel_err_' . self::visitor_key(), $message, 120 );
		wp_safe_redirect( self::page_url() ?: home_url( '/' ) );
		exit;
	}

	/* ---------- handling the form ---------- */

	public static function handle() {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || empty( $_POST['eshkolit_cancel_step'] ) || ! self::is_form_page() ) {
			return;
		}
		$step = sanitize_key( wp_unslash( $_POST['eshkolit_cancel_step'] ) );
		if ( empty( $_POST['eshkolit_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['eshkolit_nonce'] ) ), 'lookup' === $step ? 'eshkolit_cancel_lookup' : 'eshkolit_cancel_submit' ) ) {
			self::fail( __( 'The form has expired. Please try again.', 'eshkolit' ) );
		}
		if ( ! empty( $_POST['eshkolit_website'] ) ) { // honeypot
			self::fail( __( 'Something went wrong. Please try again.', 'eshkolit' ) );
		}

		if ( 'lookup' === $step ) {
			$order = self::find_order( sanitize_text_field( wp_unslash( $_POST['eshkolit_order'] ?? '' ) ), sanitize_email( wp_unslash( $_POST['eshkolit_email'] ?? '' ) ) );
			if ( ! $order ) {
				self::fail( __( 'We could not find an order with this number and email.', 'eshkolit' ) );
			}
			wp_safe_redirect( add_query_arg( array( 'order' => $order->get_id(), 'eshkolit_k' => self::key( $order ) ), self::page_url() ) );
			exit;
		}

		// Submit.
		$order = self::order_from_key( absint( $_POST['eshkolit_order'] ?? 0 ), sanitize_text_field( wp_unslash( $_POST['eshkolit_k'] ?? '' ) ) );
		if ( ! $order ) {
			self::fail( __( 'We could not find an order with this number and email.', 'eshkolit' ) );
		}
		$late = time() > self::window_end( $order );
		if ( $late && 'block' === get_option( 'eshkolit_cancel_late', 'flag' ) ) {
			self::fail( __( 'The cancellation window for this order has ended.', 'eshkolit' ) );
		}
		$all    = self::items( $order );
		$chosen = array_intersect( array_map( 'absint', (array) ( $_POST['eshkolit_items'] ?? array() ) ), array_keys( $all ) );
		if ( ! $chosen ) {
			self::fail( __( 'Choose at least one product to cancel.', 'eshkolit' ) );
		}
		$id = self::create( $order, $chosen, sanitize_textarea_field( wp_unslash( $_POST['eshkolit_reason'] ?? '' ) ), $late );
		wp_safe_redirect( add_query_arg( array( 'eshkolit_c' => 'sent', 'ref' => $id ), self::page_url() ) );
		exit;
	}

	/** Saves the request, notes the order and sends the emails. Returns the request id. */
	public static function create( $order, $item_ids, $reason, $late ) {
		$all    = self::items( $order );
		$amount = 0.0;
		$lines  = array();
		foreach ( $item_ids as $iid ) {
			$amount  += $all[ $iid ]['total'];
			$lines[]  = $all[ $iid ]['name'] . ' × ' . $all[ $iid ]['qty'];
		}
		$fee = self::fee( $amount );
		$id  = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				'post_title'  => sprintf( /* translators: %s: order number */ __( 'Order #%s', 'eshkolit' ), $order->get_order_number() ),
			)
		);
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $id, '_eshkolit_order', $order->get_id() );
		update_post_meta( $id, '_eshkolit_status', 'new' );
		update_post_meta( $id, '_eshkolit_items', array_values( $item_ids ) );
		update_post_meta( $id, '_eshkolit_lines', $lines );
		update_post_meta( $id, '_eshkolit_amount', $amount );
		update_post_meta( $id, '_eshkolit_fee', $fee );
		update_post_meta( $id, '_eshkolit_late', $late ? 'yes' : 'no' );
		update_post_meta( $id, '_eshkolit_reason', $reason );
		update_post_meta( $id, '_eshkolit_deadline', time() + 14 * DAY_IN_SECONDS );

		$order->update_meta_data( '_eshkolit_cancel_request', $id );
		$order->add_order_note(
			sprintf(
				/* translators: %d: request number */
				__( 'Cancellation request #%d received from the customer.', 'eshkolit' ),
				$id
			) . ( $late ? ' ' . __( '(After the cancellation window.)', 'eshkolit' ) : '' )
		);
		$order->save();

		self::mails( $id, $order, $lines, $amount, $fee, $late, $reason );
		return $id;
	}

	private static function mails( $id, $order, $lines, $amount, $fee, $late, $reason ) {
		$shop    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$list    = '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></ul>';
		$money   = static function ( $v ) use ( $order ) {
			return wp_strip_all_tags( wc_price( $v, array( 'currency' => $order->get_currency() ) ) );
		};

		$body  = '<div dir="rtl" style="text-align:right;font-family:Arial,sans-serif">';
		$body .= '<p>' . esc_html( sprintf( /* translators: %d: request number */ __( 'Your cancellation request #%d was received.', 'eshkolit' ), $id ) ) . '</p>';
		$body .= '<p>' . esc_html( sprintf( /* translators: %s: order number */ __( 'Order #%s — products to cancel:', 'eshkolit' ), $order->get_order_number() ) ) . '</p>' . $list;
		$body .= '<p>' . esc_html( sprintf( /* translators: %s: amount */ __( 'Value of the products: %s', 'eshkolit' ), $money( $amount ) ) ) . '</p>';
		if ( $fee > 0 ) {
			$body .= '<p>' . esc_html( sprintf( /* translators: %s: amount */ __( 'A cancellation fee of up to %s may be deducted from the refund.', 'eshkolit' ), $money( $fee ) ) ) . '</p>';
		}
		$body .= '<p>' . esc_html__( 'We will get back to you shortly. If the cancellation is approved, the refund is made within 14 days of your notice.', 'eshkolit' ) . '</p>';
		$body .= '<p>' . esc_html( $shop ) . '</p></div>';
		if ( is_email( $order->get_billing_email() ) ) {
			wp_mail( $order->get_billing_email(), sprintf( /* translators: 1: store, 2: number */ __( '%1$s — cancellation request #%2$d', 'eshkolit' ), $shop, $id ), $body, $headers );
		}

		$to = get_option( 'eshkolit_cancel_email' );
		$to = is_email( $to ) ? $to : get_option( 'admin_email' );
		$an  = '<div dir="rtl" style="text-align:right;font-family:Arial,sans-serif">';
		$an .= '<p>' . esc_html( sprintf( /* translators: 1: request number, 2: order number */ __( 'New cancellation request #%1$d for order #%2$s.', 'eshkolit' ), $id, $order->get_order_number() ) ) . ( $late ? ' <strong>' . esc_html__( 'After the cancellation window.', 'eshkolit' ) . '</strong>' : '' ) . '</p>';
		$an .= $list . '<p>' . esc_html( sprintf( /* translators: 1: amount, 2: fee */ __( 'Value: %1$s. Fee: %2$s.', 'eshkolit' ), $money( $amount ), $money( $fee ) ) ) . '</p>';
		if ( $reason ) {
			$an .= '<p>' . esc_html__( 'Reason:', 'eshkolit' ) . ' ' . esc_html( $reason ) . '</p>';
		}
		$an .= '<p><a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ) . '">' . esc_html__( 'Open the request', 'eshkolit' ) . '</a></p></div>';
		wp_mail( $to, sprintf( /* translators: %d: request number */ __( 'New cancellation request #%d', 'eshkolit' ), $id ), $an, $headers );
	}

	/* ---------- admin ---------- */

	public static function columns( $cols ) {
		return array(
			'cb'        => $cols['cb'] ?? '',
			'title'     => __( 'Request', 'eshkolit' ),
			'eshkolit_cust'  => __( 'Customer', 'eshkolit' ),
			'eshkolit_state' => __( 'Status', 'eshkolit' ),
			'eshkolit_fee'   => __( 'Value / fee', 'eshkolit' ),
			'eshkolit_due'   => __( 'Refund by', 'eshkolit' ),
			'date'      => __( 'Date', 'eshkolit' ),
		);
	}

	public static function column( $col, $id ) {
		$order = wc_get_order( (int) get_post_meta( $id, '_eshkolit_order', true ) );
		if ( 'eshkolit_cust' === $col ) {
			echo $order ? esc_html( trim( $order->get_formatted_billing_full_name() ) . ' — ' . $order->get_billing_email() ) : '—'; // phpcs:ignore
		} elseif ( 'eshkolit_state' === $col ) {
			$st = self::statuses();
			echo esc_html( $st[ get_post_meta( $id, '_eshkolit_status', true ) ] ?? '' );
			if ( 'yes' === get_post_meta( $id, '_eshkolit_late', true ) ) {
				echo ' <span style="color:#b32d2e">(' . esc_html__( 'late', 'eshkolit' ) . ')</span>';
			}
		} elseif ( 'eshkolit_fee' === $col ) {
			echo wp_kses_post( wc_price( (float) get_post_meta( $id, '_eshkolit_amount', true ) ) . ' / ' . wc_price( (float) get_post_meta( $id, '_eshkolit_fee', true ) ) );
		} elseif ( 'eshkolit_due' === $col ) {
			$st = get_post_meta( $id, '_eshkolit_status', true );
			echo in_array( $st, array( 'new', 'approved' ), true ) ? esc_html( wp_date( get_option( 'date_format' ), (int) get_post_meta( $id, '_eshkolit_deadline', true ) ) ) : '—';
		}
	}

	public static function metabox() {
		add_meta_box( 'eshkolit_cancel', __( 'Request details', 'eshkolit' ), array( __CLASS__, 'box' ), self::CPT, 'normal', 'high' );
	}

	public static function box( $post ) {
		$id     = $post->ID;
		$order  = wc_get_order( (int) get_post_meta( $id, '_eshkolit_order', true ) );
		$status = get_post_meta( $id, '_eshkolit_status', true );
		wp_nonce_field( 'eshkolit_cancel_save', 'eshkolit_cancel_nonce' );
		echo '<table class="form-table"><tbody>';
		if ( $order ) {
			echo '<tr><th>' . esc_html__( 'Order', 'eshkolit' ) . '</th><td><a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a> — ' . esc_html( trim( $order->get_formatted_billing_full_name() ) ) . ', ' . esc_html( $order->get_billing_email() ) . ' ' . esc_html( $order->get_billing_phone() ) . '</td></tr>';
			echo '<tr><th>' . esc_html__( 'Cancellation window', 'eshkolit' ) . '</th><td>' . esc_html( wp_date( get_option( 'date_format' ), self::window_start( $order ) ) . ' → ' . wp_date( get_option( 'date_format' ), self::window_end( $order ) ) ) . ( 'yes' === get_post_meta( $id, '_eshkolit_late', true ) ? ' <strong style="color:#b32d2e">' . esc_html__( 'The request came after the window.', 'eshkolit' ) . '</strong>' : '' ) . '</td></tr>';
		}
		echo '<tr><th>' . esc_html__( 'Products', 'eshkolit' ) . '</th><td>' . wp_kses_post( implode( '<br>', array_map( 'esc_html', (array) get_post_meta( $id, '_eshkolit_lines', true ) ) ) ) . '</td></tr>';
		$reason = get_post_meta( $id, '_eshkolit_reason', true );
		if ( $reason ) {
			echo '<tr><th>' . esc_html__( 'Reason', 'eshkolit' ) . '</th><td>' . esc_html( $reason ) . '</td></tr>';
		}
		echo '<tr><th>' . esc_html__( 'Value of the products', 'eshkolit' ) . '</th><td>' . wp_kses_post( wc_price( (float) get_post_meta( $id, '_eshkolit_amount', true ) ) ) . '</td></tr>';
		echo '<tr><th><label for="eshkolit_fee">' . esc_html__( 'Cancellation fee', 'eshkolit' ) . '</label></th><td><input type="number" step="0.01" min="0" id="eshkolit_fee" name="eshkolit_fee" value="' . esc_attr( get_post_meta( $id, '_eshkolit_fee', true ) ) . '" style="width:110px"> <span class="description">' . esc_html__( 'Set 0 to waive it, for example for a defective product.', 'eshkolit' ) . '</span></td></tr>';
		echo '<tr><th><label for="eshkolit_status">' . esc_html__( 'Status', 'eshkolit' ) . '</label></th><td><select id="eshkolit_status" name="eshkolit_status">';
		foreach ( self::statuses() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $status, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="eshkolit_note">' . esc_html__( 'Internal note', 'eshkolit' ) . '</label></th><td><textarea id="eshkolit_note" name="eshkolit_note" rows="3" style="width:100%">' . esc_textarea( get_post_meta( $id, '_eshkolit_note', true ) ) . '</textarea></td></tr>';
		echo '</tbody></table>';

		if ( $order && 'refunded' !== $status && 'rejected' !== $status ) {
			$net = max( 0, (float) get_post_meta( $id, '_eshkolit_amount', true ) - (float) get_post_meta( $id, '_eshkolit_fee', true ) );
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=eshkolit_cancel_refund&request=' . $id ), 'eshkolit_cancel_refund_' . $id );
			echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '" data-eshkolit-confirm="' . esc_attr( __( 'Record a refund on the order?', 'eshkolit' ) ) . '">' . esc_html( sprintf( /* translators: %s: amount */ __( 'Record refund of %s on the order', 'eshkolit' ), wp_strip_all_tags( wc_price( $net ) ) ) ) . '</a> ';
			echo '<span class="description">' . esc_html__( 'This records the refund in WooCommerce and updates the stock. It does not move money: refund the payment with your payment provider.', 'eshkolit' ) . '</span></p>';
		}
	}

	public static function save( $id ) {
		if ( ! isset( $_POST['eshkolit_cancel_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['eshkolit_cancel_nonce'] ) ), 'eshkolit_cancel_save' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( isset( $_POST['eshkolit_fee'] ) ) {
			update_post_meta( $id, '_eshkolit_fee', max( 0, round( (float) sanitize_text_field( wp_unslash( $_POST['eshkolit_fee'] ) ), 2 ) ) );
		}
		if ( isset( $_POST['eshkolit_note'] ) ) {
			update_post_meta( $id, '_eshkolit_note', sanitize_textarea_field( wp_unslash( $_POST['eshkolit_note'] ) ) );
		}
		if ( isset( $_POST['eshkolit_status'] ) ) {
			$new = sanitize_key( wp_unslash( $_POST['eshkolit_status'] ) );
			$old = get_post_meta( $id, '_eshkolit_status', true );
			if ( isset( self::statuses()[ $new ] ) && $new !== $old ) {
				update_post_meta( $id, '_eshkolit_status', $new );
				$order = wc_get_order( (int) get_post_meta( $id, '_eshkolit_order', true ) );
				if ( $order ) {
					$st = self::statuses();
					/* translators: 1: request number, 2: status */
					$order->add_order_note( sprintf( __( 'Cancellation request #%1$d: status changed to "%2$s".', 'eshkolit' ), $id, $st[ $new ] ) );
				}
			}
		}
	}

	/** Records a refund of (products − fee) on the order. */
	public static function refund() {
		$id = isset( $_GET['request'] ) ? absint( $_GET['request'] ) : 0;
		if ( ! $id || ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'eshkolit_cancel_refund_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'eshkolit' ) );
		}
		$order = wc_get_order( (int) get_post_meta( $id, '_eshkolit_order', true ) );
		$back  = admin_url( 'post.php?post=' . $id . '&action=edit' );
		if ( ! $order ) {
			wp_safe_redirect( add_query_arg( 'eshkolit_msg', 'noorder', $back ) );
			exit;
		}
		$amount = (float) get_post_meta( $id, '_eshkolit_amount', true );
		$net    = round( max( 0, $amount - (float) get_post_meta( $id, '_eshkolit_fee', true ) ), 2 );
		$max    = (float) $order->get_remaining_refund_amount();
		$net    = min( $net, $max );
		if ( $net <= 0 ) {
			wp_safe_redirect( add_query_arg( 'eshkolit_msg', 'nothing', $back ) );
			exit;
		}
		$lines = array();
		foreach ( (array) get_post_meta( $id, '_eshkolit_items', true ) as $iid ) {
			$item = $order->get_item( $iid );
			if ( $item ) {
				$lines[ $iid ] = array(
					'qty'          => $item->get_quantity(),
					'refund_total' => 0,
				);
			}
		}
		$refund = wc_create_refund(
			array(
				'order_id'       => $order->get_id(),
				'amount'         => $net,
				'reason'         => sprintf( /* translators: %d: request number */ __( 'Cancellation request #%d', 'eshkolit' ), $id ),
				'refund_payment' => false,
				'restock_items'  => true,
				'line_items'     => $lines,
			)
		);
		if ( is_wp_error( $refund ) ) {
			wp_safe_redirect( add_query_arg( 'eshkolit_msg', 'failed', $back ) );
			exit;
		}
		update_post_meta( $id, '_eshkolit_status', 'refunded' );
		$order->add_order_note( sprintf( /* translators: 1: request number, 2: amount */ __( 'Cancellation request #%1$d: refund of %2$s recorded.', 'eshkolit' ), $id, wp_strip_all_tags( wc_price( $net ) ) ) );
		wp_safe_redirect( add_query_arg( 'eshkolit_msg', 'refunded', $back ) );
		exit;
	}

	public static function admin_notice() {
		if ( empty( $_GET['eshkolit_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$map = array(
			'refunded' => array( 'success', __( 'The refund was recorded on the order.', 'eshkolit' ) ),
			'nothing'  => array( 'warning', __( 'Nothing left to refund on this order.', 'eshkolit' ) ),
			'noorder'  => array( 'error', __( 'The order of this request no longer exists.', 'eshkolit' ) ),
			'failed'   => array( 'error', __( 'WooCommerce could not record the refund.', 'eshkolit' ) ),
		);
		$k = sanitize_key( wp_unslash( $_GET['eshkolit_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $map[ $k ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $map[ $k ][0] ), esc_html( $map[ $k ][1] ) );
		}
	}
}
