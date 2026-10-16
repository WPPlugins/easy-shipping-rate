<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;
use function EasyShippingRate\Support\get_cart_volume;

/**
 * A figure measured on the whole cart — its total, its weight, how many items
 * it holds — which the rule expects between two bounds.
 *
 * A rule left unfinished lands here too: it measures nothing, and a rule with
 * no bound either asks for nothing in particular and applies.
 */
final class CartFigure implements Condition {

	private $measurement;

	/**
	 * @param string $measurement Which figure the rule asked about.
	 */
	public function __construct( $measurement ) {
		$this->measurement = $measurement;
	}

	/**
	 * How the figure is counted, for the administrator reading the report.
	 *
	 * @param string $measurement Which figure the rule asked about.
	 * @return string
	 */
	public static function unit( $measurement ) {
		switch ( $measurement ) {
			case 'subtotal':
			case 'subtotal_ex':
				return get_woocommerce_currency_symbol();
			case 'quantity':
			case 'cart_line_item':
				return __( 'items', 'easy-shipping-rate' );
			case 'weight':
			case 'dim_weight':
				return get_option( 'woocommerce_weight_unit' );
			case 'volume':
				return 'cm³';
			case 'product_length':
			case 'product_width':
			case 'product_height':
				return get_option( 'woocommerce_dimension_unit' );
			default:
				return '';
		}
	}

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$found = $this->measure( $quote );

		return Reading::figure( $found, self::unit( $this->measurement ), self::within_bounds( $found, $rule ) );
	}

	/**
	 * @param Quote $quote Cart being priced.
	 * @return mixed The figure, or null when it cannot be worked out.
	 */
	private function measure( Quote $quote ) {
		$package = $quote->package();

		switch ( $this->measurement ) {
			case 'subtotal':
				return isset( $package['cart_subtotal'] ) ? $package['cart_subtotal'] : null;
			case 'subtotal_ex':
				return WC()->cart->get_subtotal();
			case 'quantity':
				return WC()->cart->get_cart_contents_count();
			case 'cart_line_item':
				return count( WC()->cart->get_cart() );
			case 'weight':
				return WC()->cart->get_cart_contents_weight();
			case 'volume':
				return get_cart_volume();
			case 'dim_weight':
				return self::dimensional_weight( $quote );
			default:
				return null;
		}
	}

	/**
	 * Without the figure the carrier divides by, there is nothing to measure.
	 *
	 * @param Quote $quote Cart being priced.
	 * @return float|null
	 */
	private static function dimensional_weight( Quote $quote ) {
		$factor = $quote->dimensional_factor();
		if ( ! $factor ) {
			return null;
		}

		return get_cart_volume() / $factor;
	}

	/**
	 * A bound left empty is no limit on that side.
	 *
	 * @param mixed $found Figure measured on the cart.
	 * @param array $rule  Rule as the merchant saved it.
	 * @return bool
	 */
	private static function within_bounds( $found, array $rule ) {
		$from = isset( $rule['operand1'] ) ? $rule['operand1'] : '';
		$to   = isset( $rule['operand2'] ) ? $rule['operand2'] : '';

		return ( '' === $from || $from <= $found ) && ( '' === $to || $to >= $found );
	}
}
