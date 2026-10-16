<?php

namespace EasyShippingRate\Rules\Arithmetic;

/**
 * Cuts the text of a formula into the numbers, operators and brackets it is
 * made of, and refuses anything that is not one of the three.
 */
final class Tokenizer {

	/** The only characters a formula may be written with. */
	private const ALLOWED_CHARACTERS = '/^[0-9+\-*\/(). ]+$/';

	/** One number, or one of the single characters standing between numbers. */
	private const NEXT_PIECE = '/\d+\.?\d*|\.\d+|[+\-*\/()]/';

	/**
	 * @param string $expression Formula, with the cart figures already in place.
	 * @return string[]
	 * @throws MalformedExpression When the text is not arithmetic.
	 */
	public static function split( $expression ) {
		if ( ! preg_match( self::ALLOWED_CHARACTERS, $expression ) ) {
			throw new MalformedExpression();
		}

		preg_match_all( self::NEXT_PIECE, $expression, $matches );

		$tokens   = array();
		$previous = null;
		foreach ( $matches[0] as $piece ) {
			$previous = self::read( $piece, $previous );
			$tokens[] = $previous;
		}

		if ( empty( $tokens ) ) {
			throw new MalformedExpression();
		}

		return $tokens;
	}

	/**
	 * A minus sign that follows no number at all negates what comes next
	 * ("-5", "10*-2"); any other operator in that position means the merchant
	 * left the formula unfinished.
	 *
	 * @param string      $piece    Piece just cut out of the formula.
	 * @param string|null $previous Piece read before it.
	 * @return string
	 * @throws MalformedExpression When an operator has nothing on its left.
	 */
	private static function read( $piece, $previous ) {
		if ( ! Operator::is_operator( $piece ) || self::follows_a_number( $previous ) ) {
			return $piece;
		}

		if ( Operator::SUBTRACT === $piece ) {
			return Operator::NEGATE;
		}

		throw new MalformedExpression();
	}

	/**
	 * @param string|null $previous Piece read before the current one.
	 * @return bool
	 */
	private static function follows_a_number( $previous ) {
		return is_numeric( $previous ) || Bracket::CLOSING === $previous;
	}
}
