<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * Who the customer is to the store: a wholesale buyer, a subscriber, or
 * someone who never signed in.
 */
final class CustomerRole implements Condition {

	/** What the rule builder offers for a customer who is not signed in. */
	const GUEST = 'not_login';

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$roles   = $this->roles_of_the_customer();
		$wanted  = isset( $rule['choices'] ) ? (array) $rule['choices'] : array();
		$matched = array() !== array_intersect( $roles, $wanted );

		return Reading::of( implode( ', ', $roles ), $matched );
	}

	/**
	 * @return array
	 */
	private function roles_of_the_customer() {
		if ( ! is_user_logged_in() ) {
			return array( self::GUEST );
		}

		return (array) wp_get_current_user()->roles;
	}
}
