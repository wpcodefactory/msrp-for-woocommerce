<?php
/**
 * MSRP for WooCommerce - Admin & Advanced Section Settings
 *
 * @version 2.1.0
 * @since   1.3.9
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_MSRP_Settings_Admin_Advanced' ) ) :

class Alg_WC_MSRP_Settings_Admin_Advanced extends Alg_WC_MSRP_Settings_Section {

	/**
	 * Tracks the number of modified products.
	 *
	 * @version 1.8.0
	 * @since   1.8.0
	 */
	public $alg_wc_msrp_action_done;

	/**
	 * Constructor.
	 *
	 * @version 1.3.9
	 * @since   1.3.9
	 *
	 * @todo    (dev) add "Tools" to the title?
	 */
	function __construct() {

		$this->id   = 'admin_advanced';
		$this->desc = __( 'Admin & Advanced', 'msrp-for-woocommerce' );
		parent::__construct();

		add_action(
			'admin_init',
			array( $this, 'admin_actions' ),
			PHP_INT_MAX
		);

		add_action(
			'woocommerce_admin_field_' . 'alg_wc_msrp_tools',
			array( $this, 'output_tools' ),
			PHP_INT_MAX
		);

	}

	/**
	 * output_tools.
	 *
	 * @version 2.0.0
	 * @since   1.3.9
	 */
	function output_tools( $value ) {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $value['id'] ); ?>">
					<?php echo esc_html( $value['title'] ); ?>
				</label>
			</th>
			<td class="forminp forminp-<?php echo esc_attr( sanitize_title( $value['type'] ) ); ?>">
				<?php
					$allowed_html = wp_kses_allowed_html( 'post' );
					$allowed_html['a']['onclick'] = array();
					echo wp_kses( $value['desc'], $allowed_html );
				?>
			</td>
		</tr>
		<?php
	}

	/**
	 * admin_actions_notice.
	 *
	 * @version 2.0.0
	 * @since   1.3.4
	 *
	 * @todo    (dev) better (i.e., more informative) notices?
	 */
	function admin_actions_notice() {
		echo '<div class="notice notice-success is-dismissible"><p>' .
			sprintf(
				/* Translators: %d: Number of products. */
				esc_html( _n( '%d product or variation changed.', '%d products and variations changed.', (int) $this->alg_wc_msrp_action_done, 'msrp-for-woocommerce' ) ),
				(int) $this->alg_wc_msrp_action_done
			) .
		'</p></div>';
	}

	/**
	 * admin_actions.
	 *
	 * @version 2.1.0
	 * @since   1.3.4
	 *
	 * @todo    (dev) `copy_price_to_msrp`: copy to variable product only if at least one variation MSRP is empty?
	 */
	function admin_actions() {

		// Result of the last action
		if ( isset( $_GET['alg_wc_msrp_action_done'] ) && empty( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->alg_wc_msrp_action_done = absint( $_GET['alg_wc_msrp_action_done'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			add_action( 'admin_notices', array( $this, 'admin_actions_notice' ) );
		}

		// The settings form may be sent to an address that still has an action in it: do nothing then
		if ( ! empty( $_GET['alg_wc_msrp_action'] ) && empty( $_POST ) ) {

			// Check nonce
			if (
				! isset( $_GET['alg_wc_msrp_wpnonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_GET['alg_wc_msrp_wpnonce'] ) ),
					sanitize_text_field( wp_unslash( $_GET['alg_wc_msrp_action'] ) )
				)
			) {
				wp_die( esc_html__( 'Action failed. Please refresh the page and retry.', 'msrp-for-woocommerce' ) );
			}

			// Check user role
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'Wrong user role.', 'msrp-for-woocommerce' ) );
			}

			// Actions
			$result = 0;
			switch ( $_GET['alg_wc_msrp_action'] ) {

				// Copy regular prices to MSRP: for all products, or only where there is no MSRP
				case 'copy_price_to_msrp':
				case 'copy_price_to_empty_msrp':
					$only_empty = ( 'copy_price_to_empty_msrp' === $_GET['alg_wc_msrp_action'] );
					$args = array(
						'limit'  => -1,
						'return' => 'ids',
						'type'   => array_merge(
							array_keys( wc_get_product_types() ),
							array( 'variation' )
						),
					);
					foreach ( wc_get_products( $args ) as $product_id ) {
						$product = wc_get_product( $product_id );
						if ( ! $product ) {
							continue;
						}
						if ( $only_empty && (
							$product->is_type( 'variable' ) ||
							'' !== (string) alg_wc_msrp()->core->get_post_or_parent_meta( $product_id, '_alg_msrp' )
						) ) {
							continue;
						}
						$price = ( $product->is_type( 'variable' ) ? $product->get_variation_regular_price( 'min' ) : $product->get_regular_price() );
						$price = ( '' === (string) $price ? $product->get_price() : $price );
						if ( $only_empty && '' === (string) $price ) {
							continue;
						}
						update_post_meta( $product_id, '_alg_msrp', $price );
						alg_wc_msrp()->core->delete_msrp_transients( $product_id );
						$result++;
					}
					break;

				// Delete all products MSRP meta
				case 'delete_msrp_meta':
					global $wpdb;
					$products    = array();
					$plugin_meta = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						"SELECT * FROM {$wpdb->postmeta} WHERE meta_key LIKE '_alg_msrp%'"
					);
					foreach ( $plugin_meta as $meta ) {
						delete_post_meta( $meta->post_id, $meta->meta_key );
						alg_wc_msrp()->core->delete_msrp_transients( $meta->post_id );
						$products[ $meta->post_id ] = true;
					}
					$result = count( $products );
					break;

			}

			// Leave the address of the action, so a refresh or "Save changes" does not run it again
			wp_safe_redirect( add_query_arg( 'alg_wc_msrp_action_done', $result, remove_query_arg( array( 'alg_wc_msrp_action', 'alg_wc_msrp_wpnonce' ) ) ) );
			exit;

		}
	}

	/**
	 * get_user_roles.
	 *
	 * @version 1.3.9
	 * @since   1.3.9
	 */
	function get_user_roles() {
		global $wp_roles;
		$user_roles = array_merge(
			array(
				'guest' => array(
					'name'         => __( 'Guest', 'msrp-for-woocommerce' ),
					'capabilities' => array(),
				),
			),
			apply_filters(
				'editable_roles', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				(
					(
						isset( $wp_roles ) &&
						is_object( $wp_roles )
					) ?
					$wp_roles->roles :
					array()
				)
			)
		);
		return wp_list_pluck( $user_roles, 'name' );
	}

	/**
	 * get_tools.
	 *
	 * @version 2.0.0
	 * @since   1.3.9
	 */
	function get_tools() {
		$tools = array();

		// Bulk price converter tool
		$tools[] = '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=bulk-msrp-price-converter-tool' ) ) . '">' .
			esc_html__( 'Bulk MSRP price converter tool', 'msrp-for-woocommerce' ) .
		'</a>';

		// Copy & Delete tools
		$tools_data = array(
			'copy_price_to_empty_msrp' => array(
				'title'   => __( 'Copy regular prices to empty MSRPs', 'msrp-for-woocommerce' ),
				'confirm' => __( 'Copy the regular price to every product that has no MSRP?', 'msrp-for-woocommerce' ),
			),
			'copy_price_to_msrp'       => array(
				'title'   => __( 'Copy all regular prices to MSRP', 'msrp-for-woocommerce' ),
				'confirm' => __( 'This replaces the MSRP of all products with their regular price. There is no undo. Continue?', 'msrp-for-woocommerce' ),
			),
			'delete_msrp_meta'         => array(
				'title'   => __( 'Delete all MSRPs', 'msrp-for-woocommerce' ),
				'confirm' => __( 'This deletes the MSRP of all products. There is no undo. Continue?', 'msrp-for-woocommerce' ),
			),
		);
		foreach ( $tools_data as $tool_action => $tool ) {
			$tools[] = '<a' .
				' class="button' . ( 'copy_price_to_empty_msrp' === $tool_action ? '' : ' is-danger' ) . '"' .
				' href="' . esc_url( add_query_arg(
					array(
						'alg_wc_msrp_action'  => $tool_action,
						'alg_wc_msrp_wpnonce' => wp_create_nonce( $tool_action ),
					),
					admin_url( 'admin.php?page=wc-settings&tab=alg_wc_msrp&section=admin_advanced' )
				) ) . '"' .
				' onclick="return confirm(\'' . esc_js( $tool['confirm'] ) . '\')"' .
			'>' . esc_html( $tool['title'] ) . '</a>';
		}

		return $tools;
	}

	/**
	 * Say how many products have an MSRP lower than the price.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	function get_check_html() {
		$html = '<span class="alg-wc-msrp-note">' .
			esc_html__( 'Use suggested prices that really come from the manufacturer. Many countries do not allow invented ones.', 'msrp-for-woocommerce' ) .
		'</span>';
		$count = ( isset( alg_wc_msrp()->check ) ? count( alg_wc_msrp()->check->get_product_ids() ) : 0 );
		if ( $count ) {
			$html .= '<span class="alg-wc-msrp-note"><a href="' . esc_url( alg_wc_msrp()->check->get_url() ) . '">' .
				/* Translators: %d: Number of products. */
				esc_html( sprintf( _n( '%d product has an MSRP lower than its price', '%d products have an MSRP lower than their price', $count, 'msrp-for-woocommerce' ), $count ) ) .
			'</a></span>';
		}
		return $html;
	}

	/**
	 * get_settings.
	 *
	 * @version 2.0.0
	 * @since   1.3.9
	 */
	function get_settings() {

		// Tools
		$tools_settings = array(
			array(
				'title' => __( 'Tools', 'msrp-for-woocommerce' ),
				'type'  => 'title',
				'id'    => 'alg_wc_msrp_tools_options',
			),
			array(
				'title' => __( 'Tools', 'msrp-for-woocommerce' ),
				'desc'  => '<div class="alg-wc-msrp-tools">' . implode( ' ', $this->get_tools() ) . '</div>' . $this->get_check_html(),
				'id'    => 'alg_wc_msrp_tools',
				'type'  => 'alg_wc_msrp_tools',
			),
			array(
				'type'  => 'sectionend',
				'id'    => 'alg_wc_msrp_tools_options',
			),
		);

		// Admin Options
		$admin_settings = array(
			array(
				'title'    => __( 'Admin Options', 'msrp-for-woocommerce' ),
				'type'     => 'title',
				'id'       => 'alg_wc_msrp_admin_options',
			),
			array(
				'title'    => __( 'Admin products list', 'msrp-for-woocommerce' ),
				'desc_tip' => __( 'Adds MSRP column to admin products list.', 'msrp-for-woocommerce' ),
				'desc'     => __( 'Add', 'msrp-for-woocommerce' ),
				'id'       => 'alg_wc_msrp_admin_add_products_column',
				'default'  => 'no',
				'type'     => 'checkbox',
			),
			array(
				'title'    => __( 'Admin quick edit', 'msrp-for-woocommerce' ),
				'desc_tip' => __( 'Adds MSRP field to admin quick edit.', 'msrp-for-woocommerce' ),
				'desc'     => __( 'Add', 'msrp-for-woocommerce' ),
				'id'       => 'alg_wc_msrp_admin_add_quick_edit',
				'default'  => 'no',
				'type'     => 'checkbox',
			),
			array(
				'title'    => __( 'Admin bulk edit', 'msrp-for-woocommerce' ),
				'desc_tip' => __( 'Adds MSRP field to admin bulk edit.', 'msrp-for-woocommerce' ),
				'desc'     => __( 'Add', 'msrp-for-woocommerce' ),
				'id'       => 'alg_wc_msrp_admin_add_bulk_edit',
				'default'  => 'no',
				'type'     => 'checkbox',
			),
			array(
				'title'    => __( 'Position in admin quick and bulk edit', 'msrp-for-woocommerce' ),
				'desc_tip' => __( 'MSRP field position in admin quick and bulk edit.', 'msrp-for-woocommerce' ),
				'id'       => 'alg_wc_msrp_admin_quick_bulk_edit_position',
				'default'  => 'end',
				'type'     => 'select',
				'options'  => array(
					'start' => __( 'At the start', 'msrp-for-woocommerce' ),
					'end'   => __( 'At the end', 'msrp-for-woocommerce' ),
				),
			),
			array(
				'title'    => __( 'MSRP backend field label', 'msrp-for-woocommerce' ),
				'desc'     => sprintf(
					/* Translators: %s: MSRP. */
					__( 'If empty, defaults to %s.', 'msrp-for-woocommerce' ),
					'<code>' . __( 'MSRP', 'msrp-for-woocommerce' ) . '</code>'
				),
				'type'     => 'text',
				'id'       => 'alg_wc_msrp_admin_field_label',
				'default'  => '',
			),
			array(
				'title'             => __( 'MSRP source', 'msrp-for-woocommerce' ),
				'desc'              => __( 'Add', 'msrp-for-woocommerce' ) . Alg_WC_MSRP_Admin_Page::get_pro_badge(),
				'desc_tip'          => __( 'Adds two private fields to each product: where the MSRP comes from and when you checked it. Useful if someone asks for proof.', 'msrp-for-woocommerce' ),
				'id'                => 'alg_wc_msrp_source_enabled',
				'default'           => 'no',
				'type'              => 'checkbox',
				'custom_attributes' => apply_filters(
					'alg_wc_msrp_settings',
					array( 'disabled' => 'disabled' )
				),
			),
			array(
				'type'     => 'sectionend',
				'id'       => 'alg_wc_msrp_admin_options',
			),
		);

		// Advanced Options
		$advanced_settings = array(
			array(
				'title'             => __( 'Advanced Options', 'msrp-for-woocommerce' ),
				'type'              => 'title',
				'id'                => 'alg_wc_msrp_advanced_options',
			),
			array(
				'title'             => __( 'Products with empty price', 'msrp-for-woocommerce' ),
				'desc_tip'          => __( 'Hides MSRP for products with empty price.', 'msrp-for-woocommerce' ),
				'desc'              => __( 'Hide', 'msrp-for-woocommerce' ),
				'id'                => 'alg_wc_msrp_advanced_hide_for_empty_price',
				'default'           => 'no',
				'type'              => 'checkbox',
			),
			array(
				'title'             => __( 'Products on sale', 'msrp-for-woocommerce' ),
				'desc_tip'          => __( 'Hides regular price for products on sale and with MSRP.', 'msrp-for-woocommerce' ),
				'desc'              => __( 'Hide', 'msrp-for-woocommerce' ),
				'id'                => 'alg_wc_msrp_hide_regular_price_for_sale_products',
				'default'           => 'no',
				'type'              => 'checkbox',
			),
			array(
				'title'             => __( 'Custom range format', 'msrp-for-woocommerce' ),
				'desc_tip'          => __( 'Enables custom range format for <strong>variable</strong> products when displaying MSRP data.', 'msrp-for-woocommerce' ),
				'desc'              => __( 'Enable', 'msrp-for-woocommerce' ),
				'id'                => 'alg_wc_msrp_custom_range_format_enabled',
				'default'           => 'no',
				'type'              => 'checkbox',
			),
			array(
				'desc'              => $this->message_replaced_values( array( '%from%', '%to%' ) ),
				'desc_tip'          => __( 'Custom range format', 'msrp-for-woocommerce' ),
				'id'                => 'alg_wc_msrp_custom_range_format',
				'default'           => __( 'From %from%', 'msrp-for-woocommerce' ), // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
				'type'              => 'textarea',
				'css'               => 'width:100%;',
				'alg_wc_msrp_raw'   => true,
			),
			array(
				'title'             => __( 'Apply price filter', 'msrp-for-woocommerce' ),
				'desc_tip'          => __( 'Enable this if you want to apply standard WooCommerce price filter to MSRP (e.g., if you are using some currency switcher plugin with price calculation by exchange rates).', 'msrp-for-woocommerce' ),
				'desc'              => __( 'Enable', 'msrp-for-woocommerce' ),
				'id'                => 'alg_wc_msrp_apply_price_filter',
				'default'           => 'no',
				'type'              => 'checkbox',
			),
			array(
				'title'             => __( 'Improved rules', 'msrp-for-woocommerce' ),
				'desc_tip'          => __( 'Variable products: "Only show if MSRP is higher" ignores variations without MSRP and hides an MSRP that is equal to the price. Cart total savings: includes tax as in the cart, and products above their MSRP do not lower it.', 'msrp-for-woocommerce' ),
				'desc'              => __( 'Enable', 'msrp-for-woocommerce' ),
				'id'                => 'alg_wc_msrp_improved_rules',
				'default'           => 'no',
				'type'              => 'checkbox',
			),
			array(
				'title'             => __( 'Required user role(s)', 'msrp-for-woocommerce' ),
				'desc_tip'          => (
					__( 'Only show MSRP to selected user roles.', 'msrp-for-woocommerce' ) . ' ' .
					__( 'Leave blank to show to all user roles.', 'msrp-for-woocommerce' )
				),
				'desc'              => Alg_WC_MSRP_Admin_Page::get_pro_badge(),
				'id'                => 'alg_wc_msrp_required_user_roles',
				'default'           => array(),
				'type'              => 'multiselect',
				'class'             => 'chosen_select',
				'options'           => $this->get_user_roles(),
				'custom_attributes' => apply_filters(
					'alg_wc_msrp_settings',
					array( 'disabled' => 'disabled' )
				),
			),
			array(
				'title'             => __( 'Variable MSRP optimization', 'msrp-for-woocommerce' ),
				'id'                => 'alg_wc_msrp_variable_optimization',
				'default'           => 'none',
				'type'              => 'select',
				'class'             => 'chosen_select',
				'options'           => array(
					'none'          => __( 'None', 'msrp-for-woocommerce' ),
					'in_transients' => __( 'Save in transients', 'msrp-for-woocommerce' ),
					'in_array'      => __( 'Save in array', 'msrp-for-woocommerce' ),
				),
			),
			array(
				'type'              => 'sectionend',
				'id'                => 'alg_wc_msrp_advanced_options',
			),
		);

		return array_merge( $tools_settings, $admin_settings, $advanced_settings );
	}

}

endif;

return new Alg_WC_MSRP_Settings_Admin_Advanced();
