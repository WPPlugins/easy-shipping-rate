<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;
use EasyShippingRate\Rules\TimeRange;

/**
 * The time it is at the store, so a rule can charge more for a late order.
 */
final class TimeOfDay implements Condition {

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$now  = wp_date( 'H:i' );
		$from = isset( $rule['operand1'] ) ? (string) $rule['operand1'] : '';
		$to   = isset( $rule['operand2'] ) ? (string) $rule['operand2'] : '';

		return Reading::of( $now, TimeRange::contains( $now, $from, $to ) );
	}
}
