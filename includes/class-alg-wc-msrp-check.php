<?php
/**
 * MSRP for WooCommerce - Check Class
 *
 * Finds products with an MSRP lower than the price.
 *
 * @version 2.2.0
 * @since   2.2.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_MSRP_Check' ) ) :

class Alg_WC_MSRP_Check {

	/**
	 * Constructor.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function __construct() {
		add_action( 'pre_get_posts', array( $this, 'filter_products_list' ) );
	}

	/**
	 * Get IDs of products (for variations, their parents) with an MSRP lower than the price.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 *
	 * @return  int[]
	 */
	function get_product_ids() {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT DISTINCT IF( posts.post_type = 'product_variation', posts.post_parent, posts.ID )
			FROM {$wpdb->posts} AS posts
			INNER JOIN {$wpdb->postmeta} AS msrp ON msrp.post_id = posts.ID AND msrp.meta_key = '_alg_msrp'
			INNER JOIN {$wpdb->postmeta} AS price ON price.post_id = posts.ID AND price.meta_key = '_price'
			LEFT JOIN {$wpdb->posts} AS children ON children.post_parent = posts.ID AND children.post_type = 'product_variation'
			WHERE posts.post_type IN ( 'product', 'product_variation' )
			AND posts.post_status NOT IN ( 'trash', 'auto-draft' )
			AND children.ID IS NULL
			AND msrp.meta_value <> ''
			AND price.meta_value <> ''
			AND CAST( REPLACE( msrp.meta_value, ',', '.' ) AS DECIMAL( 20, 6 ) ) > 0
			AND CAST( REPLACE( msrp.meta_value, ',', '.' ) AS DECIMAL( 20, 6 ) ) < CAST( price.meta_value AS DECIMAL( 20, 6 ) )"
		) );
	}

	/**
	 * Get URL of the products list with these products only.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function get_url() {
		return admin_url( 'edit.php?post_type=product&alg_wc_msrp_check=below_price' );
	}

	/**
	 * filter_products_list.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function filter_products_list( $query ) {
		global $pagenow;
		if (
			'edit.php' === $pagenow &&
			$query->is_main_query() &&
			'product' === $query->get( 'post_type' ) &&
			isset( $_GET['alg_wc_msrp_check'] ) && // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'below_price' === sanitize_key( $_GET['alg_wc_msrp_check'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			$query->set( 'post__in', array_merge( array( 0 ), $this->get_product_ids() ) );
		}
	}

}

endif;

return new Alg_WC_MSRP_Check();
