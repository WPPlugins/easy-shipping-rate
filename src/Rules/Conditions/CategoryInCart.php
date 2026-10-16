<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * The categories the products in the cart belong to.
 */
final class CategoryInCart extends CartValues {

	/**
	 * @param Quote $quote Cart being priced.
	 * @return array
	 */
	protected function values_in_cart( Quote $quote ) {
		$categories = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			$categories = array_merge( $categories, wc_get_product_cat_ids( $item['product_id'] ) );
		}

		return array_map( 'strval', array_unique( $categories ) );
	}
}
