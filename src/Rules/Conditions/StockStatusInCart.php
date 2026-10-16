<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * Whether the cart holds items in stock, out of stock or on backorder.
 */
final class StockStatusInCart extends CartValues {

	/**
	 * @param Quote $quote Cart being priced.
	 * @return array
	 */
	protected function values_in_cart( Quote $quote ) {
		$statuses = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			$statuses[] = $item['data']->get_stock_status();
		}

		return array_unique( $statuses );
	}
}
