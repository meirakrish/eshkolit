<?php
/**
 * Two modules that share helpers:
 *  - "ID number": optional/required ID field with a real check-digit test (classic + block checkout).
 *  - "Phone check": Israeli phone numbers checked and saved in one format (054-1234567, 03-1234567, 1-800-123-456).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eshkolit_Identity {

	const BLOCK_FIELD = 'eshkolit/id-number';

	private static $id_mode;

	/** ID number module. */
	public static function init_id() {
		self::$id_mode = get_option( 'eshkolit_id_mode', 'optional' ); // optional | required
		// Classic checkout + My Account.
		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'classic_field' ) );
		add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'classic_format_id' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_validate_id' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'admin_show_id' ) );
		// Block checkout.
		add_action( 'woocommerce_init', array( __CLASS__, 'block_field' ) );
	}

	/** Phone check module. */
	public static function init_phone() {
		add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'classic_format_phone' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_validate_phone' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'block_phone' ), 5, 1 );
	}

	/* ---------- ID field ---------- */

	public static function label() {
		return __( 'ID number', 'eshkolit' );
	}

	public static function classic_field( $fields ) {
		$fields['billing_id_number'] = array(
			'label'             => self::label(),
			'required'          => 'required' === self::$id_mode,
			'class'             => array( 'form-row-wide' ),
			'priority'          => 25, // after the name fields
			'custom_attributes' => array(
				'inputmode' => 'numeric',
				'maxlength' => '9',
			),
		);
		return $fields;
	}

	public static function block_field() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'                => self::BLOCK_FIELD,
				'label'             => self::label(),
				'optionalLabel'     => __( 'ID number (optional)', 'eshkolit' ),
				'location'          => 'contact',
				'type'              => 'text',
				'required'          => 'required' === self::$id_mode,
				'attributes'        => array(
					'inputmode' => 'numeric',
					'maxLength' => 9,
				),
				'sanitize_callback' => function ( $value ) {
					return preg_replace( '/\D/', '', (string) $value );
				},
				'validate_callback' => function ( $value ) {
					if ( '' === (string) $value ) {
						return; // "required" is checked by WooCommerce itself
					}
					if ( ! Eshkolit_Validate::id_number( $value ) ) {
						return new WP_Error( 'eshkolit_invalid_id', __( 'The ID number is not valid. Please check the digits, including the check digit.', 'eshkolit' ) );
					}
				},
			)
		);
	}

	public static function admin_show_id( $order ) {
		$id = $order->get_meta( '_billing_id_number' );
		if ( $id ) {
			echo '<p><strong>' . esc_html( self::label() ) . ':</strong> ' . esc_html( $id ) . '</p>';
		}
	}

	/* ---------- classic checkout ---------- */

	public static function classic_format_phone( $data ) {
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( ( $data[ "{$type}_country" ] ?? '' ) === 'IL' && ! empty( $data[ "{$type}_phone" ] ) ) {
				$formatted = Eshkolit_Validate::phone( $data[ "{$type}_phone" ] );
				if ( $formatted ) {
					$data[ "{$type}_phone" ] = $formatted;
				}
			}
		}
		return $data;
	}

	public static function classic_format_id( $data ) {
		if ( ! empty( $data['billing_id_number'] ) ) {
			$id = Eshkolit_Validate::id_number( $data['billing_id_number'] );
			if ( $id ) {
				$data['billing_id_number'] = $id;
			}
		}
		return $data;
	}

	/**
	 * @param array    $data
	 * @param WP_Error $errors
	 */
	public static function classic_validate_id( $data, $errors ) {
		if ( ! empty( $data['billing_id_number'] ) && ! Eshkolit_Validate::id_number( $data['billing_id_number'] ) ) {
			$errors->add( 'validation', __( 'The ID number is not valid. Please check the digits, including the check digit.', 'eshkolit' ), array( 'id' => 'billing_id_number' ) );
		}
	}

	/**
	 * @param array    $data
	 * @param WP_Error $errors
	 */
	public static function classic_validate_phone( $data, $errors ) {
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( ( $data[ "{$type}_country" ] ?? '' ) === 'IL' && ! empty( $data[ "{$type}_phone" ] ) && ! Eshkolit_Validate::phone( $data[ "{$type}_phone" ] ) ) {
				$errors->add( 'validation', self::phone_error(), array( 'id' => "{$type}_phone" ) );
			}
		}
	}

	/* ---------- block checkout ---------- */

	/** @param WC_Order $order */
	public static function block_phone( $order ) {
		$changed = false;
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( 'IL' !== $order->{"get_{$type}_country"}() ) {
				continue;
			}
			$phone = $order->{"get_{$type}_phone"}();
			if ( '' === (string) $phone ) {
				continue;
			}
			$formatted = Eshkolit_Validate::phone( $phone );
			if ( ! $formatted ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'eshkolit_invalid_phone', wp_kses( self::phone_error(), array() ), 400 );
			}
			if ( $formatted !== $phone ) {
				$order->{"set_{$type}_phone"}( $formatted );
				$changed = true;
			}
		}
		if ( $changed ) {
			$order->save();
		}
	}

	public static function phone_error() {
		return __( 'Please enter a valid Israeli phone number, for example 054-1234567 or 03-1234567.', 'eshkolit' );
	}
}
