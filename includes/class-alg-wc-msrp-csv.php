<?php
/**
 * MSRP for WooCommerce - CSV Class
 *
 * MSRP column in the product import and export of WooCommerce.
 *
 * @version 2.2.0
 * @since   2.2.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_MSRP_CSV' ) ) :

class Alg_WC_MSRP_CSV {

	/**
	 * Constructor.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function __construct() {

		// Export
		add_filter( 'woocommerce_product_export_column_names', array( $this, 'add_column' ) );
		add_filter( 'woocommerce_product_export_product_default_columns', array( $this, 'add_column' ) );
		add_filter( 'woocommerce_product_export_product_column_alg_msrp', array( $this, 'export' ), 10, 2 );

		// Import
		add_filter( 'woocommerce_csv_product_import_mapping_options', array( $this, 'add_column' ) );
		add_filter( 'woocommerce_csv_product_import_mapping_default_columns', array( $this, 'map_columns' ) );
		add_filter( 'woocommerce_product_import_pre_insert_product_object', array( $this, 'import' ), 10, 2 );

	}

	/**
	 * add_column.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function add_column( $columns ) {
		$columns['alg_msrp'] = 'MSRP'; // Not translated, so a file works in every shop.
		return $columns;
	}

	/**
	 * map_columns.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function map_columns( $columns ) {
		foreach ( array( 'MSRP', 'msrp', 'RRP', 'rrp' ) as $name ) {
			$columns[ $name ] = ( $columns[ $name ] ?? 'alg_msrp' );
		}
		return $columns;
	}

	/**
	 * export.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function export( $value, $product ) {
		return wc_format_localized_price( $product->get_meta( '_alg_msrp', true, 'edit' ) );
	}

	/**
	 * import.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function import( $product, $data ) {
		if ( isset( $data['alg_msrp'] ) && $product instanceof WC_Product ) {
			$product->update_meta_data( '_alg_msrp', wc_format_decimal( $data['alg_msrp'] ) );
		}
		return $product;
	}

}

endif;

return new Alg_WC_MSRP_CSV();
