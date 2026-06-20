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

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Esraw
 * @subpackage Esraw/includes
 * @author     DigitCode <digitcode0@gmail.com>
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
		// A fresh install shows the review prompt again, even if a previous
		// install was hidden for good by clicking "Leave a review".
		delete_option( 'esraw_review_done' );
	}
}
