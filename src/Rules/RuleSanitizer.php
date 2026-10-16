<?php

namespace EasyShippingRate\Rules;

/**
 * Cleans the rules coming from the settings form, so the shipping settings can
 * never write anything else to the database.
 */
final class RuleSanitizer {

	/**
	 * @param array $rules Rules as the form sent them.
	 * @return array Rules safe to save.
	 */
	public static function sanitize( $rules ) {
		$clean = array();

		foreach ( (array) $rules as $position => $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$clean[ absint( $position ) ] = self::sanitize_rule( $rule );
		}

		return $clean;
	}

	/**
	 * @param array $rule One rule as the form sent it.
	 * @return array
	 */
	private static function sanitize_rule( array $rule ) {
		$clean = array();

		foreach ( $rule as $field => $value ) {
			$clean[ sanitize_key( $field ) ] = self::sanitize_value( $value );
		}

		return $clean;
	}

	/**
	 * @param mixed $value One field of a rule: a single value, or the several
	 *                     values a list condition carries.
	 * @return mixed
	 */
	private static function sanitize_value( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', $value );
		}

		return sanitize_text_field( $value );
	}
}
