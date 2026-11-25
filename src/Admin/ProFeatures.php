<?php

/**
 * The screen comparing what the free version does with what the paid one adds.
 *
 * @package    Esraw
 * @subpackage Esraw/admin
 */

namespace EasyShippingRate\Admin;

use EasyShippingRate\ShippingMethod;

use function EasyShippingRate\Support\is_premium;

class ProFeatures {

	const PAGE_SLUG = 'easy-shipping-pro';

	/**
	 * See Plugin::LATE_MENU_PRIORITY for the timing.
	 */
	public static function add_menu() {
		if ( ! self::is_available() ) {
			return;
		}

		add_submenu_page(
			'easy_shipping_rate',
			__( 'Upgrade to Pro', 'easy-shipping-rate' ),
			__( 'Upgrade to Pro', 'easy-shipping-rate' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( self::class, 'render' )
		);
		add_action( 'admin_head', array( self::class, 'hide_menu_entry' ) );
	}

	/**
	 * Where the menu already has an "Upgrade" entry, this page is reached from the getting started page.
	 * Removed this late so the page keeps its title and stays open to the merchant.
	 */
	public static function hide_menu_entry() {
		global $submenu;

		if ( in_array( 'easy_shipping_rate-pricing', array_column( $submenu['easy_shipping_rate'] ?? array(), 2 ), true ) ) {
			remove_submenu_page( 'easy_shipping_rate', self::PAGE_SLUG );
		}
	}

	/**
	 * Nothing to advertise on a paid install, nor while there is nowhere to send
	 * the merchant.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return ! is_premium() && '' !== ShippingMethod::pro_url();
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::is_available() ) {
			return;
		}

		$pro_url   = ShippingMethod::pro_url();
		$trial_url = ShippingMethod::trial_url();
		?>
		<div class="wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Upgrade to Pro', 'easy-shipping-rate' ); ?></h1>
			<hr class="wp-header-end">

			<div class="esraw-mt-5 esraw-max-w-5xl esraw-rounded-2xl esraw-bg-[#faf8fd] esraw-px-10 esraw-py-10">
				<span class="esraw-inline-block esraw-rounded-full esraw-bg-[#efe8f9] esraw-px-3 esraw-py-1 esraw-text-[11px] esraw-font-semibold esraw-uppercase esraw-tracking-widest esraw-text-brand-dark">
					<?php esc_html_e( 'Plans', 'easy-shipping-rate' ); ?>
				</span>

				<h1 class="esraw-mt-5 esraw-mb-4 esraw-max-w-xl esraw-p-0 esraw-font-serif esraw-text-4xl esraw-font-bold esraw-leading-tight esraw-text-gray-900">
					<?php esc_html_e( 'Everything you already have, plus finer rules', 'easy-shipping-rate' ); ?>
				</h1>
				<p class="esraw-m-0 esraw-max-w-2xl esraw-p-0 esraw-text-base esraw-leading-relaxed esraw-text-gray-500">
					<?php esc_html_e( 'The free version stays free and complete. Pro adds the conditions that depend on what is in the cart and on when the customer orders.', 'easy-shipping-rate' ); ?>
				</p>

				<div class="esraw-mt-10 esraw-grid esraw-gap-6 md:esraw-grid-cols-2">
					<div class="esraw-rounded-2xl esraw-bg-white esraw-p-8 esraw-shadow-sm">
						<div class="esraw-mb-6 esraw-flex esraw-items-center esraw-justify-between esraw-gap-3">
							<h2 class="esraw-m-0 esraw-p-0 esraw-font-serif esraw-text-xl esraw-font-bold esraw-text-gray-900">
								<?php esc_html_e( 'Already in your free version', 'easy-shipping-rate' ); ?>
							</h2>
							<span class="esraw-shrink-0 esraw-rounded-full esraw-bg-gray-100 esraw-px-3 esraw-py-1 esraw-text-xs esraw-text-gray-500">
								<?php esc_html_e( 'Included', 'easy-shipping-rate' ); ?>
							</span>
						</div>
						<ul class="esraw-m-0 esraw-list-none esraw-p-0">
							<?php foreach ( self::free_features() as $feature ) : ?>
								<li class="esraw-mb-4 esraw-flex esraw-items-start esraw-gap-3 esraw-text-sm esraw-leading-relaxed esraw-text-gray-700">
									<span class="esraw-mt-0.5 esraw-flex esraw-h-6 esraw-w-6 esraw-shrink-0 esraw-items-center esraw-justify-center esraw-rounded-full esraw-bg-green-50">
										<span class="dashicons dashicons-yes esraw-text-base esraw-leading-none esraw-text-green-600" aria-hidden="true"></span>
									</span>
									<span><?php echo esc_html( $feature ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>

					<div class="esraw-rounded-2xl esraw-bg-gradient-to-b esraw-from-[#f3ecfb] esraw-to-white esraw-p-8 esraw-shadow-sm">
						<div class="esraw-mb-6 esraw-flex esraw-items-center esraw-justify-between esraw-gap-3">
							<h2 class="esraw-m-0 esraw-p-0 esraw-font-serif esraw-text-xl esraw-font-bold esraw-text-gray-900">
								<?php esc_html_e( 'What Pro unlocks', 'easy-shipping-rate' ); ?>
							</h2>
							<span class="esraw-shrink-0 esraw-rounded-full esraw-bg-brand esraw-px-3 esraw-py-1 esraw-text-xs esraw-font-semibold esraw-text-white">
								<?php esc_html_e( 'Pro', 'easy-shipping-rate' ); ?>
							</span>
						</div>
						<ul class="esraw-m-0 esraw-list-none esraw-p-0">
							<?php foreach ( self::pro_features() as $feature ) : ?>
								<li class="esraw-mb-4 esraw-flex esraw-items-start esraw-gap-3 esraw-text-sm esraw-leading-relaxed esraw-text-gray-700">
									<span class="esraw-mt-0.5 esraw-flex esraw-h-6 esraw-w-6 esraw-shrink-0 esraw-items-center esraw-justify-center esraw-rounded-full esraw-bg-[#efe8f9]">
										<span class="dashicons dashicons-star-filled esraw-text-sm esraw-leading-none esraw-text-brand" aria-hidden="true"></span>
									</span>
									<span><?php echo esc_html( $feature ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				</div>

				<div class="esraw-mt-10 esraw-flex esraw-flex-wrap esraw-items-center esraw-justify-between esraw-gap-5 esraw-border-0 esraw-border-t esraw-border-solid esraw-border-[#e7dff3] esraw-pt-8">
					<p class="esraw-m-0 esraw-p-0 esraw-text-sm esraw-text-gray-500">
						<?php esc_html_e( 'Upgrade any time. Your existing rules keep working exactly as they are.', 'easy-shipping-rate' ); ?>
					</p>
					<div class="esraw-flex esraw-flex-wrap esraw-items-center esraw-gap-3">
						<a href="<?php echo esc_url( GettingStarted::url() ); ?>" class="esraw-inline-flex esraw-items-center esraw-gap-1 esraw-rounded-full esraw-bg-white esraw-px-5 esraw-py-3 esraw-text-sm esraw-font-semibold esraw-text-gray-700 esraw-no-underline esraw-shadow-sm hover:esraw-text-brand-dark">
							<span class="dashicons dashicons-arrow-left-alt2 esraw-text-base esraw-leading-none" aria-hidden="true"></span>
							<?php esc_html_e( 'Back to getting started', 'easy-shipping-rate' ); ?>
						</a>
						<?php if ( '' === $trial_url ) : ?>
							<a href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener" class="esraw-inline-flex esraw-items-center esraw-gap-1 esraw-rounded-full esraw-bg-brand esraw-px-5 esraw-py-3 esraw-text-sm esraw-font-semibold esraw-text-white esraw-no-underline esraw-shadow hover:esraw-bg-brand-dark">
								<?php esc_html_e( 'Upgrade to Pro', 'easy-shipping-rate' ); ?>
								<span class="dashicons dashicons-arrow-right-alt2 esraw-text-base esraw-leading-none" aria-hidden="true"></span>
							</a>
						<?php else : ?>
							<a href="<?php echo esc_url( $pro_url ); ?>" target="_blank" rel="noopener" class="esraw-inline-flex esraw-items-center esraw-gap-1 esraw-rounded-full esraw-bg-white esraw-px-5 esraw-py-3 esraw-text-sm esraw-font-semibold esraw-text-gray-700 esraw-no-underline esraw-shadow-sm hover:esraw-text-brand-dark">
								<?php esc_html_e( 'Upgrade to Pro', 'easy-shipping-rate' ); ?>
							</a>
							<a href="<?php echo esc_url( $trial_url ); ?>" class="esraw-inline-flex esraw-items-center esraw-gap-1 esraw-rounded-full esraw-bg-brand esraw-px-5 esraw-py-3 esraw-text-sm esraw-font-semibold esraw-text-white esraw-no-underline esraw-shadow hover:esraw-bg-brand-dark">
								<?php echo esc_html( ShippingMethod::trial_offer() ); ?>
								<span class="dashicons dashicons-arrow-right-alt2 esraw-text-base esraw-leading-none" aria-hidden="true"></span>
							</a>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The paid features, in the order they appear in the rule builder.
	 *
	 * @return array
	 */
	private static function pro_features() {
		return array(
			__( 'Rules on product category, tag or type', 'easy-shipping-rate' ),
			__( 'Rules on the coupon the customer applied', 'easy-shipping-rate' ),
			__( 'Rules on the day of the week and the time of day', 'easy-shipping-rate' ),
			__( 'Rules on product length, width or height', 'easy-shipping-rate' ),
			__( 'Rules on items being on sale or out of stock', 'easy-shipping-rate' ),
			__( 'Postcode ranges and wildcards, such as 75* or 1000-2000', 'easy-shipping-rate' ),
			__( 'The "contains all of" match, to require every selected value', 'easy-shipping-rate' ),
		);
	}

	/**
	 * What the free version already covers, kept short on purpose: the point is
	 * to reassure, not to list every option.
	 *
	 * @return array
	 */
	private static function free_features() {
		return array(
			__( 'Costs written as formulas, with quantity, weight and cart total', 'easy-shipping-rate' ),
			__( 'Rules on cart total, quantity, weight, volume and dimensional weight', 'easy-shipping-rate' ),
			__( 'Rules on destination, user role and shipping class', 'easy-shipping-rate' ),
			__( 'Free shipping from an amount, a coupon or a postcode', 'easy-shipping-rate' ),
			__( 'The "buy more for free shipping" message at checkout', 'easy-shipping-rate' ),
			__( 'Estimated delivery date and date scheduling', 'easy-shipping-rate' ),
			__( 'Minimum and maximum cost, and CSV import and export', 'easy-shipping-rate' ),
		);
	}
}
