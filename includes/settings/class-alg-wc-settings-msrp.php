<?php
/**
 * MSRP for WooCommerce - Settings
 *
 * @version 2.0.0
 * @since   1.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Settings_MSRP' ) ) :

class Alg_WC_Settings_MSRP extends WC_Settings_Page {

	/**
	 * Constructor.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 */
	function __construct() {

		$this->id    = 'alg_wc_msrp';
		$this->label = __( 'MSRP', 'msrp-for-woocommerce' );
		parent::__construct();

		// Sections
		require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-settings-section.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-settings-general.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-settings-cart.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-settings-countries-currencies.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-settings-admin-advanced.php';

		// Sanitization
		add_filter(
			'woocommerce_admin_settings_sanitize_option',
			array( $this, 'unclean_template_textarea' ),
			PHP_INT_MAX,
			3
		);

		// Style and header
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ) );
		add_action( 'all_admin_notices', array( $this, 'output_header' ), 0 );

		// Cards
		add_action( 'woocommerce_admin_field_alg_wc_msrp_card_start', array( $this, 'output_card_start' ) );
		add_action( 'woocommerce_admin_field_alg_wc_msrp_card_end', array( $this, 'output_card_end' ) );

	}

	/**
	 * Is it the plugin's settings tab?
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 *
	 * @return bool
	 */
	function is_plugin_tab() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		return (
			isset( $_GET['page'], $_GET['tab'] ) &&
			'wc-settings' === sanitize_text_field( wp_unslash( $_GET['page'] ) ) &&
			$this->id === sanitize_text_field( wp_unslash( $_GET['tab'] ) )
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * enqueue_admin_styles.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function enqueue_admin_styles( $hook ) {
		if ( 'woocommerce_page_wc-settings' === $hook && $this->is_plugin_tab() ) {
			Alg_WC_MSRP_Admin_Page::enqueue();
		}
	}

	/**
	 * output_header.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function output_header() {
		if ( $this->is_plugin_tab() ) {
			global $current_section;
			$this->remove_library_title();
			Alg_WC_MSRP_Admin_Page::output_header( $this->get_sections(), (string) $current_section );
		}
	}

	/**
	 * Remove the logo and title that the WPFactory admin menu library prints. For the plugin's settings tab only.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function remove_library_title() {
		global $wp_filter;
		if ( empty( $wp_filter['all_admin_notices'] ) ) {
			return;
		}
		foreach ( $wp_filter['all_admin_notices']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if (
					is_array( $function ) &&
					is_a( $function[0], 'WPFactory\\WPFactory_Admin_Menu\\WC_Settings_Menu_Item_Swapper' ) &&
					'add_page_title' === $function[1]
				) {
					remove_action( 'all_admin_notices', $function, $priority );
				}
			}
		}
	}

	/**
	 * The sections are tabs in the header.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function output_sections() {}

	/**
	 * Print each settings section as a card. The settings themselves are not changed.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function output() {
		$fields = array();
		foreach ( $this->get_settings() as $field ) {
			if ( 'title' === $field['type'] ) {
				$fields[] = array( 'type' => 'alg_wc_msrp_card_start' );
			}
			$fields[] = $field;
			if ( 'sectionend' === $field['type'] ) {
				$fields[] = array( 'type' => 'alg_wc_msrp_card_end' );
			}
		}
		$pro_box = Alg_WC_MSRP_Admin_Page::get_pro_box();
		echo '<div class="alg-wc-msrp' . ( '' !== $pro_box ? ' has-pro-box' : '' ) . '">';
		echo wp_kses_post( $pro_box );
		echo '<div class="alg-wc-msrp-main">';
		WC_Admin_Settings::output_fields( $fields );
		echo '</div></div>';
	}

	/**
	 * Output card start.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function output_card_start() {
		echo '<div class="alg-wc-msrp-card">';
	}

	/**
	 * Output card end.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function output_card_end() {
		echo '</div>';
	}

	/**
	 * unclean_template_textarea.
	 *
	 * @version 1.1.0
	 * @since   1.1.0
	 */
	function unclean_template_textarea( $value, $option, $raw_value ) {
		return (
			isset( $option['alg_wc_msrp_raw'] ) ?
			$raw_value :
			$value
		);
	}

	/**
	 * get_settings.
	 *
	 * @version 1.3.4
	 * @since   1.0.0
	 */
	function get_settings() {
		global $current_section;
		return array_merge(
			apply_filters( 'woocommerce_get_settings_' . $this->id . '_' . $current_section, array() ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			array(
				array(
					'title'     => __( 'Reset Settings', 'msrp-for-woocommerce' ),
					'type'      => 'title',
					'id'        => $this->id . '_' . $current_section . '_reset_options',
				),
				array(
					'title'     => __( 'Reset section settings', 'msrp-for-woocommerce' ),
					'desc'      => '<strong>' . __( 'Reset', 'msrp-for-woocommerce' ) . '</strong>',
					'id'        => $this->id . '_' . $current_section . '_reset',
					'default'   => 'no',
					'type'      => 'checkbox',
				),
				array(
					'type'      => 'sectionend',
					'id'        => $this->id . '_' . $current_section . '_reset_options',
				),
			)
		);
	}

	/**
	 * maybe_reset_settings.
	 *
	 * @version 1.3.3
	 * @since   1.0.0
	 */
	function maybe_reset_settings() {
		global $current_section;
		if ( 'yes' === get_option( $this->id . '_' . $current_section . '_reset', 'no' ) ) {
			$keep = array_filter( array( 'alg_wc_msrp_improved_rules' => get_option( 'alg_wc_msrp_improved_rules' ) ) ); // A reset must not bring back the old rules in new stores.
			foreach ( $this->get_settings() as $value ) {
				if ( isset( $value['id'] ) ) {
					$id = explode( '[', $value['id'] );
					delete_option( $id[0] );
				}
			}
			foreach ( $keep as $id => $value ) {
				update_option( $id, $value );
			}
			add_action( 'admin_notices', array( $this, 'admin_notice_settings_reset' ) );
		}
	}

	/**
	 * admin_notice_settings_reset.
	 *
	 * @version 2.0.0
	 * @since   1.3.3
	 */
	function admin_notice_settings_reset() {
		echo '<div class="notice notice-warning is-dismissible"><p><strong>' .
			esc_html__( 'Your settings have been reset.', 'msrp-for-woocommerce' ) .
		'</strong></p></div>';
	}

	/**
	 * Save settings.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 */
	function save() {
		parent::save();
		$this->maybe_reset_settings();
	}

}

endif;

return new Alg_WC_Settings_MSRP();
