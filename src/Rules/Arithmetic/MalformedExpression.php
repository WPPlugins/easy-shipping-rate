<?php

namespace EasyShippingRate\Rules\Arithmetic;

use InvalidArgumentException;

/**
 * Raised as soon as a formula cannot be read as arithmetic. A mistyped rule
 * then simply costs nothing instead of stopping the checkout.
 */
final class MalformedExpression extends InvalidArgumentException {
}
