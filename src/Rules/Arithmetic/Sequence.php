<?php

namespace EasyShippingRate\Rules\Arithmetic;

/**
 * Works out a reordered formula: each number waits its turn, and each operator
 * takes the numbers it needs from the ones already read.
 */
final class Sequence {

	/**
	 * @param string[] $tokens Formula as the shunting yard reordered it.
	 * @return float
	 * @throws MalformedExpression When an operator is missing a number, or a
	 *                             number is missing an operator.
	 */
	public static function compute( array $tokens ) {
		$numbers = array();

		foreach ( $tokens as $token ) {
			if ( is_numeric( $token ) ) {
				$numbers[] = (float) $token;
			} elseif ( Operator::NEGATE === $token ) {
				$numbers[] = Operator::negate( self::take_last( $numbers ) );
			} else {
				$right     = self::take_last( $numbers );
				$left      = self::take_last( $numbers );
				$numbers[] = Operator::apply( $token, $left, $right );
			}
		}

		if ( 1 !== count( $numbers ) ) {
			throw new MalformedExpression();
		}

		return (float) $numbers[0];
	}

	/**
	 * @param array $numbers Numbers read so far.
	 * @return float
	 * @throws MalformedExpression When an operator has nothing to work on.
	 */
	private static function take_last( array &$numbers ) {
		if ( empty( $numbers ) ) {
			throw new MalformedExpression();
		}

		return (float) array_pop( $numbers );
	}
}
