<?php

namespace EasyShippingRate\Rules;

/**
 * Compares what the cart holds with what a rule asked for, for the conditions
 * made of a list: products, categories, tags, types, shipping classes and
 * stock statuses.
 */
final class ListMatcher {

	/** "Contains all of", a paid operator, next to the free is / is not. */
	const EVERY = 'all';

	/**
	 * The caller turns the answer around for "is not", so only the positive
	 * side is decided here.
	 *
	 * @param array  $cart_values What the cart holds.
	 * @param mixed  $choices     What the rule asked for.
	 * @param string $operator    is | is_not | all.
	 * @param bool   $premium     Whether the paid version is active.
	 * @return bool
	 */
	public static function matches( array $cart_values, $choices, $operator, $premium ) {
		$choices = (array) $choices;

		// A rule saved with a licence falls back to the free match once the store
		// runs the free version again.
		if ( self::EVERY === $operator && $premium ) {
			return self::cart_holds_all_of( $cart_values, $choices );
		}

		return self::cart_holds_one_of( $cart_values, $choices );
	}

	/**
	 * @param array $cart_values What the cart holds.
	 * @param array $choices     What the rule asked for.
	 * @return bool
	 */
	private static function cart_holds_all_of( array $cart_values, array $choices ) {
		if ( empty( $choices ) ) {
			return false;
		}

		return array() === array_diff( $choices, $cart_values );
	}

	/**
	 * @param array $cart_values What the cart holds.
	 * @param array $choices     What the rule asked for.
	 * @return bool
	 */
	private static function cart_holds_one_of( array $cart_values, array $choices ) {
		return array() !== array_intersect( $cart_values, $choices );
	}
}
