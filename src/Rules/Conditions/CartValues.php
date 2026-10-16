<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\ListMatcher;
use EasyShippingRate\Rules\Quote;

/**
 * A condition whose cart side is a list — the products it holds, the classes
 * they ship in — which the rule matches against the values it was given.
 */
abstract class CartValues implements Condition {

	/**
	 * @param Quote $quote Cart being priced.
	 * @return array Everything the cart holds for this condition.
	 */
	abstract protected function values_in_cart( Quote $quote );

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$values  = $this->values_in_cart( $quote );
		$matched = ListMatcher::matches(
			$values,
			isset( $rule['choices'] ) ? $rule['choices'] : array(),
			isset( $rule['operator'] ) ? $rule['operator'] : '',
			$quote->is_premium()
		);

		return Reading::listing( $values, $matched );
	}
}
