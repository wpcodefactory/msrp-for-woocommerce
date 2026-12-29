<?php
/**
 * MSRP for WooCommerce - Core Class
 *
 * @version 2.1.0
 * @since   1.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_MSRP_Core' ) ) :

class Alg_WC_MSRP_Core {

	/**
	 * Plugin options.
	 *
	 * @version 1.8.0
	 * @since   1.8.0
	 */
	public $options = array();

	/**
	 * User role check.
	 *
	 * @version 1.8.0
	 * @since   1.8.0
	 */
	public $user_role_check;

	/**
	 * Visitor's country IP address.
	 *
	 * @version 1.8.0
	 * @since   1.8.0
	 */
	public $visitors_country_by_ip;

	/**
	 * saved_get_variable_msrp.
	 *
	 * @version 1.8.0
	 * @since   1.8.0
	 */
	public $saved_get_variable_msrp;

	/**
	 * Is the MSRP column of the admin products list being printed?
	 *
	 * @since 2.2.1
	 */
	public $is_products_list = false;

	/**
	 * Constructor.
	 *
	 * @version 2.1.0
	 * @since   1.0.0
	 *
	 * @todo    (dev) recheck if `woocommerce_delete_product_transients` should be hooked in admin only?
	 * @todo    (dev) split file into `...admin.php` and `...core.php`
	 * @todo    (dev) split settings into separate settings sections
	 * @todo    (feature) option to add custom filters in "Apply price filter"
	 * @todo    (feature) grouped products
	 * @todo    (feature) option to change `_alg_msrp` meta key
	 * @todo    (feature) REST API
	 * @todo    (feature) composite products
	 * @todo    (feature) MSRP per user role (i.e., same as per country / currency)
	 */
	function __construct() {
		if ( 'yes' === get_option( 'alg_wc_msrp_plugin_enabled', 'yes' ) ) {

			// Init options
			$this->init_options();

			// Init hooks
			$this->init_hooks();

			// Core
			if ( is_admin() ) {

				// MSRP input on admin product page (simple product)
				add_action( 'woocommerce_product_options_pricing', array( $this, 'add_msrp_input' ) );
				add_action( 'save_post_product',                   array( $this, 'save_msrp_input' ), PHP_INT_MAX, 2 );

				// MSRP input on admin product page (variable product)
				add_action( 'woocommerce_variation_options_pricing',            array( $this, 'add_msrp_input_variation' ), 10, 3 );
				add_action( 'woocommerce_save_product_variation',               array( $this, 'save_msrp_input_variation' ), PHP_INT_MAX, 2 );
				add_action( 'woocommerce_product_options_general_product_data', array( $this, 'add_msrp_input_variable' ), PHP_INT_MAX );

				// Products columns
				if ( $this->options['do_add_admin_products_column'] ) {
					add_action( 'admin_print_styles-edit.php', array( $this, 'products_column_style' ) );
					add_filter( 'manage_edit-product_columns',        array( $this, 'add_product_columns' ),    PHP_INT_MAX );
					add_action( 'manage_product_posts_custom_column', array( $this, 'render_product_columns' ), PHP_INT_MAX );
				}

				// Quick and bulk edit
				if (
					$this->options['do_add_admin_quick_edit'] ||
					$this->options['do_add_admin_bulk_edit']
				) {
					if ( $this->options['do_add_admin_quick_edit'] ) {
						add_action(
							'woocommerce_product_quick_edit_' . $this->options['admin_quick_bulk_edit_position'],
							array( $this, 'add_bulk_and_quick_edit_fields' ),
							PHP_INT_MAX
						);
					}
					if ( $this->options['do_add_admin_bulk_edit'] ) {
						add_action(
							'woocommerce_product_bulk_edit_'  . $this->options['admin_quick_bulk_edit_position'],
							array( $this, 'add_bulk_and_quick_edit_fields' ),
							PHP_INT_MAX
						);
					}
					add_action(
						'woocommerce_product_bulk_and_quick_edit',
						array( $this, 'save_bulk_and_quick_edit_fields' ),
						PHP_INT_MAX,
						2
					);
				}

			} else {

				// Hide regular price for products on sale
				if ( $this->options['hide_regular_price_for_sale_products'] ) {
					add_filter(
						'woocommerce_get_price_html',
						array( $this, 'hide_regular_price_for_sale_products' ),
						9,
						2
					);
				}

				// Cart total savings
				if (
					$this->options['cart_total_savings_enabled'] &&
					! empty( $this->options['cart_total_savings_positions'] )
				) {
					foreach ( $this->options['cart_total_savings_positions'] as $position ) {
						add_action( $position, array( $this, 'display_totals_in_cart' ), PHP_INT_MAX );
					}
				}

			}

			// Transients
			if ( 'in_transients' === $this->options['variable_optimization'] ) {
				foreach ( array( 'added', 'updated', 'deleted' ) as $action ) {
					add_action( "{$action}_post_meta", array( $this, 'delete_msrp_transients_on_change' ), 10, 3 );
				}
				add_action(
					'woocommerce_delete_product_transients',
					array( $this, 'delete_product_transient_variable' ),
					PHP_INT_MAX
				);
			}

		}
	}

	/**
	 * init_options.
	 *
	 * @version 2.1.0
	 * @since   1.1.0
	 *
	 * @todo    (dev) load only required options on back/front end?
	 */
	function init_options() {

		// General
		$this->options['is_wc_version_below_3_0_0']        = version_compare( get_option( 'woocommerce_version', null ), '3.0.0', '<' );
		$this->options['do_hide_msrp_for_empty_price']     = ( 'yes' === get_option( 'alg_wc_msrp_advanced_hide_for_empty_price', 'no' ) );
		$this->options['do_add_admin_products_column']     = ( 'yes' === get_option( 'alg_wc_msrp_admin_add_products_column', 'no' ) );
		$this->options['do_add_admin_quick_edit']          = ( 'yes' === get_option( 'alg_wc_msrp_admin_add_quick_edit', 'no' ) );
		$this->options['do_add_admin_bulk_edit']           = ( 'yes' === get_option( 'alg_wc_msrp_admin_add_bulk_edit', 'no' ) );
		$this->options['admin_quick_bulk_edit_position']   = get_option( 'alg_wc_msrp_admin_quick_bulk_edit_position', 'end' );

		// MSRP by country
		$this->options['is_msrp_by_country_enabled']    = ( 'yes' === apply_filters( 'alg_wc_msrp_by_country', 'no' ) );
		$this->options['msrp_countries']                = ( $this->options['is_msrp_by_country_enabled'] ? get_option( 'alg_wc_msrp_countries', '' ) : '' );
		if ( ! empty( $this->options['msrp_countries'] ) ) {
			$this->options['msrp_countries_currencies'] = get_option( 'alg_wc_msrp_countries_currencies', '' );
			$this->options['default_wc_country']        = get_option( 'woocommerce_default_country' );
		}

		// MSRP by currency
		$this->options['is_msrp_by_currency_enabled'] = ( 'yes' === apply_filters( 'alg_wc_msrp_by_currency', 'no' ) );
		$this->options['msrp_currencies']             = ( $this->options['is_msrp_by_currency_enabled'] ? get_option( 'alg_wc_msrp_currencies', '' ) : '' );

		// Apply filter
		$this->options['is_msrp_apply_price_filter_enabled'] = ( 'yes' === get_option( 'alg_wc_msrp_apply_price_filter', 'no' ) );
		if ( $this->options['is_msrp_apply_price_filter_enabled'] ) {
			$this->options['wc_price_filter']                = ( $this->options['is_wc_version_below_3_0_0'] ? 'woocommerce_get_price' : 'woocommerce_product_get_price' );
		}

		// Label and careful display
		$this->options['label']            = trim( (string) get_option( 'alg_wc_msrp_label', '' ) );
		$this->options['careful_display']  = ( 'yes' === get_option( 'alg_wc_msrp_careful_display', 'no' ) );
		$this->options['careful_text']     = trim( (string) get_option( 'alg_wc_msrp_careful_text', '' ) );
		$this->options['improved_rules']   = ( 'yes' === get_option( 'alg_wc_msrp_improved_rules', 'no' ) );
		$this->options['display_in_blocks'] = ( 'yes' === get_option( 'alg_wc_msrp_display_on_cart_blocks', 'no' ) );

		// Display
		$template = '<div class="price"><label for="alg_wc_msrp">MSRP</label>: <span id="alg_wc_msrp"><del>%msrp%</del>%you_save%</span></div>';
		$sections = array( 'single', 'archives', 'cart' );
		foreach ( $sections as $section_id ) {
			$option_id   = 'alg_wc_msrp_display_on_' . $section_id;
			$text_format = get_option( $option_id . '_text_format', 'del' );
			if ( '' === $text_format ) {
				$template = '<div class="price"><label for="alg_wc_msrp">MSRP</label>: <span id="alg_wc_msrp">%msrp%%you_save%</span></div>';
			}else{
				$template = '<div class="price"><label for="alg_wc_msrp">MSRP</label>: <span id="alg_wc_msrp"><' . $text_format . '>%msrp%</' . $text_format . '>%you_save%</span></div>';
			}
			$this->options['msrp_display'][ $section_id ]['display']          = get_option( $option_id, 'show' );
			$this->options['msrp_display'][ $section_id ]['position']         = get_option( $option_id . '_position', 'after_price' );
			$this->options['msrp_display'][ $section_id ]['template']         = apply_filters( 'alg_wc_msrp_template', $template, $section_id );
			$this->options['msrp_display'][ $section_id ]['template_msrp_no_defined']  = apply_filters( 'alg_wc_msrp_template_msrp_no_defined', '', $section_id );
			$this->options['msrp_display'][ $section_id ]['you_save']         = get_option( $option_id . '_you_save',         ' (%you_save_raw%)' );
			$this->options['msrp_display'][ $section_id ]['you_save_percent'] = get_option( $option_id . '_you_save_percent', ' (%you_save_percent_raw% %)' );
			$this->options['msrp_display'][ $section_id ]['you_save_round']   = get_option( $option_id . '_you_save_percent_round', 0 );

			// Careful display
			if ( $this->options['careful_display'] ) {
				$this->options['msrp_display'][ $section_id ]['you_save']         = '';
				$this->options['msrp_display'][ $section_id ]['you_save_percent'] = '';
			}
		}

		// Cart total savings
		$this->options['cart_total_savings_enabled']   = ( 'yes' === apply_filters( 'alg_wc_msrp_cart_total_savings', 'no' ) );
		$this->options['cart_total_savings_positions'] = get_option( 'alg_wc_msrp_display_cart_total_savings_positions', array() );
		$this->options['cart_total_savings_template']  = get_option( 'alg_wc_msrp_display_cart_total_savings_template',
			'<div class="price"><label for="alg_wc_msrp_total_savings">You save</label>: <span id="alg_wc_msrp_total_savings">%total_savings%</span></div>' );

		// Optimization type
		$this->options['variable_optimization'] = get_option( 'alg_wc_msrp_variable_optimization', 'none' );

		// Hide regular price for products on sale
		$this->options['hide_regular_price_for_sale_products'] = ( 'yes' === get_option( 'alg_wc_msrp_hide_regular_price_for_sale_products', 'no' ) );

		// Custom range format
		$this->options['custom_range_format_enabled'] = ( 'yes' === get_option( 'alg_wc_msrp_custom_range_format_enabled', 'no' ) );
	}

	/**
	 * init_hooks.
	 *
	 * @version 1.8.1
	 * @since   1.8.1
	 */
	function init_hooks() {
		if ( ! is_admin() || wp_doing_ajax() ) {
			// Display
			add_filter( 'woocommerce_get_price_html', array( $this, 'display' ), PHP_INT_MAX, 2 );

			// Cart display
			add_filter( 'woocommerce_cart_item_price', array( $this, 'display_in_cart' ), PHP_INT_MAX, 3 );

			// Cart and Checkout blocks
			add_filter( 'woocommerce_get_item_data', array( $this, 'display_in_blocks' ), PHP_INT_MAX, 2 );

			// WPML shortcode
			add_shortcode( 'alg_wc_msrp_wpml', array( $this, 'alg_wc_msrp_wpml' ) );

			// MSRP shortcode
			add_shortcode( 'alg_wc_msrp', array( $this, 'msrp_shortcode' ) );
		}
	}

	/**
	 * Get the name of the MSRP, as customers see it.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 *
	 * @return  string
	 */
	function get_label() {
		return ( '' !== $this->options['label'] ? $this->options['label'] : __( 'MSRP', 'msrp-for-woocommerce' ) );
	}

	/**
	 * Put the label into a template.
	 *
	 * Templates say "MSRP" in the label tag. It changes only if the merchant has set another label.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function add_label( $template ) {
		if ( '' !== $this->options['label'] ) {
			$template = str_replace(
				'<label for="alg_wc_msrp">MSRP</label>',
				'<label for="alg_wc_msrp">' . esc_html( $this->options['label'] ) . '</label>',
				$template
			);
		}
		return str_replace( '%label%', esc_html( $this->get_label() ), $template );
	}

	/**
	 * Get the final template of a section.
	 *
	 * The label and the explanation are added here, not in `init_options()`, because translations are not loaded there yet.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function get_template( $section_id ) {
		$template = $this->add_label( do_shortcode( $this->options['msrp_display'][ $section_id ]['template'] ) );
		return ( $this->options['careful_display'] ? $this->get_careful_template( $template ) : $template );
	}

	/**
	 * Get the text that explains the MSRP in the careful display.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function get_careful_text() {
		return ( '' !== $this->options['careful_text'] ? $this->options['careful_text'] : __( 'Price suggested by the manufacturer', 'msrp-for-woocommerce' ) );
	}

	/**
	 * Careful display: no strike-through, and a short explanation next to the MSRP.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function get_careful_template( $template ) {
		$template = preg_replace( '#</?(del|s|strike)(\s[^>]*)?>#i', '', $template );
		return str_replace( '%msrp%', '%msrp% <small class="alg-wc-msrp-note">' . esc_html( $this->get_careful_text() ) . '</small>', $template );
	}

	/**
	 * is_msrp_set_for_product.
	 *
	 * @version 1.3.6
	 * @since   1.3.6
	 */
	function is_msrp_set_for_product( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$msrp = $this->get_variable_msrp( $product );
			return ( ! empty( $msrp ) );
		} else {
			$msrp = $this->get_msrp( $this->get_product_id( $product ) );
			return ( ! empty( $msrp['msrp'] ) );
		}
	}

	/**
	 * get_admin_field_label.
	 *
	 * @version 2.1.0
	 * @since   2.0.0
	 */
	function get_admin_field_label( $currency = '', $country_code = '' ) {
		$label = get_option( 'alg_wc_msrp_admin_field_label', '' );

		if ( '' === $label ) {
			$label = $this->get_label();
		}
		return (
			$label .
			( '' !== $country_code ? ' [' . $country_code . ']' : '' ) .
			' (' . $this->get_full_woocommerce_currency_symbol( $currency ) . ')'
		);
	}

	/**
	 * hide_regular_price_for_sale_products.
	 *
	 * @version 1.3.6
	 * @since   1.3.6
	 *
	 * @todo    (fix) "Sale" tag is still displayed: maybe use `woocommerce_product_is_on_sale` filter to hide it (optionally)
	 * @todo    (dev) add custom template (i.e., `'%sale_price%'`) (#13210)
	 */
	function hide_regular_price_for_sale_products( $price, $product ) {
		if (
			$product->is_on_sale() &&
			$this->is_msrp_set_for_product( $product )
		) {
			if ( $product->is_type( 'variable' ) ) {
				// Variable products
				$prices = $product->get_variation_prices( true );
				if ( ! empty( $prices['price'] ) ) {
					$min_price     = current( $prices['price'] );
					$max_price     = end( $prices['price'] );
					$min_reg_price = current( $prices['regular_price'] );
					$max_reg_price = end( $prices['regular_price'] );
					if ( $min_price === $max_price && $min_reg_price === $max_reg_price ) {
						return wc_price( $min_price ) . $product->get_price_suffix();
					}
				}
			} elseif ( ! $product->is_type( 'grouped' ) ) {
				// Simple etc. products (i.e., all except grouped)
				return wc_price( wc_get_price_to_display( $product ) ) . $product->get_price_suffix();
			}
		}
		// No changes
		return $price;
	}

	/**
	 * display_in_cart.
	 *
	 * @version 1.3.0
	 * @since   1.3.0
	 *
	 * @todo    (feature) add option enable/disable info in mini-cart and cart separately
	 * @todo    (feature) add option to use `woocommerce_cart_item_name` instead of `woocommerce_cart_item_price`
	 */
	function display_in_cart( $price_html, $cart_item, $cart_item_key ) {
		return $this->display( $price_html, $cart_item['data'], 'cart' );
	}

	/**
	 * display_totals_in_cart.
	 *
	 * @version 2.0.0
	 * @since   1.3.0
	 *
	 * @todo    (dev) handle multicurrency (`$msrp_data['currency']`)
	 * @todo    (feature) add option to customize "position" priority
	 */
	function display_totals_in_cart() {
		if ( isset( WC()->cart ) && ! $this->options['careful_display'] ) {
			$savings = ( $this->options['improved_rules'] ? -$this->get_cart_savings() : 0 );
			foreach ( ( $this->options['improved_rules'] ? array() : WC()->cart->get_cart() ) as $cart_item_key => $cart_item ) {
				$msrp_data = $this->get_msrp(
					! empty( $cart_item['variation_id'] ) ?
					$cart_item['variation_id'] :
					$cart_item['product_id']
				);
				if ( ! empty( $msrp_data['msrp'] ) && $this->is_shop_currency( $msrp_data['currency'] ) ) {
					$savings += (
						( $cart_item['data']->get_price() - $msrp_data['msrp'] ) *
						$cart_item['quantity']
					);
				}
			}
			if ( ! empty( $savings ) ) {
				echo wp_kses_post(
					str_replace(
						'%total_savings%',
						wc_price( -$savings ),
						do_shortcode( $this->options['cart_total_savings_template'] )
					)
				);
			}
		}
	}

	/**
	 * Get MSRP, price and savings of a cart item, as they are displayed in the cart.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 *
	 * @return  array|false
	 */
	function get_cart_item_msrp( $cart_item ) {
		$product = ( $cart_item['data'] ?? false );
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		$data = $this->get_msrp( $product->get_id() );
		if ( empty( $data['msrp'] ) ) {
			return false;
		}
		$price         = $product->get_price();
		$args          = array( 'qty' => 1, 'display_context' => 'cart' );
		$msrp          = (float) wc_get_price_to_display( $product, array_merge( $args, array( 'price' => $data['msrp'] ) ) );
		$price         = (float) wc_get_price_to_display( $product, array_merge( $args, array( 'price' => ( is_numeric( $price ) ? $price : 0 ) ) ) );
		return array(
			'msrp'     => $msrp,
			'price'    => $price,
			'currency' => $data['currency'],
			'savings'  => ( $this->is_shop_currency( $data['currency'] ) ? max( 0, $msrp - $price ) : 0 ),
		);
	}

	/**
	 * Check if an MSRP is in the currency of the prices. Otherwise there is no way to know the savings.
	 *
	 * @version 2.2.1
	 * @since   2.2.1
	 */
	function is_shop_currency( $currency ) {
		return in_array( $currency, array( '', get_woocommerce_currency() ), true );
	}

	/**
	 * Get total savings of the cart. Products that cost more than their MSRP do not lower it.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 *
	 * @return  float
	 */
	function get_cart_savings() {
		$savings = 0;
		if ( isset( WC()->cart ) && ! $this->options['careful_display'] ) {
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$data     = $this->get_cart_item_msrp( $cart_item );
				$savings += ( $data ? $data['savings'] * $cart_item['quantity'] : 0 );
			}
		}
		return (float) $savings;
	}

	/**
	 * Show the MSRP in the Cart, Checkout and Mini-Cart blocks.
	 *
	 * The classic cart uses the same filter, but shows the MSRP next to the price: see `display_in_cart()`.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function display_in_blocks( $item_data, $cart_item ) {
		$settings = $this->options['msrp_display']['cart'];
		if (
			! $this->options['display_in_blocks'] ||
			'hide' === $settings['display'] ||
			! $this->is_store_api_call()
		) {
			return $item_data;
		}
		$data = $this->get_cart_item_msrp( $cart_item );
		if (
			! $data ||
			( 'show_if_higher' === $settings['display'] && $data['msrp'] <= $data['price'] ) ||
			( 'show_if_diff' === $settings['display'] && $data['msrp'] === $data['price'] )
		) {
			return $item_data;
		}
		$item_data[] = array(
			'key'   => $this->get_label(),
			'value' => $this->get_plain_price( $data['msrp'], $data['currency'] ) . ( $this->options['careful_display'] ? ' (' . $this->get_careful_text() . ')' : '' ),
		);
		if ( $data['savings'] > 0 && ! $this->options['careful_display'] ) {
			$item_data[] = array(
				'key'   => __( 'You save', 'msrp-for-woocommerce' ),
				'value' => $this->get_plain_price( $data['savings'], $data['currency'] ),
			);
		}
		return $item_data;
	}

	/**
	 * Is WooCommerce preparing cart items for the blocks? The page itself may ask for them too, not only a REST request.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function is_store_api_call() {
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 10 ) as $call ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
			if ( isset( $call['class'] ) && false !== strpos( $call['class'], 'StoreApi' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Get price as plain text.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function get_plain_price( $price, $currency = '' ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $price, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Shortcode: [alg_wc_msrp id="123" show="full|msrp|you_save|you_save_percent"].
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function msrp_shortcode( $atts ) {
		static $is_running = false;
		if ( $is_running ) {
			return ''; // The shortcode is used in the template.
		}
		$atts    = shortcode_atts( array( 'id' => 0, 'show' => 'full' ), $atts, 'alg_wc_msrp' );
		$product = wc_get_product( absint( $atts['id'] ) ? absint( $atts['id'] ) : get_the_ID() );
		if ( ! $product || ( 'publish' !== $product->get_status() && ! current_user_can( 'read_post', $product->get_id() ) ) ) {
			return '';
		}

		// Use the settings of the product page, but show the MSRP in place of the price and only the requested part.
		$is_running = true;
		$settings   = $this->options['msrp_display']['single'];
		$parts      = array( 'msrp' => '%msrp%', 'you_save' => '%you_save%', 'you_save_percent' => '%you_save_percent%' );
		if ( isset( $parts[ $atts['show'] ] ) ) {
			$this->options['msrp_display']['single']['template']                 = $parts[ $atts['show'] ];
			$this->options['msrp_display']['single']['template_msrp_no_defined'] = '';
		}
		if ( 'hide' === $settings['display'] ) {
			$this->options['msrp_display']['single']['display'] = 'show';
		}
		$this->options['msrp_display']['single']['position'] = 'instead_of_price';
		$no_msrp = ( '' === $product->get_price() ? '' : '<!-- no MSRP -->' );
		$html    = $this->display( $no_msrp, $product, 'single' );
		$this->options['msrp_display']['single'] = $settings;
		$is_running = false;

		return ( $no_msrp === $html ? '' : wp_kses_post( trim( $html ) ) );
	}

	/**
	 * add_bulk_and_quick_edit_fields.
	 *
	 * @version 2.0.0
	 * @since   1.2.0
	 *
	 * @todo    (dev) recheck variable products
	 * @todo    (dev) reposition this (to the `price_fields` section)?
	 * @todo    (dev) actual value (instead of "No change" placeholder) (probably need to add value to `woocommerce_inline_`)?
	 * @todo    (feature) add `_alg_msrp_by_country` and `_alg_msrp_by_currency`
	 */
	function add_bulk_and_quick_edit_fields() {
		$current_filter = current_filter();
		if (
			'end' === $this->options['admin_quick_bulk_edit_position'] &&
			'woocommerce_product_quick_edit_end' === $current_filter
		) {
			echo '<br class="clear" />';
		}
		?><label>
			<span class="title"><?php echo esc_html( $this->get_label() ); ?></span>
			<span class="input-text-wrap">
				<input type="text" name="_alg_msrp" class="text wc_input_price" placeholder="<?php esc_attr_e( '- No change -', 'msrp-for-woocommerce' ); ?>" value="">
			</span>
		</label><?php
		if (
			'start' === $this->options['admin_quick_bulk_edit_position'] &&
			'woocommerce_product_quick_edit_start' === $current_filter
		) {
			echo '<br class="clear" />';
		}
	}

	/**
	 * save_bulk_and_quick_edit_fields.
	 *
	 * @version 2.0.0
	 * @since   1.2.0
	 */
	function save_bulk_and_quick_edit_fields( $post_id, $post ) {

		// If this is an autosave, our form has not been submitted, so we don't want to do anything
		if (
			defined( 'DOING_AUTOSAVE' ) &&
			DOING_AUTOSAVE
		) {
			return $post_id;
		}

		// Don't save revisions and autosaves
		if (
			wp_is_post_revision( $post_id ) ||
			wp_is_post_autosave( $post_id ) ||
			'product' !== $post->post_type ||
			! current_user_can( 'edit_post', $post_id )
		) {
			return $post_id;
		}

		// Check nonce
		if (
			! isset( $_REQUEST['woocommerce_quick_edit_nonce'] ) ||
			! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_REQUEST['woocommerce_quick_edit_nonce'] ) ),
				'woocommerce_quick_edit_nonce'
			)
		) {
			return $post_id;
		}

		// Check bulk or quick edit
		if ( ! empty( $_REQUEST['woocommerce_quick_edit'] ) ) {
			if ( ! $this->options['do_add_admin_quick_edit'] ) {
				return $post_id;
			}
		} else {
			if ( ! $this->options['do_add_admin_bulk_edit'] ) {
				return $post_id;
			}
		}

		// Save
		if (
			isset( $_REQUEST['_alg_msrp'] ) &&
			'' !== $_REQUEST['_alg_msrp']
		) {
			update_post_meta(
				$post_id,
				'_alg_msrp',
				sanitize_text_field( wp_unslash( $_REQUEST['_alg_msrp'] ) )
			);
			$this->delete_msrp_transients( $post_id );
		}

		return $post_id;
	}

	/**
	 * add_product_columns.
	 *
	 * @version 1.1.0
	 * @since   1.1.0
	 */
	function add_product_columns( $columns ) {
		$_columns = array();
		foreach ( $columns as $column_key => $column_title ) {
			$_columns[ $column_key ] = $column_title;
			if ( 'price' === $column_key ) {
				$_columns['msrp'] = esc_html( $this->get_label() );
			}
		}
		return $_columns;
	}

	/**
	 * Width of the MSRP column.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function products_column_style() {
		if ( 'product' === ( get_current_screen()->post_type ?? '' ) ) {
			echo '<style>.post-type-product .wp-list-table .column-msrp{width:10ch;}</style>';
		}
	}

	/**
	 * render_product_columns.
	 *
	 * @version 2.0.0
	 * @since   1.1.0
	 */
	function render_product_columns( $column ) {
		if ( 'msrp' === $column ) {
			$product_id = get_the_ID();
			$product    = wc_get_product( $product_id );

			// "Required user role(s)" is for customers only
			$this->is_products_list = true;

			if ( $product->is_type( 'variable' ) ) {
				echo wp_kses_post( $this->get_variable_msrp( $product ) );
			} else {
				$msrp_data = $this->get_msrp( $product_id );
				if ( '' != $msrp_data['msrp'] ) {
					echo wp_kses_post(
						wc_price(
							$msrp_data['msrp'],
							array( 'currency' => $msrp_data['currency'] )
						)
					);
				}
			}

			$this->is_products_list = false;
		}
	}

	/**
	 * alg_wc_msrp_wpml.
	 *
	 * @version 2.1.0
	 * @since   1.1.0
	 */
	function alg_wc_msrp_wpml( $atts, $content = '' ) {
		$atts = shortcode_atts( array(
			'lang'     => '',
			'not_lang' => '',
		), $atts, 'alg_wc_msrp_wpml' );
		// Check if language is ok (lang in ...)
		if ( '' != $atts['lang'] ) {
			if ( ! defined( 'ICL_LANGUAGE_CODE' ) ) {
				return '';
			}
			if ( ! in_array( ICL_LANGUAGE_CODE, array_map( 'trim', explode( ',', $atts['lang'] ) ) ) ) {
				return '';
			}
		}
		// Check if language is ok (lang not in...)
		if ( '' != $atts['not_lang'] ) {
			if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
				if ( in_array( ICL_LANGUAGE_CODE, array_map( 'trim', explode( ',', $atts['not_lang'] ) ) ) ) {
					return '';
				}
			}
		}
		return wp_kses_post( $content );
	}

	/**
	 * add_msrp_input_variation.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 */
	function add_msrp_input_variation( $loop, $variation_data, $variation ) {

		// MSRP
		woocommerce_wp_text_input( array(
			'id'            => "variable_alg_msrp_{$loop}",
			'name'          => "variable_alg_msrp[{$loop}]",
			'value'         => wc_format_localized_price( $variation_data['_alg_msrp'][0] ?? '' ),
			'label'         => $this->get_admin_field_label(),
			'data_type'     => 'price',
			'wrapper_class' => 'form-row form-row-full',
		) );

		// MSRP by country
		if ( ! empty( $this->options['msrp_countries'] ) ) {
			$values = (
				(
					isset( $variation_data['_alg_msrp_by_country'][0] ) &&
					is_serialized( $variation_data['_alg_msrp_by_country'][0] )
				) ?
				unserialize( $variation_data['_alg_msrp_by_country'][0] ) :
				array()
			);
			foreach ( $this->options['msrp_countries'] as $country_code ) {
				$currency = ( $this->options['msrp_countries_currencies'][ $country_code ] ?? '' );
				$value    = ( $values[ $country_code ] ?? '' );
				woocommerce_wp_text_input( array(
					'id'            => "variable_alg_msrp_by_country_{$loop}_{$country_code}",
					'name'          => "variable_alg_msrp_by_country[{$loop}][{$country_code}]",
					'value'         => wc_format_localized_price( $value ),
					'label'         => $this->get_admin_field_label( $currency, $country_code ),
					'data_type'     => 'price',
					'wrapper_class' => 'form-row form-row-full',
				) );
			}
		}

		// MSRP by currency
		if ( ! empty( $this->options['msrp_currencies'] ) ) {
			$values = (
				(
					isset( $variation_data['_alg_msrp_by_currency'][0] ) &&
					is_serialized( $variation_data['_alg_msrp_by_currency'][0] )
				) ?
				unserialize( $variation_data['_alg_msrp_by_currency'][0] ) :
				array()
			);
			foreach ( $this->options['msrp_currencies'] as $currency ) {
				$value = ( $values[ $currency ] ?? '' );
				woocommerce_wp_text_input( array(
					'id'            => "variable_alg_msrp_by_currency_{$loop}_{$currency}",
					'name'          => "variable_alg_msrp_by_currency[{$loop}][{$currency}]",
					'value'         => wc_format_localized_price( $value ),
					'label'         => $this->get_admin_field_label( $currency ),
					'data_type'     => 'price',
					'wrapper_class' => 'form-row form-row-full',
				) );
			}
		}

		// Pro version
		do_action( 'alg_wc_msrp_after_input', $variation->ID, $loop );

		// Nonce
		wp_nonce_field(
			"alg_wc_msrp_variation_{$loop}_nonce",
			"_alg_wc_msrp_variation_{$loop}_nonce"
		);

	}

	/**
	 * save_msrp_input_variation.
	 *
	 * @version 2.1.0
	 * @since   1.0.0
	 */
	function save_msrp_input_variation( $variation_id, $i ) {
		if ( isset( $_POST['variable_alg_msrp'][ $i ] ) ) {

			// Check nonce
			if (
				! isset( $_REQUEST[ "_alg_wc_msrp_variation_{$i}_nonce" ] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_REQUEST[ "_alg_wc_msrp_variation_{$i}_nonce" ] ) ),
					"alg_wc_msrp_variation_{$i}_nonce"
				)
			) {
				wp_die( esc_html__( 'Action failed. Please refresh the page and retry.', 'msrp-for-woocommerce' ) );
			}

			// Update MSRP
			update_post_meta(
				$variation_id,
				'_alg_msrp',
				sanitize_text_field( wp_unslash( $_POST['variable_alg_msrp'][ $i ] ) )
			);

			// Update MSRP by country
			if ( isset( $_POST['variable_alg_msrp_by_country'][ $i ] ) ) {
				update_post_meta(
					$variation_id,
					'_alg_msrp_by_country',
					wc_clean( wp_unslash( $_POST['variable_alg_msrp_by_country'][ $i ] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				);
			}

			// Update MSRP by currency
			if ( isset( $_POST['variable_alg_msrp_by_currency'][ $i ] ) ) {
				update_post_meta(
					$variation_id,
					'_alg_msrp_by_currency',
					wc_clean( wp_unslash( $_POST['variable_alg_msrp_by_currency'][ $i ] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				);
			}

			// Pro version
			do_action( 'alg_wc_msrp_save_input', $variation_id, $i );

			$this->delete_msrp_transients( $variation_id );

		}
	}

	/**
	 * add_msrp_input_variable.
	 *
	 * @version 1.1.2
	 * @since   1.1.0
	 */
	function add_msrp_input_variable() {
		if (
			( $product = wc_get_product() ) &&
			$product->is_type( 'variable' )
		) {
			echo '<div class="options_group show_if_variable">';
			$this->output_msrp_input();
			echo '</div>';
		}
	}

	/**
	 * add_msrp_input.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 *
	 * @todo    (dev) rethink `$product_id`?
	 */
	function add_msrp_input() {
		if (
			( $product = wc_get_product() ) &&
			$product->is_type( 'variable' )
		) {
			return; // The field of variable products is in its own group: see `add_msrp_input_variable()`.
		}
		$this->output_msrp_input();
	}

	/**
	 * output_msrp_input.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function output_msrp_input() {
		$product_id = get_the_ID();

		// MSRP
		woocommerce_wp_text_input( array(
			'id'          => '_alg_msrp',
			'value'       => get_post_meta( $product_id, '_' . 'alg_msrp', true ),
			'data_type'   => 'price',
			'label'       => $this->get_admin_field_label(),
			'description' => $this->get_msrp_warning( $product_id ),
		) );

		// MSRP by country
		if ( ! empty( $this->options['msrp_countries'] ) ) {
			$values = get_post_meta( $product_id, '_alg_msrp_by_country', true );
			foreach ( $this->options['msrp_countries'] as $country_code ) {
				$currency = ( $this->options['msrp_countries_currencies'][ $country_code ] ?? '' );
				$value    = ( $values[ $country_code ] ?? '' );
				woocommerce_wp_text_input( array(
					'id'          => '_alg_msrp_by_country_' . $country_code,
					'name'        => '_alg_msrp_by_country[' . $country_code . ']',
					'value'       => $value,
					'data_type'   => 'price',
					'label'       => $this->get_admin_field_label( $currency, $country_code ),
				) );
			}
		}

		// MSRP by currency
		if ( ! empty( $this->options['msrp_currencies'] ) ) {
			$values = get_post_meta( $product_id, '_alg_msrp_by_currency', true );
			foreach ( $this->options['msrp_currencies'] as $currency ) {
				$value = ( $values[ $currency ] ?? '' );
				woocommerce_wp_text_input( array(
					'id'          => '_alg_msrp_by_currency_' . $currency,
					'name'        => '_alg_msrp_by_currency[' . $currency . ']',
					'value'       => $value,
					'data_type'   => 'price',
					'label'       => $this->get_admin_field_label( $currency ),
				) );
			}
		}

		// Pro version
		do_action( 'alg_wc_msrp_after_input', $product_id, null );

		// Nonce
		wp_nonce_field( 'alg_wc_msrp_nonce', '_alg_wc_msrp_nonce' );

	}

	/**
	 * Get a warning for a saved MSRP that is lower than the price.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function get_msrp_warning( $product_id ) {
		$product = wc_get_product( $product_id );
		$msrp    = str_replace( ',', '.', (string) get_post_meta( $product_id, '_alg_msrp', true ) );
		$price   = ( $product && ! $product->is_type( 'variable' ) ? $product->get_price( 'edit' ) : '' );
		return ( is_numeric( $msrp ) && $msrp > 0 && is_numeric( $price ) && $msrp < $price ?
			'<strong>' . esc_html__( 'This is lower than the price.', 'msrp-for-woocommerce' ) . '</strong>' :
			''
		);
	}

	/**
	 * Is the saved product another product than the one on the screen? Other plugins may save more products at once.
	 * Translations of the product (WPML, Polylang) still get the same MSRP.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function is_other_product( $post_id ) {
		$screen_id = ( isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $screen_id || $screen_id === (int) $post_id ) {
			return false;
		}
		if ( function_exists( 'pll_get_post_translations' ) ) {
			return ! in_array( (int) $post_id, array_map( 'intval', pll_get_post_translations( $screen_id ) ), true );
		}
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$group = apply_filters( 'wpml_element_trid', null, $screen_id, 'post_product' );
		return ( ! $group || (int) $group !== (int) apply_filters( 'wpml_element_trid', null, $post_id, 'post_product' ) );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/**
	 * save_msrp_input.
	 *
	 * @version 2.1.0
	 * @since   1.0.0
	 */
	function save_msrp_input( $post_id, $__post ) {
		if (
			isset( $_POST['_alg_msrp'] ) &&
			empty( $_REQUEST['woocommerce_quick_edit'] ) &&
			! $this->is_other_product( $post_id )
		) {

			// Check nonce
			if (
				! isset( $_REQUEST['_alg_wc_msrp_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_REQUEST['_alg_wc_msrp_nonce'] ) ),
					'alg_wc_msrp_nonce'
				)
			) {
				wp_die( esc_html__( 'Action failed. Please refresh the page and retry.', 'msrp-for-woocommerce' ) );
			}

			// Update MSRP
			update_post_meta(
				$post_id,
				'_alg_msrp',
				sanitize_text_field( wp_unslash( $_POST['_alg_msrp'] ) )
			);

			// Update MSRP by country
			if ( isset( $_POST['_alg_msrp_by_country'] ) ) {
				update_post_meta(
					$post_id,
					'_alg_msrp_by_country',
					wc_clean( wp_unslash( $_POST['_alg_msrp_by_country'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				);
			}

			// Update MSRP by currency
			if ( isset( $_POST['_alg_msrp_by_currency'] ) ) {
				update_post_meta(
					$post_id,
					'_alg_msrp_by_currency',
					wc_clean( wp_unslash( $_POST['_alg_msrp_by_currency'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				);
			}

			// Pro version
			do_action( 'alg_wc_msrp_save_input', $post_id, null );

			$this->delete_msrp_transients( $post_id );

		}
	}

	/**
	 * get_full_woocommerce_currency_symbol.
	 *
	 * @version 1.1.0
	 * @since   1.1.0
	 */
	function get_full_woocommerce_currency_symbol( $currency = '' ) {
		if ( ! $currency ) {
			$currency = get_woocommerce_currency();
		}
		return (
			( $symbol = get_woocommerce_currency_symbol( $currency ) ) != $currency ?
			$currency . $symbol :
			$currency
		);
	}

	/**
	 * get_product_id.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 */
	function get_product_id( $_product ) {
		if (
			! $_product ||
			! is_object( $_product )
		) {
			return 0;
		}
		return (
			$this->options['is_wc_version_below_3_0_0'] ?
			( $_product->variation_id ?? $_product->id ) :
			$_product->get_id()
		);
	}

	/**
	 * get_product_parent_id.
	 *
	 * @version 1.3.4
	 * @since   1.3.4
	 */
	function get_product_parent_id( $_product ) {
		if (
			! $_product ||
			! is_object( $_product )
		) {
			return 0;
		}
		return (
			$this->options['is_wc_version_below_3_0_0'] ?
			$_product->id :
			(
				$_product->is_type( 'variation' ) ?
				$_product->get_parent_id() :
				$_product->get_id()
			)
		);
	}

	/**
	 * get_visitors_country_by_ip.
	 *
	 * @version 2.0.0
	 * @since   1.1.0
	 */
	function get_visitors_country_by_ip() {
		if ( isset( $this->visitors_country_by_ip ) ) {
			return $this->visitors_country_by_ip;
		}

		// Get the country by IP
		$location = (
			class_exists( 'WC_Geolocation' ) ?
			WC_Geolocation::geolocate_ip() :
			array( 'country' => '' )
		);

		// Base fallback
		if ( empty( $location['country'] ) ) {
			$location = wc_format_country_state_string(
				apply_filters(
					'woocommerce_customer_default_location', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
					$this->options['default_wc_country']
				)
			);
		}

		$this->visitors_country_by_ip = ( $location['country'] ?? '' );
		return $this->visitors_country_by_ip;
	}

	/**
	 * get_post_or_parent_meta.
	 *
	 * With a key (a country or a currency), the parent is also used if the variation has no value for that key.
	 *
	 * @version 2.2.1
	 * @since   1.1.0
	 */
	function get_post_or_parent_meta( $product_id, $meta_key, $key = false ) {
		$msrp = get_post_meta( $product_id, $meta_key, true );
		if ( '' == $msrp || ( false !== $key && empty( $msrp[ $key ] ) ) ) {
			$product = wc_get_product( $product_id );
			$msrp    = ( $product ? get_post_meta( $product->get_parent_id(), $meta_key, true ) : '' );
		}
		return $msrp;
	}

	/**
	 * check_user_role.
	 *
	 * @version 1.3.9
	 * @since   1.3.3
	 */
	function check_user_role() {
		return $this->is_products_list || apply_filters( 'alg_wc_msrp_check_user_role', true, $this );
	}

	/**
	 * get_msrp.
	 *
	 * @version 1.3.7
	 * @since   1.1.0
	 *
	 * @todo    (dev) automatic currency conversion (i.e., exchange rates)
	 */
	function get_msrp( $product_id ) {
		if ( ! $this->check_user_role() ) {
			return array( 'msrp' => '', 'currency' => '' );
		}
		$msrp       = '';
		$currency   = '';
		if ( ! empty( $this->options['msrp_countries'] ) ) {
			$country_code     = $this->get_visitors_country_by_ip();
			$msrp_by_country  = $this->get_post_or_parent_meta( $product_id, '_alg_msrp_by_country', $country_code );
			if ( ! empty( $msrp_by_country[ $country_code ] ) ) { // If it is empty, the default MSRP is in the shop's currency.
				$currency   = ( isset( $this->options['msrp_countries_currencies'][ $country_code ] ) ? $this->options['msrp_countries_currencies'][ $country_code ] : '' );
				$msrp       = $msrp_by_country[ $country_code ];
			}
		}
		if (
			( '' == $msrp || 0 == $msrp ) &&
			! empty( $this->options['msrp_currencies'] )
		) {
			$currency_code    = get_woocommerce_currency();
			$msrp_by_currency = $this->get_post_or_parent_meta( $product_id, '_alg_msrp_by_currency', $currency_code );
			if ( ! empty( $msrp_by_currency[ $currency_code ] ) ) {
				$currency   = $currency_code;
				$msrp       = apply_filters( 'alg_wc_msrp_by_currency', $msrp_by_currency[ $currency ], $product_id, $currency );
			}
		}
		if ( '' == $msrp || 0 == $msrp ) {
			$msrp = apply_filters( 'alg_wc_msrp', $this->get_post_or_parent_meta( $product_id, '_alg_msrp' ), $product_id );
		}
		if ( $this->options['is_msrp_apply_price_filter_enabled'] ) {
			$msrp = apply_filters( $this->options['wc_price_filter'], $msrp, wc_get_product( $product_id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		}
		if ( ! empty( $msrp ) ) {
			$msrp = str_replace( ',', '.', $msrp );
			$msrp = floatval( $msrp );
		}
		return apply_filters(
			'alg_wc_get_msrp',
			array( 'msrp' => $msrp, 'currency' => $currency ),
			$product_id
		);
	}

	/**
	 * Format a price range for display.
	 *
	 * @version 2.1.0
	 * @since   1.1.0
	 *
	 * @param   string $from Price from.
	 * @param   string $to   Price to.
	 * @return  string
	 */
	function wc_format_price_range( $from, $to, $currency_from, $currency_to ) {
		$from = ( is_numeric( $from ) ? wc_price( $from, array( 'currency' => $currency_from ) ) : $from );
		$to   = ( is_numeric( $to )   ? wc_price( $to,   array( 'currency' => $currency_to ) )   : $to );
		return ( $this->options['custom_range_format_enabled'] ?
			str_replace(
				array( '%from%', '%to%' ),
				array( $from, $to ),
				/* Translators: %from%: Price. */
				get_option( 'alg_wc_msrp_custom_range_format', __( 'From %from%', 'msrp-for-woocommerce' ) )
			) :
			apply_filters(
				'woocommerce_format_price_range', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				sprintf(
					/* Translators: %1$s: Price from, %2$s: Price to. */
					_x( '%1$s &ndash; %2$s', 'Price range: from-to', 'msrp-for-woocommerce' ),
					$from,
					$to
				),
				$from,
				$to
			)
		);
	}

	/**
	 * Format a range for display.
	 *
	 * @version 2.1.0
	 * @since   1.1.0
	 *
	 * @param   string $from Value from.
	 * @param   string $to   Value to.
	 * @return  string
	 */
	function format_range( $from, $to ) {
		return ( $this->options['custom_range_format_enabled'] ?
			str_replace(
				array( '%from%', '%to%' ),
				array( $from, $to ),
				/* Translators: %from%: Price. */
				get_option( 'alg_wc_msrp_custom_range_format', __( 'From %from%', 'msrp-for-woocommerce' ) )
			) :
			sprintf( '%1$s &ndash; %2$s', $from, $to )
		);
	}

	/**
	 * sort_by_msrp.
	 *
	 * @version 1.1.0
	 * @since   1.1.0
	 */
	function sort_by_msrp( $a, $b ) {
		if ( $a['msrp'] == $b['msrp'] ) {
			return 0;
		}
		return ( $a['msrp'] < $b['msrp'] ) ? -1 : 1;
	}

	/**
	 * get_available_variations_ids.
	 *
	 * @version 1.3.3
	 * @since   1.3.3
	 *
	 * @see     `WC_Product_Variable::get_available_variations()`
	 *
	 * @todo    (dev) optionally return in `$child_id => $child_object` format?
	 */
	function get_available_variations_ids( $product ) {
		$available_variations_ids = array();

		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );

			// Hide out of stock variations if 'Hide out of stock items from the catalog' is checked.
			if (
				! $variation ||
				! $variation->exists() ||
				(
					'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) &&
					! $variation->is_in_stock()
				)
			) {
				continue;
			}

			// Filter 'woocommerce_hide_invisible_variations' to optionally hide invisible variations (disabled variations and variations with empty price).
			if (
				apply_filters(
					'woocommerce_hide_invisible_variations', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
					true,
					$product->get_id(),
					$variation
				) &&
				! $variation->variation_is_visible()
			) {
				continue;
			}

			$available_variations_ids[] = $child_id;
		}
		$available_variations_ids = array_values( array_filter( $available_variations_ids ) );

		return $available_variations_ids;
	}

	/**
	 * delete_product_transient_variable.
	 *
	 * @version 1.3.3
	 * @since   1.3.3
	 */
	function delete_product_transient_variable( $post_id ) {
		$you_save_round = 0;
		foreach ( array( 'msrp', 'you_save', 'you_save_percent' ) as $type ) {
			delete_transient( 'alg_wc_msrp_var_' . $type . '_' . $post_id );
		}
	}

	/**
	 * Delete saved values of a product after its MSRP has changed. For a variation, those of its parent.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function delete_msrp_transients( $product_id ) {
		if ( 'in_transients' === $this->options['variable_optimization'] ) {
			$parent_id = ( 'product_variation' === get_post_type( $product_id ) ? wp_get_post_parent_id( $product_id ) : 0 );
			$this->delete_product_transient_variable( $parent_id ? $parent_id : $product_id );
		}
	}

	/**
	 * Delete saved values when an MSRP is changed by an import, an API or another plugin.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function delete_msrp_transients_on_change( $meta_ids, $product_id, $meta_key ) {
		if ( in_array( $meta_key, array( '_alg_msrp', '_alg_msrp_by_country', '_alg_msrp_by_currency' ), true ) ) {
			$this->delete_msrp_transients( $product_id );
		}
	}

	/**
	 * get_saved_value_variable_hash.
	 *
	 * @version 1.3.3
	 * @since   1.3.3
	 *
	 * @todo    (dev) rethink `currency`, `country` and maybe `you_save_round`
	 */
	function get_saved_value_variable_hash( $type, $you_save_round, $product = null ) {
		$is_tax = ( $product && wc_tax_enabled() );
		return apply_filters( 'alg_wc_msrp_variable_hash', md5( json_encode( array(
			'you_save_round'       => ( 'you_save_percent' == $type ? $you_save_round : 0 ),
			'country'              => ( ! empty( $this->options['msrp_countries'] ) ? $this->get_visitors_country_by_ip() : '' ),
			'currency'             => ( ! empty( $this->options['msrp_currencies'] ) ? get_woocommerce_currency() : '' ),
			'price_filter_enabled' => $this->options['is_msrp_apply_price_filter_enabled'],
			'rules'                => '2.2.1', // Change it when the calculation changes, so that old saved values are not used.
			'shop_currency'        => get_woocommerce_currency(),
			'is_visible'           => (bool) $this->check_user_role(),
			'tax'                  => ( $is_tax ? array( get_option( 'woocommerce_tax_display_shop' ), WC_Tax::get_rates( $product->get_tax_class() ), ! empty( WC()->customer ) && WC()->customer->get_is_vat_exempt() ) : '' ),
		) ) ) );
	}

	/**
	 * get_saved_value_variable.
	 *
	 * @version 2.0.0
	 * @since   1.3.3
	 *
	 * @todo    (dev) set to `in_transients` by default (and probably remove other options)
	 */
	function get_saved_value_variable( $product, $type, $you_save_round ) {
		switch ( $this->options['variable_optimization'] ) {
			case 'in_transients':
				$transient_value = get_transient( 'alg_wc_msrp_var_' . $type . '_' . $this->get_product_id( $product ) );
				$transient_hash  = $this->get_saved_value_variable_hash( $type, $you_save_round, $product );
				return ( $transient_value[ $transient_hash ] ?? false );
			case 'in_array':
				$product_id = $this->get_product_id( $product );
				return ( $this->saved_get_variable_msrp[ $product_id ][ $type ][ $you_save_round ] ?? false );
		}
		return false; // `none`
	}

	/**
	 * save_value_variable.
	 *
	 * @version 1.3.3
	 * @since   1.3.3
	 */
	function save_value_variable( $value, $product, $type, $you_save_round ) {
		switch ( $this->options['variable_optimization'] ) {

			case 'in_transients':
				$transient_value = get_transient( 'alg_wc_msrp_var_' . $type . '_' . $this->get_product_id( $product ) );
				$transient_hash  = $this->get_saved_value_variable_hash( $type, $you_save_round, $product );
				$transient_value = ( is_array( $transient_value ) ? $transient_value : array() );
				$transient_value[ $transient_hash ] = $value;
				set_transient( 'alg_wc_msrp_var_' . $type . '_' . $this->get_product_id( $product ), $transient_value, DAY_IN_SECONDS * 30 );
				break;

			case 'in_array':
				$this->saved_get_variable_msrp[ $this->get_product_id( $product ) ][ $type ][ $you_save_round ] = $value;
				break;

		}
	}

	/**
	 * get_variable_msrp.
	 *
	 * @version 2.0.0
	 * @since   1.1.0
	 */
	function get_variable_msrp( $product, $type = 'msrp', $you_save_round = 0 ) {
		if ( false !== ( $saved_value = $this->get_saved_value_variable( $product, $type, $you_save_round ) ) ) {
			return $saved_value;
		}
		if ( ! $this->check_user_role() ) {
			$this->save_value_variable( '', $product, $type, $you_save_round );
			return '';
		}
		$data = array();
		foreach ( $this->get_available_variations_ids( $product ) as $variation_id ) {
			$msrp = $this->get_msrp( $variation_id );
			if ( '' != $msrp['msrp'] ) {
				if ( 'msrp' !== $type && ! $this->is_shop_currency( $msrp['currency'] ) ) {
					continue;
				}
				if ( 'you_save' === $type ) {
					$variation_product = wc_get_product( $variation_id );
					$msrp['msrp']     -= $variation_product->get_price();
					if ( $msrp['msrp'] > 0 ) {
						$data[ $variation_id ] = $msrp;
					}
				} elseif ( 'you_save_percent' === $type ) {
					$variation_product = wc_get_product( $variation_id );
					$diff              = $msrp['msrp'] - $variation_product->get_price();
					$you_save_percent  = round(
						(
							0 != $msrp['msrp'] ?
							$diff / $msrp['msrp'] * 100 :
							0
						),
						$you_save_round
					);
					if ( $you_save_percent > 0 ) {
						$msrp['msrp']     = $you_save_percent;
						$msrp['currency'] = '';
						$data[ $variation_id ] = $msrp;
					}
				} else {
					$data[ $variation_id ] = $msrp;
				}
			}
		}
		if ( empty( $data ) ) {
			$this->save_value_variable( '', $product, $type, $you_save_round );
			return '';
		} else {
			uasort( $data, array( $this, 'sort_by_msrp' ) );
			$min = current( $data );
			$max = end( $data );
			if ( $min['msrp'] !== $max['msrp'] ) {
				if ( 'you_save_percent' !== $type ) { // A percent has no tax.
					$max['msrp'] = wc_get_price_to_display( $product, array( 'qty' => 1, 'price' => $max['msrp'] ) );
					$min['msrp'] = wc_get_price_to_display( $product, array( 'qty' => 1, 'price' => $min['msrp'] ) );
				}
				$html = ( 'you_save_percent' === $type ?
					$this->format_range( $min['msrp'], $max['msrp'] ) : $this->wc_format_price_range( $min['msrp'], $max['msrp'], $min['currency'], $max['currency'] ) );
			} else {
				if ( 'you_save_percent' !== $type ) {
					$min['msrp'] = wc_get_price_to_display( $product, array( 'qty' => 1, 'price' => $min['msrp'] ) );
				}
				$html = ( 'you_save_percent' === $type ?
					$min['msrp'] : wc_price( $min['msrp'], array( 'currency' => $min['currency'] ) ) );
			}
		}
		$this->save_value_variable( $html, $product, $type, $you_save_round );
		return $html;
	}

	/**
	 * compare_variable_prices_and_msrp.
	 *
	 * Returns `false` if *at least one* variation is not `$cmp`
	 *
	 * @version 1.3.3
	 * @since   1.1.0
	 */
	function compare_variable_prices_and_msrp( $product, $cmp ) {
		if ( $this->options['improved_rules'] ) {
			return $this->compare_variations_with_msrp( $product, $cmp );
		}
		foreach ( $this->get_available_variations_ids( $product ) as $variation_id ) {
			$msrp              = $this->get_msrp( $variation_id );

			$variation_product = wc_get_product( $variation_id );
			$variation_price   = $variation_product->get_price();

			switch ( $cmp ) {
				case 'is_equal':
					if ( $variation_price != $msrp['msrp'] ) {
						return false;
					}
					break;
				case 'is_lower_or_equal':
					if ( $variation_price > $msrp['msrp'] ) {
						return false;
					}
					break;
			}
		}
		return true;
	}

	/**
	 * Same question as above, answered as for simple products: variations without MSRP do not count,
	 * and "higher" needs at least one variation with an MSRP above its price.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function compare_variations_with_msrp( $product, $cmp ) {
		$is_higher = false;
		foreach ( $this->get_available_variations_ids( $product ) as $variation_id ) {
			$msrp  = $this->get_msrp( $variation_id );
			$price = (float) wc_get_product( $variation_id )->get_price();
			if ( empty( $msrp['msrp'] ) ) {
				continue;
			}
			if ( $price > $msrp['msrp'] || ( 'is_equal' === $cmp && $price < $msrp['msrp'] ) ) {
				return false;
			}
			$is_higher = ( $is_higher || $price < $msrp['msrp'] );
		}
		return ( 'is_equal' === $cmp || $is_higher );
	}

	/**
	 * get_product_price_html.
	 *
	 * @version 1.3.7
	 * @since   1.3.7
	 */
	function get_product_price_html( $product ) {
		remove_filter( 'woocommerce_get_price_html', array( $this, 'display' ), PHP_INT_MAX, 2 );
		$price = $product->get_price_html();
		add_filter(    'woocommerce_get_price_html', array( $this, 'display' ), PHP_INT_MAX, 2 );
		return $price;
	}

	/**
	 * display.
	 *
	 * @version 1.3.7
	 * @since   1.0.0
	 *
	 * @todo    (fix) add `%product_id%` placeholder to the template (and replace `id="alg_wc_msrp"` with `id="alg_wc_msrp-%product_id%" class="alg_wc_msrp"`)
	 * @todo    (dev) calculate placeholders only if search value is present in the template (e.g., search for `%price%` before calling `get_product_price_html()`)
	 * @todo    (dev) add `%raw_msrp%` placeholder?
	 * @todo    (dev) add `%regular_price%` and `%sale_price%` placeholders?
	 */
	function display( $price_html, $product, $section_id = false ) {

		if ( '' === $price_html && $this->options['do_hide_msrp_for_empty_price'] ) {
			return $price_html;
		}
		if ( ! $section_id ) {
			$section_id = ( is_product() && is_single( $this->get_product_parent_id( $product ) ) ? 'single' : 'archives' );
		}
		$display = $this->options['msrp_display'][ $section_id ]['display'];
		if ( 'hide' == $display ) {
			return $price_html;
		}
		if ( $product->is_type( 'variable' ) ) {
			$msrp_variable_html = $this->get_variable_msrp( $product );
			if ( '' == $msrp_variable_html ) {
				return $price_html;
			}

			if (
				( 'show_if_diff'   == $display &&   $this->compare_variable_prices_and_msrp( $product, 'is_equal' ) ) ||
				( 'show_if_higher' == $display && ! $this->compare_variable_prices_and_msrp( $product, 'is_lower_or_equal' ) )
			) {
				return $price_html;
			}

			$you_save_variable_html         = $this->get_variable_msrp( $product, 'you_save' );
			$you_save_percent_variable_html = $this->get_variable_msrp( $product, 'you_save_percent', $this->options['msrp_display'][ $section_id ]['you_save_round'] );
			$replaced_values = array(
				'%price%'            => $this->get_product_price_html( $product ),
				'%msrp%'             => $msrp_variable_html,
				'%you_save%'         => str_replace( '%you_save_raw%',
					$you_save_variable_html,
					( '' != $you_save_variable_html ? $this->options['msrp_display'][ $section_id ]['you_save'] : '' ) ),
				'%you_save_percent%' => str_replace( '%you_save_percent_raw%',
					$you_save_percent_variable_html,
					( '' != $you_save_percent_variable_html ? $this->options['msrp_display'][ $section_id ]['you_save_percent'] : '' ) ),
			);
		} else {
			$product_id = $this->get_product_id( $product );
			$msrp_data  = $this->get_msrp( $product_id );
			$msrp       = $msrp_data['msrp'];

			// The cart has its own tax setting
			$display_context = ( 'cart' === $section_id ? 'cart' : 'shop' );

			// Price including tax
			if ( ! empty( $msrp ) ) {
				$msrp = wc_get_price_to_display( $product, array( 'qty' => 1, 'price' => $msrp, 'display_context' => $display_context ) );
			}

			$currency   = $msrp_data['currency'];
			if ( '' == $msrp || 0 == $msrp ) {
				// For empty MSRP
				$msrp_html = do_shortcode( $this->options['msrp_display'][ $section_id ]['template_msrp_no_defined'] );
				switch ( $this->options['msrp_display'][ $section_id ]['position'] ) {
					case 'before_price':
						return $msrp_html . $price_html;
					case 'after_price':
						return $price_html . $msrp_html;
					case 'instead_of_price':
						return $msrp_html;
				}
			}
			$price = $product->get_price();
			$price = wc_get_price_to_display( $product, array( 'qty' => 1, 'price' => $price, 'display_context' => $display_context ) );
			if ( ! is_numeric( $price ) ) {
				$price = 0;
			}
			if (
				( 'show_if_diff'   == $display && $msrp == $price ) ||
				( 'show_if_higher' == $display && $msrp <= $price )
			) {
				return $price_html;
			}
			$diff = ( $this->is_shop_currency( $currency ) ? $msrp - $price : 0 );
			$replaced_values = array(
				'%price%'            => wc_price( $price ),
				'%msrp%'             => wc_price( $msrp, array( 'currency' => $currency ) ),
				'%you_save%'         => str_replace(
					'%you_save_raw%',
					wc_price( $diff, array( 'currency' => $currency ) ),
					( $diff > 0 ? $this->options['msrp_display'][ $section_id ]['you_save'] : '' )
				),
				'%you_save_percent%' => str_replace(
					'%you_save_percent_raw%',
					round( $diff / $msrp * 100, $this->options['msrp_display'][ $section_id ]['you_save_round'] ),
					( $diff > 0 ? $this->options['msrp_display'][ $section_id ]['you_save_percent'] : '' )
				),
			);
		}
		$msrp_html = str_replace(
			array_keys( $replaced_values ),
			$replaced_values,
			$this->get_template( $section_id )
		);

		switch ( $this->options['msrp_display'][ $section_id ]['position'] ) {
			case 'before_price':
				return $msrp_html . $price_html;
			case 'after_price':
				return $price_html . $msrp_html;
			case 'instead_of_price':
				return $msrp_html;
		}
	}

}

endif;

return new Alg_WC_MSRP_Core();
