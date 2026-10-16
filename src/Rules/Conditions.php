<?php

namespace EasyShippingRate\Rules;

use EasyShippingRate\Rules\Conditions\AppliedCoupon;
use EasyShippingRate\Rules\Conditions\CartFigure;
use EasyShippingRate\Rules\Conditions\CategoryInCart;
use EasyShippingRate\Rules\Conditions\Condition;
use EasyShippingRate\Rules\Conditions\CustomerCity;
use EasyShippingRate\Rules\Conditions\CustomerCountry;
use EasyShippingRate\Rules\Conditions\CustomerPostcode;
use EasyShippingRate\Rules\Conditions\CustomerRole;
use EasyShippingRate\Rules\Conditions\CustomerState;
use EasyShippingRate\Rules\Conditions\DayOfWeek;
use EasyShippingRate\Rules\Conditions\ProductDimension;
use EasyShippingRate\Rules\Conditions\ProductInCart;
use EasyShippingRate\Rules\Conditions\ProductOnSale;
use EasyShippingRate\Rules\Conditions\Reading;
use EasyShippingRate\Rules\Conditions\ShippingClassInCart;
use EasyShippingRate\Rules\Conditions\StockStatusInCart;
use EasyShippingRate\Rules\Conditions\TagInCart;
use EasyShippingRate\Rules\Conditions\TimeOfDay;
use EasyShippingRate\Rules\Conditions\TypeInCart;

/**
 * Every question a rule can ask about a cart, and which one answers it.
 */
final class Conditions {

	/**
	 * @param array $rule  Rule as the merchant saved it.
	 * @param Quote $quote Cart being priced.
	 * @return Reading What the cart showed, and whether the rule applies.
	 */
	public static function read( array $rule, Quote $quote ) {
		$asked = isset( $rule['condition'] ) ? $rule['condition'] : '';

		return self::answering( $asked )->read( $rule, $quote );
	}

	/**
	 * A rule the merchant never finished asks about no cart figure in
	 * particular, which is the one thing a cart can always answer.
	 *
	 * @param string $asked What the rule asks about.
	 * @return Condition
	 */
	private static function answering( $asked ) {
		switch ( $asked ) {
			case 'contains_shipping_class':
				return new ShippingClassInCart();
			case 'contains_product':
				return new ProductInCart();
			case 'product_category':
				return new CategoryInCart();
			case 'product_tag':
				return new TagInCart();
			case 'product_type':
				return new TypeInCart();
			case 'product_stock_status':
				return new StockStatusInCart();
			case 'zipcode':
				return new CustomerPostcode();
			case 'city':
				return new CustomerCity();
			case 'state':
				return new CustomerState();
			case 'country':
				return new CustomerCountry();
			case 'user_roles':
				return new CustomerRole();
			case 'coupon_code':
				return new AppliedCoupon();
			case 'day_of_week':
				return new DayOfWeek();
			case 'time_of_day':
				return new TimeOfDay();
			case 'product_length':
			case 'product_width':
			case 'product_height':
				return new ProductDimension( $asked );
			case 'product_on_sale':
				return new ProductOnSale();
			default:
				return new CartFigure( $asked );
		}
	}
}
