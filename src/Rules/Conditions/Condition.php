<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * One thing a rule can ask about the cart, such as its weight or the country
 * it ships to.
 */
interface Condition {

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading What the cart showed, and whether the rule applies.
	 */
	public function read( array $rule, Quote $quote );
}
