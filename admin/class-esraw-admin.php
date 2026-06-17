<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       #
 * @since      1.0.0
 *
 * @package    Esraw
 * @subpackage Esraw/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * @package    Esraw
 * @subpackage Esraw/admin
 * @author     DigitCode <digitcode0@gmail.com>
 */
class Esraw_Admin {

	/**
	 * @since    1.0.0
	 * @access   private
	 * @var      string
	 */
	private $plugin_name;

	/**
	 * @since    1.0.0
	 * @access   private
	 * @var      string
	 */
	private $version;

	/**
	 * @since    1.0.0
	 * @param    string $plugin_name
	 * @param    string $version
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_styles( $hook_suffix ) {
		if ( ! $this->is_esraw_admin_screen( $hook_suffix ) ) {
			return;
		}
		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/rsw-admin.css', array(), $this->version, 'all' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_scripts( $hook_suffix ) {
		if ( ! $this->is_esraw_admin_screen( $hook_suffix ) ) {
			return;
		}
		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/esraw-admin.js', array( 'jquery', 'selectWoo' ), $this->version, false );

		$data = array(
			'esraw_condition_choices'  => Esraw_Shipping_Easy_Rate::CONDITION_CHOICES,
			'esraw_operator'           => Esraw_Shipping_Easy_Rate::OPERATOR,
			'esraw_condition_actions'  => Esraw_Shipping_Easy_Rate::CONDITIONS_ACTIONS,
			'esraw_currency_symbol'    => get_woocommerce_currency_symbol(),
			'esraw_ship_classes_array' => Esraw_Shipping_Easy_Rate::ship_classes_select_field(),
			'esraw_user_roles'         => esraw_get_user_roles(),
			'ajax_url'                 => admin_url( 'admin-ajax.php' ),
			'search_products_nonce'    => wp_create_nonce( 'search-products' ),
		);
		wp_localize_script( $this->plugin_name, 'esr_vars', $data );
	}

	/**
	 * Load admin assets on the WooCommerce shipping settings page (for zone method
	 * editing) and on the plugin's own settings and import/export pages.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return bool
	 */
	private function is_esraw_admin_screen( $hook_suffix ) {
		return 'woocommerce_page_wc-settings' === $hook_suffix
			|| false !== strpos( $hook_suffix, 'easy_shipping' );
	}

	/**
	 * Show the one-time review prompt after the first shipping rule is saved.
	 */
	public function maybe_show_review_notice() {
		if ( 'pending' !== get_option( 'esraw_review_prompt' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'woocommerce_page_wc-settings' !== $screen->id ) {
			return;
		}

		$review_url  = wp_nonce_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&esraw_review_action=review' ), 'esraw-review-prompt' );
		$dismiss_url = wp_nonce_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&esraw_review_action=dismiss' ), 'esraw-review-prompt' );
		?>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'Your first shipping rule is live!', 'easy-shipping-rate' ); ?></strong><br/>
				<?php esc_html_e( 'If Easy Shipping Rate is working well for you, a quick review on WordPress.org would help other store owners find it. It only takes a minute — thank you!', 'easy-shipping-rate' ); ?>
			</p>
			<p>
				<a href="<?php echo esc_url( $review_url ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'easy-shipping-rate' ); ?></a>
				<a href="<?php echo esc_url( $dismiss_url ); ?>" class="button"><?php esc_html_e( 'No thanks', 'easy-shipping-rate' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Handle review prompt dismiss/redirect — shown once, never repeated.
	 */
	public function handle_review_prompt_actions() {
		if ( ! isset( $_GET['esraw_review_action'] ) ) {
			return;
		}
		check_admin_referer( 'esraw-review-prompt' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		update_option( 'esraw_review_prompt', 'dismissed' );

		if ( 'review' === sanitize_key( wp_unslash( $_GET['esraw_review_action'] ) ) ) {
			wp_redirect( 'https://wordpress.org/support/plugin/easy-shipping-rate/reviews/?filter=5#new-post' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- intentional external redirect to wp.org.
			exit;
		}

		wp_safe_redirect( remove_query_arg( array( 'esraw_review_action', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Initialize the shipping method class.
	 */
	public function init_shipping_method() {
		new Esraw_Shipping_Easy_Rate();
	}

	/**
	 * Register the shipping method with WooCommerce.
	 *
	 * @param array $methods
	 * @return array
	 */
	public function add_easy_rate_shipping_method( $methods ) {
		$methods[ Esraw_Shipping_Easy_Rate::METHOD_ID ] = 'Esraw_Shipping_Easy_Rate';
		return $methods;
	}

	/**
	 * Register the two plugin admin pages:
	 *   - Top-level: plugin settings (Hide method, Delete data on uninstall).
	 *   - Submenu:   Import / Export.
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'Easy Shipping', 'easy-shipping-rate' ),
			__( 'Easy Shipping', 'easy-shipping-rate' ),
			'manage_woocommerce',
			'easy_shipping_rate',
			array( $this, 'settings_page' ),
			'dashicons-car',
			56
		);
		add_submenu_page(
			'easy_shipping_rate',
			__( 'Import / Export', 'easy-shipping-rate' ),
			__( 'Import / Export', 'easy-shipping-rate' ),
			'manage_woocommerce',
			'easy-shipping-import-export',
			array( $this, 'import_export_page' )
		);
	}

	/**
	 * Render the plugin settings page and handle form saves.
	 */
	public function settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$method = new Esraw_Shipping_Easy_Rate();
		$saved  = false;

		if ( isset( $_POST['esraw_settings_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['esraw_settings_nonce'] ) ), 'esraw-save-settings' ) ) {
			$method->process_admin_options();
			$saved = true;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Easy Shipping — Settings', 'easy-shipping-rate' ); ?></h1>

			<?php if ( $saved ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Settings saved.', 'easy-shipping-rate' ); ?></p>
				</div>
			<?php endif; ?>

			<p>
				<?php esc_html_e( 'Need to back up or migrate your shipping methods?', 'easy-shipping-rate' ); ?>
				&nbsp;<a href="<?php echo esc_url( admin_url( 'admin.php?page=easy-shipping-import-export' ) ); ?>"><?php esc_html_e( 'Go to Import / Export →', 'easy-shipping-rate' ); ?></a>
			</p>

			<form method="POST">
				<?php wp_nonce_field( 'esraw-save-settings', 'esraw_settings_nonce' ); ?>
				<table class="form-table" role="presentation">
					<?php echo $method->generate_settings_html( $method->get_form_fields(), false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</table>
				<?php submit_button( __( 'Save Settings', 'easy-shipping-rate' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the Import / Export page and handle both form submissions.
	 */
	public function import_export_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Export: stream CSV before further output.
		if (
			isset( $_POST['esraw_export_nonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_POST['esraw_export_nonce'] ) ), 'esraw-export' )
			&& isset( $_POST['esraw_shipping_export_field'] )
			&& is_array( $_POST['esraw_shipping_export_field'] )
		) {
			$export_data = array_map( 'absint', wp_unslash( $_POST['esraw_shipping_export_field'] ) );
			$records     = array();

			foreach ( $export_data as $ship_instance_id ) {
				$method_instance  = get_option( 'woocommerce_' . Esraw_Shipping_Easy_Rate::METHOD_ID . '_' . $ship_instance_id . '_settings' );
				$method_condition = get_option( Esraw_Shipping_Easy_Rate::METHOD_ID . $ship_instance_id );
				if ( is_array( $method_instance ) && is_array( $method_condition ) ) {
					$method_instance['next']  = 'yes';
					$method_condition['next'] = 'no';
					$records[]                = array( wp_json_encode( $method_instance ) );
					$records[]                = array( wp_json_encode( $method_condition ) );
				} else {
					wp_die( esc_html__( 'Couldn\'t get export file', 'easy-shipping-rate' ) );
				}
			}

			ob_end_clean();
			$csv_file = 'easy_rate_shipping_methods_' . gmdate( 'Ymd_His' ) . '.csv';
			header( 'Content-Type: text/csv' );
			header( 'Content-Disposition: attachment; filename="' . $csv_file . '"' );
			$fh = fopen( 'php://output', 'w' );
			foreach ( $records as $record ) {
				fputcsv( $fh, $record );
			}
			fclose( $fh );
			exit;
		}

		// Import: process then redirect to avoid double-submit on refresh.
		if (
			isset( $_POST['esraw_import_nonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_POST['esraw_import_nonce'] ) ), 'esraw-import' )
			&& isset( $_POST['esraw_shipping_zones_import'] )
			&& is_array( $_POST['esraw_shipping_zones_import'] )
			&& ! empty( $_FILES['esraw_import_file']['tmp_name'] )
			&& is_uploaded_file( sanitize_text_field( wp_unslash( $_FILES['esraw_import_file']['tmp_name'] ) ) )
		) {
			$file  = sanitize_text_field( wp_unslash( $_FILES['esraw_import_file']['tmp_name'] ) );
			$zones = array_map( 'absint', wp_unslash( $_POST['esraw_shipping_zones_import'] ) );

			foreach ( $zones as $zone_id ) {
				$zone   = new WC_Shipping_Zone( $zone_id );
				$handle = fopen( $file, 'r' );
				if ( false === $handle ) {
					continue;
				}
				$ship_instance_id = null;
				while ( ( $data = fgetcsv( $handle, 1000, ',' ) ) !== false ) {
					$data_decode = json_decode( current( $data ), true );
					if ( ! is_array( $data_decode ) || ! isset( $data_decode['next'] ) ) {
						continue;
					}
					$data_decode = map_deep( $data_decode, 'sanitize_text_field' );
					if ( 'yes' === $data_decode['next'] ) {
						$ship_instance_id = $zone->add_shipping_method( Esraw_Shipping_Easy_Rate::METHOD_ID );
						unset( $data_decode['next'] );
						update_option( 'woocommerce_' . Esraw_Shipping_Easy_Rate::METHOD_ID . '_' . $ship_instance_id . '_settings', $data_decode );
					} elseif ( 'no' === $data_decode['next'] && $ship_instance_id ) {
						unset( $data_decode['next'] );
						update_option( Esraw_Shipping_Easy_Rate::METHOD_ID . $ship_instance_id, $data_decode );
					}
				}
				fclose( $handle );
			}

			wp_safe_redirect(
				add_query_arg( 'esraw_imported', '1', admin_url( 'admin.php?page=easy-shipping-import-export' ) )
			);
			exit;
		}

		$methods = esraw_get_shipping_list_for_export();
		$zones   = esraw_get_shipping_zones_list_for_import();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import / Export', 'easy-shipping-rate' ); ?></h1>

			<?php if ( isset( $_GET['esraw_imported'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Shipping methods imported successfully.', 'easy-shipping-rate' ); ?></p>
				</div>
			<?php endif; ?>

			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=easy_shipping_rate' ) ); ?>">&#8592; <?php esc_html_e( 'Back to Settings', 'easy-shipping-rate' ); ?></a></p>

			<h2><?php esc_html_e( 'Export', 'easy-shipping-rate' ); ?></h2>
			<p><?php esc_html_e( 'Select one or more Easy Shipping methods and download them as a CSV file. You can then import that file into another zone or another store.', 'easy-shipping-rate' ); ?></p>

			<form method="POST">
				<?php wp_nonce_field( 'esraw-export', 'esraw_export_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="esraw_shipping_export_field"><?php esc_html_e( 'Methods to export', 'easy-shipping-rate' ); ?></label>
						</th>
						<td>
							<?php if ( empty( $methods ) ) : ?>
								<p><?php esc_html_e( 'No Easy Shipping methods found. Add one to a shipping zone first.', 'easy-shipping-rate' ); ?></p>
							<?php else : ?>
								<select multiple name="esraw_shipping_export_field[]" id="esraw_shipping_export_field"
										size="<?php echo esc_attr( min( count( $methods ), 8 ) ); ?>"
										style="min-width:260px;">
									<?php foreach ( $methods as $key => $method ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $method ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Hold Ctrl (Windows) or Cmd (Mac) to select multiple methods.', 'easy-shipping-rate' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php if ( ! empty( $methods ) ) : ?>
					<?php submit_button( __( 'Generate Export File', 'easy-shipping-rate' ), 'secondary' ); ?>
				<?php endif; ?>
			</form>

			<hr/>

			<h2><?php esc_html_e( 'Import', 'easy-shipping-rate' ); ?></h2>
			<p><?php esc_html_e( 'Upload a CSV file previously exported from Easy Shipping. The methods will be added to the zone(s) you select — existing methods are not modified or deleted.', 'easy-shipping-rate' ); ?></p>

			<form method="POST" enctype="multipart/form-data">
				<?php wp_nonce_field( 'esraw-import', 'esraw_import_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="esraw_shipping_zones_import"><?php esc_html_e( 'Add to zones', 'easy-shipping-rate' ); ?></label>
						</th>
						<td>
							<?php if ( empty( $zones ) ) : ?>
								<p><?php esc_html_e( 'No shipping zones found. Create a zone in WooCommerce first.', 'easy-shipping-rate' ); ?></p>
							<?php else : ?>
								<select multiple name="esraw_shipping_zones_import[]" id="esraw_shipping_zones_import"
										size="<?php echo esc_attr( min( count( $zones ), 8 ) ); ?>"
										style="min-width:260px;">
									<?php foreach ( $zones as $key => $zone ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $zone ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Hold Ctrl (Windows) or Cmd (Mac) to select multiple zones.', 'easy-shipping-rate' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="esraw_import_file"><?php esc_html_e( 'CSV file', 'easy-shipping-rate' ); ?></label>
						</th>
						<td>
							<input type="file" name="esraw_import_file" id="esraw_import_file" accept=".csv">
							<p class="description"><?php esc_html_e( 'Select the .csv file previously exported from Easy Shipping.', 'easy-shipping-rate' ); ?></p>
						</td>
					</tr>
				</table>
				<?php if ( ! empty( $zones ) ) : ?>
					<?php submit_button( __( 'Import Methods', 'easy-shipping-rate' ), 'secondary' ); ?>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Clean up saved conditions when a zone method is deleted.
	 *
	 * @param int $instance_id
	 */
	public function delete_shipping_conditions( $instance_id ) {
		delete_option( Esraw_Shipping_Easy_Rate::METHOD_ID . $instance_id );
	}
}
