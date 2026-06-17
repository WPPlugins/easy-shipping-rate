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

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Esraw
 * @subpackage Esraw/public
 * @author     DigitCode <digitcode0@gmail.com>
 */
class Esraw_Public {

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
	 * @var Esraw_Shipping_Easy_Rate[]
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
	 * @return Esraw_Shipping_Easy_Rate
	 */
	private function get_method( $instance_id ) {
		$instance_id = absint( $instance_id );
		if ( ! isset( $this->methods[ $instance_id ] ) ) {
			$this->methods[ $instance_id ] = new Esraw_Shipping_Easy_Rate( $instance_id );
		}
		return $this->methods[ $instance_id ];
	}

	public function display_shipping_description_on_cart( $method, $index ) {
		$easy_shipping        = $this->get_method( $method->get_instance_id() );
		$description_for_user = $easy_shipping->get_instance_option( Esraw_Shipping_Easy_Rate::METHOD_DESCRIPTION, '' );
		$delivery_days        = $easy_shipping->get_option( Esraw_Shipping_Easy_Rate::METHOD_ESTIMATED_DELIVERY, '' );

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
		if ( 'hide_all' !== $esraw_meth_general->get_option( Esraw_Shipping_Easy_Rate::CONFIG_HIDE_ALL ) ) {
			return $rates;
		}
		$free = array();

		foreach ( $rates as $method_key => $pack_method ) {
			if ( $pack_method->get_method_id() === Esraw_Shipping_Easy_Rate::METHOD_ID ) {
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
			if ( $pack_method->get_method_id() === Esraw_Shipping_Easy_Rate::METHOD_ID ) {
				$esraw_meth = $this->get_method( $pack_method->get_instance_id() );
				if ( 'yes' === $esraw_meth->get_option( Esraw_Shipping_Easy_Rate::METHOD_DEFAULT, 'no' ) ) {
					return $method_key;
				}
			}
		}
		return $method;
	}

	public function display_free_shipping_notification() {
		if ( is_null( WC()->cart ) || is_null( WC()->shipping ) ) {
			return;
		}
		$packages = WC()->shipping->get_packages();
		if ( empty( $packages[0]['rates'] ) ) {
			return;
		}
		$current = WC()->cart->subtotal;
		foreach ( $packages[0]['rates'] as $id => $shipping_method ) {
			if ( $shipping_method->get_method_id() === Esraw_Shipping_Easy_Rate::METHOD_ID ) {
				$esraw_meth     = $this->get_method( $shipping_method->get_instance_id() );
				$can_show_notif = $esraw_meth->get_option( Esraw_Shipping_Easy_Rate::METHOD_FREE_NOTIFICATION, false );
				if ( 'yes' === $can_show_notif ) {
					$min_amount = $esraw_meth->get_option( Esraw_Shipping_Easy_Rate::METHOD_FREE_MIN_AMOUNT, 0 );
					if ( $current < $min_amount ) {
						$added_text = '<div class="woocommerce-message">Buy  ' . wc_price( $min_amount - $current ) . ' worth products more to get free shipping<br/>';
						$return_to  = wc_get_page_permalink( 'shop' );
						$notice     = sprintf( '%s<a href="%s">%s</a>', $added_text, esc_url( $return_to ), 'Continue shopping</div>' );
						echo wp_kses_post( $notice );
					}
				}
			}
		}
	}
}
