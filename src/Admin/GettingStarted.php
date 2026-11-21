<?php

/**
 * The screen a merchant lands on right after activating the plugin.
 *
 * @package    Esraw
 * @subpackage Esraw/admin
 */

namespace EasyShippingRate\Admin;

class GettingStarted {

	const PAGE_SLUG = 'easy-shipping-getting-started';

	/** Where the rules guide sits on this screen, so other pages can link to it. */
	const GUIDE_ANCHOR = 'esraw-rules-guide';

	/**
	 * Set on activation and consumed on the next admin page load, so the
	 * merchant is taken to this screen exactly once.
	 */
	const REDIRECT_FLAG = 'esraw_activation_redirect';

	/**
	 * Remember to greet the merchant. Skipped on a network activation, where
	 * taking over the screen would interrupt the rest of their work.
	 */
	public static function schedule_redirect() {
		if ( is_network_admin() ) {
			return;
		}

		set_transient( self::REDIRECT_FLAG, 1, 30 );
	}

	/**
	 * Greet the merchant, unless the usage data question is still waiting for an
	 * answer: it comes first, and it hands the merchant over to this screen once
	 * it is answered, either way.
	 */
	public static function maybe_redirect() {
		if ( ! get_transient( self::REDIRECT_FLAG ) ) {
			return;
		}

		delete_transient( self::REDIRECT_FLAG );

		if ( self::consent_question_pending() ) {
			return;
		}
		if ( wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress' own bulk activation marker.
			return;
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * See Plugin::LATE_MENU_PRIORITY for the timing.
	 */
	public static function add_menu() {
		add_submenu_page(
			'easy_shipping_rate',
			__( 'Getting started', 'easy-shipping-rate' ),
			__( 'Getting started', 'easy-shipping-rate' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( self::class, 'render' )
		);
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	public static function guide_url() {
		return add_query_arg( 'guide', 1, self::url() ) . '#' . self::GUIDE_ANCHOR;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$zones_url = admin_url( 'admin.php?page=wc-settings&tab=shipping' );
		$steps     = array(
			array(
				'title' => __( 'Pick the countries you ship to', 'easy-shipping-rate' ),
				'text'  => __( 'Open the WooCommerce shipping settings and create a shipping zone for a country, a state or a set of postcodes.', 'easy-shipping-rate' ),
			),
			array(
				'title' => __( 'Add the Easy Shipping method', 'easy-shipping-rate' ),
				'text'  => __( 'Inside the zone, add a shipping method and choose "Easy Shipping". Give it the name your customers will see at checkout.', 'easy-shipping-rate' ),
			),
			array(
				'title' => __( 'Write your rules', 'easy-shipping-rate' ),
				'text'  => __( 'Set a cost for the whole cart, then add rules based on cart total, weight, dimensions, products, user role or destination. Start from a template if you prefer.', 'easy-shipping-rate' ),
			),
		);

		$features = self::feature_guide();

		// Someone arriving from the rules table came for the guide: show it open,
		// which also makes the page long enough to scroll down to it.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display switch.
		$guide_open = isset( $_GET['guide'] );
		?>
		<div class="wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Welcome to Easy Shipping', 'easy-shipping-rate' ); ?></h1>
			<hr class="wp-header-end">

			<div class="esraw-mt-5 esraw-max-w-4xl esraw-overflow-hidden esraw-rounded-xl esraw-bg-white esraw-shadow">
				<div class="esraw-flex esraw-flex-col esraw-items-center esraw-gap-2 esraw-bg-brand esraw-px-8 esraw-py-8 esraw-text-center">
					<span class="esraw-flex esraw-h-12 esraw-w-12 esraw-items-center esraw-justify-center esraw-rounded-full esraw-bg-white/20">
						<span class="dashicons dashicons-car esraw-text-white" aria-hidden="true"></span>
					</span>
					<h1 class="esraw-m-0 esraw-p-0 esraw-text-2xl esraw-font-bold esraw-text-white">
						<?php esc_html_e( 'Welcome to Easy Shipping', 'easy-shipping-rate' ); ?>
					</h1>
					<p class="esraw-m-0 esraw-max-w-2xl esraw-p-0 esraw-text-sm esraw-text-white/90">
						<?php esc_html_e( 'Your first shipping rate takes about two minutes. Here is the whole journey.', 'easy-shipping-rate' ); ?>
					</p>
				</div>

				<div class="esraw-px-8 esraw-py-7">
					<ol class="esraw-m-0 esraw-list-none esraw-p-0">
						<?php foreach ( $steps as $index => $step ) : ?>
							<li class="esraw-mb-6 esraw-flex esraw-gap-4">
								<span class="esraw-flex esraw-h-8 esraw-w-8 esraw-shrink-0 esraw-items-center esraw-justify-center esraw-rounded-full esraw-bg-brand esraw-text-sm esraw-font-bold esraw-text-white">
									<?php echo esc_html( $index + 1 ); ?>
								</span>
								<div class="esraw-min-w-0">
									<h2 class="esraw-m-0 esraw-mb-1 esraw-p-0 esraw-text-base esraw-font-bold esraw-text-gray-900">
										<?php echo esc_html( $step['title'] ); ?>
									</h2>
									<p class="esraw-m-0 esraw-p-0 esraw-text-sm esraw-leading-relaxed esraw-text-gray-600">
										<?php echo esc_html( $step['text'] ); ?>
									</p>
								</div>
							</li>
						<?php endforeach; ?>
					</ol>

					<div class="esraw-mt-2 esraw-flex esraw-flex-wrap esraw-items-center esraw-gap-5">
						<a href="<?php echo esc_url( $zones_url ); ?>" class="esraw-inline-flex esraw-items-center esraw-gap-2 esraw-rounded esraw-bg-brand esraw-px-5 esraw-py-3 esraw-text-sm esraw-font-semibold esraw-text-white esraw-no-underline esraw-shadow hover:esraw-bg-brand-dark">
							<?php esc_html_e( 'Create my first shipping rate', 'easy-shipping-rate' ); ?>
						</a>
						<a href="https://youtu.be/ZpvtvK-qVAk" target="_blank" rel="noopener noreferrer" class="esraw-text-sm esraw-font-semibold esraw-text-brand esraw-no-underline hover:esraw-text-brand-dark">
							<?php esc_html_e( 'Watch the one-minute video', 'easy-shipping-rate' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=easy_shipping_rate' ) ); ?>" class="esraw-text-sm esraw-text-gray-500 esraw-no-underline hover:esraw-text-gray-700">
							<?php esc_html_e( 'Plugin settings', 'easy-shipping-rate' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=easy-shipping-import-export' ) ); ?>" class="esraw-text-sm esraw-text-gray-500 esraw-no-underline hover:esraw-text-gray-700">
							<?php esc_html_e( 'Import / Export', 'easy-shipping-rate' ); ?>
						</a>
						<a href="https://wordpress.org/support/plugin/easy-shipping-rate/" target="_blank" rel="noopener noreferrer" class="esraw-text-sm esraw-text-gray-500 esraw-no-underline hover:esraw-text-gray-700">
							<?php esc_html_e( 'Ask for help', 'easy-shipping-rate' ); ?>
						</a>
					</div>
				</div>
			</div>

			<?php if ( ProFeatures::is_available() ) : ?>
				<div class="esraw-mt-5 esraw-flex esraw-max-w-4xl esraw-flex-wrap esraw-items-center esraw-justify-between esraw-gap-4 esraw-rounded-xl esraw-bg-white esraw-px-8 esraw-py-6 esraw-shadow">
					<p class="esraw-m-0 esraw-p-0 esraw-text-sm esraw-text-gray-600">
						<?php esc_html_e( 'Need rules on product categories, sale items, or the day of the week? Those come with Pro.', 'easy-shipping-rate' ); ?>
					</p>
					<a href="<?php echo esc_url( ProFeatures::url() ); ?>" class="esraw-text-sm esraw-font-semibold esraw-text-brand esraw-no-underline hover:esraw-text-brand-dark">
						<?php esc_html_e( 'See what Pro adds', 'easy-shipping-rate' ); ?>
					</a>
				</div>
			<?php endif; ?>

			<div class="esraw-mt-8 esraw-max-w-4xl esraw-scroll-mt-8" id="<?php echo esc_attr( self::GUIDE_ANCHOR ); ?>">
				<h2 class="esraw-m-0 esraw-p-0 esraw-text-lg esraw-font-bold esraw-text-gray-900">
					<?php esc_html_e( 'Understanding the rules table', 'easy-shipping-rate' ); ?>
				</h2>
				<p class="esraw-m-0 esraw-mb-4 esraw-mt-1 esraw-p-0 esraw-text-sm esraw-text-gray-500">
					<?php esc_html_e( 'Four short answers to the questions that come up while writing your first rules.', 'easy-shipping-rate' ); ?>
				</p>

				<div class="esraw-overflow-hidden esraw-rounded-xl esraw-border esraw-border-solid esraw-border-gray-200 esraw-bg-white esraw-shadow-sm">
					<?php foreach ( $features as $feature ) : ?>
						<details class="esraw-group esraw-border-0 esraw-border-t esraw-border-solid esraw-border-gray-200 first:esraw-border-t-0" <?php echo $guide_open ? 'open' : ''; ?>>
							<summary class="esraw-flex esraw-cursor-pointer esraw-list-none esraw-items-center esraw-gap-3 esraw-px-6 esraw-py-4 hover:esraw-bg-gray-50 group-open:esraw-bg-gray-50 [&::-webkit-details-marker]:esraw-hidden">
								<span class="esraw-flex esraw-h-9 esraw-w-9 esraw-shrink-0 esraw-items-center esraw-justify-center esraw-rounded-lg esraw-bg-brand/10 esraw-text-brand">
									<span class="dashicons <?php echo esc_attr( $feature['icon'] ); ?>" aria-hidden="true"></span>
								</span>
								<span class="esraw-flex-1 esraw-text-sm esraw-font-semibold esraw-text-gray-900">
									<?php echo esc_html( $feature['title'] ); ?>
								</span>
								<span class="dashicons dashicons-arrow-down-alt2 esraw-shrink-0 esraw-text-gray-400 esraw-transition-transform group-open:esraw-rotate-180" aria-hidden="true"></span>
							</summary>

							<div class="esraw-px-6 esraw-pb-6 esraw-pl-[4.5rem] esraw-pt-1">
								<p class="esraw-m-0 esraw-p-0 esraw-text-sm esraw-leading-relaxed esraw-text-gray-600">
									<?php echo esc_html( $feature['intro'] ); ?>
								</p>

								<dl class="esraw-m-0 esraw-mt-4 esraw-overflow-hidden esraw-rounded-lg esraw-border esraw-border-solid esraw-border-gray-200 esraw-p-0">
									<?php foreach ( $feature['items'] as $item ) : ?>
										<div class="esraw-border-0 esraw-border-b esraw-border-solid esraw-border-gray-200 esraw-px-4 esraw-py-3 last:esraw-border-b-0">
											<dt class="esraw-text-sm esraw-font-semibold esraw-text-gray-900">
												<?php echo esc_html( $item['label'] ); ?>
											</dt>
											<dd class="esraw-m-0 esraw-mt-1 esraw-p-0 esraw-text-sm esraw-leading-relaxed esraw-text-gray-600">
												<?php echo esc_html( $item['text'] ); ?>
											</dd>
										</div>
									<?php endforeach; ?>
								</dl>

								<p class="esraw-m-0 esraw-mt-4 esraw-rounded-lg esraw-bg-gray-50 esraw-px-4 esraw-py-3 esraw-text-sm esraw-leading-relaxed esraw-text-gray-600">
									<span class="esraw-font-semibold esraw-text-gray-900"><?php esc_html_e( 'Example', 'easy-shipping-rate' ); ?></span>
									<?php echo esc_html( ' — ' . $feature['example'] ); ?>
								</p>
							</div>
						</details>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Whether the usage data question is about to be shown, or is still waiting
	 * for an answer. It may simply not exist — the merchant then comes here directly.
	 *
	 * @return bool
	 */
	private static function consent_question_pending() {
		$analytics = function_exists( 'esraw_fs' ) ? \esraw_fs() : null;

		return $analytics && $analytics->is_activation_mode();
	}

	/**
	 * Short explanations of the options a merchant meets in the rules table.
	 * One entry per option, each shown in its own collapsed box.
	 *
	 * @return array
	 */
	private static function feature_guide() {
		return array(
			array(
				'title'   => __( 'The "Condition" column: when a rule applies', 'easy-shipping-rate' ),
				'icon'    => 'dashicons-filter',
				'intro'   => __( 'A condition compares the cart, or the customer, with what you expect. A rule applies only when its condition is true — otherwise it is skipped entirely and the next rule is read.', 'easy-shipping-rate' ),
				'items'   => array(
					array(
						'label' => __( 'Ranges: cart total, quantity, weight, volume', 'easy-shipping-rate' ),
						'text'  => __( 'Fill in a "From" and a "To" value. Leave "To" empty for "and above", so the last bracket keeps working whatever the cart size.', 'easy-shipping-rate' ),
					),
					array(
						'label' => __( 'Lists: postcode, city, state, country, shipping class, product, user role', 'easy-shipping-rate' ),
						'text'  => __( 'The rule applies as soon as one of the values you listed is found. Separate values with a comma, or pick them from the dropdown.', 'easy-shipping-rate' ),
					),
					array(
						'label' => __( 'The "is" and "is not" switch', 'easy-shipping-rate' ),
						'text'  => __( '"is not" turns the condition around: the rule then applies to everything you did not list. Handy for "anywhere except these countries".', 'easy-shipping-rate' ),
					),
				),
				'example' => __( 'Country "is not" France, cost 15: every destination other than France is charged 15, and you never have to list them.', 'easy-shipping-rate' ),
			),
			array(
				'title'   => __( 'The "Cost" column: a fixed price or a formula', 'easy-shipping-rate' ),
				'icon'    => 'dashicons-calculator',
				'intro'   => __( 'A cost is charged only when the rule applies. Write a plain amount, or a small formula when the price depends on the cart.', 'easy-shipping-rate' ),
				'items'   => array(
					array(
						'label' => __( 'A fixed amount', 'easy-shipping-rate' ),
						'text'  => __( 'Type the price, for example 12.50. Type 0 for a rule that should cost nothing.', 'easy-shipping-rate' ),
					),
					array(
						'label' => __( 'A formula', 'easy-shipping-rate' ),
						'text'  => __( 'Combine [qty], [items], [weight], [subtotal], [subtotal_ex] and [volume] with + - * / and brackets. The values are read from the cart at checkout.', 'easy-shipping-rate' ),
					),
					array(
						'label' => __( 'Minimum and maximum cost', 'easy-shipping-rate' ),
						'text'  => __( 'Set in the method settings, they frame the result: shipping is never cheaper than the minimum, never dearer than the maximum, whatever the rules produce.', 'easy-shipping-rate' ),
					),
				),
				'example' => __( '5+[qty]*1.50 charges a five-unit base fee plus one and a half per item, so a basket of four items is charged 11.', 'easy-shipping-rate' ),
			),
			array(
				'title'   => __( 'The "Action" column: what happens next', 'easy-shipping-rate' ),
				'icon'    => 'dashicons-controls-forward',
				'intro'   => __( 'A rule is a condition, a cost, and an action. The action decides what happens once the condition is met — and only then. A rule whose condition is not met changes nothing: its cost is ignored, its action is ignored, and the next rule is read.', 'easy-shipping-rate' ),
				'items'   => array(
					array(
						'label' => __( 'Continue to next rule', 'easy-shipping-rate' ),
						'text'  => __( 'The cost of this rule is kept and the rules below are read as well. Use it to build a price from several rules — a base cost plus a surcharge, for example.', 'easy-shipping-rate' ),
					),
					array(
						'label' => __( 'Stop here — use this cost', 'easy-shipping-rate' ),
						'text'  => __( 'The cost of this rule is kept and no rule below is read. Use it for price brackets, where one bracket alone should set the price.', 'easy-shipping-rate' ),
					),
					array(
						'label' => __( 'Hide this shipping method', 'easy-shipping-rate' ),
						'text'  => __( 'The method disappears from the cart and the checkout. Use it to refuse a delivery — too heavy, or a destination you do not serve.', 'easy-shipping-rate' ),
					),
					array(
						'label' => __( 'Apply free shipping — stop', 'easy-shipping-rate' ),
						'text'  => __( 'Shipping becomes free and no rule below is read. Use it for offers a coupon or a minimum amount cannot express, such as free delivery for a group of customers.', 'easy-shipping-rate' ),
					),
				),
				'example' => __( 'A first rule for 100 to 200 kg set to "Stop here", and a second one for 0 to 10 kg at 5. A 2 kg cart pays 5 — the first rule does not apply, so it neither charges nor stops anything.', 'easy-shipping-rate' ),
			),
			array(
				'title'   => __( 'When several rules apply at once', 'easy-shipping-rate' ),
				'icon'    => 'dashicons-chart-bar',
				'intro'   => __( 'Rules are read from top to bottom. Every rule that applies before a "Stop" contributes its cost, and the "Rules Calculation" setting decides what to do with those costs.', 'easy-shipping-rate' ),
				'items'   => array(
					array(
						'label' => __( 'Sum', 'easy-shipping-rate' ),
						'text'  => __( 'All the costs are added together. This is the default, and the one to use when each rule represents a separate charge.', 'easy-shipping-rate' ),
					),
					array(
						'label' => __( 'Lowest cost / Highest cost', 'easy-shipping-rate' ),
						'text'  => __( 'Only the cheapest, or only the dearest, of the matching costs is charged. Useful when several rules describe competing prices for the same parcel.', 'easy-shipping-rate' ),
					),
					array(
						'label' => __( 'Debug mode', 'easy-shipping-rate' ),
						'text'  => __( 'Switched on in the method settings, it shows you on the cart page which rules matched, the cart value each one was tested against, and how the final price was reached. Only administrators see it.', 'easy-shipping-rate' ),
					),
				),
				'example' => __( 'Two rules apply, one at 5 and one at 3. Sum charges 8, Lowest charges 3, Highest charges 5.', 'easy-shipping-rate' ),
			),
		);
	}
}
