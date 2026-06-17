<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Utilities\NumberUtil;

class Esraw_Shipping_Easy_Rate extends WC_Shipping_Method {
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
	const METHOD_MAXIMUM_COST        = 'method_maximum_cost';
	const METHOD_ESTIMATED_DELIVERY  = 'method_estimated_delivery';
	const METHOD_RULE_CALCULATION    = 'method_rule_calculation';
	const METHOD_DIM_FACTOR          = 'method_dim_factor';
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

	const CONDITION_CHOICES = array(
		'Cart'                => array(
			'Subtotal'                => 'subtotal',
			'Subtotal ex. taxes'      => 'subtotal_ex',
			'Quantity'                => 'quantity',
			'Cart line item'          => 'cart_line_item',
			'Contains shipping class' => 'contains_shipping_class',
		),
		'Weight & Dimensions' => array(
			'Weight'             => 'weight',
			'Volume'             => 'volume',
			'Dimensional weight' => 'dim_weight',
		),
		'User Details'        => array(
			'Zipcode'   => 'zipcode',
			'City'      => 'city',
			'State'     => 'state',
			'Country'   => 'country',
			'User role' => 'user_roles',
		),
		'Products'            => array(
			'Contains product' => 'contains_product',
		),
	);
	const OPERATOR           = array(
		'is'     => 'is',
		'is_not' => 'is not',
	);
	const CONDITIONS_ACTIONS = array(
		'none'      => 'None',
		'stop'      => 'Stop',
		'cancel'    => 'Cancel',
		'free_ship' => 'Free Shipping',
	);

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

		add_action( 'admin_footer', array( 'Esraw_Shipping_Easy_Rate', 'enqueue_admin_js' ), 10 ); // Priority needs to be higher than wc_print_js (25).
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
			$posted_conditions = ( isset( $_POST[ $this->conditions_key ] ) && is_array( $_POST[ $this->conditions_key ] ) ) ? wp_unslash( $_POST[ $this->conditions_key ] ) : array();
			$clean_conditions  = self::sanitize_conditions( $posted_conditions );
			update_option( $this->conditions_option_key, $clean_conditions );
			$this->conditions_options = $clean_conditions;

			// First rule ever saved: queue the one-time review prompt while the
			// user is on a win, instead of begging on activation.
			if ( ! empty( $clean_conditions ) && false === get_option( 'esraw_review_prompt' ) ) {
				update_option( 'esraw_review_prompt', 'pending' );
			}
		}

		return $saved;
	}

	/**
	 * Sanitize posted condition rows before persisting them, so the settings
	 * form cannot write arbitrary data to the database.
	 *
	 * @param array $conditions Raw, unslashed condition rows from the request.
	 * @return array Sanitized condition rows.
	 */
	private static function sanitize_conditions( $conditions ) {
		$clean = array();
		foreach ( (array) $conditions as $row_key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean_row = array();
			foreach ( $row as $field => $value ) {
				$field = sanitize_key( $field );
				if ( is_array( $value ) ) {
					$clean_row[ $field ] = array_map( 'sanitize_text_field', $value );
				} else {
					$clean_row[ $field ] = sanitize_text_field( $value );
				}
			}
			$clean[ absint( $row_key ) ] = $clean_row;
		}
		return $clean;
	}

	/**
	 * Resolve a rule cost: either a plain number ("12.50") or a formula using
	 * cart tokens ("5 + [qty]*1.50", "[subtotal]*0.08").
	 *
	 * @param string $cost    Raw cost saved on the rule.
	 * @param array  $package Shipping package, source of the subtotal token.
	 * @return float
	 */
	private function resolve_rule_cost( $cost, $package ) {
		$cost = (string) $cost;
		if ( false === strpos( $cost, '[' ) ) {
			return (float) $cost;
		}

		$tokens = array(
			'[qty]'         => WC()->cart->get_cart_contents_count(),
			'[items]'       => count( WC()->cart->get_cart() ),
			'[weight]'      => WC()->cart->get_cart_contents_weight(),
			'[subtotal]'    => isset( $package['cart_subtotal'] ) ? $package['cart_subtotal'] : 0,
			'[subtotal_ex]' => WC()->cart->get_subtotal(),
			'[volume]'      => esraw_get_cart_volume(),
		);

		$expression = $cost;
		foreach ( $tokens as $token => $value ) {
			// %F keeps the decimal point locale-independent.
			$expression = str_ireplace( $token, sprintf( '%.6F', (float) $value ), $expression );
		}

		return self::evaluate_formula( $expression );
	}

	/**
	 * Safely evaluate a basic arithmetic expression (+ - * / and parentheses).
	 * wp.org forbids eval(), so this is a small shunting-yard evaluator; any
	 * malformed input yields 0 instead of an error.
	 *
	 * @param string $expression Expression with tokens already substituted.
	 * @return float
	 */
	private static function evaluate_formula( $expression ) {
		if ( ! preg_match( '/^[0-9+\-*\/(). ]+$/', $expression ) ) {
			return 0.0;
		}
		preg_match_all( '/\d+\.?\d*|\.\d+|[+\-*\/()]/', $expression, $matches );
		$tokens = $matches[0];
		if ( empty( $tokens ) ) {
			return 0.0;
		}

		$precedence = array(
			'+' => 1,
			'-' => 1,
			'*' => 2,
			'/' => 2,
			'u' => 3, // Unary minus.
		);
		$output     = array();
		$stack      = array();
		$prev       = null;

		// Shunting-yard: infix to postfix.
		foreach ( $tokens as $token ) {
			if ( is_numeric( $token ) ) {
				$output[] = (float) $token;
			} elseif ( '(' === $token ) {
				$stack[] = $token;
			} elseif ( ')' === $token ) {
				while ( ! empty( $stack ) && '(' !== end( $stack ) ) {
					$output[] = array_pop( $stack );
				}
				if ( empty( $stack ) ) {
					return 0.0; // Unbalanced parentheses.
				}
				array_pop( $stack );
			} else {
				$after_operand = null !== $prev && '(' !== $prev && ! isset( $precedence[ $prev ] );
				if ( ! $after_operand ) {
					if ( '-' === $token ) {
						$stack[] = 'u';
						$prev    = '-';
						continue;
					}
					return 0.0; // Operator without a left operand ("*5", "5+*2").
				}
				while ( ! empty( $stack ) && isset( $precedence[ end( $stack ) ] ) && $precedence[ end( $stack ) ] >= $precedence[ $token ] ) {
					$output[] = array_pop( $stack );
				}
				$stack[] = $token;
			}
			$prev = $token;
		}
		while ( ! empty( $stack ) ) {
			$op = array_pop( $stack );
			if ( '(' === $op ) {
				return 0.0;
			}
			$output[] = $op;
		}

		// Evaluate the postfix sequence.
		$result = array();
		foreach ( $output as $token ) {
			if ( is_float( $token ) ) {
				$result[] = $token;
				continue;
			}
			if ( 'u' === $token ) {
				if ( empty( $result ) ) {
					return 0.0;
				}
				$result[] = -array_pop( $result );
				continue;
			}
			if ( count( $result ) < 2 ) {
				return 0.0;
			}
			$b = array_pop( $result );
			$a = array_pop( $result );
			if ( '+' === $token ) {
				$result[] = $a + $b;
			} elseif ( '-' === $token ) {
				$result[] = $a - $b;
			} elseif ( '*' === $token ) {
				$result[] = $a * $b;
			} else {
				$result[] = 0.0 === (float) $b ? 0.0 : $a / $b;
			}
		}

		return 1 === count( $result ) ? round( (float) $result[0], 4 ) : 0.0;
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
			),
			self::METHOD_TITLE               => array(
				'title'       => __( 'Method Title', 'easy-shipping-rate' ),
				'type'        => 'text',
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
				'title'    => __( 'Tax Status', 'easy-shipping-rate' ),
				'type'     => 'select',
				'default'  => 'taxable',
				'options'  => array(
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
				'description' => __(
					'When to apply this method.(Optional)',
					'easy-shipping-rate'
				),
				'desc_tip'    => true,
			),
			self::METHOD_END_DATE            => array(
				'title'       => __( 'End Date', 'easy-shipping-rate' ),
				'type'        => 'date',
				'default'     => null,
				'description' => __(
					'When to stop this method.(Optional)',
					'easy-shipping-rate'
				),
				'desc_tip'    => true,
			),

			'section_free_shipping'          => array(
				'title' => __( 'Free Shipping', 'easy-shipping-rate' ),
				'type'  => 'title',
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
				'description' => __( 'Enter the minimum price for this shipment.', 'easy-shipping-rate' ),
				'desc_tip'    => true,
			),
			self::METHOD_MAXIMUM_COST        => array(
				'title'       => __( 'Shipping maximum cost', 'easy-shipping-rate' ),
				'type'        => 'price',
				'label'       => ' ',
				'default'     => null,
				'description' => __( 'Enter the maximum price for this shipment.', 'easy-shipping-rate' ),
				'desc_tip'    => true,
			),
			self::METHOD_ESTIMATED_DELIVERY  => array(
				'title'       => __( 'Estimated days for delivery', 'easy-shipping-rate' ),
				'type'        => 'number',
				'default'     => '',
				'description' => __( 'Estimated days for delivery. If filled, user will be notified of its delivery date.', 'easy-shipping-rate' ),
				'desc_tip'    => true,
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
				'description' => __( 'Select how rules will be calculated.', 'easy-shipping-rate' ),
				'desc_tip'    => true,
			),
			self::METHOD_DIM_FACTOR          => array(
				'title'       => __( 'DIM Factor', 'easy-shipping-rate' ),
				'type'        => 'number',
				'default'     => null,
				'description' => __(
					'Filling in the DIM Factor value in this field is required if ' .
					'you use the When: Dimensional weight condition to calculate the shipping cost. ' .
					'What\'s more, all the products in your shop should have their dimensions entered.',
					'easy-shipping-rate'
				),
				'desc_tip'    => true,
			),
		);

		$this->instance_form_fields = $settings;

		$form_sets         = array(
			'config_general'         => array(
				'title' => __( 'General Settings', 'easy-shipping-rate' ),
				'type'  => 'title',
			),
			self::CONFIG_HIDE_ALL    => array(
				'title'       => __( 'Hide method', 'easy-shipping-rate' ),
				'type'        => 'select',
				'default'     => '',
				'options'     => array(
					''         => __( 'N/A', 'easy-shipping-rate' ),
					'hide_all' => __( 'Show only "Free Shipping"', 'easy-shipping-rate' ),
				),
				'description' => __( 'this option not only includes the methods of this plugin but also the free shipping of woocommerce', 'easy-shipping-rate' ),
				'desc_tip'    => true,
			),
			self::CONFIG_REMOVE_DATA => array(
				'title'       => __( 'Delete data on uninstall', 'easy-shipping-rate' ),
				'type'        => 'checkbox',
				'label'       => __( 'Permanently delete all settings and shipping rules when the plugin is deleted', 'easy-shipping-rate' ),
				'default'     => 'no',
				'description' => __( 'Leave unchecked to keep your shipping methods in case you reinstall the plugin later.', 'easy-shipping-rate' ),
				'desc_tip'    => true,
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
			$this->generate_settings_html( $this->get_instance_form_fields() );
		?>
			<tr>
				<td colspan="2" style="padding-left:0;">
				<h2 style="margin:0 0 12px;"><?php esc_html_e( 'Shipping Rules', 'easy-shipping-rate' ); ?></h2>
				<input type="hidden" name="esr_securite_nonce" value="<?php echo esc_attr( wp_create_nonce( 'esr-security' ) ); ?>"/>
					<table id="esr-woo-table" class="widefat striped">
						<thead>
							<tr>
								<th style="width:28px;">
									<input type="checkbox" id="esr_remove_all_tr" class="esr_remove_all_tr">
								</th>
								<th><?php esc_html_e( 'Condition', 'easy-shipping-rate' ); ?></th>
								<th style="width:180px;"><?php esc_html_e( 'Cost', 'easy-shipping-rate' ); ?></th>
								<th style="width:150px;"><?php esc_html_e( 'Action', 'easy-shipping-rate' ); ?></th>
							</tr>
						</thead>
						<tfoot>
							<tr>
								<th colspan="2">
									<a href="#" class="button button-primary" id="esr-insert-new-row"><?php esc_html_e( 'Insert row', 'easy-shipping-rate' ); ?></a>
								</th>
								<th colspan="2" style="text-align:right;">
									<a href="#" class="button" id="esr-remove-rows"><?php esc_html_e( 'Delete selected', 'easy-shipping-rate' ); ?></a>
								</th>
							</tr>
						</tfoot>
						<tbody>
							<?php if ( empty( $this->conditions_options ) ) : ?>
								<tr class="esr-empty-state">
									<td colspan="4" style="text-align:center;color:#757575;padding:28px 12px;">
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
												<?php foreach ( self::CONDITION_CHOICES as $groupe => $choices ) : ?>
													<optgroup label="<?php echo esc_attr( $groupe ); ?>">
														<?php foreach ( $choices as $choice_name => $choice_value ) : ?>
															<option value="<?php echo esc_attr( $choice_value ); ?>" <?php ( $choice_value === $condition['condition'] ) ? print( 'selected' ) : ''; ?>>
																<?php echo esc_attr( $choice_name ); ?>
															</option>
														<?php endforeach; ?>
													</optgroup>
												<?php endforeach; ?>
											</select>
											<span class="easy_rate_operator_content" id="easy_rate_operator_content_<?php echo esc_attr( $key ); ?>">
												<select id="easy_rate_operator_<?php echo esc_attr( $key ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][operator]" required>
													<?php foreach ( self::OPERATOR as $op_key => $operat ) : ?>
														<option value="<?php echo esc_attr( $op_key ); ?>" <?php ( $op_key === $condition['operator'] ) ? print( 'selected' ) : ''; ?>>
															<?php echo esc_attr( $operat ); ?>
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
														<?php foreach ( (array) $condition['choices'] as $product_id ) :
															$product = wc_get_product( absint( $product_id ) );
															if ( $product ) : ?>
																<option value="<?php echo esc_attr( $product_id ); ?>" selected="selected">
																	<?php echo esc_html( $product->get_name() ); ?>
																</option>
														<?php endif; endforeach; ?>
													</select>
												<?php elseif ( 'user_roles' === $condition['condition'] ) : ?>
													<select multiple id="esraw_user_roles" name="easy_rate[<?php echo esc_attr( $key ); ?>][choices][]" required="">
														<?php foreach ( esraw_get_user_roles() as $choice_role_key => $choice_role_name ) : ?>
															<option value="<?php echo esc_attr( $choice_role_key ); ?>" <?php in_array( $choice_role_key, $condition['choices'], true ) ? print( 'selected' ) : ''; ?>>
																<?php echo esc_attr( $choice_role_name ); ?>
															</option>
														<?php endforeach; ?>
													</select>
												<?php elseif ( 'zipcode' === $condition['condition'] ) : ?>
													<input type="text" placeholder="postcode1,postcode2,etc." name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]" value="<?php echo esc_attr( $condition['choices'] ); ?>"/>
												<?php elseif ( 'city' === $condition['condition'] ) : ?>
													<input type="text" placeholder="city1,city2,etc." name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]" value="<?php echo esc_attr( $condition['choices'] ); ?>"/>
												<?php elseif ( 'state' === $condition['condition'] ) : ?>
													<input type="text" placeholder="state1,state2,etc." name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]" value="<?php echo esc_attr( $condition['choices'] ); ?>"/>
												<?php elseif ( 'country' === $condition['condition'] ) : ?>
													<input type="text" placeholder="country1,country2,etc." name="easy_rate[<?php echo esc_attr( $key ); ?>][choices]" value="<?php echo esc_attr( $condition['choices'] ); ?>"/>
												<?php else : ?>
													<input type="number"  step="0.01" value="<?php echo esc_attr( $condition['operand1'] ); ?>" placeholder="from" name="easy_rate[<?php echo esc_attr( $key ); ?>][operand1]"/>
													<input type="number" step="0.01" value="<?php echo esc_attr( $condition['operand2'] ); ?>" placeholder="to" name="easy_rate[<?php echo esc_attr( $key ); ?>][operand2]"/>
												<?php endif; ?>
												<?php
													$unit = '';
												if ( 'subtotal' === $condition['condition'] || 'subtotal_ex' === $condition['condition'] ) {
													$unit = get_woocommerce_currency_symbol();
												} elseif ( 'quantity' === $condition['condition'] || 'cart_line_item' === $condition['condition'] ) {
													$unit = 'qty';
												} elseif ( 'weight' === $condition['condition'] || 'dim_weight' === $condition['condition'] ) {
													$unit = 'kg';
												} elseif ( 'volume' === $condition['condition'] ) {
													$unit = 'cm<sup>3</sup>';
												} elseif ( 'max_dim' === $condition['condition'] || 'total_dim' === $condition['condition'] ) {
													$unit = 'cm';
												}
												?>
												<div class="easy_rate_unit"><?php echo wp_kses_post( $unit ); ?> </div>
											</span>
										</div>
									</td>
									<td>
										<input type="text" value="<?php echo esc_attr( $condition['cost'] ); ?>" placeholder="<?php echo esc_attr( '12.50 or 5+[qty]*1.50' ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][cost]" required/>
									</td>
									<td>
										<select id="easy_rate_action_<?php echo esc_attr( $key ); ?>" name="easy_rate[<?php echo esc_attr( $key ); ?>][action]">
											<?php foreach ( self::CONDITIONS_ACTIONS as $ac_key => $action ) : ?>
												<option value="<?php echo esc_attr( $ac_key ); ?>" <?php ( isset( $condition['action'] ) && $ac_key === $condition['action'] ) ? print( 'selected' ) : ''; ?>>
													<?php echo esc_attr( $action ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p class="description">
						<?php esc_html_e( 'Cost: fixed amount (e.g. 12.50) or formula using tokens [qty], [items], [weight], [subtotal], [subtotal_ex], [volume]. Example: 5+[qty]*1.50 or [subtotal]*0.08', 'easy-shipping-rate' ); ?>
					</p>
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
		$found_shipping_classes = array();

		foreach ( $package['contents'] as $values ) {
			if ( $values['data']->needs_shipping() ) {
				$found_class              = $values['data']->get_shipping_class();
				$found_shipping_classes[] = $found_class;
			}
		}

		return $found_shipping_classes;
	}

	/**
	 * Calculate_shipping function.
	 *
	 * @param mixed $package comment.
	 * @return void
	 */
	public function calculate_shipping( $package = array() ) {
		if ( ! $this->is_visible_for_user() ) {
			return;
		}
		$cost  = 0;
		$label = $this->title;
		if ( $this->is_free_shipping ) {
			$cost  = 0;
			$label = $this->get_instance_option( self::METHOD_FREE_SHIPPING_LABEL, $this->title );
		} else {
			$cost           = $this->get_instance_option( self::METHOD_MINIMUM_COST, 0 );
			$conditions_ops = $this->conditions_options;
			$matched_costs  = array();
			foreach ( $conditions_ops as $condition_row => $condition ) {
				$array_compa    = false;
				$value_to_check = null;
				if ( 'subtotal' === $condition['condition'] ) {
					$value_to_check = $package['cart_subtotal'];
				} elseif ( 'subtotal_ex' === $condition['condition'] ) {
					$value_to_check = WC()->cart->get_subtotal();
				} elseif ( 'quantity' === $condition['condition'] ) {
					$value_to_check = WC()->cart->get_cart_contents_count();
				} elseif ( 'cart_line_item' === $condition['condition'] ) {
					$value_to_check = count( WC()->cart->get_cart() );
				} elseif ( 'weight' === $condition['condition'] ) {
					$value_to_check = WC()->cart->get_cart_contents_weight();
				} elseif ( 'volume' === $condition['condition'] ) {
					$value_to_check = esraw_get_cart_volume();
				} elseif ( 'dim_weight' === $condition['condition'] ) {
					$cart_vol = esraw_get_cart_volume();
					$dim_fact = $this->get_option( self::METHOD_DIM_FACTOR );
					if ( $dim_fact ) {
						$value_to_check = $cart_vol / $dim_fact;
					}
				}

				$can_get_cost = false;
				if ( 'contains_shipping_class' === $condition['condition'] ) {
					$find_ship_class = $this->find_shipping_classes( $package );
					$array_compa     = true;
					if ( array_intersect( $find_ship_class, $condition['choices'] ) ) {
						$can_get_cost = true;
					}
				} elseif ( 'user_roles' === $condition['condition'] ) {
					if ( is_user_logged_in() ) {
						$user         = wp_get_current_user();
						$current_role = (array) $user->roles;
					} else {
						$current_role = 'not_login';
					}

					$array_compa = true;
					if ( array_intersect( $current_role, $condition['choices'] ) ) {
						$can_get_cost = true;
					}
				} elseif ( 'zipcode' === $condition['condition'] ) {
					$customer_post_code = WC()->customer->get_shipping_postcode();
					$p_code_slice       = explode( ',', $condition['choices'] );

					$array_compa = true;
					if ( in_array( $customer_post_code, $p_code_slice, true ) ) {
						$can_get_cost = true;
					}
				} elseif ( 'city' === $condition['condition'] ) {
					$customer_city      = WC()->customer->get_shipping_city();
					$p_city_slice       = explode( ',', $condition['choices'] );
					$p_city_slice_lower = array_map(
						function( $p ) {
							return strtolower( $p );
						},
						$p_city_slice
					);

					$array_compa = true;
					if ( in_array( strtolower( $customer_city ), $p_city_slice_lower, true ) ) {
						$can_get_cost = true;
					}
				} elseif ( 'state' === $condition['condition'] ) {
					$states                  = WC()->countries->get_states( WC()->customer->get_shipping_country() );
					$customer_state          = ! empty( $states[ WC()->customer->get_shipping_state() ] ) ? $states[ WC()->customer->get_shipping_state() ] : null;
						$p_state_slice       = explode( ',', $condition['choices'] );
						$p_state_slice_lower = array_map(
							function( $p ) {
								return strtolower( $p );
							},
							$p_state_slice
						);
						$array_compa = true;  // Flags conditions that use a list of choices instead of operand ranges.
					if ( in_array( strtolower( $customer_state ), $p_state_slice_lower, true ) ) {
						$can_get_cost = true;
					}
				} elseif ( 'country' === $condition['condition'] ) {
					$customer_country      = WC()->countries->countries[ WC()->customer->get_shipping_country() ];
					$p_country_slice       = explode( ',', $condition['choices'] );
					$p_country_slice_lower = array_map(
						function ( $p ) {
							return strtolower( $p );
						},
						$p_country_slice
					);

					$array_compa = true;
					if ( in_array( strtolower( $customer_country ), $p_country_slice_lower, true ) ) {
						$can_get_cost = true;
					}
				} elseif ( 'contains_product' === $condition['condition'] ) {
					$cart_items = wc()->cart->get_cart();
					foreach ( $cart_items as $item ) {
						$product_id = $item['product_id'];
						if ( isset( $item['variation_id'] ) && ! empty( $item['variation_id'] ) ) {
							$product_id = $item['variation_id'];
						}
						if ( in_array( strval( $product_id ), $condition['choices'], true ) ) {
							$can_get_cost = true;
							break;
						}
					}
					$array_compa = true;
				}

				if ( ! $array_compa ) {
					if ( ( $condition['operand1'] <= $value_to_check || '' === $condition['operand1'] ) && ( $condition['operand2'] >= $value_to_check || '' === $condition['operand2'] ) ) {
						$can_get_cost = true;
					}
				}

				if ( 'is_not' === $condition['operator'] ) {
					$can_get_cost = ! $can_get_cost;
				}

				if ( $can_get_cost ) {
					$matched_costs[] = $this->resolve_rule_cost( $condition['cost'], $package );
				}

				if ( isset( $condition['action'] ) ) {
					if ( 'stop' === $condition['action'] ) {
						break;
					} elseif ( 'cancel' === $condition['action'] ) {
						return null;
					} elseif ( 'free_ship' === $condition['action'] ) {
						$cost          = 0;
						$matched_costs = array();
						$label         = $this->get_instance_option( self::METHOD_FREE_SHIPPING_LABEL, $this->title );
						break;
					}
				}
			}

			if ( ! empty( $matched_costs ) ) {
				$cost_calculation = $this->get_instance_option( self::METHOD_RULE_CALCULATION, 'sum' );
				if ( 'lowest' === $cost_calculation ) {
					$cost += min( $matched_costs );
				} elseif ( 'highest' === $cost_calculation ) {
					$cost += max( $matched_costs );
				} else {
					$cost += array_sum( $matched_costs );
				}
			}
		}
		$max_cost = $this->get_instance_option( self::METHOD_MAXIMUM_COST, 0 );
		if ( ! empty( $max_cost ) && $cost > $max_cost ) {
			$cost = $max_cost;
		}

		$rate = array(
			'label' => $label,
			'cost'  => $cost,
		);

		$this->add_rate( $rate );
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
						ignoreDiscountField.show();
						freeNotificationField.show();
					}
				}
			}

			$( document.body ).on( 'change', '#woocommerce_esraw_method_free_requires', function() {
				wcFreeShippingShowHideMinAmountField( this );
			});

			$( '#woocommerce_esraw_method_free_requires' ).change();
		});";

		wp_add_inline_script( 'jquery', $js );
	}
}
