<?php
/**
 * Plugin Name: Clerk
 * Plugin URI: https://clerk.io/
 * Description: Clerk.io Turns More Browsers Into Buyers
 * Version: 4.2.2
 * Author: Clerk.io
 * Author URI: https://clerk.io
 *
 * Text Domain: clerk
 * Domain Path: /i18n/languages/
 * License: MIT
 *
 * @package clerkio/clerk-woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Clerk_Logger Class
 *
 * Clerk Module Core Class
 */
class Clerk_Basket {

	/**
	 * Error and Warning Logger
	 *
	 * @var $logger Clerk_Logger
	 */
	protected $logger;

	/**
	 * Clerk_Basket constructor.
	 */
	public function __construct() {
		$this->init_hooks();
		include_once __DIR__ . '/class-clerk-logger.php';
		include_once __DIR__ . '/clerk-multi-lang-helpers.php';
		if ( clerk_is_wpml_enabled() ) {
			do_action( 'wpml_multilingual_options', 'clerk_options' );
		}
		$this->logger = new Clerk_Logger();
	}

	/**
	 * Init hooks
	 */
	private function init_hooks() {

		$options = clerk_get_options();

		if ( empty( $options['collect_baskets'] ) ) {
			return;
		}

		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'update_basket' ) );
		add_filter( 'template_redirect', array( $this, 'update_basket' ) );
	}

	/**
	 * If collect basket is enabled, track baskets for abandoned cart support.
	 *
	 * @param string|null $url Add to cart action url.
	 * @return string|null
	 */
	public function update_basket( $url = null ) {

		try {

			$options = clerk_get_options();

			global $current_user;
			global $woocommerce;

			// WooCommerce only loads the cart on requests it treats as front-end,
			// so it can be null here (e.g. any URL containing "wp-json/").
			if ( empty( $woocommerce ) || empty( $woocommerce->cart ) ) {
				return $url;
			}

			$items = $woocommerce->cart->get_cart();
			$email = (string) $current_user->user_email;

			if ( empty( $email ) ) {
				$billing_email = filter_input( INPUT_POST, 'billing_email', FILTER_SANITIZE_EMAIL );
				if ( empty( $billing_email ) && function_exists( 'WC' ) && WC()->customer ) {
					$billing_email = WC()->customer->get_billing_email();
				}
				if ( ! empty( $billing_email ) && is_email( $billing_email ) ) {
					$email = (string) $billing_email;
				}
			}

			$add_to_cart_param = false;
			$add_to_cart_param = ( null !== filter_input( INPUT_POST, 'add-to-cart' ) ) ? filter_input( INPUT_POST, 'add-to-cart' ) : $add_to_cart_param;
			$add_to_cart_param = ( null !== filter_input( INPUT_GET, 'add-to-cart' ) ) ? filter_input( INPUT_GET, 'add-to-cart' ) : $add_to_cart_param;

			$removed_item_param = false;
			$removed_item_param = ( null !== filter_input( INPUT_POST, 'removed_item' ) ) ? filter_input( INPUT_POST, 'removed_item' ) : $removed_item_param;
			$removed_item_param = ( null !== filter_input( INPUT_GET, 'removed_item' ) ) ? filter_input( INPUT_GET, 'removed_item' ) : $removed_item_param;

			$product_id_param = false;
			$product_id_param = ( null !== filter_input( INPUT_POST, 'product_id' ) ) ? filter_input( INPUT_POST, 'product_id' ) : $product_id_param;
			$product_id_param = ( null !== filter_input( INPUT_GET, 'product_id' ) ) ? filter_input( INPUT_GET, 'product_id' ) : $product_id_param;

			// Only skip when none of the basket-related params are numeric.
			if ( ! is_numeric( $add_to_cart_param ) && ! is_numeric( $removed_item_param ) && ! is_numeric( $product_id_param ) ) {
				return $url;
			}

			$_product_ids = array();

			foreach ( $items as $item => $values ) {
				if ( ! in_array( $values['data']->get_id(), $_product_ids, true ) ) {
					array_push( $_product_ids, $values['data']->get_id() );
				}
			}

			if ( count( $_product_ids ) > 0 ) {

				if ( ! empty( $email ) ) {

					$_endpoint = 'https://api.clerk.io/v2/log/basket/set';

					$data_string = wp_json_encode(
						array(
							'key'      => $options['public_key'],
							'products' => $_product_ids,
							'email'    => $email,
						)
					);

					$args = array(
						'body'   => $data_string,
						'method' => 'POST',
					);

					wp_remote_request( $_endpoint, $args );

				}
			}
		} catch ( Exception $e ) {

			$this->logger->error( 'ERROR update_basket', array( 'error' => $e->getMessage() ) );

		}

		return $url;
	}
}

new Clerk_Basket();
