<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * The day it is at the store, so a rule can charge differently at the weekend.
 */
final class DayOfWeek implements Condition {

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$today  = (string) wp_date( 'w' );
		$wanted = isset( $rule['choices'] ) ? (array) $rule['choices'] : array();

		// The day is shown by its name, while a rule stores it as a number.
		return Reading::of( wp_date( 'l' ), in_array( $today, $wanted, true ) );
	}
}
