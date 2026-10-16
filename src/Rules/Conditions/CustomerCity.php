<?php

namespace EasyShippingRate\Rules\Conditions;

/**
 * The city the order is being sent to.
 */
final class CustomerCity extends CustomerDetail {

	/**
	 * @return string
	 */
	protected function shipping_to() {
		return WC()->customer->get_shipping_city();
	}
}
