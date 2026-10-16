<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\PostcodePattern;
use EasyShippingRate\Rules\Quote;

/**
 * The postcode the order is being sent to.
 */
final class CustomerPostcode implements Condition {

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$postcode = WC()->customer->get_shipping_postcode();
		$wanted   = isset( $rule['choices'] ) ? $rule['choices'] : '';

		return Reading::of( $postcode, PostcodePattern::matches( $postcode, $wanted, $quote->is_premium() ) );
	}
}
