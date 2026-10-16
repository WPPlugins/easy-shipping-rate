<?php

namespace EasyShippingRate\Rules\Conditions;

/**
 * The state or county the order is being sent to.
 */
final class CustomerState extends CustomerDetail {

	/**
	 * Merchants write the name of the state, not the code WooCommerce stores.
	 *
	 * @return string
	 */
	protected function shipping_to() {
		$states = WC()->countries->get_states( WC()->customer->get_shipping_country() );
		$code   = WC()->customer->get_shipping_state();

		return empty( $states[ $code ] ) ? '' : $states[ $code ];
	}
}
