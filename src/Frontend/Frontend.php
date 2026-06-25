<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       #
 * @since      1.0.0
 *
 * @package    Esraw
 * @subpackage Esraw/public
 */

namespace EasyShippingRate\Frontend;

use EasyShippingRate\ShippingMethod;

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Esraw
 * @subpackage Esraw/public
 */
class Frontend {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Cached shipping-method instances, keyed by instance id.
	 *
	 * @var ShippingMethod[]
	 */
	private $methods = array();

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string $plugin_name       The name of the plugin.
	 * @param      string $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Reuse a single method instance per rate, instead of rebuilding it on every
	 * cart/checkout hook (each rebuild re-reads options from the database).
	 *
	 * @param int $instance_id Shipping method instance id.
	 * @return ShippingMethod
	 */
	private function get_method( $instance_id ) {
		$instance_id = absint( $instance_id );
		if ( ! isset( $this->methods[ $instance_id ] ) ) {
			$this->methods[ $instance_id ] = new ShippingMethod( $instance_id );
		}
		return $this->methods[ $instance_id ];
	}

	public function display_shipping_description_on_cart( $method, $index ) {
		$easy_shipping        = $this->get_method( $method->get_instance_id() );
		$description_for_user = $easy_shipping->get_translated_instance_option( ShippingMethod::METHOD_DESCRIPTION, 'Method description', '' );
		$delivery_days        = $easy_shipping->get_option( ShippingMethod::METHOD_ESTIMATED_DELIVERY, '' );

		if ( $description_for_user ) {
			?>
				<small><p class="shipping-method-description"><?php echo wp_kses_post( $description_for_user ); ?></p></small>
			<?php
		}
		if ( $delivery_days ) {
			$estimated_date = wp_date( 'l, d F Y', strtotime( '+' . $delivery_days . ' day' ) );
			if ( $estimated_date ) {
				?>
					<div>
						<small>
							<strong><?php esc_html_e( 'Estimated Delivery Date', 'easy-shipping-rate' ); ?>:</strong> <?php echo esc_html( $estimated_date ); ?>
						</small>
					</div>
				<?php
			}
		}
	}

	public function hide_shipping_when_free_is_available( $rates, $package ) {
		$esraw_meth_general = $this->get_method( 0 );
		if ( 'hide_all' !== $esraw_meth_general->get_option( ShippingMethod::CONFIG_HIDE_ALL ) ) {
			return $rates;
		}
		$free = array();

		foreach ( $rates as $method_key => $pack_method ) {
			if ( $pack_method->get_method_id() === ShippingMethod::METHOD_ID ) {
				$esraw_meth = $this->get_method( $pack_method->get_instance_id() );

				if ( $esraw_meth->is_available( $package ) && $esraw_meth->is_free_shipping ) {
					$free[ $method_key ] = $pack_method;
					break;
				}
			} elseif ( 'free_shipping' === $pack_method->method_id ) {
				$free[ $method_key ] = $pack_method;
				break;
			}
		}
		return ! empty( $free ) ? $free : $rates;
	}

	public function set_default_shipping_method( $method, $available_methods ) {
		foreach ( $available_methods as $method_key => $pack_method ) {
			if ( $pack_method->get_method_id() === ShippingMethod::METHOD_ID ) {
				$esraw_meth = $this->get_method( $pack_method->get_instance_id() );
				if ( 'yes' === $esraw_meth->get_option( ShippingMethod::METHOD_DEFAULT, 'no' ) ) {
					return $method_key;
				}
			}
		}
		return $method;
	}

	public function display_free_shipping_notification(): void {
		echo wp_kses_post( $this->free_shipping_notification_html() );
	}

	/**
	 * woocommerce_before_cart_table never fires for the Cart block, so we inject here.
	 * Not applied to woocommerce/checkout: prepending HTML there breaks React hydration.
	 *
	 * @param string               $block_content Rendered block HTML.
	 * @param array<string, mixed> $block         Block data.
	 * @return string
	 */
	public function inject_notification_in_cart_block( string $block_content, array $block ): string {
		if ( 'woocommerce/cart' !== $block['blockName'] ) {
			return $block_content;
		}
		$html = $this->free_shipping_notification_html();
		return '' !== $html ? $html . $block_content : $block_content;
	}

	/**
	 * Remaining amount before free shipping unlocks, or null when no notice should show.
	 *
	 * Shared by the classic templates, the Cart block, and the Checkout block (StoreAPI).
	 */
	public function free_shipping_remaining(): ?float {
		if ( is_null( WC()->cart ) || is_null( WC()->shipping ) ) {
			return null;
		}
		$packages = WC()->shipping->get_packages();
		if ( empty( $packages[0]['rates'] ) ) {
			return null;
		}
		$current = WC()->cart->subtotal;
		foreach ( $packages[0]['rates'] as $id => $shipping_method ) {
			if ( $shipping_method->get_method_id() !== ShippingMethod::METHOD_ID ) {
				continue;
			}
			$esraw_meth = $this->get_method( $shipping_method->get_instance_id() );
			if ( 'yes' !== $esraw_meth->get_instance_option( ShippingMethod::METHOD_FREE_NOTIFICATION, 'no' ) ) {
				continue;
			}
			$min_amount = (float) $esraw_meth->get_instance_option( ShippingMethod::METHOD_FREE_MIN_AMOUNT, 0 );
			if ( $current < $min_amount ) {
				return $min_amount - $current;
			}
		}
		return null;
	}

	/**
	 * Build the free shipping notification HTML, or return '' when it should not show.
	 */
	private function free_shipping_notification_html(): string {
		$remaining = $this->free_shipping_remaining();
		if ( is_null( $remaining ) ) {
			return '';
		}
		return sprintf(
			'<div class="woocommerce-message">%s<br/><a href="%s">%s</a></div>',
			sprintf(
				/* translators: %s: formatted price amount */
				esc_html__( 'Spend %s more to get free shipping', 'easy-shipping-rate' ),
				wc_price( $remaining )
			),
			esc_url( wc_get_page_permalink( 'shop' ) ),
			esc_html__( 'Continue shopping', 'easy-shipping-rate' )
		);
	}
}
