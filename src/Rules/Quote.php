<?php

namespace EasyShippingRate\Rules;

/**
 * What the store is being asked to price: the cart as WooCommerce hands it
 * over, and the few settings a rule may need to read it.
 */
final class Quote {

	private $package;
	private $premium;
	private $dimensional_factor;

	/**
	 * @param array  $package            Shipping package being quoted.
	 * @param bool   $premium            Whether the paid version is active.
	 * @param string $dimensional_factor What the carrier divides a volume by.
	 */
	public function __construct( array $package, $premium, $dimensional_factor = '' ) {
		$this->package            = $package;
		$this->premium            = (bool) $premium;
		$this->dimensional_factor = $dimensional_factor;
	}

	/**
	 * @return array
	 */
	public function package() {
		return $this->package;
	}

	/**
	 * @return bool
	 */
	public function is_premium() {
		return $this->premium;
	}

	/**
	 * @return string Empty when the merchant left it out.
	 */
	public function dimensional_factor() {
		return $this->dimensional_factor;
	}
}
