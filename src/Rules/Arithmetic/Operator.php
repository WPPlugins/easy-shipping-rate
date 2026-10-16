<?php

namespace EasyShippingRate\Rules\Arithmetic;

/**
 * The four operations a cost formula is written with, plus the negation the
 * tokenizer produces for a minus sign that does not subtract anything.
 */
final class Operator {

	const ADD      = '+';
	const SUBTRACT = '-';
	const MULTIPLY = '*';
	const DIVIDE   = '/';
	const NEGATE   = 'u';

	/**
	 * Which operation is worked out first when two of them meet.
	 */
	private const PRECEDENCE = array(
		self::ADD      => 1,
		self::SUBTRACT => 1,
		self::MULTIPLY => 2,
		self::DIVIDE   => 2,
		self::NEGATE   => 3,
	);

	/**
	 * @param string $token One piece of a formula.
	 * @return bool
	 */
	public static function is_operator( $token ) {
		return isset( self::PRECEDENCE[ $token ] );
	}

	/**
	 * @param string $operator One of the operators above.
	 * @return int
	 */
	public static function precedence( $operator ) {
		return isset( self::PRECEDENCE[ $operator ] ) ? self::PRECEDENCE[ $operator ] : 0;
	}

	/**
	 * @param float $value Number the minus sign applies to.
	 * @return float
	 */
	public static function negate( $value ) {
		return -$value;
	}

	/**
	 * @param string $operator One of the operators above, except the negation.
	 * @param float  $left     Number on the left of the sign.
	 * @param float  $right    Number on its right.
	 * @return float
	 */
	public static function apply( $operator, $left, $right ) {
		switch ( $operator ) {
			case self::ADD:
				return $left + $right;
			case self::SUBTRACT:
				return $left - $right;
			case self::MULTIPLY:
				return $left * $right;
			default:
				return self::divide( $left, $right );
		}
	}

	/**
	 * A division by zero leaves the rule free rather than breaking the cart.
	 *
	 * @param float $left  Number being divided.
	 * @param float $right Number it is divided by.
	 * @return float
	 */
	private static function divide( $left, $right ) {
		return 0.0 === (float) $right ? 0.0 : $left / $right;
	}
}
