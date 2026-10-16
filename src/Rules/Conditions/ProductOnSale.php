<?php

namespace EasyShippingRate\Rules\Conditions;

use EasyShippingRate\Rules\Quote;

/**
 * Whether the cart holds discounted items, so shipping can be charged
 * differently on a sale.
 */
final class ProductOnSale implements Condition {

	/** The merchant asks for every item on sale rather than just one. */
	private const EVERY_ITEM = 'all';

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading
	 */
	public function read( array $rule, Quote $quote ) {
		$every = $this->asks_for_every_item( $rule );
		$sales = $this->sale_of_each_item();

		return Reading::of( $this->question( $every ), $this->answer( $every, $sales ) );
	}

	/**
	 * @param array $rule Rule as the merchant saved it.
	 * @return bool
	 */
	private function asks_for_every_item( array $rule ) {
		return isset( $rule['choices'] ) && self::EVERY_ITEM === $rule['choices'];
	}

	/**
	 * @return array
	 */
	private function sale_of_each_item() {
		$sales = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			$sales[] = $item['data']->is_on_sale();
		}

		return $sales;
	}

	/**
	 * @param bool  $every Whether every item has to be on sale.
	 * @param array $sales Whether each item is on sale.
	 * @return bool
	 */
	private function answer( $every, array $sales ) {
		if ( empty( $sales ) ) {
			return false;
		}

		return $every ? ! in_array( false, $sales, true ) : in_array( true, $sales, true );
	}

	/**
	 * What the rule is asking, since an administrator reading the report has no
	 * use for a list of yes and no.
	 *
	 * @param bool $every Whether every item has to be on sale.
	 * @return string
	 */
	private function question( $every ) {
		return $every ? __( 'all on sale?', 'easy-shipping-rate' ) : __( 'any on sale?', 'easy-shipping-rate' );
	}
}
