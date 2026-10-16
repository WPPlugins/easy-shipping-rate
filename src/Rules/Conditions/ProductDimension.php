<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * How long, wide or tall the items are. One item inside the bounds is enough
 * for the rule to apply, since it is the parcel that has to fit.
 */
final class ProductDimension implements Condition {

	private $side;

	/**
	 * @param string $side Which side of the product to measure.
	 */
	public function __construct( $side ) {
		$this->side = $side;
	}

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$measured = $this->measure_each_item();
		$matched  = false;

		foreach ( $measured as $dimension ) {
			$matched = $matched || self::within_bounds( $dimension, $rule );
		}

		return Reading::listing( $measured, $matched );
	}

	/**
	 * A product nobody gave a size to is left out rather than counted as zero.
	 *
	 * @return array
	 */
	private function measure_each_item() {
		$getter   = self::getter_for( $this->side );
		$measured = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			$dimension = (float) $item['data']->$getter();
			if ( $dimension > 0 ) {
				$measured[] = $dimension;
			}
		}

		return $measured;
	}

	/**
	 * @param string $side Which side of the product to measure.
	 * @return string
	 */
	private static function getter_for( $side ) {
		$getters = array(
			'product_length' => 'get_length',
			'product_width'  => 'get_width',
			'product_height' => 'get_height',
		);

		return $getters[ $side ];
	}

	/**
	 * A bound left empty is no limit on that side.
	 *
	 * @param float $dimension One side of one product.
	 * @param array $rule      Rule as the merchant saved it.
	 * @return bool
	 */
	private static function within_bounds( $dimension, array $rule ) {
		$from = isset( $rule['operand1'] ) ? $rule['operand1'] : '';
		$to   = isset( $rule['operand2'] ) ? $rule['operand2'] : '';

		return ( '' === $from || $from <= $dimension ) && ( '' === $to || $to >= $dimension );
	}
}
