<?php

namespace EasyShippingRate\Rules;

/**
 * The postcodes written on a rule, matched against the one the customer is
 * shipping to. The free version reads exact postcodes only; the paid version
 * also reads "75*" and "1000-2000".
 */
final class PostcodePattern {

	private const SEPARATOR = ',';

	/** A first and a last postcode, such as "1000-2000" or "1000 - 2000". */
	private const RANGE = '/^(\d+)\s*-\s*(\d+)$/';

	private const ANY_ENDING = '*';

	/**
	 * @param string $postcode Postcode the customer is shipping to.
	 * @param string $patterns Postcodes saved on the rule, separated by commas.
	 * @param bool   $premium  Whether the paid version is active.
	 * @return bool
	 */
	public static function matches( $postcode, $patterns, $premium ) {
		$postcode = self::normalize( $postcode );

		foreach ( self::listed_in( $patterns ) as $pattern ) {
			if ( self::pattern_matches( $pattern, $postcode, $premium ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $pattern  One postcode saved on the rule.
	 * @param string $postcode Postcode the customer is shipping to.
	 * @param bool   $premium  Whether the paid version is active.
	 * @return bool
	 */
	private static function pattern_matches( $pattern, $postcode, $premium ) {
		if ( $pattern === $postcode ) {
			return true;
		}

		if ( ! $premium ) {
			return false;
		}

		return self::range_holds( $pattern, $postcode ) || self::same_beginning( $pattern, $postcode );
	}

	/**
	 * @param string $pattern  One postcode saved on the rule.
	 * @param string $postcode Postcode the customer is shipping to.
	 * @return bool
	 */
	private static function range_holds( $pattern, $postcode ) {
		// Only numbers can be told apart by their order: "SW1A" has no place in a range.
		if ( ! preg_match( self::RANGE, $pattern, $bounds ) || ! ctype_digit( $postcode ) ) {
			return false;
		}

		list( , $first, $last ) = $bounds;

		return (int) $postcode >= (int) $first && (int) $postcode <= (int) $last;
	}

	/**
	 * @param string $pattern  One postcode saved on the rule.
	 * @param string $postcode Postcode the customer is shipping to.
	 * @return bool
	 */
	private static function same_beginning( $pattern, $postcode ) {
		if ( false === strpos( $pattern, self::ANY_ENDING ) ) {
			return false;
		}

		$anything = '.*';
		$expected = '/^' . str_replace( preg_quote( self::ANY_ENDING, '/' ), $anything, preg_quote( $pattern, '/' ) ) . '$/';

		return 1 === preg_match( $expected, $postcode );
	}

	/**
	 * @param string $patterns Postcodes saved on the rule, separated by commas.
	 * @return string[]
	 */
	private static function listed_in( $patterns ) {
		$listed = array_map( array( self::class, 'normalize' ), explode( self::SEPARATOR, (string) $patterns ) );

		return array_filter( $listed, 'strlen' );
	}

	/**
	 * Postcodes are compared as the postal service writes them, so neither
	 * capitals nor stray spaces stop a rule from applying.
	 *
	 * @param string $value Postcode as it was typed.
	 * @return string
	 */
	private static function normalize( $value ) {
		return strtoupper( trim( (string) $value ) );
	}
}
