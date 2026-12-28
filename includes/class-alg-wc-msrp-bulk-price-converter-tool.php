<?php
/**
 * Bulk Price Converter - Tool Class
 *
 * @version 2.1.0
 * @since   1.7.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_MSRP_Bulk_Price_Converter_Tool' ) ) :

class Alg_WC_MSRP_Bulk_Price_Converter_Tool {

	/**
	 * atts.
	 *
	 * @version 1.8.0
	 * @since   1.8.0
	 */
	public $atts;

	/**
	 * result.
	 *
	 * @version 1.8.0
	 * @since   1.8.0
	 */
	public $result;

	/**
	 * Constructor.
	 *
	 * @version 1.7.0
	 * @since   1.7.0
	 */
	function __construct() {
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'convert_prices' ),                PHP_INT_MAX );
			add_action( 'admin_menu', array( $this, 'add_bulk_price_converter_tool' ), PHP_INT_MAX );
		}
	}

	/**
	 * convert_prices.
	 *
	 * @version 2.1.0
	 * @since   1.7.0
	 */
	function convert_prices() {
		$this->atts   = $this->get_atts();
		$this->result = array();
		if (
			(
				$this->atts['is_change'] ||
				$this->atts['is_preview']
			) &&
			$this->atts['multiply_prices_by'] > 0
		) {

			// Check nonce
			if (
				! isset( $_POST['alg_wc_msrp_bpc_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_POST['alg_wc_msrp_bpc_nonce'] ) ),
					'alg_wc_msrp_bpc_action'
				)
			) {
				wp_die( esc_html__( 'Action failed. Please refresh the page and retry.', 'msrp-for-woocommerce' ) );
			}

			// Check user role
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'Wrong user role.', 'msrp-for-woocommerce' ) );
			}

			// Change prices
			$this->result = $this->change_all_products_prices( $this->atts );

			// Is preview?
			if ( ! $this->atts['is_preview'] ) {
				add_action( 'admin_notices', array( $this, 'add_admin_notice' ) );
				if ( function_exists( 'wc_delete_product_transients' ) ) {
					wc_delete_product_transients();
				}
			}

		}
	}

	/**
	 * change_all_products_prices.
	 *
	 * @version 1.7.0
	 * @since   1.7.0
	 *
	 * @todo    (dev) `sale_prices`: remove `( get_post_meta( $_product_id, '_' . 'price', true ) === get_post_meta( $_product_id, '_' . 'sale_price', true ) )` check?
	 * @todo    (dev) `regular_prices`: remove `( $price !== $sale_price || $atts['multiply_prices_by'] <= 1 )` check?
	 */
	function change_all_products_prices( $atts ) {
		if ( $atts['multiply_prices_by'] <= 0 ) {
			return;
		}
		$offset       = 0;
		$block_size   = 1024;
		$time_limit   = -1;
		$this->result = array();
		$this->atts   = $atts;
		while ( true ) {
			if ( -1 != $time_limit ) {
				set_time_limit( $time_limit ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
			}
			$args = array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => $block_size,
				'offset'         => $offset,
				'fields'         => 'ids',
			);
			if ( 'any' != $atts['product_cats'] ) {
				$args = apply_filters( 'alg_wc_msrp_bpc_product_query', $args, 'product_cat', $atts['product_cats'] );
			}
			if ( 'any' != $atts['product_tags'] ) {
				$args = apply_filters( 'alg_wc_msrp_bpc_product_query', $args, 'product_tag', $atts['product_tags'] );
			}

			$loop = new WP_Query( $args );
			if ( ! $loop->have_posts() ) {
				break;
			}
			foreach ( $loop->posts as $product_id ) {
				// Getting all product IDs (including variations for variable products)
				$product_ids = array( $product_id );
				$product     = wc_get_product( $product_id );
				if ( $product->is_type( 'variable' ) ) {
					$product_ids = array_merge( $product_ids, $product->get_children() );
				}
				// Changing prices
				foreach ( $product_ids as $_product_id ) {
					$this->change_price( $_product_id, $product_id, 'alg_msrp', 0, 0 );
				}
				if ( ! $this->atts['is_preview'] ) {
					alg_wc_msrp()->core->delete_msrp_transients( $product_id );
				}
			}
			$offset += $block_size;
		}
		return $this->result;
	}

	/**
	 * change_price.
	 *
	 * @version 2.0.0
	 * @since   1.7.0
	 */
	function change_price( $product_id, $parent_product_id, $price_type, $min_price = 0, $max_price = 0 ) {

		// Keep MSRPs that are already there
		if ( $this->atts['only_empty'] && '' !== (string) get_post_meta( $product_id, '_' . $price_type, true ) ) {
			return;
		}

		// Price calculation
		$type           = $this->atts['price_types'];
		$price          = get_post_meta( $product_id, '_' . $type, true );
		$modified_price = $price;

		// Direct price
		if ( '' !== $this->atts['direct_price'] ) {
			$modified_price = $this->atts['direct_price'];
		}

		if ( '' !== $modified_price ) {

			// Multiplication
			if ( '' !== $this->atts['multiply_prices_by'] ) {
				$modified_price = (float) $modified_price * $this->atts['multiply_prices_by'];
			}

			// Addition
			if ( '' != $this->atts['add_to_price'] ) {
				$modified_price = $modified_price + $this->atts['add_to_price'];
			}

			// Rounding
			if ( 'none' != $this->atts['round_function'] ) {
				$modified_price = apply_filters(
					'alg_wc_msrp_bpc_round_price',
					$modified_price,
					$this->atts['round_function'],
					$this->atts['round_coef']
				);
			}

			// Final rounding
			$precision      = get_option( 'woocommerce_price_num_decimals', 2 );
			$modified_price = round( $modified_price, $precision );

			// "Pretty price"
			if ( $this->atts['pretty_prices_threshold'] > 0 ) {
				$modified_price = apply_filters(
					'alg_wc_msrp_bpc_pretty_price',
					$modified_price,
					$this->atts['pretty_prices_threshold']
				);
			}

			// Negative, min & max
			if ( $modified_price < 0 ) {
				$modified_price = 0;
			}
			if (
				0 != $min_price &&
				$modified_price < $min_price
			) {
				$modified_price = $min_price;
			}
			if (
				0 != $max_price &&
				$modified_price > $max_price
			) {
				$modified_price = $max_price;
			}

			// Maybe update to new price
			if ( ! $this->atts['is_preview'] ) {
				update_post_meta( $product_id, '_' . $price_type, $modified_price );
			}

		}

		// Output
		if (
			'' != $price ||
			'' != $modified_price
		) {

			$_product_cats = array();
			$product_terms = get_the_terms( $parent_product_id, 'product_cat' );
			if ( ! is_wp_error( $product_terms ) && is_array( $product_terms ) ) {
				foreach ( $product_terms as $term ) {
					$_product_cats[] = esc_html( $term->name );
				}
			}

			$_product_tags = array();
			$product_terms = get_the_terms( $parent_product_id, 'product_tag' );
			if ( ! is_wp_error( $product_terms ) && is_array( $product_terms ) ) {
				foreach ( $product_terms as $term ) {
					$_product_tags[] = esc_html( $term->name );
				}
			}

			$this->result[] = array(
				get_the_title( $product_id ) . ' (#' . $product_id . ')',
				implode( ', ', $_product_cats ),
				implode( ', ', $_product_tags ),
				'<code>' . str_replace( 'alg_', ' ', $price_type ) . '</code>',
				( is_numeric( $price ) ? wc_price( $price ) : $price ),
				'<span' . ( $modified_price != $price ? ' class="is-changed"' : '' ) . '>' .
					( is_numeric( $modified_price ) ? wc_price( $modified_price ) : $modified_price ) .
				'</span>',
			);

		}

	}

	/**
	 * add_admin_notice.
	 *
	 * @version 2.0.0
	 * @since   1.7.0
	 */
	function add_admin_notice() {
		if ( ! empty( $this->result ) ) {
			$message = __( 'Prices updated successfully!', 'msrp-for-woocommerce' );
			$class   = 'success';
		} else {
			$message = __( 'No products.', 'msrp-for-woocommerce' );
			$class   = 'warning';
		}
		echo '<div class="notice notice-' . esc_attr( $class ) . '">' .
			'<p><strong>' . esc_html( $message ) . '</strong></p>' .
		'</div>';
	}

	/**
	 * add_bulk_price_converter_tool.
	 *
	 * @version 1.7.0
	 * @since   1.7.0
	 */
	function add_bulk_price_converter_tool() {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'MSRP Bulk Price Converter Tool', 'msrp-for-woocommerce' ),
			__( 'MSRP Bulk Price Converter', 'msrp-for-woocommerce' ),
			'manage_woocommerce',
			'bulk-msrp-price-converter-tool',
			array( $this, 'create_bulk_price_converter_tool' )
		);
		if ( $hook ) {
			add_action( 'admin_print_styles-' . $hook, array( 'Alg_WC_MSRP_Admin_Page', 'enqueue' ) );
			add_action( 'load-' . $hook, array( $this, 'add_header' ) );
		}
	}

	/**
	 * add_header.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function add_header() {
		add_action( 'all_admin_notices', array( $this, 'output_header' ), 0 );
	}

	/**
	 * output_header.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function output_header() {
		Alg_WC_MSRP_Admin_Page::output_header(
			array(
				''                     => __( 'General', 'msrp-for-woocommerce' ),
				'cart'                 => __( 'Cart', 'msrp-for-woocommerce' ),
				'countries_currencies' => __( 'Countries & Currencies', 'msrp-for-woocommerce' ),
				'admin_advanced'       => __( 'Admin & Advanced', 'msrp-for-woocommerce' ),
			),
			null
		);
	}

	/**
	 * create_bulk_price_converter_tool.
	 *
	 * @version 2.0.0
	 * @since   1.7.0
	 *
	 * @todo    (dev) allow "Multiply all product prices by" to be zero?
	 * @todo    (dev) rewrite (`get_tool_options()`)
	 * @todo    (dev) empty (default) values in "Multiply" and "Add"?
	 * @todo    (dev) save previously set settings ("Price type to modify", "Products category", "Pretty prices threshold" etc.)?
	 * @todo    (feature) add product selection (i.e., products list)
	 * @todo    (feature) `multiple` in "Products category" and in "Products tags"
	 * @todo    (feature) Products: "Product type" (all, simple, variable, variations etc.)
	 * @todo    (feature) Products: "Price range" (min, max)
	 * @todo    (feature) Products: "Sale status" (on sale / not on sale)
	 * @todo    (feature) show/hide Tool per user role (i.e., admin, shop manager etc.)
	 * @todo    (feature) option to use "regular" price, when "sale" price is not available (i.e., force product on sale)
	 * @todo    (feature) option which tool fields to show
	 */
	function create_bulk_price_converter_tool() {

		$step   = 1 / pow( 10, get_option( 'alg_wc_bulk_price_converter_step', 6 ) );
		$locked = apply_filters( 'alg_wc_msrp_bpc_settings', 'disabled' );

		?>
		<div class="wrap alg-wc-msrp-tool">

			<h1><?php esc_html_e( 'MSRP Bulk Price Converter Tool', 'msrp-for-woocommerce' ); ?></h1>
			<p><?php esc_html_e( 'Sets the MSRP of many products at once, calculated from their prices. Preview first: nothing is saved until you click "Change prices".', 'msrp-for-woocommerce' ); ?></p>

			<div class="alg-wc-msrp">

				<form method="post" action="">

					<div class="alg-wc-msrp-card">
						<h2><?php esc_html_e( 'General Options', 'msrp-for-woocommerce' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row" class="titledesc">
									<label for="alg_wc_msrp_bpc_multiply_prices_by"><?php echo wp_kses_post( __( '<strong>Multiply</strong> all product prices by', 'msrp-for-woocommerce' ) ); ?></label>
								</th>
								<td class="forminp">
									<input
										type="number"
										step="<?php echo esc_attr( $step ); ?>"
										min="<?php echo esc_attr( $step ); ?>"
										name="alg_wc_msrp_bpc_multiply_prices_by"
										id="alg_wc_msrp_bpc_multiply_prices_by"
										value="<?php echo esc_attr( $this->atts['multiply_prices_by'] ); ?>"
									>
								</td>
							</tr>
							<tr>
								<th scope="row" class="titledesc">
									<label for="alg_wc_msrp_bpc_add_to_price"><?php echo wp_kses_post( __( '<strong>Add</strong> to all product prices', 'msrp-for-woocommerce' ) ); ?></label>
								</th>
								<td class="forminp">
									<input
										type="number"
										step="<?php echo esc_attr( $step ); ?>"
										name="alg_wc_msrp_bpc_add_to_price"
										id="alg_wc_msrp_bpc_add_to_price"
										value="<?php echo esc_attr( $this->atts['add_to_price'] ); ?>"
									>
								</td>
							</tr>
							<tr>
								<th scope="row" class="titledesc">
									<label for="alg_wc_msrp_bpc_price_types"><?php esc_html_e( 'Base Price', 'msrp-for-woocommerce' ); ?></label>
								</th>
								<td class="forminp">
									<select name="alg_wc_msrp_bpc_price_types" id="alg_wc_msrp_bpc_price_types">
										<option value="regular_price"<?php selected( 'regular_price', $this->atts['price_types'] ); ?>><?php esc_html_e( 'Regular prices only', 'msrp-for-woocommerce' ); ?></option>
										<option value="sale_price"<?php selected( 'sale_price', $this->atts['price_types'] ); ?>><?php esc_html_e( 'Sale prices only', 'msrp-for-woocommerce' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row" class="titledesc"><?php esc_html_e( 'Keep existing MSRPs', 'msrp-for-woocommerce' ); ?></th>
								<td class="forminp forminp-checkbox">
									<label for="alg_wc_msrp_bpc_only_empty">
										<input type="checkbox" name="alg_wc_msrp_bpc_only_empty" id="alg_wc_msrp_bpc_only_empty" value="1"<?php checked( $this->atts['only_empty'] ); ?>>
										<?php esc_html_e( 'Only change products that have no MSRP', 'msrp-for-woocommerce' ); ?>
									</label>
								</td>
							</tr>
						</table>
					</div>

					<div class="alg-wc-msrp-card">
						<h2><?php esc_html_e( 'Products', 'msrp-for-woocommerce' ); ?><?php echo wp_kses_post( Alg_WC_MSRP_Admin_Page::get_pro_badge() ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row" class="titledesc">
									<label for="alg_wc_msrp_bpc_product_cats"><?php echo wp_kses_post( __( 'Products <strong>category</strong>', 'msrp-for-woocommerce' ) ); ?></label>
								</th>
								<td class="forminp">
									<select name="alg_wc_msrp_bpc_product_cats" id="alg_wc_msrp_bpc_product_cats" <?php echo esc_attr( $locked ); ?>>
										<?php echo wp_kses( $this->get_terms_options( 'product_cat', $this->atts['product_cats'] ), $this->get_allowed_options_html() ); ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row" class="titledesc">
									<label for="alg_wc_msrp_bpc_product_tags"><?php echo wp_kses_post( __( 'Products <strong>tag</strong>', 'msrp-for-woocommerce' ) ); ?></label>
								</th>
								<td class="forminp">
									<select name="alg_wc_msrp_bpc_product_tags" id="alg_wc_msrp_bpc_product_tags" <?php echo esc_attr( $locked ); ?>>
										<?php echo wp_kses( $this->get_terms_options( 'product_tag', $this->atts['product_tags'] ), $this->get_allowed_options_html() ); ?>
									</select>
								</td>
							</tr>
						</table>
					</div>

					<div class="alg-wc-msrp-card">
						<h2><?php esc_html_e( 'Final Price Correction', 'msrp-for-woocommerce' ); ?><?php echo wp_kses_post( Alg_WC_MSRP_Admin_Page::get_pro_badge() ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row" class="titledesc">
									<label for="alg_wc_msrp_bpc_round_function"><?php esc_html_e( 'Rounding function', 'msrp-for-woocommerce' ); ?></label>
								</th>
								<td class="forminp">
									<select name="alg_wc_msrp_bpc_round_function" id="alg_wc_msrp_bpc_round_function" <?php echo esc_attr( $locked ); ?>>
										<option value="none"<?php selected( 'none', $this->atts['round_function'] ); ?>><?php esc_html_e( 'None', 'msrp-for-woocommerce' ); ?></option>
										<option value="round"<?php selected( 'round', $this->atts['round_function'] ); ?>><?php esc_html_e( 'Round', 'msrp-for-woocommerce' ); ?></option>
										<option value="floor"<?php selected( 'floor', $this->atts['round_function'] ); ?>><?php esc_html_e( 'Floor', 'msrp-for-woocommerce' ); ?></option>
										<option value="ceil"<?php selected( 'ceil', $this->atts['round_function'] ); ?>><?php esc_html_e( 'Ceil', 'msrp-for-woocommerce' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row" class="titledesc">
									<label for="alg_wc_msrp_bpc_round_coef"><?php echo wp_kses_post( __( 'Rounding <strong>coefficient</strong>', 'msrp-for-woocommerce' ) ); ?></label>
								</th>
								<td class="forminp">
									<input
										type="number"
										step="<?php echo esc_attr( $step ); ?>"
										min="<?php echo esc_attr( $step ); ?>"
										name="alg_wc_msrp_bpc_round_coef"
										id="alg_wc_msrp_bpc_round_coef"
										value="<?php echo esc_attr( $this->atts['round_coef'] ); ?>"
										<?php echo esc_attr( $locked ); ?>
									>
									<p class="description"><?php esc_html_e( 'Ignored if "Rounding function" is set to "None".', 'msrp-for-woocommerce' ); ?> <?php esc_html_e( 'For example, 0.05 rounds to the nearest 0.05.', 'msrp-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row" class="titledesc">
									<label for="alg_wc_msrp_bpc_pretty_prices_threshold"><?php echo wp_kses_post( __( '<strong>"Pretty prices"</strong> threshold', 'msrp-for-woocommerce' ) ); ?></label>
								</th>
								<td class="forminp">
									<input
										type="number"
										step="<?php echo esc_attr( $step ); ?>"
										min="0"
										name="alg_wc_msrp_bpc_pretty_prices_threshold"
										id="alg_wc_msrp_bpc_pretty_prices_threshold"
										value="<?php echo esc_attr( $this->atts['pretty_prices_threshold'] ); ?>"
										<?php echo esc_attr( $locked ); ?>
									>
									<p class="description"><?php esc_html_e( 'Ignored if set to zero.', 'msrp-for-woocommerce' ); ?> <?php esc_html_e( 'Prices below it end in .99, other prices end in 9.', 'msrp-for-woocommerce' ); ?></p>
								</td>
							</tr>
						</table>
					</div>

					<p class="submit">
						<input
							class="button-primary"
							type="submit"
							name="alg_wc_msrp_bpc_preview_prices"
							id="alg_wc_msrp_bpc_preview_prices"
							value="<?php esc_attr_e( 'Preview prices', 'msrp-for-woocommerce' ); ?>"
						>
						<input
							class="button is-danger"
							type="submit"
							name="alg_wc_msrp_bpc_change_prices"
							id="alg_wc_msrp_bpc_change_prices"
							value="<?php esc_attr_e( 'Change prices', 'msrp-for-woocommerce' ); ?>"
							onclick="return confirm('<?php echo esc_js( __( 'There is no undo for this action.', 'msrp-for-woocommerce' ) . ' ' . __( 'Are you sure?', 'msrp-for-woocommerce' ) ); ?>')"
						>
						<a class="button" href=""><?php esc_html_e( 'Reset', 'msrp-for-woocommerce' ); ?></a>
					</p>

					<?php wp_nonce_field( 'alg_wc_msrp_bpc_action', 'alg_wc_msrp_bpc_nonce' ); ?>

				</form>

				<?php if ( $this->atts['is_change'] || $this->atts['is_preview'] ) { ?>

					<div class="alg-wc-msrp-card alg-wc-msrp-results">

						<h2>
							<?php
							if ( empty( $this->result ) ) {
								esc_html_e( 'No products.', 'msrp-for-woocommerce' );
							} elseif ( $this->atts['is_preview'] ) {
								/* Translators: %d: Number of prices. */
								echo esc_html( sprintf( _n( 'Preview: %d price. Nothing is saved yet.', 'Preview: %d prices. Nothing is saved yet.', count( $this->result ), 'msrp-for-woocommerce' ), count( $this->result ) ) );
							} else {
								/* Translators: %d: Number of prices. */
								echo esc_html( sprintf( _n( 'Results: %d price', 'Results: %d prices', count( $this->result ), 'msrp-for-woocommerce' ), count( $this->result ) ) );
							}
							?>
						</h2>

						<?php if ( ! empty( $this->result ) ) { ?>

							<table>
								<thead>
									<tr>
										<th scope="col"><?php esc_html_e( 'Product', 'msrp-for-woocommerce' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Categories', 'msrp-for-woocommerce' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Tags', 'msrp-for-woocommerce' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Price', 'msrp-for-woocommerce' ); ?></th>
										<th scope="col"><?php echo esc_html( alg_wc_msrp()->core->get_label() ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $this->result as $row ) { ?>
										<tr>
											<td><?php echo wp_kses_post( $row[0] ); ?></td>
											<td><?php echo wp_kses_post( $row[1] ); ?></td>
											<td><?php echo wp_kses_post( $row[2] ); ?></td>
											<td><?php echo wp_kses_post( $row[4] ); ?></td>
											<td><?php echo wp_kses_post( $row[5] ); ?></td>
										</tr>
									<?php } ?>
								</tbody>
							</table>

						<?php } ?>

					</div>

				<?php } ?>

			</div>

		</div>
		<?php

	}

	/**
	 * get_atts.
	 *
	 * @version 2.0.0
	 * @since   1.7.0
	 */
	function get_atts() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		return array(
			'direct_price'            => isset( $_POST['alg_wc_msrp_bpc_direct_price'] )            ? sanitize_text_field( wp_unslash( $_POST['alg_wc_msrp_bpc_direct_price'] ) )   : '',
			'multiply_prices_by'      => isset( $_POST['alg_wc_msrp_bpc_multiply_prices_by'] )      ? floatval( $_POST['alg_wc_msrp_bpc_multiply_prices_by'] )                      : 1,
			'add_to_price'            => isset( $_POST['alg_wc_msrp_bpc_add_to_price'] )            ? floatval( $_POST['alg_wc_msrp_bpc_add_to_price'] )                            : 0,
			'product_cats'            => isset( $_POST['alg_wc_msrp_bpc_product_cats'] )            ? sanitize_text_field( wp_unslash( $_POST['alg_wc_msrp_bpc_product_cats'] ) )   : 'any',
			'product_tags'            => isset( $_POST['alg_wc_msrp_bpc_product_tags'] )            ? sanitize_text_field( wp_unslash( $_POST['alg_wc_msrp_bpc_product_tags'] ) )   : 'any',
			'price_types'             => isset( $_POST['alg_wc_msrp_bpc_price_types'] )             ? sanitize_text_field( wp_unslash( $_POST['alg_wc_msrp_bpc_price_types'] ) )    : 'regular_prices',
			'round_function'          => isset( $_POST['alg_wc_msrp_bpc_round_function'] )          ? sanitize_text_field( wp_unslash( $_POST['alg_wc_msrp_bpc_round_function'] ) ) : 'none',
			'round_coef'              => isset( $_POST['alg_wc_msrp_bpc_round_coef'] )              ? floatval( $_POST['alg_wc_msrp_bpc_round_coef'] )                              : 0.05,
			'pretty_prices_threshold' => isset( $_POST['alg_wc_msrp_bpc_pretty_prices_threshold'] ) ? floatval( $_POST['alg_wc_msrp_bpc_pretty_prices_threshold'] )                 : 0,
			'only_empty'              => isset( $_POST['alg_wc_msrp_bpc_only_empty'] ),
			'is_preview'              => isset( $_POST['alg_wc_msrp_bpc_preview_prices'] ),
			'is_change'               => isset( $_POST['alg_wc_msrp_bpc_change_prices'] ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Tags allowed in the options of a list.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function get_allowed_options_html() {
		return array( 'option' => array( 'value' => true, 'selected' => true ) );
	}

	/**
	 * get_terms_options.
	 *
	 * @version 1.7.0
	 * @since   1.7.0
	 */
	function get_terms_options( $taxonomy, $terms ) {
		$terms_html = '';

		$terms_html .= '<option value="any"'  . selected( 'any', $terms, false )  . '>' .
			__( 'Any', 'msrp-for-woocommerce' ) .
		'</option>';

		global $wp_version;
		$product_terms = (
			version_compare( $wp_version, '4.5.0', '<' ) ?
			get_terms( $taxonomy, array( 'orderby' => 'name', 'hide_empty' => 0 ) ) : // phpcs:ignore WordPress.WP.DeprecatedParameters.Get_termsParam2Found
			get_terms( array( 'taxonomy' => $taxonomy, 'orderby' => 'name', 'hide_empty' => 0 ) )
		);

		if (
			! empty( $product_terms ) &&
			! is_wp_error( $product_terms )
		) {
			foreach ( $product_terms as $product_term ) {
				$terms_html .= '<option value="' . esc_attr( $product_term->slug ) . '"' . selected( $product_term->slug, $terms, false ) . '>' .
					esc_html( $product_term->name ) .
				'</option>';
			}
		}

		$terms_html .= '<option value="none"' . selected( 'none', $terms, false ) . '>' .
			__( 'None', 'msrp-for-woocommerce' ) .
		'</option>';

		return $terms_html;
	}

}

endif;

return new Alg_WC_MSRP_Bulk_Price_Converter_Tool();
