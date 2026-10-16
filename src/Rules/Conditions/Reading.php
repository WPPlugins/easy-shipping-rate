<?php

namespace EasyShippingRate\Rules\Conditions;

/**
 * What a condition found in the cart, ready to be shown to an administrator,
 * and whether it is what the rule asked for.
 */
final class Reading {

	/** Shown when the cart has nothing to say about a condition. */
	const NOTHING = '—';

	private $found;
	private $matched;

	/**
	 * @param string $found   What the cart showed.
	 * @param bool   $matched Whether the rule asked for it.
	 */
	private function __construct( $found, $matched ) {
		$this->found   = (string) $found;
		$this->matched = (bool) $matched;
	}

	/**
	 * @param string $found   What the cart showed.
	 * @param bool   $matched Whether the rule asked for it.
	 * @return self
	 */
	public static function of( $found, $matched ) {
		return new self( $found, $matched );
	}

	/**
	 * @param array $values  Everything the cart holds for this condition.
	 * @param bool  $matched Whether the rule asked for one of them.
	 * @return self
	 */
	public static function listing( array $values, $matched ) {
		return new self( empty( $values ) ? self::NOTHING : implode( ', ', $values ), $matched );
	}

	/**
	 * @param mixed  $value   Figure measured on the cart, or null when the store
	 *                        has no way of working it out.
	 * @param string $unit    How that figure is counted, e.g. "kg".
	 * @param bool   $matched Whether the rule asked for it.
	 * @return self
	 */
	public static function figure( $value, $unit, $matched ) {
		if ( null === $value ) {
			return new self( self::NOTHING, $matched );
		}

		return new self( trim( $value . ' ' . $unit ), $matched );
	}

	/**
	 * @return string
	 */
	public function found() {
		return $this->found;
	}

	/**
	 * @return bool
	 */
	public function matched() {
		return $this->matched;
	}
}
