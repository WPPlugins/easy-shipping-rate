<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * The shipping classes of the items being sent.
 */
final class ShippingClassInCart extends CartValues {

	/**
	 * Items that are not sent at all, such as downloads, carry no class.
	 *
	 * @param array $package Shipping package being quoted.
	 * @return array
	 */
	public static function classes_in( array $package ) {
		$classes = array();

		foreach ( $package['contents'] as $item ) {
			if ( $item['data']->needs_shipping() ) {
				$classes[] = $item['data']->get_shipping_class();
			}
		}

		return $classes;
	}

	/**
	 * @param Quote $quote Cart being priced.
	 * @return array
	 */
	protected function values_in_cart( Quote $quote ) {
		return self::classes_in( $quote->package() );
	}
}
