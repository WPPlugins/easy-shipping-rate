<?php

/**
 * Fired during plugin activation
 *
 * @link       #
 * @since      1.0.0
 *
 * @package    Esraw
 * @subpackage Esraw/includes
 */

namespace EasyShippingRate;

use EasyShippingRate\Admin\GettingStarted;

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Esraw
 * @subpackage Esraw/includes
 */
class Activator {

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function activate() {
		Notifications::on_activation();
		// A fresh install starts over: the review prompt comes back, but only once
		// the plugin has been put to work again. The days already spent using it
		// are kept, so reactivating does not reset the wait.
		delete_option( 'esraw_review_done' );

		// Welcome notice: shown once, unless a previous install already dismissed it.
		if ( 'yes' !== get_option( 'esraw_welcome_dismissed' ) ) {
			update_option( 'esraw_show_welcome', 'yes' );
		}

		// Greet the merchant instead of leaving them on the plugins list.
		GettingStarted::schedule_redirect();
	}
}
