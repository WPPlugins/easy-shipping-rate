<?php

namespace EasyShippingRate\Rules;

use EasyShippingRate\Rules\Arithmetic\Calculator;

/**
 * The cost written on a rule: a plain amount such as "12.50", or a formula
 * over the cart such as "5+[qty]*1.50" or "[subtotal]*0.08".
 */
final class CostFormula {

	private const PLACEHOLDER_START = '[';

	/**
	 * Whether the cost has to be worked out from the cart instead of read as is.
	 *
	 * @param string $cost Cost saved on the rule.
	 * @return bool
	 */
	public static function is_formula( $cost ) {
		return false !== strpos( (string) $cost, self::PLACEHOLDER_START );
	}

	/**
	 * @param string $cost        Cost saved on the rule.
	 * @param array  $cart_values What each placeholder stands for, e.g. array( 'qty' => 3 ).
	 * @return float
	 */
	public static function resolve( $cost, array $cart_values ) {
		if ( ! self::is_formula( $cost ) ) {
			return (float) $cost;
		}

		return Calculator::evaluate( self::fill_in( (string) $cost, $cart_values ) );
	}

	/**
	 * A placeholder the merchant invented keeps its brackets, which no longer
	 * reads as arithmetic, so the rule ends up free rather than wrong.
	 *
	 * @param string $formula     Cost as the merchant wrote it.
	 * @param array  $cart_values What each placeholder stands for.
	 * @return string
	 */
	private static function fill_in( $formula, array $cart_values ) {
		foreach ( $cart_values as $name => $value ) {
			// %F writes the decimal point the same way whatever the site language.
			$formula = str_ireplace( '[' . $name . ']', sprintf( '%.6F', (float) $value ), $formula );
		}

		return $formula;
	}
}
