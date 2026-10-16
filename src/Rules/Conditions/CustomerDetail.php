<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * A condition on where the customer is having the order sent, written by the
 * merchant as a list separated by commas.
 */
abstract class CustomerDetail implements Condition {

	private const SEPARATOR = ',';

	/**
	 * @return string Where the order is going, or empty when not known yet.
	 */
	abstract protected function shipping_to();

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$found = $this->shipping_to();

		return Reading::of( $found, $this->listed_on( $rule, $found ) );
	}

	/**
	 * Capitals never stop a rule from applying, so a customer writing "paris"
	 * is shipped to the same place as one writing "Paris".
	 *
	 * @param array  $rule  Rule as the merchant saved it.
	 * @param string $found Where the order is going.
	 * @return bool
	 */
	private function listed_on( array $rule, $found ) {
		$choices = isset( $rule['choices'] ) ? $rule['choices'] : '';
		$wanted  = array_map( 'strtolower', explode( self::SEPARATOR, (string) $choices ) );

		return in_array( strtolower( (string) $found ), $wanted, true );
	}
}
