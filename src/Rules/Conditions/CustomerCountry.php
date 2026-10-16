<?php

namespace EasyShippingRate\Rules\Conditions;

/**
 * The country the order is being sent to.
 */
final class CustomerCountry extends CustomerDetail {

	/**
	 * Merchants write the name of the country, not the code WooCommerce stores.
	 *
	 * @return string
	 */
	protected function shipping_to() {
		$countries = WC()->countries->countries;
		$code      = WC()->customer->get_shipping_country();

		return isset( $countries[ $code ] ) ? $countries[ $code ] : '';
	}
}
