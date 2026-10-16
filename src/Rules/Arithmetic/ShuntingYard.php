<?php

namespace EasyShippingRate\Rules\Arithmetic;

/**
 * Reorders a formula so it can be worked out from left to right, with the
 * brackets and the usual precedence already settled: "2+3*4" becomes
 * "2 3 4 * +".
 */
final class ShuntingYard {

	/**
	 * @param string[] $tokens Formula as the tokenizer cut it.
	 * @return string[]
	 * @throws MalformedExpression When the brackets do not pair up.
	 */
	public static function reorder( array $tokens ) {
		$reordered = array();
		$waiting   = array();

		foreach ( $tokens as $token ) {
			if ( is_numeric( $token ) ) {
				$reordered[] = $token;
			} elseif ( Bracket::OPENING === $token ) {
				$waiting[] = $token;
			} elseif ( Bracket::CLOSING === $token ) {
				$reordered = array_merge( $reordered, self::take_back_to_opening_bracket( $waiting ) );
			} else {
				$reordered = array_merge( $reordered, self::take_those_running_first( $token, $waiting ) );
				$waiting[] = $token;
			}
		}

		return array_merge( $reordered, self::take_the_rest( $waiting ) );
	}

	/**
	 * @param array $waiting Operators held back so far.
	 * @return string[]
	 * @throws MalformedExpression When a bracket closes nothing.
	 */
	private static function take_back_to_opening_bracket( array &$waiting ) {
		$taken = array();
		while ( ! empty( $waiting ) && Bracket::OPENING !== end( $waiting ) ) {
			$taken[] = array_pop( $waiting );
		}

		if ( empty( $waiting ) ) {
			throw new MalformedExpression();
		}
		array_pop( $waiting );

		return $taken;
	}

	/**
	 * @param string $operator Operator just read.
	 * @param array  $waiting  Operators held back so far.
	 * @return string[]
	 */
	private static function take_those_running_first( $operator, array &$waiting ) {
		$taken = array();
		while ( ! empty( $waiting ) && Operator::is_operator( end( $waiting ) ) && self::runs_first( end( $waiting ), $operator ) ) {
			$taken[] = array_pop( $waiting );
		}

		return $taken;
	}

	/**
	 * A negation reaches for what comes after it, so nothing already waiting is
	 * worked out before it; every other operator gives way to an equal one.
	 *
	 * @param string $held     Operator already waiting.
	 * @param string $operator Operator just read.
	 * @return bool
	 */
	private static function runs_first( $held, $operator ) {
		if ( Operator::NEGATE === $operator ) {
			return Operator::precedence( $held ) > Operator::precedence( $operator );
		}

		return Operator::precedence( $held ) >= Operator::precedence( $operator );
	}

	/**
	 * @param array $waiting Operators held back so far.
	 * @return string[]
	 * @throws MalformedExpression When a bracket never closes.
	 */
	private static function take_the_rest( array &$waiting ) {
		$taken = array();
		while ( ! empty( $waiting ) ) {
			$operator = array_pop( $waiting );
			if ( Bracket::OPENING === $operator ) {
				throw new MalformedExpression();
			}
			$taken[] = $operator;
		}

		return $taken;
	}
}
