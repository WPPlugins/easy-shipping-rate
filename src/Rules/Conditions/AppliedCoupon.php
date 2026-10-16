<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * The coupons the customer has applied to the cart.
 */
final class AppliedCoupon implements Condition {

	private const SEPARATOR = ',';

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$applied = array_map( 'strtolower', (array) WC()->cart->get_applied_coupons() );
		$matched = array() !== array_intersect( $applied, $this->wanted( $rule ) );

		return Reading::listing( $applied, $matched );
	}

	/**
	 * Coupon codes are compared the way WooCommerce stores them, in lower case
	 * and without the spaces around the commas.
	 *
	 * @param array $rule Rule as the merchant saved it.
	 * @return array
	 */
	private function wanted( array $rule ) {
		$choices = isset( $rule['choices'] ) ? $rule['choices'] : '';
		$codes   = array_map( 'trim', explode( self::SEPARATOR, strtolower( (string) $choices ) ) );

		return array_filter( $codes );
	}
}
