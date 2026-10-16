<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * The kinds of product in the cart: simple, variable, grouped or external.
 */
final class TypeInCart extends CartValues {

	/**
	 * @param Quote $quote Cart being priced.
	 * @return array
	 */
	protected function values_in_cart( Quote $quote ) {
		$types = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( $product ) {
				$types[] = $product->get_type();
			}
		}

		return array_unique( $types );
	}
}
