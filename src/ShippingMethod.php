<?php

namespace EasyShippingRate;

use Automattic\WooCommerce\Utilities\NumberUtil;
use EasyShippingRate\Admin\Admin;
use EasyShippingRate\Admin\GettingStarted;
use EasyShippingRate\Rules\Conditions;
use EasyShippingRate\Rules\Conditions\CartFigure;
use EasyShippingRate\Rules\Conditions\Reading;
use EasyShippingRate\Rules\Conditions\ShippingClassInCart;
use EasyShippingRate\Rules\CostFormula;
use EasyShippingRate\Rules\Quote;
use EasyShippingRate\Rules\RuleSanitizer;
use EasyShippingRate\Rules\Trace;
use function EasyShippingRate\Support\get_cart_volume;
use function EasyShippingRate\Support\get_user_roles;
use function EasyShippingRate\Support\is_premium;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ShippingMethod extends \WC_Shipping_Method {
	const METHOD_TITLE               = 'method_title';
	const METHOD_DESCRIPTION         = 'method_description';
	const METHOD_TAXABLE             = 'method_taxable';
	const METHOD_START_DATE          = 'method_start_date';
	const METHOD_END_DATE            = 'method_end_date';
	const METHOD_FREE_SHIPPING_COST  = 'method_free_shipping_cost';
	const METHOD_FREE_REQUIRES       = 'method_free_requires';
	const METHOD_FREE_MIN_AMOUNT     = 'method_free_min_amount';
	const METHOD_FREE_IGN_DISC       = 'method_free_ignore_discounts';
	const METHOD_FREE_USER_POSTCODE  = 'method_free_user_postcode';
	const METHOD_FREE_SHIPPING_LABEL = 'method_free_shipping_label';
	const METHOD_FREE_NOTIFICATION   = 'method_free_shipping_notification';
	const METHOD_VISIBILITY          = 'method_visibility';
	const METHOD_DEFAULT             = 'method_DEFAULT';
	const METHOD_MINIMUM_COST        = 'method_minimum_cost';
	const METHOD_MINIMUM_COST_MODE   = 'method_minimum_cost_mode';
	const METHOD_MAXIMUM_COST        = 'method_maximum_cost';
	const METHOD_ESTIMATED_DELIVERY  = 'method_estimated_delivery';
	const METHOD_RULE_CALCULATION    = 'method_rule_calculation';
	const METHOD_DIM_FACTOR          = 'method_dim_factor';
	const METHOD_DEBUG               = 'method_debug';
	const METHOD_ID                  = 'esraw';
	const CONFIG_HIDE_ALL            = 'config_hide_method';
	const CONFIG_REMOVE_DATA         = 'config_remove_data_on_uninstall';

	/**
	 * Min amount to be valid.
	 *
	 * @var integer
	 */
	private $min_amount = 0;

	/**
	 * Requires option.
	 *
	 * @var string
	 */
	private $requires = '';

	/**
	 * Whether to ignore discounts when calculating the free-shipping threshold.
	 *
	 * @var string
	 */
	private $ignore_discounts = '';

	/**
	 * Requires postcodes.
	 *
	 * @var string
	 */
	private $postcode_need = '';

	/**
	 * Whether or not is free shipping.
	 *
	 * @var string
	 */
	public $is_free_shipping;

	/**
	 * Conditions reserved for the paid version. The free build still lists them
	 * in the rule builder, but disabled and marked "(Pro)", and never matches
	 * them; premium installs unlock them fully.
	 */
	const PREMIUM_CONDITIONS = array( 'product_category', 'product_tag', 'product_type', 'coupon_code', 'day_of_week', 'time_of_day', 'product_length', 'product_width', 'product_height', 'product_on_sale', 'product_stock_status' );

	/**
	 * List conditions where the cart can hold several values, so "contains all
	 * of the selected values" (the `all` operator) is meaningful.
	 */
	const MULTI_VALUE_CONDITIONS = array( 'contains_product', 'product_category', 'product_tag', 'product_type', 'contains_shipping_class', 'product_stock_status' );

	const PRO_PLAN_ID = 73827;

	/** The plans on the hosted checkout, for merchants who cannot open the plans page inside the admin. */
	const CHECKOUT_URL = 'https://checkout.freemius.com/plugin/32398/plan/' . self::PRO_PLAN_ID . '/';

	/**
	 * Paid-only condition slugs the free build must disable, or an empty list on
	 * premium installs where everything is unlocked.
	 *
	 * @return array
	 */
	public static function locked_conditions() {
		return is_premium() ? array() : self::PREMIUM_CONDITIONS;
	}

	/**
	 * Paid-only operators the free build must disable, shown with a "(Pro)"
	 * marker the same way locked conditions are.
	 *
	 * @return array
	 */
	public static function locked_operators() {
		return is_premium() ? array() : array( 'all' );
	}

	/**
	 * Where the "(Pro)" markers send the merchant: the plans page once paid plans
	 * are published, otherwise the contact page so they can say what they need.
	 *
	 * @return string
	 */
	public static function pro_url() {
		$analytics = function_exists( 'esraw_fs' ) ? \esraw_fs() : null;
		if ( ! $analytics ) {
			return '';
		}

		// Only when a paid plan is actually published — the plans page itself is
		// reachable before that, but has nothing to show.
		if ( $analytics->is_pricing_page_visible() ) {
			return self::can_open_plans_page( $analytics ) ? $analytics->pricing_url() : self::CHECKOUT_URL;
		}

		if ( $analytics->is_page_visible( 'contact' ) ) {
			return $analytics->contact_url(
				'feature_request',
				__( 'The Pro feature I need is:', 'easy-shipping-rate' )
			);
		}

		return '';
	}

	/**
	 * Where the free trial starts, or nothing once the store has used it up or is already on Pro.
	 *
	 * @return string
	 */
	public static function trial_url() {
		$analytics = function_exists( 'esraw_fs' ) ? \esraw_fs() : null;
		if ( ! $analytics || is_premium() || ! $analytics->has_trial_plan() || $analytics->is_trial_utilized() || ! $analytics->is_pricing_page_visible() ) {
			return '';
		}

		// Straight to the trial form: the plans page would only add a click and ask again to share the site's data.
		return self::can_open_plans_page( $analytics ) ? $analytics->checkout_url( 'annual', true, array( 'plan_id' => self::PRO_PLAN_ID ) ) : add_query_arg( 'trial', 'free', self::CHECKOUT_URL );
	}

	/**
	 * The offer shown wherever Pro is mentioned, so the merchant can try before paying.
	 *
	 * @return string
	 */
	public static function trial_offer() {
		return __( 'Try Pro free for 14 days, no card needed', 'easy-shipping-rate' );
	}

	/**
	 * Conditions offered in the rule builder, by group, in the store language.
	 *
	 * @return array Group label => array( condition label => slug ).
	 */
	public static function condition_choices() {
		return array(
			__( 'Cart', 'easy-shipping-rate' )                => array(
				__( 'Subtotal', 'easy-shipping-rate' )                => 'subtotal',
				__( 'Subtotal ex. taxes', 'easy-shipping-rate' )      => 'subtotal_ex',
				__( 'Quantity', 'easy-shipping-rate' )                => 'quantity',
				__( 'Cart line item', 'easy-shipping-rate' )          => 'cart_line_item',
				__( 'Contains shipping class', 'easy-shipping-rate' ) => 'contains_shipping_class',
				__( 'Coupon code', 'easy-shipping-rate' )             => 'coupon_code',
			),
			__( 'Weight & Dimensions', 'easy-shipping-rate' ) => array(
				__( 'Weight', 'easy-shipping-rate' )             => 'weight',
				__( 'Volume', 'easy-shipping-rate' )             => 'volume',
				__( 'Dimensional weight', 'easy-shipping-rate' ) => 'dim_weight',
				__( 'Product length', 'easy-shipping-rate' )     => 'product_length',
				__( 'Product width', 'easy-shipping-rate' )      => 'product_width',
				__( 'Product height', 'easy-shipping-rate' )     => 'product_height',
			),
			__( 'User Details', 'easy-shipping-rate' )        => array(
				__( 'Zipcode', 'easy-shipping-rate' )   => 'zipcode',
				__( 'City', 'easy-shipping-rate' )      => 'city',
				__( 'State', 'easy-shipping-rate' )     => 'state',
				__( 'Country', 'easy-shipping-rate' )   => 'country',
				__( 'User role', 'easy-shipping-rate' ) => 'user_roles',
			),
			__( 'Products', 'easy-shipping-rate' )            => array(
				__( 'Contains product', 'easy-shipping-rate' )     => 'contains_product',
				__( 'Product category', 'easy-shipping-rate' )     => 'product_category',
				__( 'Product tag', 'easy-shipping-rate' )          => 'product_tag',
				__( 'Product type', 'easy-shipping-rate' )         => 'product_type',
				__( 'Product on sale', 'easy-shipping-rate' )      => 'product_on_sale',
				__( 'Product stock status', 'easy-shipping-rate' ) => 'product_stock_status',
			),
			__( 'Date & Time', 'easy-shipping-rate' )         => array(
				__( 'Day of the week', 'easy-shipping-rate' ) => 'day_of_week',
				__( 'Time of day', 'easy-shipping-rate' )     => 'time_of_day',
			),
		);
	}

	/**
	 * Operators every condition offers.
	 *
	 * @return array
	 */
	public static function operators() {
		return array(
			'is'     => __( 'is', 'easy-shipping-rate' ),
			'is_not' => __( 'is not', 'easy-shipping-rate' ),
		);
	}

	/**
	 * What a matching rule does next.
	 *
	 * @return array
	 */
	public static function condition_actions() {
		return array(
			'none'      => __( 'Continue to next rule', 'easy-shipping-rate' ),
			'stop'      => __( 'Stop here — use this cost', 'easy-shipping-rate' ),
			'cancel'    => __( 'Hide this shipping method', 'easy-shipping-rate' ),
			'free_ship' => __( 'Apply free shipping — stop', 'easy-shipping-rate' ),
		);
	}

	/**
	 * Operators offered for a given condition. Multi-value list conditions also
	 * get "contains all of" on top of the default is / is not.
	 *
	 * @param string $slug Condition slug.
	 * @return array
	 */
	public static function operators_for( $slug ) {
		$operators = self::operators();
		if ( in_array( $slug, self::MULTI_VALUE_CONDITIONS, true ) ) {
			$operators['all'] = __( 'contains all of', 'easy-shipping-rate' );
		}
		return $operators;
	}

	/**
	 * Stock status options for the "Product stock status" condition. Keys match
	 * the values WooCommerce stores on each product.
	 *
	 * @return array
	 */
	public static function stock_status_options() {
		return array(
			'instock'     => __( 'In stock', 'easy-shipping-rate' ),
			'outofstock'  => __( 'Out of stock', 'easy-shipping-rate' ),
			'onbackorder' => __( 'On backorder', 'easy-shipping-rate' ),
		);
	}

	/**
	 * Weekday options for the "Day of the week" condition. Keys are the numeric
	 * day (0 = Sunday … 6 = Saturday) to match wp_date( 'w' ); labels follow the
	 * site language.
	 *
	 * @return array
	 */
	public static function day_of_week_options() {
		global $wp_locale;
		$days = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$days[ (string) $i ] = $wp_locale ? $wp_locale->get_weekday( $i ) : gmdate( 'l', strtotime( "Sunday +{$i} day" ) );
		}
		return $days;
	}

	/**
	 * The product types a rule can match against. Keys are the WooCommerce
	 * product type slugs stored on each product.
	 *
	 * @return array
	 */
	public static function product_type_options() {
		return array(
			'simple'   => __( 'Simple product', 'easy-shipping-rate' ),
			'variable' => __( 'Variable product', 'easy-shipping-rate' ),
			'grouped'  => __( 'Grouped product', 'easy-shipping-rate' ),
			'external' => __( 'External/Affiliate product', 'easy-shipping-rate' ),
		);
	}

	/**
	 * Ready-made rule sets offered in the "Load a template" dropdown. Values are
	 * deliberately ordinary (5.00, 50, tier bounds) — they are starting points the
	 * merchant is expected to adjust, not recommendations.
	 *
	 * @return array
	 */
	public static function rule_templates() {
		return array(
			'flat_rate'         => array(
				'label' => __( 'Flat rate', 'easy-shipping-rate' ),
				'rules' => array(
					array(
						'condition' => 'subtotal',
						'operator'  => 'is',
						'operand1'  => '0',
						'operand2'  => '',
						'cost'      => '5.00',
						'action'    => 'stop',
					),
				),
			),
			'free_above_amount' => array(
				'label' => __( 'Free shipping above an amount', 'easy-shipping-rate' ),
				'rules' => array(
					array(
						'condition' => 'subtotal',
						'operator'  => 'is',
						'operand1'  => '0',
						'operand2'  => '50',
						'cost'      => '5.00',
						'action'    => 'stop',
					),
					array(
						'condition' => 'subtotal',
						'operator'  => 'is',
						'operand1'  => '50',
						'operand2'  => '',
						'cost'      => '0',
						'action'    => 'free_ship',
					),
				),
			),
			'weight_tiers'      => array(
				'label' => __( 'Weight-based tiers', 'easy-shipping-rate' ),
				'rules' => array(
					array(
						'condition' => 'weight',
						'operator'  => 'is',
						'operand1'  => '0',
						'operand2'  => '5',
						'cost'      => '4.90',
						'action'    => 'stop',
					),
					array(
						'condition' => 'weight',
						'operator'  => 'is',
						'operand1'  => '5',
						'operand2'  => '20',
						'cost'      => '9.90',
						'action'    => 'stop',
					),
					array(
						'condition' => 'weight',
						'operator'  => 'is',
						'operand1'  => '20',
						'operand2'  => '',
						'cost'      => '19.90',
						'action'    => 'stop',
					),
				),
			),
			'free_postcodes'    => array(
				'label' => __( 'Free shipping for specific postcodes', 'easy-shipping-rate' ),
				'rules' => array(
					array(
						'condition' => 'zipcode',
						'operator'  => 'is',
						'choices'   => '75001, 75002',
						'cost'      => '0',
						'action'    => 'free_ship',
					),
					array(
						'condition' => 'subtotal',
						'operator'  => 'is',
						'operand1'  => '0',
						'operand2'  => '',
						'cost'      => '5.00',
						'action'    => 'stop',
					),
				),
			),
		);
	}

	/**
	 * @var mixed
	 */
	private $conditions_option_key;

	/**
	 * @var mixed
	 */
	private $conditions_key;

	/**
	 * @var mixed
	 */
	private $conditions_options;

	/**
	 * Constructor for your shipping class
	 *
	 * @access public
	 * @return void
	 */
	public function __construct( $instance_id = 0 ) {
		$this->instance_id = absint( $instance_id );
		$this->supports    = array(
			'shipping-zones',
			'instance-settings',
		);

		$this->id = self::METHOD_ID;
		$this->init();

		$this->method_title       = __( 'Easy Shipping', 'easy-shipping-rate' );
		$this->method_description = __( 'Easy way to define your shipping method', 'easy-shipping-rate' );
		$this->enabled            = isset( $this->settings['enabled'] ) ? $this->settings['enabled'] : 'yes';
		$this->title              = $this->get_option( self::METHOD_TITLE, $this->method_title );
		$this->min_amount         = $this->get_option( self::METHOD_FREE_MIN_AMOUNT, 0 );
		$this->postcode_need      = $this->get_option( self::METHOD_FREE_USER_POSTCODE, null );
		$this->requires           = $this->get_option( self::METHOD_FREE_REQUIRES );
		$this->ignore_discounts   = $this->get_option( self::METHOD_FREE_IGN_DISC );

		$this->tax_status = $this->get_option( self::METHOD_TAXABLE );

		$this->conditions_key        = 'easy_rate';
		$this->conditions_option_key = $this->id . $this->instance_id;
		$this->conditions_options    = get_option( $this->conditions_option_key, array() );

		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_admin_js' ) );
	}

	/**
	 * Return only our own instance fields, bypassing the WC filter that
	 * third-party plugins use to inject sections into every shipping method.
	 *
	 * @return array
	 */
	public function get_instance_form_fields() {
		return array_map( array( $this, 'set_defaults' ), $this->instance_form_fields );
	}

	/**
	 * Persist the condition rows alongside the regular settings. Saving here —
	 * instead of in the constructor — means only the instance actually being
	 * edited writes to the database, rather than every instantiation (including
	 * front-end cart and checkout requests) re-saving on each page load.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();

		if ( isset( $_POST['esr_securite_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['esr_securite_nonce'] ) ), 'esr-security' ) ) {
			$old_conditions    = (array) get_option( $this->conditions_option_key, array() );
			$posted_conditions = ( isset( $_POST[ $this->conditions_key ] ) && is_array( $_POST[ $this->conditions_key ] ) ) ? wp_unslash( $_POST[ $this->conditions_key ] ) : array();
			$clean_conditions  = RuleSanitizer::sanitize( $posted_conditions );

			// Enforce the inline-delete donation gate on the server, so it cannot
			// be bypassed from the browser. Over the quota, keep the old rules.
			$deleted = count( $old_conditions ) - count( $clean_conditions );
			if ( $deleted > 0 && ! Admin::allow_rule_deletions( $deleted ) ) {
				$clean_conditions = $old_conditions;
			}

			update_option( $this->conditions_option_key, $clean_conditions );
			$this->conditions_options = $clean_conditions;
		}

		if ( $saved ) {
			$this->register_translated_strings();
		}

		// A method carrying rules is the plugin actually put to work, which is what
		// the review prompt waits for.
		if ( $this->instance_id > 0 && self::has_working_rule( $this->conditions_options ) ) {
			Admin::note_first_rule_saved();
		}

		return $saved;
	}

	/**
	 * Only the paid version may change how the minimum cost applies; the free
	 * version keeps what the method already had.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_method_minimum_cost_mode_field( $key, $value ) {
		if ( ! is_premium() || ! in_array( $value, array( 'floor', 'fee' ), true ) ) {
			return $this->get_instance_option( $key );
		}

		return $value;
	}

	/**
	 * Register the per-instance user-entered strings with WPML and Polylang so
	 * they appear in their respective translation interfaces.
	 *
	 * Called after save so the registered values are always up to date. The
	 * context key includes the instance id to keep instances independent.
	 */
	private function register_translated_strings(): void {
		if ( 0 === $this->instance_id ) {
			return;
		}
		$strings = array(
			'Method title'        => $this->get_instance_option( self::METHOD_TITLE, '' ),
			'Method description'  => $this->get_instance_option( self::METHOD_DESCRIPTION, '' ),
			'Free shipping label' => $this->get_instance_option( self::METHOD_FREE_SHIPPING_LABEL, '' ),
		);
		foreach ( $strings as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$key = sprintf( '%s (instance %d)', $name, $this->instance_id );
			do_action( 'wpml_register_single_string', 'easy-shipping-rate', $key, $value );
			if ( function_exists( 'pll_register_string' ) ) {
				pll_register_string( $key, $value, 'easy-shipping-rate' );
			}
		}
	}

	/**
	 * Return the WPML/Polylang translation of a stored instance option value.
	 *
	 * Falls back to the raw value when neither plugin is active or no translation
	 * exists for the current language.
	 *
	 * @param string $option_key  ShippingMethod::METHOD_* constant.
	 * @param string $string_name Human-readable name used as the registration key.
	 * @param string $default     Fallback when the option is empty.
	 * @return string
	 */
	public function get_translated_instance_option( string $option_key, string $string_name, string $default = '' ): string {
		$value = $this->get_instance_option( $option_key, $default );
		if ( '' === $value ) {
			return $default;
		}
		$key   = sprintf( '%s (instance %d)', $string_name, $this->instance_id );
		$value = (string) apply_filters( 'wpml_translate_single_string', $value, 'easy-shipping-rate', $key );
		if ( function_exists( 'pll__' ) ) {
			$translated = pll__( $value );
			if ( '' !== $translated ) {
				$value = $translated;
			}
		}
		return $value;
	}

	/**
	 * Work out what a rule charges: a plain amount ("12.50"), or a formula over
	 * the cart ("5+[qty]*1.50", "[subtotal]*0.08").
	 *
	 * @param string $cost    Cost saved on the rule.
	 * @param array  $package Shipping package the customer is being quoted for.
	 * @return float
	 */
	private function resolve_rule_cost( $cost, $package ) {
		// Measuring the cart is only worth it for a formula.
		$cart_values = CostFormula::is_formula( $cost ) ? $this->cart_values( $package ) : array();

		return CostFormula::resolve( $cost, $cart_values );
	}

	/**
	 * The cart figures a cost formula can be written with.
	 *
	 * @param array $package Shipping package the customer is being quoted for.
	 * @return array
	 */
	private function cart_values( $package ) {
		return array(
			'qty'         => WC()->cart->get_cart_contents_count(),
			'items'       => count( WC()->cart->get_cart() ),
			'weight'      => WC()->cart->get_cart_contents_weight(),
			'subtotal'    => isset( $package['cart_subtotal'] ) ? $package['cart_subtotal'] : 0,
			'subtotal_ex' => WC()->cart->get_subtotal(),
			'volume'      => get_cart_volume(),
		);
	}

	/**
	 * Init your settings
	 *
	 * @access public
	 * @return void
	 */
	public function init() {
		// Load the settings API.
		$this->init_form_fields(); // This is part of the settings API. Override the method to add your own settings.
		$this->init_settings(); // This is part of the settings API. Loads settings you previously init.

		// Save settings in admin if you have any defined.
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Initialise Gateway Settings Form Fields
	 */
	public function init_form_fields() {

		$settings = array(
			'section_general'                => array(
				'title' => __( 'General Settings', 'easy-shipping-rate' ),
				'type'  => 'title',
				'class' => 'esraw-text-2xl esraw-font-bold',
			),
			self::METHOD_TITLE               => array(
				'title'       => __( 'Method Title', 'easy-shipping-rate' ),
				'type'        => 'text',
				'placeholder' => __( 'e.g. Standard Delivery, Express, Free Shipping…', 'easy-shipping-rate' ),
				'description' => __( 'This controls the title which the user sees during checkout.', 'easy-shipping-rate' ),
				'default'     => $this->method_title,
				'desc_tip'    => true,
			),
			self::METHOD_DESCRIPTION         => array(
				'title'       => __( 'Description', 'easy-shipping-rate' ),
				'type'        => 'text',
				'description' => __( 'This controls the description which the user sees during checkout.', 'easy-shipping-rate' ),
				'desc_tip'    => true,
			),
			self::METHOD_TAXABLE             => array(
				'title'       => __( 'Tax Status', 'easy-shipping-rate' ),
				'type'        => 'select',
				'default'     => 'taxable',
				'options'     => array(
					'taxable' => __( 'Taxable', 'easy-shipping-rate' ),
					'none'    => _x( 'None', 'Tax status', 'easy-shipping-rate' ),
				),
				'description' => __( 'Apply tax or no.', 'easy-shipping-rate' ),
				'desc_tip'    => true,
			),
			self::METHOD_START_DATE          => array(
				'title'       => __( 'Start Date', 'easy-shipping-rate' ),
				'type'        => 'date',
				'default'     => null,
				'description' => sprintf(
					/* translators: %s: store timezone name, e.g. Europe/Paris */
					__( 'This method is hidden before this date. Leave empty for no start limit. Uses the store timezone (%s).', 'easy-shipping-rate' ),
					wp_timezone_string()
				),
				'desc_tip'    => false,
			),
			self::METHOD_END_DATE            => array(
				'title'       => __( 'End Date', 'easy-shipping-rate' ),
				'type'        => 'date',
				'default'     => null,
				'description' => sprintf(
					/* translators: %s: store timezone name, e.g. Europe/Paris */
					__( 'This method is automatically hidden from checkout when this date passes. Leave empty for no end limit. Uses the store timezone (%s).', 'easy-shipping-rate' ),
					wp_timezone_string()
				),
				'desc_tip'    => false,
			),

			'section_free_shipping'          => array(
				'title'       => __( 'Free Shipping', 'easy-shipping-rate' ),
				'type'        => 'title',
				'class'       => 'esraw-text-2xl esraw-font-bold',
				'description' => __( 'Via the fields below (coupon, postcode, or minimum amount), or via a rule row with action "Apply free shipping — stop" for more complex conditions. Both work independently.', 'easy-shipping-rate' ),
			),
			self::METHOD_FREE_REQUIRES       => array(
				'title'       => __( 'Free shipping requires', 'easy-shipping-rate' ),
				'type'        => 'select',
				'class'       => 'wc-enhanced-select',
				'default'     => '',
				'options'     => array(
					''           => __( 'N/A', 'easy-shipping-rate' ),
					'postcode'   => __( 'A user postcode', 'easy-shipping-rate' ),
					'coupon'     => __( 'A valid free shipping coupon', 'easy-shipping-rate' ),
					'min_amount' => __( 'A minimum order amount', 'easy-shipping-rate' ),
					'either'     => __( 'A minimum order amount OR a coupon', 'easy-shipping-rate' ),
					'both'       => __( 'A minimum order amount AND a coupon', 'easy-shipping-rate' ),
				),
				'description' => __( 'Condition for free shipping. Choose N/A to disable it.', 'easy-shipping-rate' ),
				'desc_tip'    => true,
			),
			self::METHOD_FREE_MIN_AMOUNT     => array(
				'title'       => __( 'Minimum order amount', 'easy-shipping-rate' ),
				'type'        => 'price',
				'placeholder' => wc_format_localized_price( 0 ),
				'description' => __( 'Users will need to spend this amount to get free shipping (if enabled above).', 'easy-shipping-rate' ),
				'default'     => '0',
				'desc_tip'    => true,
			),
			self::METHOD_FREE_IGN_DISC       => array(
				'title'       => __( 'Coupons discounts', 'easy-shipping-rate' ),
				'label'       => __( 'Apply minimum order rule before coupon discount', 'easy-shipping-rate' ),
				'type'        => 'checkbox',
				'description' => __( 'If checked, free shipping would be available based on pre-discount order amount.', 'easy-shipping-rate' ),
				'default'     => 'no',
				'desc_tip'    => true,
			),
			self::METHOD_FREE_USER_POSTCODE  => array(
				'title'       => __( 'User Postcode', 'easy-shipping-rate' ),
				'type'        => 'text',
				'placeholder' => 'postcode1,postcode2,etc',
				'description' => __( 'Users with this Postal Code will get free shipping (if enabled above). To match several post codes separate them with commas', 'easy-shipping-rate' ),
				'desc_tip'    => true,
			),
			self::METHOD_FREE_NOTIFICATION   => array(
				'title'       => __( 'Free Shipping Notification', 'easy-shipping-rate' ),
				'type'        => 'checkbox',
				'description' => __( 'Let your customer know how much more to pay to get free shipping', 'easy-shipping-rate' ),
				'default'     => 'no',
				'desc_tip'    => true,
			),
			self::METHOD_FREE_SHIPPING_LABEL => array(
				'title'       => __( 'Free Shipping Label', 'easy-shipping-rate' ),
				'type'        => 'text',
				'default'     => __( 'Free', 'easy-shipping-rate' ),
				'description' => __( 'Enter free shipping label.', 'easy-shipping-rate' ),
				'desc_tip'    => true,
			),

			'section_advanced_options'       => array(
				'title' => __( 'Advanced Options', 'easy-shipping-rate' ),
				'type'  => 'title',
				'class' => 'esraw-text-2xl esraw-font-bold',
			),
			self::METHOD_VISIBILITY          => array(
				'title'   => __( 'Visibility', 'easy-shipping-rate' ),
				'type'    => 'checkbox',
				'default' => 'no',
				'label'   => 'Show only for logged in users.',
				// 'description' => __( 'Show only for logged in users.', 'easy-shipping-rate' ),
				// 'desc_tip' => true,
			),
			self::METHOD_DEFAULT             => array(
				'title'   => __( 'Default', 'easy-shipping-rate' ),
				'type'    => 'checkbox',
				'default' => 'no',
				'label'   => 'Set this Method as the default selected choice on the cart page.',
				// 'description' => __( 'Set this option as the default selected choice on the cart page.', 'easy-shipping-rate' ),
				// 'desc_tip' => true,
			),
			self::METHOD_MINIMUM_COST        => array(
				'title'       => __( 'Shipping minimum cost', 'easy-shipping-rate' ),
				'type'        => 'price',
				'label'       => ' ',
				'default'     => null,
				'description' => __( 'Shipping never costs less than this. By default, the minimum replaces a lower price from your rules and is never added to a higher one: with a minimum of 5, a rule charging 2 costs 5 and a rule charging 10 costs 10.', 'easy-shipping-rate' ),
				'desc_tip'    => false,
			),
			self::METHOD_MINIMUM_COST_MODE   => array(
				'title'       => __( 'How the minimum cost applies', 'easy-shipping-rate' ) . ( is_premium() ? '' : ' (' . __( 'Pro', 'easy-shipping-rate' ) . ')' ),
				'type'        => 'select',
				'default'     => $this->default_minimum_cost_mode(),
				'disabled'    => ! is_premium(),
				'options'     => array(
					'floor' => __( 'Charge the minimum only when the rules cost less', 'easy-shipping-rate' ),
					'fee'   => __( 'Add the minimum to what the rules charge', 'easy-shipping-rate' ),
				),
				'description' => __( 'Example: with a minimum of 5 and a rule charging 10, the customer pays 10 with the first choice and 15 with the second.', 'easy-shipping-rate' ) . self::pro_link(),
				'desc_tip'    => false,
			),
			self::METHOD_MAXIMUM_COST        => array(
				'title'       => __( 'Shipping maximum cost', 'easy-shipping-rate' ),
				'type'        => 'price',
				'label'       => ' ',
				'default'     => null,
				'description' => __( 'Shipping will never be more expensive than this, even if your rules calculate a higher amount.', 'easy-shipping-rate' ),
				'desc_tip'    => false,
			),
			self::METHOD_ESTIMATED_DELIVERY  => array(
				'title'       => __( 'Estimated days for delivery', 'easy-shipping-rate' ),
				'type'        => 'number',
				'default'     => '',
				'description' => __( 'Estimated days for delivery. If filled, user will be notified of its delivery date.', 'easy-shipping-rate' ),
				'desc_tip'    => false,
			),
			self::METHOD_RULE_CALCULATION    => array(
				'title'       => __( 'Rules Calculation', 'easy-shipping-rate' ),
				'type'        => 'select',
				'default'     => 'sum',
				'options'     => array(
					'sum'     => __( 'Sum', 'easy-shipping-rate' ),
					'lowest'  => __( 'Lowest cost', 'easy-shipping-rate' ),
					'highest' => __( 'Highest cost', 'easy-shipping-rate' ),
				),
				'description' => __( 'Applies when multiple rules all match via "Continue to next rule". Sum = total · Lowest = cheapest · Highest = priciest. Example: $5 + $3 → Sum $8 · Lowest $3 · Highest $5.', 'easy-shipping-rate' ),
				'desc_tip'    => false,
			),
			self::METHOD_DIM_FACTOR          => array(
				'title'       => __( 'DIM Factor', 'easy-shipping-rate' ),
				'type'        => 'number',
				'default'     => null,
				'description' => __( 'Used with the "Dimensional weight" condition. Dim. weight = Volume (cm³) ÷ DIM Factor — e.g. 9,000 cm³ ÷ 5,000 = 1.8 kg. Find the value on your carrier\'s rate card. All products must have dimensions set.', 'easy-shipping-rate' ),
				'desc_tip'    => false,
			),
			self::METHOD_DEBUG               => array(
				'title'       => __( 'Debug mode', 'easy-shipping-rate' ),
				'type'        => 'checkbox',
				'default'     => 'no',
				'label'       => __( 'Show a rule evaluation report on the cart and checkout (administrators only).', 'easy-shipping-rate' ),
				'description' => __( 'When enabled, administrators see how each rule was evaluated and why this shipping cost was produced. Customers never see it. You can also add ?debug_shipping=1 to the cart or checkout URL to switch it on temporarily and refresh the report.', 'easy-shipping-rate' ),
				'desc_tip'    => false,
			),
		);

		$this->instance_form_fields = $settings;

		// No section title here: the settings page carries the only heading.
		$form_sets         = array(
			self::CONFIG_HIDE_ALL    => array(
				'title'       => __( 'Hide other methods when free shipping is available', 'easy-shipping-rate' ),
				'type'        => 'select',
				'default'     => '',
				'options'     => array(
					''         => __( 'N/A', 'easy-shipping-rate' ),
					'hide_all' => __( 'Show only "Free Shipping"', 'easy-shipping-rate' ),
				),
				'description' => __( 'When any Easy Shipping method qualifies for free shipping, all other shipping methods are hidden site-wide — this affects every shipping zone, not just the current one.', 'easy-shipping-rate' ),
				'desc_tip'    => false,
			),
			self::CONFIG_REMOVE_DATA => array(
				'title'       => __( 'Delete data on uninstall', 'easy-shipping-rate' ),
				'type'        => 'checkbox',
				'label'       => __( 'Permanently delete all settings and shipping rules when the plugin is deleted', 'easy-shipping-rate' ),
				'default'     => 'no',
				'description' => __( 'Leave unchecked to keep your shipping methods in case you reinstall the plugin later.', 'easy-shipping-rate' ),
				'desc_tip'    => false,
			),
		);
		$this->form_fields = $form_sets;
	}

	/**
	 * Return admin options as a html string.
	 *
	 * @return string
	 */
	public function get_admin_options_html() {
		if ( $this->instance_id ) {
			$settings_html = $this->instance_options();
		} else {
			$settings_html = $this->generate_settings_html( $this->get_form_fields() );
		}
		return '<table class="form-table">' . $settings_html . '</table>';
	}

	/**
	 * admin_options function.
	 */
	public function instance_options() {
		$today = gmdate( 'Y-m-d' );
		$start = $this->get_option( self::METHOD_START_DATE );
		$end   = $this->get_option( self::METHOD_END_DATE );
		if ( $start && $today < $start ) {
			?>
			<tr><td colspan="2" class="esraw-p-0 esraw-pb-3"><div class="notice notice-warning inline esraw-m-0"><p>
			<?php
			printf(
				/* translators: %s: start date in YYYY-MM-DD format */
				esc_html__( 'This method is currently inactive — it will become available from %s.', 'easy-shipping-rate' ),
				'<strong>' . esc_html( $start ) . '</strong>'
			);
			?>
			</p></div></td></tr>
			<?php
		} elseif ( $end && $today > $end ) {
			?>
			<tr><td colspan="2" class="esraw-p-0 esraw-pb-3"><div class="notice notice-warning inline esraw-m-0"><p>
			<?php
			printf(
				/* translators: %s: end date in YYYY-MM-DD format */
				esc_html__( 'This method is currently inactive — its end date (%s) has passed.', 'easy-shipping-rate' ),
				'<strong>' . esc_html( $end ) . '</strong>'
			);
			?>
			</p></div></td></tr>
			<?php
		}
			$this->generate_settings_html( $this->get_instance_form_fields() );
		?>
			<tr>
				<td colspan="2" class="esraw-pl-0">
				<div class="esraw-rules-heading esraw-mb-3 esraw-flex esraw-flex-wrap esraw-items-center esraw-gap-2">
					<h2 class="esraw-m-0"><?php esc_html_e( 'Shipping Rules', 'easy-shipping-rate' ); ?></h2>
					<a href="<?php echo esc_url( GettingStarted::guide_url() ); ?>" target="_blank" rel="noopener noreferrer" class="esraw-ml-auto esraw-inline-flex esraw-items-center esraw-gap-1 esraw-text-sm esraw-text-gray-500 esraw-no-underline hover:esraw-text-brand">
						<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
						<?php esc_html_e( 'How rules work', 'easy-shipping-rate' ); ?>
					</a>
				</div>
				<input type="hidden" name="esr_securite_nonce" value="<?php echo esc_attr( wp_create_nonce( 'esr-security' ) ); ?>"/>
					<div id="esraw-template-loader" class="esraw-m-0 esraw-mb-3 esraw-flex esraw-flex-wrap esraw-items-center esraw-gap-2">
						<label for="esraw-template-select"><?php esc_html_e( 'Load a template:', 'easy-shipping-rate' ); ?></label>
						<select id="esraw-template-select">
							<option value=""><?php esc_html_e( 'Choose a starter template…', 'easy-shipping-rate' ); ?></option>
							<?php foreach ( self::rule_templates() as $template_key => $template ) : ?>
								<option value="<?php echo esc_attr( $template_key ); ?>"><?php echo esc_html( $template['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="button" id="esraw-load-template"><?php esc_html_e( 'Load', 'easy-shipping-rate' ); ?></button>
						<span class="description"><?php esc_html_e( 'Fills the table with example rules you can adjust before saving. Nothing is saved until you click "Save changes".', 'easy-shipping-rate' ); ?></span>
					</div>
					<table id="esr-woo-table" class="widefat striped esraw-w-full esraw-table-fixed">
						<thead>
							<tr>
								<th>
									<input type="checkbox" id="esr_remove_all_tr" class="esr_remove_all_tr">
								</th>
								<th><?php esc_html_e( 'Condition', 'easy-shipping-rate' ); ?></th>
								<th><?php esc_html_e( 'Cost', 'easy-shipping-rate' ); ?></th>
								<th><?php esc_html_e( 'Action', 'easy-shipping-rate' ); ?></th>
								<?php if ( Admin::INLINE_DELETE_ENABLED ) : ?>
									<th><?php esc_html_e( 'Delete', 'easy-shipping-rate' ); ?></th>
								<?php endif; ?>
								<th><span class="screen-reader-text"><?php esc_html_e( 'Row actions', 'easy-shipping-rate' ); ?></span></th>
							</tr>
						</thead>
						<tfoot>
							<tr>
								<th colspan="2">
									<a href="#" class="button button-primary" id="esr-insert-new-row"><?php esc_html_e( 'Insert row', 'easy-shipping-rate' ); ?></a>
								</th>
								<th colspan="<?php echo Admin::INLINE_DELETE_ENABLED ? 4 : 3; ?>" class="esraw-text-right">
									<a href="#" class="button" id="esr-remove-rows"><?php esc_html_e( 'Delete selected', 'easy-shipping-rate' ); ?></a>
								</th>
							</tr>
						</tfoot>
						<tbody>
							<?php if ( empty( $this->conditions_options ) ) : ?>
								<tr class="esr-empty-state">
									<td colspan="<?php echo Admin::INLINE_DELETE_ENABLED ? 6 : 5; ?>" class="esraw-py-7 esraw-px-3 esraw-text-center esraw-text-gray-500">
										<?php esc_html_e( 'No rules yet. Click "Insert row" to add your first rule.', 'easy-shipping-rate' ); ?>
									</td>
								</tr>
							<?php endif; ?>
							<?php foreach ( $this->conditions_options as $key => $condition ) : ?>
								<tr  data-key="<?php echo esc_attr( $key ); ?>" >
									<td>
										<input type="checkbox" data-num="<?php echo esc_attr( $key ); ?>" class="esr_remove_tr">
									</td>
									<td>
										<div class="easy_rate_condition_content" id="easy_rate_condition_content_<?php echo esc_attr( $key ); ?>">
											<select id="easy_rate_condition_<?php echo esc_attr( $key ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][condition]">
												<option></option>
												<?php $locked_conditions = self::locked_conditions(); ?>
												<?php foreach ( self::condition_choices() as $groupe => $choices ) : ?>
													<optgroup label="<?php echo esc_attr( $groupe ); ?>">
														<?php foreach ( $choices as $choice_name => $choice_value ) : ?>
															<?php $is_locked = in_array( $choice_value, $locked_conditions, true ); ?>
															<option value="<?php echo esc_attr( $choice_value ); ?>" <?php ( $choice_value === $condition['condition'] ) ? print( 'selected' ) : ''; ?> <?php disabled( $is_locked ); ?> <?php echo $is_locked ? 'data-pro="1"' : ''; ?>>
																<?php echo esc_html( $is_locked ? $choice_name . ' (' . __( 'Pro', 'easy-shipping-rate' ) . ')' : $choice_name ); ?>
															</option>
														<?php endforeach; ?>
													</optgroup>
												<?php endforeach; ?>
											</select>
											<span class="easy_rate_operator_content" id="easy_rate_operator_content_<?php echo esc_attr( $key ); ?>">
												<select id="easy_rate_operator_<?php echo esc_attr( $key ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][operator]" required>
													<?php $locked_operators = self::locked_operators(); ?>
													<?php foreach ( self::operators_for( $condition['condition'] ) as $op_key => $operat ) : ?>
														<?php $is_locked_op = in_array( $op_key, $locked_operators, true ); ?>
														<option value="<?php echo esc_attr( $op_key ); ?>" <?php ( $op_key === $condition['operator'] ) ? print( 'selected' ) : ''; ?> <?php disabled( $is_locked_op ); ?> <?php echo $is_locked_op ? 'data-pro="1"' : ''; ?>>
															<?php echo esc_html( $is_locked_op ? $operat . ' (' . __( 'Pro', 'easy-shipping-rate' ) . ')' : $operat ); ?>
														</option>
													<?php endforeach; ?>
												</select>
												<?php if ( 'contains_shipping_class' === $condition['condition'] ) : ?>
													<select multiple name="easy_rate[<?php echo esc_attr( $key ); ?>][choices][]" required="" id="esraw_ship_class">
														<?php foreach ( self::ship_classes_select_field() as $choice_key => $choice_class_value ) : ?>
															<option value="<?php echo esc_attr( $choice_key ); ?>" <?php in_array( $choice_key, $condition['choices'], true ) ? print( 'selected' ) : ''; ?>>
																<?php echo esc_attr( $choice_class_value ); ?>
															</option>
														<?php endforeach; ?>
													</select>
												<?php elseif ( 'contains_product' === $condition['condition'] ) : ?>
													<select multiple class="esraw-product-select" name="easy_rate[<?php echo esc_attr( $key ); ?>][choices][]" required="">
														<?php
														foreach ( (array) $condition['choices'] as $product_id ) :
															$product = wc_get_product( absint( $product_id ) );
															if ( $product ) :
																?>
																<option value="<?php echo esc_attr( $product_id ); ?>" selected="selected">
																	<?php echo esc_html( $product->get_name() ); ?>
																</option>
																<?php
														endif;
endforeach;
														?>
													</select>
												<?php elseif ( 'product_category' === $condition['condition'] ) : ?>
													<select multiple class="esraw-category-select" name="easy_rate[<?php echo esc_attr( $key ); ?>][choices][]" required="">
														<?php
														foreach ( (array) $condition['choices'] as $term_id ) :
															$term = get_term( absint( $term_id ), 'product_cat' );
															if ( $term && ! is_wp_error( $term ) ) :
															?>
															<option value="<?php echo esc_attr( $term_id ); ?>" selected="selected"><?php echo esc_html( $term->name ); ?></option>
															<?php
															endif;
														endforeach;
														?>
													</select>
												<?php elseif ( 'product_tag' === $condition['condition'] ) : ?>
													<select multiple class="esraw-tag-select" name="easy_rate[<?php echo esc_attr( $key ); ?>][choices][]" required="">
														<?php
														foreach ( (array) $condition['choices'] as $term_id ) :
															$term = get_term( absint( $term_id ), 'product_tag' );
															if ( $term && ! is_wp_error( $term ) ) :
															?>
															<option value="<?php echo esc_attr( $term_id ); ?>" selected="selected"><?php echo esc_html( $term->name ); ?></option>
															<?php
															endif;
														endforeach;
														?>
													</select>
												<?php elseif ( 'product_type' === $condition['condition'] ) : ?>
													<select multiple class="esraw-type-select" name="easy_rate[<?php echo esc_attr( $key ); ?>][choices][]" required="">
														<?php foreach ( self::product_type_options() as $type_key => $type_label ) : ?>
															<option value="<?php echo esc_attr( $type_key ); ?>" <?php in_array( $type_key, (array) $condition['choices'], true ) ? print( 'selected' ) : ''; ?>>
															<?php echo esc_html( $type_label ); ?>
															</option>
														<?php endforeach; ?>
													</select>
												<?php elseif ( 'product_stock_status' === $condition['condition'] ) : ?>
													<select multiple class="esraw-stock-select" name="easy_rate[<?php echo esc_attr( $key ); ?>][choices][]" required="">
														<?php foreach ( self::stock_status_options() as $stock_key => $stock_label ) : ?>
															<option value="<?php echo esc_attr( $stock_key ); ?>" <?php in_array( $stock_key, (array) $condition['choices'], true ) ? print( 'selected' ) : ''; ?>>
																<?php echo esc_html( $stock_label ); ?>
															</option>
														<?php endforeach; ?>
													</select>
												<?php elseif ( 'user_roles' === $condition['condition'] ) : ?>
													<select multiple id="esraw_user_roles" name="easy_rate[<?php echo esc_attr( $key ); ?>][choices][]" required="">
														<?php foreach ( get_user_roles() as $choice_role_key => $choice_role_name ) : ?>
															<option value="<?php echo esc_attr( $choice_role_key ); ?>" <?php in_array( $choice_role_key, $condition['choices'], true ) ? print( 'selected' ) : ''; ?>>
																<?php echo esc_attr( $choice_role_name ); ?>
															</option>
														<?php endforeach; ?>
													</select>
												<?php elseif ( 'zipcode' === $condition['condition'] ) : ?>
													<input type="text" placeholder="<?php echo esc_attr( is_premium() ? '75001, 75*, 1000-2000' : '75001, 75002, etc.' ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]" value="<?php echo esc_attr( $condition['choices'] ); ?>"/>
													<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5"><?php esc_html_e( 'Not case-sensitive. Separate multiple values with a comma.', 'easy-shipping-rate' ); ?></span>
												<?php elseif ( 'city' === $condition['condition'] ) : ?>
													<input type="text" placeholder="city1,city2,etc." name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]" value="<?php echo esc_attr( $condition['choices'] ); ?>"/>
													<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5"><?php esc_html_e( 'Not case-sensitive. Separate multiple values with a comma.', 'easy-shipping-rate' ); ?></span>
												<?php elseif ( 'state' === $condition['condition'] ) : ?>
													<input type="text" placeholder="state1,state2,etc." name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]" value="<?php echo esc_attr( $condition['choices'] ); ?>"/>
													<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5"><?php esc_html_e( 'Not case-sensitive. Separate multiple values with a comma.', 'easy-shipping-rate' ); ?></span>
												<?php elseif ( 'country' === $condition['condition'] ) : ?>
													<input type="text" placeholder="country1,country2,etc." name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]" value="<?php echo esc_attr( $condition['choices'] ); ?>"/>
													<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5"><?php esc_html_e( 'Not case-sensitive. Separate multiple values with a comma.', 'easy-shipping-rate' ); ?></span>
												<?php elseif ( 'coupon_code' === $condition['condition'] ) : ?>
													<input type="text" placeholder="SUMMER10, FREESHIP, etc." name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]" value="<?php echo esc_attr( $condition['choices'] ); ?>"/>
													<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5"><?php esc_html_e( 'Not case-sensitive. Separate multiple coupon codes with a comma.', 'easy-shipping-rate' ); ?></span>
												<?php elseif ( 'day_of_week' === $condition['condition'] ) : ?>
													<select multiple class="esraw-day-select" name="easy_rate[<?php echo esc_attr( $key ); ?>][choices][]" required="">
														<?php foreach ( self::day_of_week_options() as $day_key => $day_label ) : ?>
															<option value="<?php echo esc_attr( $day_key ); ?>" <?php in_array( (string) $day_key, (array) $condition['choices'], true ) ? print( 'selected' ) : ''; ?>>
																<?php echo esc_html( $day_label ); ?>
															</option>
														<?php endforeach; ?>
													</select>
												<?php elseif ( 'time_of_day' === $condition['condition'] ) : ?>
													<span class="esraw-text-[11px] esraw-mr-[3px]"><?php esc_html_e( 'From', 'easy-shipping-rate' ); ?></span>
													<input type="time" value="<?php echo esc_attr( $condition['operand1'] ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][operand1]"/>
													<span class="esraw-text-[11px] esraw-my-0 esraw-mx-[3px]"><?php esc_html_e( 'To', 'easy-shipping-rate' ); ?></span>
													<input type="time" value="<?php echo esc_attr( $condition['operand2'] ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][operand2]"/>
													<span class="description esraw-block esraw-text-[11px] esraw-mt-0.5"><?php esc_html_e( 'Uses the store timezone. Leave a field empty for no limit on that side.', 'easy-shipping-rate' ); ?></span>
												<?php elseif ( 'product_on_sale' === $condition['condition'] ) : ?>
													<select name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]">
														<option value="any" <?php selected( 'all' !== $condition['choices'] ); ?>><?php esc_html_e( 'Any item on sale', 'easy-shipping-rate' ); ?></option>
														<option value="all" <?php selected( 'all', $condition['choices'] ); ?>><?php esc_html_e( 'All items on sale', 'easy-shipping-rate' ); ?></option>
													</select>
												<?php else : ?>
													<span class="esraw-text-[11px] esraw-mr-[3px]"><?php esc_html_e( 'From', 'easy-shipping-rate' ); ?></span>
													<input type="number" step="0.01" value="<?php echo esc_attr( $condition['operand1'] ); ?>" placeholder="min" name="easy_rate[<?php echo esc_attr( $key ); ?>][operand1]"/>
													<span class="esraw-text-[11px] esraw-my-0 esraw-mx-[3px]"><?php esc_html_e( 'To', 'easy-shipping-rate' ); ?></span>
													<input type="number" step="0.01" value="<?php echo esc_attr( $condition['operand2'] ); ?>" placeholder="<?php esc_attr_e( 'no limit', 'easy-shipping-rate' ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][operand2]"/>
												<?php endif; ?>
												<?php
													$unit         = '';
													$unit_missing = false;
												if ( 'subtotal' === $condition['condition'] || 'subtotal_ex' === $condition['condition'] ) {
													$unit = get_woocommerce_currency_symbol();
												} elseif ( 'quantity' === $condition['condition'] || 'cart_line_item' === $condition['condition'] ) {
													$unit = 'qty';
												} elseif ( 'weight' === $condition['condition'] || 'dim_weight' === $condition['condition'] ) {
													$unit         = get_option( 'woocommerce_weight_unit' );
													$unit_missing = ! $unit;
												} elseif ( 'volume' === $condition['condition'] ) {
													$unit = 'cm<sup>3</sup>';
												} elseif ( in_array( $condition['condition'], array( 'product_length', 'product_width', 'product_height' ), true ) ) {
													$unit         = get_option( 'woocommerce_dimension_unit' );
													$unit_missing = ! $unit;
												}
												?>
												<div class="easy_rate_unit">
													<?php if ( $unit_missing ) : ?>
														<span class="esraw-text-[10px] esraw-text-red-600"><?php esc_html_e( 'No unit set in WooCommerce', 'easy-shipping-rate' ); ?></span>
													<?php else : ?>
														<?php echo wp_kses_post( $unit ); ?>
													<?php endif; ?>
												</div>
											</span>
										</div>
									</td>
									<td>
										<input type="text" class="esraw-w-full" value="<?php echo esc_attr( $condition['cost'] ); ?>" placeholder="<?php echo esc_attr( '12.50 or 5+[qty]*1.50' ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][cost]" required/>
									</td>
									<td>
										<select id="easy_rate_action_<?php echo esc_attr( $key ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][action]">
											<?php foreach ( self::condition_actions() as $ac_key => $action ) : ?>
												<option value="<?php echo esc_attr( $ac_key ); ?>" <?php ( isset( $condition['action'] ) && $ac_key === $condition['action'] ) ? print( 'selected' ) : ''; ?>>
													<?php echo esc_html( $action ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</td>
									<?php if ( Admin::INLINE_DELETE_ENABLED ) : ?>
									<td>
										<button type="button" class="esr-remove-row" aria-label="<?php esc_attr_e( 'Delete this rule', 'easy-shipping-rate' ); ?>"><span class="dashicons dashicons-trash"></span></button>
									</td>
									<?php endif; ?>
									<td class="esr-row-actions esraw-whitespace-nowrap esraw-text-center">
										<button type="button" class="esr-duplicate-row esraw-inline-flex esraw-items-center esraw-justify-center esraw-rounded esraw-border-0 esraw-bg-transparent esraw-p-1.5 esraw-cursor-pointer esraw-text-gray-500 hover:esraw-text-brand hover:esraw-bg-gray-100" aria-label="<?php esc_attr_e( 'Duplicate this rule', 'easy-shipping-rate' ); ?>" title="<?php esc_attr_e( 'Duplicate', 'easy-shipping-rate' ); ?>">
											<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
										</button>
										<button type="button" class="esr-delete-row esraw-inline-flex esraw-items-center esraw-justify-center esraw-rounded esraw-border-0 esraw-bg-transparent esraw-p-1.5 esraw-cursor-pointer esraw-text-gray-500 hover:esraw-text-red-600 hover:esraw-bg-red-50" aria-label="<?php esc_attr_e( 'Delete this rule', 'easy-shipping-rate' ); ?>" title="<?php esc_attr_e( 'Delete', 'easy-shipping-rate' ); ?>">
											<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
										</button>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p class="description">
						<?php esc_html_e( 'Cost accepts a fixed amount (e.g. 12.50) or a formula combining [qty], [items], [weight], [subtotal], [subtotal_ex] and [volume] with + - * / ( ). Examples: 5+[qty]*1.50 adds a per-item surcharge to a base fee; [subtotal]*0.08 charges 8% of the cart subtotal.', 'easy-shipping-rate' ); ?>
					</p>
					<p class="description">
						<?php esc_html_e( 'Rules run top to bottom. First match wins — unless its action is "Continue to next rule", which carries evaluation to the next row.', 'easy-shipping-rate' ); ?>
					</p>
					<?php $pro_url = self::pro_url(); ?>
					<?php if ( ! is_premium() && $pro_url ) : ?>
						<p class="description">
							<?php esc_html_e( 'Postcode ranges and wildcards, product conditions and the "contains all of" match come with the paid version.', 'easy-shipping-rate' ); ?>
							<?php echo self::pro_link(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built. ?>
						</p>
					<?php else : ?>
						<?php $feedback_url = $this->feedback_url(); ?>
						<?php if ( $feedback_url ) : ?>
							<p class="description">
								<a href="<?php echo esc_url( $feedback_url ); ?>"><?php esc_html_e( 'Tell me which rule your store needs next', 'easy-shipping-rate' ); ?></a>
							</p>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php
	}

	public static function ship_classes_select_field() {
		$shipping_classes     = WC()->shipping()->get_shipping_classes();
		$ship_classes_options = array();
		foreach ( $shipping_classes as $shipping_class ) {
			$ship_classes_options[ $shipping_class->slug ] = $shipping_class->name;
		}
		return $ship_classes_options;
	}

	/**
	 * Finds and returns shipping classes in cart
	 *
	 * @param mixed $package Package of items from cart.
	 * @return array
	 */
	public function find_shipping_classes( $package ) {
		return ShippingClassInCart::classes_in( (array) $package );
	}

	/**
	 * Price this shipping method for a cart.
	 *
	 * @param mixed $package Shipping package being quoted.
	 * @return void
	 */
	public function calculate_shipping( $package = array() ) {
		if ( ! $this->is_visible_for_user() ) {
			return;
		}

		$trace = new Trace( $this->debug_is_enabled() );

		// Free shipping was already granted by a coupon, a postcode or the
		// minimum amount, so the rules have nothing left to decide.
		if ( $this->is_free_shipping ) {
			$trace->add_note( __( 'Free shipping is active — triggered by a coupon, postcode or minimum amount. The pricing rules below were not evaluated.', 'easy-shipping-rate' ) );
			$this->offer_rate( $this->free_shipping_label(), 0, array(), $trace );
			return;
		}

		$this->offer_rate_from_rules( (array) $package, $trace );
	}

	/**
	 * Read the rules from the top, until one of them has the last word.
	 *
	 * @param array $package Shipping package being quoted.
	 * @param Trace $trace   Report an administrator may be watching.
	 * @return void
	 */
	private function offer_rate_from_rules( array $package, Trace $trace ) {
		$quote  = new Quote( $package, is_premium(), $this->get_option( self::METHOD_DIM_FACTOR ) );
		$costs  = array();
		$number = 0;

		foreach ( (array) $this->conditions_options as $rule ) {
			++$number;
			$rule    = (array) $rule;
			$reading = Conditions::read( $rule, $quote );
			$applies = $this->rule_applies( $rule, $reading, $quote );
			$cost    = $applies ? $this->resolve_rule_cost( isset( $rule['cost'] ) ? $rule['cost'] : '', $package ) : null;

			if ( $applies ) {
				$costs[] = $cost;
			}

			if ( $trace->is_wanted() ) {
				$trace->add_rule( $this->traced_rule( $number, $rule, $reading, $applies, $cost ) );
			}

			// A rule that does not apply must change nothing: its action only
			// runs when the condition is met, as the settings page describes.
			$action = $applies && isset( $rule['action'] ) ? $rule['action'] : '';

			if ( 'cancel' === $action ) {
				$this->hide_from_checkout( $trace );
				return;
			}

			if ( 'free_ship' === $action ) {
				$this->offer_rate( $this->free_shipping_label(), 0, array(), $trace );
				return;
			}

			if ( 'stop' === $action ) {
				break;
			}
		}

		$this->offer_rate( $this->method_label(), $this->get_instance_option( self::METHOD_MINIMUM_COST, 0 ), $costs, $trace );
	}

	/**
	 * Hand the finished price to WooCommerce.
	 *
	 * @param string $label   Name the customer sees at the checkout.
	 * @param float  $minimum The least the method charges, whatever the rules say.
	 * @param array  $costs   What each rule that applied charges.
	 * @param Trace  $trace   Report an administrator may be watching.
	 * @return void
	 */
	private function offer_rate( $label, $minimum, array $costs, Trace $trace ) {
		$calculation = '';
		$cost        = 0;

		if ( ! empty( $costs ) ) {
			$calculation = $this->get_instance_option( self::METHOD_RULE_CALCULATION, 'sum' );
			$cost        = self::combine( $costs, $calculation );
		}

		if ( 'fee' === $this->get_instance_option( self::METHOD_MINIMUM_COST_MODE ) ) {
			$cost += $minimum;
		} elseif ( ! empty( $minimum ) && $cost < $minimum ) {
			$cost = $minimum;
		}

		$ceiling = $this->get_instance_option( self::METHOD_MAXIMUM_COST, 0 );
		$capped  = ! empty( $ceiling ) && $cost > $ceiling;
		if ( $capped ) {
			$cost = $ceiling;
		}

		if ( $trace->is_wanted() ) {
			$this->store_debug_report( $trace->rules(), $trace->notes(), $this->build_debug_summary( $cost, $calculation, $costs, $capped ), false );
		}

		$this->add_rate(
			array(
				'label' => $label,
				'cost'  => $cost,
			)
		);
	}

	/**
	 * Offering no rate at all is how a method leaves the checkout.
	 *
	 * @param Trace $trace Report an administrator may be watching.
	 * @return void
	 */
	private function hide_from_checkout( Trace $trace ) {
		if ( ! $trace->is_wanted() ) {
			return;
		}

		$this->store_debug_report(
			$trace->rules(),
			$trace->notes(),
			array( 'result' => __( 'This shipping method is hidden by a rule (Hide this shipping method action).', 'easy-shipping-rate' ) ),
			true
		);
	}

	/**
	 * What the merchant is charged when several rules apply at once.
	 *
	 * @param array  $costs       What each rule that applied charges.
	 * @param string $calculation sum | lowest | highest.
	 * @return float
	 */
	private static function combine( array $costs, $calculation ) {
		if ( 'lowest' === $calculation ) {
			return min( $costs );
		}

		if ( 'highest' === $calculation ) {
			return max( $costs );
		}

		return array_sum( $costs );
	}

	/**
	 * Whether a rule applies to this cart, once the paid conditions and the
	 * "is not" turnaround have had their say.
	 *
	 * @param array   $rule    Rule as the merchant saved it.
	 * @param Reading $reading What the cart showed for it.
	 * @param Quote   $quote   Cart being priced.
	 * @return bool
	 */
	private function rule_applies( array $rule, Reading $reading, Quote $quote ) {
		$asked = isset( $rule['condition'] ) ? $rule['condition'] : '';

		// A paid rule never applies on the free build, so it changes neither the
		// cost nor the course of the evaluation.
		if ( ! $quote->is_premium() && in_array( $asked, self::PREMIUM_CONDITIONS, true ) ) {
			return false;
		}

		$reversed = isset( $rule['operator'] ) && 'is_not' === $rule['operator'];

		return $reversed ? ! $reading->matched() : $reading->matched();
	}

	/**
	 * One line of the report an administrator can switch on.
	 *
	 * @param int     $number  Where the rule sits in the table.
	 * @param array   $rule    Rule as the merchant saved it.
	 * @param Reading $reading What the cart showed for it.
	 * @param bool    $applies Whether the rule applied.
	 * @param float   $cost    What it charged, when it applied.
	 * @return array
	 */
	private function traced_rule( $number, array $rule, Reading $reading, $applies, $cost ) {
		return array(
			'row'     => $number,
			'label'   => self::condition_human_label( isset( $rule['condition'] ) ? $rule['condition'] : '' ),
			'test'    => $this->debug_condition_detail( $rule ),
			'actual'  => $reading->found(),
			'matched' => (bool) $applies,
			'cost'    => $applies ? wc_price( $cost ) : null,
			'action'  => isset( $rule['action'] ) ? self::action_human_label( $rule['action'] ) : '',
		);
	}

	/**
	 * @return string
	 */
	private function method_label() {
		return $this->get_translated_instance_option( self::METHOD_TITLE, 'Method title', $this->title );
	}

	/**
	 * @return string
	 */
	private function free_shipping_label() {
		return $this->get_translated_instance_option( self::METHOD_FREE_SHIPPING_LABEL, 'Free shipping label', $this->title );
	}

	/**
	 * Is method visible for user
	 *
	 * @return bool
	 */
	private function is_visible_for_user() {
		if ( 'yes' === $this->get_instance_option( self::METHOD_VISIBILITY, 'no' ) && ! is_user_logged_in() ) {
			return false;
		}
		return true;
	}

	/**
	 * See if free shipping is available based on the package and cart.
	 *
	 * @param array $package Shipping package.
	 * @return bool
	 */
	public function is_available( $package ) {
		$today_date = gmdate( 'Y-m-d' );
		$start_date = $this->get_option( self::METHOD_START_DATE, null );
		if ( $start_date && $today_date < $start_date ) {
			return;
		}

		$end_date = $this->get_option( self::METHOD_END_DATE, null );
		if ( $end_date && $end_date < $today_date ) {
			return;
		}

		$has_coupon         = false;
		$has_met_min_amount = false;

		if ( in_array( $this->requires, array( 'coupon', 'either', 'both' ), true ) ) {
			$coupons = WC()->cart->get_coupons();

			if ( $coupons ) {
				foreach ( $coupons as $coupon ) {
					if ( $coupon->is_valid() && $coupon->get_free_shipping() ) {
						$has_coupon = true;
						break;
					}
				}
			}
		}

		if ( in_array( $this->requires, array( 'min_amount', 'either', 'both' ), true ) ) {
			$total = WC()->cart->get_displayed_subtotal();

			if ( WC()->cart->display_prices_including_tax() ) {
				$total = $total - WC()->cart->get_discount_tax();
			}

			if ( 'no' === $this->ignore_discounts ) {
				$total = $total - WC()->cart->get_discount_total();
			}

			$total = NumberUtil::round( $total, wc_get_price_decimals() );

			if ( $total >= $this->min_amount ) {
				$has_met_min_amount = true;
			}
		}

		$has_met_postcode = false;
		if ( in_array( $this->requires, array( 'postcode' ), true ) ) {
			$customer_post_code = WC()->customer->get_shipping_postcode();
			$p_code_slice       = explode( ',', $this->postcode_need );

			if ( in_array( $customer_post_code, $p_code_slice, true ) ) {
				$has_met_postcode = true;
			}
		}

		switch ( $this->requires ) {
			case 'min_amount':
				$is_available = $has_met_min_amount;
				break;
			case 'coupon':
				$is_available = $has_coupon;
				break;
			case 'both':
				$is_available = $has_met_min_amount && $has_coupon;
				break;
			case 'either':
				$is_available = $has_met_min_amount || $has_coupon;
				break;
			case 'postcode':
				$is_available = $has_met_postcode;
				break;
			default:
				$is_available = false;
				break;
		}
		if ( $is_available ) {
			$this->is_free_shipping = true;
		} else {
			$is_available = parent::is_available( $package );
		}

		return apply_filters( 'woocommerce_shipping_' . $this->id . '_is_available', $is_available, $package, $this );
	}

	/**
	 * Enqueue JS to handle free shipping options.
	 *
	 * Static so that's registered only once regardless of how many instances exist.
	 */
	public static function enqueue_admin_js() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		$js = "jQuery( function( $ ) {
			function wcFreeShippingShowHideMinAmountField( el ) {
				var form = $( el ).closest( 'form' );
				var minAmountField = $( '#woocommerce_esraw_method_free_min_amount', form ).closest( 'tr' );
				var ignoreDiscountField = $( '#woocommerce_esraw_method_free_ignore_discounts', form ).closest( 'tr' );
				var userPostcodeField = $( '#woocommerce_esraw_method_free_user_postcode', form ).closest( 'tr' );
				var freeNotificationField = $( '#woocommerce_esraw_method_free_shipping_notification', form ).closest( 'tr' );
				if ( 'coupon' === $( el ).val() || '' === $( el ).val() ) {
					minAmountField.hide();
					ignoreDiscountField.hide();
					userPostcodeField.hide();
					freeNotificationField.hide();
				} else {
					minAmountField.hide();
					ignoreDiscountField.hide();
					userPostcodeField.hide();
					freeNotificationField.hide();
					if ( 'postcode' === $( el ).val() ) {
						userPostcodeField.show();
					} else {
						minAmountField.show();
						freeNotificationField.show();
						if ( 'either' === $( el ).val() || 'both' === $( el ).val() ) {
							ignoreDiscountField.show();
						}
					}
				}
				checkMinAmountWarning();
			}

			function checkMinAmountWarning() {
				var amtField = $( '#woocommerce_esraw_method_free_min_amount' );
				$( '#esraw-min-amount-warning' ).remove();
				if ( amtField.closest( 'tr' ).is( ':visible' ) && ( parseFloat( amtField.val() ) === 0 || amtField.val() === '' ) ) {
					amtField.after( '<span id=\"esraw-min-amount-warning\" class=\"description esraw-text-[#d63638] esraw-block esraw-mt-1\">A value of 0 means free shipping will always be active for this method.</span>' );
				}
			}

			$( document.body ).on( 'change', '#woocommerce_esraw_method_free_requires', function() {
				wcFreeShippingShowHideMinAmountField( this );
			});

			$( document ).on( 'input change', '#woocommerce_esraw_method_free_min_amount', checkMinAmountWarning );

			function toggleMinimumCostMode() {
				var minimum = parseFloat( String( $( '#woocommerce_esraw_method_minimum_cost' ).val() ).replace( ',', '.' ) );
				$( '#woocommerce_esraw_method_minimum_cost_mode' ).closest( 'tr' ).toggle( minimum > 0 );
			}
			$( document ).on( 'input change', '#woocommerce_esraw_method_minimum_cost', toggleMinimumCostMode );

			function updateDeliveryPreview() {
				var field = $( '#woocommerce_esraw_method_estimated_delivery' );
				if ( ! field.length ) { return; }
				$( '#esraw-delivery-preview-wrap' ).remove();
				var days = parseInt( field.val(), 10 );
				if ( ! isNaN( days ) && days > 0 ) {
					var d = new Date();
					d.setDate( d.getDate() + days );
					var label = d.toLocaleDateString( undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' } );
					field.after( '<span class=\"description esraw-block esraw-mt-1\" id=\"esraw-delivery-preview-wrap\">With today\'s date, this would display: <em>' + label + '</em></span>' );
				}
			}
			$( document ).on( 'input change', '#woocommerce_esraw_method_estimated_delivery', updateDeliveryPreview );

			var req = $( '#woocommerce_esraw_method_free_requires' );
			if ( req.length ) {
				wcFreeShippingShowHideMinAmountField( req[0] );
			}
			toggleMinimumCostMode();
			updateDeliveryPreview();
		});";

		wp_register_script( 'esraw-method-settings', false, array( 'jquery' ), false, true );
		wp_enqueue_script( 'esraw-method-settings' );
		wp_add_inline_script( 'esraw-method-settings', $js );
	}

	/**
	 * Human-readable name of a condition value (e.g. "subtotal" → "Subtotal").
	 *
	 * @param string $value Stored condition slug.
	 * @return string
	 */
	public static function condition_human_label( $value ) {
		foreach ( self::condition_choices() as $choices ) {
			$label = array_search( $value, $choices, true );
			if ( false !== $label ) {
				return $label;
			}
		}
		return $value;
	}

	/**
	 * Human-readable label of a rule action.
	 *
	 * @param string $action Stored action slug.
	 * @return string
	 */
	public static function action_human_label( $action ) {
		$actions = self::condition_actions();
		return isset( $actions[ $action ] ) ? $actions[ $action ] : $action;
	}

	/**
	 * Whether an administrator should see the rule evaluation report for this
	 * method: either its Debug mode is on, or an administrator asked for it with
	 * ?debug_shipping=1. Everything the report exposes stays admin-only.
	 *
	 * @return bool
	 */
	public function debug_is_enabled() {
		// The whole report is an administrator tool: never build or store it for
		// anyone else, so customer sessions are never touched.
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		if ( 'yes' === $this->get_instance_option( self::METHOD_DEBUG, 'no' ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, capability-gated display switch.
		return isset( $_GET['debug_shipping'] );
	}

	/**
	 * Describe what a rule tests, e.g. "is 0 – 50 kg" or "is not one of: FR, ES".
	 *
	 * @param array $condition Stored rule.
	 * @return string
	 */
	private function debug_condition_detail( $condition ) {
		$operator     = ( isset( $condition['operator'] ) && 'is_not' === $condition['operator'] ) ? __( 'is not', 'easy-shipping-rate' ) : __( 'is', 'easy-shipping-rate' );
		$type         = isset( $condition['condition'] ) ? $condition['condition'] : '';
		$choice_types = array( 'contains_shipping_class', 'user_roles', 'zipcode', 'city', 'state', 'country', 'contains_product', 'product_category', 'product_tag', 'product_type', 'coupon_code', 'day_of_week', 'product_on_sale', 'product_stock_status' );

		if ( in_array( $type, $choice_types, true ) ) {
			$choices = isset( $condition['choices'] ) ? $condition['choices'] : '';
			$choices = is_array( $choices ) ? implode( ', ', $choices ) : $choices;
			/* translators: 1: is / is not, 2: list of expected values. */
			return trim( sprintf( __( '%1$s one of: %2$s', 'easy-shipping-rate' ), $operator, $choices ) );
		}

		$from = ( ! isset( $condition['operand1'] ) || '' === $condition['operand1'] ) ? '−∞' : $condition['operand1'];
		$to   = ( ! isset( $condition['operand2'] ) || '' === $condition['operand2'] ) ? '∞' : $condition['operand2'];

		return trim( sprintf( '%s %s – %s %s', $operator, $from, $to, CartFigure::unit( $type ) ) );
	}

	/**
	 * Final-cost summary shown at the bottom of the debug report.
	 *
	 * @param float  $cost         Final cost after caps.
	 * @param string $calculation  Calculation mode used.
	 * @param array  $matched      Costs that matched.
	 * @param bool   $max_cost_hit Whether the maximum-cost cap was applied.
	 * @return array
	 */
	private function build_debug_summary( $cost, $calculation, $matched, $max_cost_hit ) {
		$modes = array(
			'sum'     => __( 'Sum', 'easy-shipping-rate' ),
			'lowest'  => __( 'Lowest cost', 'easy-shipping-rate' ),
			'highest' => __( 'Highest cost', 'easy-shipping-rate' ),
		);
		$summary = array(
			'matched_count' => count( $matched ),
			'final_cost'    => wc_price( $cost ),
		);
		if ( count( $matched ) > 1 ) {
			$summary['calculation'] = isset( $modes[ $calculation ] ) ? $modes[ $calculation ] : $calculation;
		}
		if ( $max_cost_hit ) {
			$summary['max_cost_hit'] = true;
		}
		return $summary;
	}

	/**
	 * Save this method's debug report in the customer session so the cart and
	 * checkout can render it for administrators. Keyed by instance so several
	 * methods can each keep their own report.
	 *
	 * @param array $rules   Per-rule evaluation entries.
	 * @param array $notes   Free-form notes (e.g. free shipping active).
	 * @param array $summary Final-cost summary.
	 * @param bool  $hidden  Whether the method ended up hidden.
	 */
	private function store_debug_report( $rules, $notes, $summary, $hidden ) {
		if ( is_null( WC()->session ) ) {
			return;
		}
		$reports = WC()->session->get( 'esraw_debug_reports', array() );
		$reports[ (string) $this->get_instance_id() ] = array(
			'method'  => $this->get_translated_instance_option( self::METHOD_TITLE, 'Method title', $this->title ),
			'rules'   => $rules,
			'notes'   => $notes,
			'summary' => $summary,
			'hidden'  => (bool) $hidden,
		);
		WC()->session->set( 'esraw_debug_reports', $reports );
	}

	/**
	 * The plugin's own Contact page, opened on a pre-filled feature request so
	 * the merchant only has to describe their case.
	 *
	 * @return string Empty when the contact page is unavailable.
	 */
	private function feedback_url() {
		$analytics = function_exists( 'esraw_fs' ) ? \esraw_fs() : null;
		if ( ! $analytics || ! $analytics->is_page_visible( 'contact' ) ) {
			return '';
		}

		return $analytics->contact_url(
			'feature_request',
			__( 'The shipping rule I need is:', 'easy-shipping-rate' )
		);
	}

	/**
	 * Whether at least one rule has a condition picked. A row saved empty does
	 * nothing at checkout, so it does not count as the plugin being put to work.
	 *
	 * @param array $conditions Saved condition rows.
	 * @return bool
	 */
	private static function has_working_rule( $conditions ) {
		foreach ( (array) $conditions as $row ) {
			if ( is_array( $row ) && ! empty( $row['condition'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Methods that had a minimum before merchants could choose keep adding it,
	 * so no store sees its prices change on update.
	 *
	 * @return string floor | fee
	 */
	private function default_minimum_cost_mode() {
		$saved = $this->instance_id ? (array) get_option( $this->get_instance_option_key(), array() ) : array();

		return empty( $saved[ self::METHOD_MINIMUM_COST ] ) ? 'floor' : 'fee';
	}

	/**
	 * The plans page inside the admin opens only to administrators, and only once
	 * the store has answered the licensing service's data-sharing request.
	 *
	 * @param object $analytics The licensing service.
	 * @return bool
	 */
	private static function can_open_plans_page( $analytics ) {
		return current_user_can( 'manage_options' ) && ! $analytics->is_activation_mode();
	}

	/**
	 * Link next to a setting the free version shows but cannot change.
	 *
	 * @return string
	 */
	private static function pro_link() {
		$pro_url = is_premium() ? '' : self::pro_url();
		if ( '' === $pro_url ) {
			return '';
		}

		$links     = sprintf( ' <a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $pro_url ), esc_html__( 'Upgrade to Pro', 'easy-shipping-rate' ) );
		$trial_url = self::trial_url();
		if ( '' !== $trial_url ) {
			$links = sprintf( ' <a href="%s" target="_blank" rel="noopener">%s</a> |', esc_url( $trial_url ), esc_html( self::trial_offer() ) ) . $links;
		}

		return $links;
	}
}
