<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * The products in the cart.
 */
final class ProductInCart extends CartValues {

	/**
	 * A rule points at the exact variation a customer chose when there is one,
	 * since two variations of a product can ship very differently.
	 *
	 * @param Quote $quote Cart being priced.
	 * @return array
	 */
	protected function values_in_cart( Quote $quote ) {
		$products = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			$chosen     = empty( $item['variation_id'] ) ? $item['product_id'] : $item['variation_id'];
			$products[] = (string) $chosen;
		}

		return $products;
	}
}
