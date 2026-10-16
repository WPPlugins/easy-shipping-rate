<?php

namespace EasyShippingRate\Rules\Arithmetic;

/**
 * Works out the arithmetic a merchant wrote in a rule cost. WordPress.org
 * forbids handing such text to PHP itself, so it is read here instead.
 */
final class Calculator {

	/** Beyond four decimals a shipping cost means nothing to a customer. */
	private const DECIMALS = 4;

	/**
	 * Anything that does not read as arithmetic costs nothing, so a mistyped
	 * rule never stops the checkout.
	 *
	 * @param string $expression Formula, with the cart figures already in place.
	 * @return float
	 */
	public static function evaluate( $expression ) {
		try {
			$pieces = Tokenizer::split( (string) $expression );
			$order  = ShuntingYard::reorder( $pieces );

			return round( Sequence::compute( $order ), self::DECIMALS );
		} catch ( MalformedExpression $malformed ) {
			return 0.0;
		}
	}
}
