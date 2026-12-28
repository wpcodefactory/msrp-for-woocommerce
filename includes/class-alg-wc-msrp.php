<?php
/**
 * MSRP for WooCommerce - Main Class
 *
 * @version 2.1.0
 * @since   1.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_MSRP' ) ) :

final class Alg_WC_MSRP {

	/**
	 * Plugin version.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @var     string
	 */
	public $version = ALG_WC_MSRP_VERSION;

	/**
	 * Core object.
	 *
	 * @version 1.8.0
	 * @since   1.8.0
	 *
	 * @var     Alg_WC_MSRP_Core class instance
	 */
	public $core = null;

	/**
	 * Check object.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 *
	 * @var     Alg_WC_MSRP_Check class instance
	 */
	public $check = null;

	/**
	 * Instance.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @var     Alg_WC_MSRP The single instance of the class
	 */
	protected static $_instance = null;

	/**
	 * Main Alg_WC_MSRP Instance.
	 *
	 * Ensures only one instance of Alg_WC_MSRP is loaded or can be loaded.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 *
	 * @static
	 * @return  Alg_WC_MSRP - Main instance
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Alg_WC_MSRP Constructor.
	 *
	 * @version 2.1.0
	 * @since   1.0.0
	 *
	 * @access  public
	 */
	function __construct() {

		// Check for active WooCommerce plugin
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		// Load libs
		if ( is_admin() ) {
			require_once plugin_dir_path( ALG_WC_MSRP_FILE ) . 'vendor/autoload.php';
		}

		// Declare compatibility with custom order tables for WooCommerce
		add_action( 'before_woocommerce_init', array( $this, 'wc_declare_compatibility' ) );

		// Pro
		if ( 'msrp-for-woocommerce-pro.php' === basename( ALG_WC_MSRP_FILE ) ) {
			require_once plugin_dir_path( __FILE__ ) . 'pro/class-alg-wc-msrp-pro.php';
		}

		// Include required files
		$this->includes();

		// Admin
		if ( is_admin() ) {
			$this->admin();
		}
	}

	/**
	 * wc_declare_compatibility.
	 *
	 * @version 2.0.0
	 * @since   1.7.8
	 *
	 * @see     https://developer.woocommerce.com/docs/hpos-extension-recipe-book/
	 */
	function wc_declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			$files = (
				defined( 'ALG_WC_MSRP_FILE_FREE' ) ?
				array( ALG_WC_MSRP_FILE, ALG_WC_MSRP_FILE_FREE ) :
				array( ALG_WC_MSRP_FILE )
			);
			foreach ( $files as $file ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
					'custom_order_tables',
					$file,
					true
				);
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
					'cart_checkout_blocks',
					$file,
					true
				);
			}
		}
	}

	/**
	 * Include required core files used in admin and on the frontend.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 */
	function includes() {

		// Core
		$this->core = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-core.php';

		// Functions
		require_once plugin_dir_path( __FILE__ ) . 'alg-wc-msrp-functions.php';

		// Import and export, check
		if ( is_admin() ) {
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-admin-page.php';
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-csv.php';
			$this->check = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-check.php';
		}

		// Bulk price converter tool
		require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-msrp-bulk-price-converter-tool.php';

	}

	/**
	 * admin.
	 *
	 * @version 2.1.0
	 * @since   1.3.2
	 */
	function admin() {

		// Action links
		add_filter(
			'plugin_action_links_' . plugin_basename( ALG_WC_MSRP_FILE ),
			array( $this, 'action_links' )
		);

		// "Recommendations" page
		add_action( 'init', array( $this, 'add_cross_selling_library' ) );

		// WC Settings tab as WPFactory submenu item
		add_action( 'init', array( $this, 'move_wc_settings_tab_to_wpfactory_menu' ) );

		// Settings
		add_filter(
			'woocommerce_get_settings_pages',
			array( $this, 'add_woocommerce_settings_tab' )
		);

		// Version update
		if ( get_option( 'alg_wc_msrp_version', '' ) !== $this->version ) {
			add_action( 'admin_init', array( $this, 'version_updated' ) );
		}

	}

	/**
	 * Show action links on the plugin screen.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 *
	 * @param   mixed $links
	 * @return  array
	 */
	function action_links( $links ) {
		$custom_links = array();

		$custom_links[] = '<a href="' . admin_url( 'admin.php?page=wc-settings&tab=alg_wc_msrp' ) . '">' .
			__( 'Settings', 'msrp-for-woocommerce' ) .
		'</a>';

		if ( 'msrp-for-woocommerce.php' === basename( ALG_WC_MSRP_FILE ) ) {
			$custom_links[] = '<a target="_blank" style="font-weight: bold; color: green;" href="https://wpfactory.com/item/msrp-for-woocommerce/">' .
				__( 'Go Pro', 'msrp-for-woocommerce' ) .
			'</a>';
		}

		return array_merge( $custom_links, $links );
	}

	/**
	 * add_cross_selling_library.
	 *
	 * @version 2.0.0
	 * @since   1.8.0
	 */
	function add_cross_selling_library() {

		if ( ! class_exists( '\WPFactory\WPFactory_Cross_Selling\WPFactory_Cross_Selling' ) ) {
			return;
		}

		$cross_selling = new \WPFactory\WPFactory_Cross_Selling\WPFactory_Cross_Selling();
		$cross_selling->setup( array( 'plugin_file_path' => ALG_WC_MSRP_FILE ) );
		$cross_selling->init();

	}

	/**
	 * move_wc_settings_tab_to_wpfactory_menu.
	 *
	 * @version 1.8.0
	 * @since   1.8.0
	 */
	function move_wc_settings_tab_to_wpfactory_menu() {

		if ( ! class_exists( '\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu' ) ) {
			return;
		}

		$wpfactory_admin_menu = \WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu::get_instance();

		if ( ! method_exists( $wpfactory_admin_menu, 'move_wc_settings_tab_to_wpfactory_menu' ) ) {
			return;
		}

		$wpfactory_admin_menu->move_wc_settings_tab_to_wpfactory_menu( array(
			'wc_settings_tab_id' => 'alg_wc_msrp',
			'menu_title'         => __( 'MSRP', 'msrp-for-woocommerce' ),
			'page_title'         => __( 'MSRP', 'msrp-for-woocommerce' ),
		) );

	}

	/**
	 * Add MSRP settings tab to WooCommerce settings.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 */
	function add_woocommerce_settings_tab( $settings ) {
		$settings[] = require_once plugin_dir_path( __FILE__ ) . 'settings/class-alg-wc-settings-msrp.php';
		return $settings;
	}

	/**
	 * version_updated.
	 *
	 * New stores start with the improved rules and with the MSRP in the Cart and Checkout blocks.
	 * Stores that already use the plugin keep what they have.
	 *
	 * @version 2.2.0
	 * @since   1.2.0
	 */
	function version_updated() {
		if ( '' === (string) get_option( 'alg_wc_msrp_version', '' ) && ! $this->has_data() ) {
			add_option( 'alg_wc_msrp_improved_rules', 'yes' );
			add_option( 'alg_wc_msrp_display_on_cart_blocks', 'yes' );
		}
		update_option( 'alg_wc_msrp_version', $this->version );
	}

	/**
	 * Has the plugin been used in this store before?
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function has_data() {
		global $wpdb;
		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT EXISTS( SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_alg_msrp' LIMIT 1 )
			OR EXISTS( SELECT 1 FROM {$wpdb->options} WHERE option_name LIKE 'alg\\_wc\\_msrp\\_%' LIMIT 1 )"
		);
	}

	/**
	 * Get the plugin url.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 *
	 * @return  string
	 */
	function plugin_url() {
		return untrailingslashit( plugin_dir_url( ALG_WC_MSRP_FILE ) );
	}

	/**
	 * Get the plugin path.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 *
	 * @return  string
	 */
	function plugin_path() {
		return untrailingslashit( plugin_dir_path( ALG_WC_MSRP_FILE ) );
	}

}

endif;
