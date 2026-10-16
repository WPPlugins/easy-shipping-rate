<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * The tags on the products in the cart.
 */
final class TagInCart extends CartValues {

	/**
	 * @param Quote $quote Cart being priced.
	 * @return array
	 */
	protected function values_in_cart( Quote $quote ) {
		$tags = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( $product ) {
				$tags = array_merge( $tags, $product->get_tag_ids() );
			}
		}

		return array_map( 'strval', array_unique( $tags ) );
	}
}
