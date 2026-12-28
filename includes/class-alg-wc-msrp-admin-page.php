<?php
/**
 * MSRP for WooCommerce - Admin Page Class
 *
 * The bar at the top, styles and Pro notes. Shared by the settings and the bulk price converter.
 *
 * @version 2.2.0
 * @since   2.2.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_MSRP_Admin_Page' ) ) :

class Alg_WC_MSRP_Admin_Page {

	/**
	 * enqueue.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	static function enqueue() {
		$files = array(
			'css' => 'assets/css/alg-wc-msrp-admin.css',
			'js'  => 'assets/js/alg-wc-msrp-admin.js',
		);
		foreach ( $files as $type => $file ) {
			$url     = alg_wc_msrp()->plugin_url() . '/' . $file;
			$version = alg_wc_msrp()->version . '.' . filemtime( alg_wc_msrp()->plugin_path() . '/' . $file ); // Caches must not serve an older file.
			if ( 'css' === $type ) {
				wp_enqueue_style( 'alg-wc-msrp-admin', $url, array(), $version );
			} else {
				wp_enqueue_script( 'alg-wc-msrp-admin', $url, array( 'jquery' ), $version, true );
			}
		}
	}

	/**
	 * Output the bar at the top: logo, name, version, links and sections.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 *
	 * @param   array       $sections
	 * @param   string|null $current     Open section. `null` on the bulk price converter page.
	 */
	static function output_header( $sections, $current ) {
		$is_own_page = ( null === $current );
		$url         = admin_url( 'admin.php?page=wc-settings&tab=alg_wc_msrp' );
		$name        = __( 'MSRP (RRP) Pricing for WooCommerce', 'msrp-for-woocommerce' );
		?>
		<?php // The last class is for the scroll script of the WPFactory admin menu library. ?>
		<div class="alg-wc-msrp-header has-tabs<?php echo ( $is_own_page ? ' is-own-page' : '' ); ?> wpfam-woocommerce-layout__header">
			<div class="alg-wc-msrp-header__top">
				<img src="<?php echo esc_url( alg_wc_msrp()->plugin_url() . '/assets/images/icon.svg' ); ?>" alt="" width="40" height="40">
				<div class="alg-wc-msrp-header__name">
					<?php if ( $is_own_page ) : ?>
						<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a>
					<?php else : ?>
						<h1><?php echo esc_html( $name ); ?></h1>
					<?php endif; ?>
					<span>
						<?php
						/* Translators: %s: Version number. */
						echo esc_html( sprintf( __( 'Version %s', 'msrp-for-woocommerce' ), alg_wc_msrp()->version ) );
						?>
					</span>
				</div>
				<div class="alg-wc-msrp-header__links">
					<a href="https://wpfactory.com/docs/msrp-for-woocommerce/" target="_blank"><?php esc_html_e( 'Documentation', 'msrp-for-woocommerce' ); ?></a>
					<a href="https://wpfactory.com/contact-us/" target="_blank"><?php esc_html_e( 'Support', 'msrp-for-woocommerce' ); ?></a>
				</div>
			</div>
			<nav class="alg-wc-msrp-header__tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'msrp-for-woocommerce' ); ?>">
				<?php foreach ( $sections as $id => $label ) : ?>
					<a href="<?php echo esc_url( $url . '&section=' . sanitize_title( $id ) ); ?>"<?php echo ( ! $is_own_page && (string) $id === (string) $current ? ' class="current" aria-current="page"' : '' ); ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php
	}

	/**
	 * Get URL of the Pro version.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	static function get_pro_url() {
		return 'https://wpfactory.com/item/msrp-for-woocommerce/';
	}

	/**
	 * Get the "Pro" badge of a locked option. Empty in the Pro version.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	static function get_pro_badge() {
		return apply_filters(
			'alg_wc_msrp_settings',
			' <a class="alg-wc-msrp-pro-badge" target="_blank" href="' . esc_url( self::get_pro_url() ) . '" title="' . esc_attr__( 'You will need MSRP (RRP) Pricing for WooCommerce Pro for this option.', 'msrp-for-woocommerce' ) . '">' .
				esc_html__( 'Pro', 'msrp-for-woocommerce' ) .
			'</a>'
		);
	}

	/**
	 * Get "Do more with Pro" box. Empty in the Pro version.
	 *
	 * @version 2.2.0
	 * @since   2.2.0
	 */
	static function get_pro_box() {
		$features = array(
			__( 'Write your own MSRP text for each place', 'msrp-for-woocommerce' ),
			__( 'Total savings in the cart and at the checkout', 'msrp-for-woocommerce' ),
			__( 'Savings on orders and in emails', 'msrp-for-woocommerce' ),
			__( 'A different MSRP per country or currency', 'msrp-for-woocommerce' ),
			__( 'Show the MSRP to chosen user roles only', 'msrp-for-woocommerce' ),
			__( 'Set MSRPs by category or tag, with rounding', 'msrp-for-woocommerce' ),
			__( 'Note the source and date of each MSRP', 'msrp-for-woocommerce' ),
		);
		return apply_filters(
			'alg_wc_msrp_settings',
			'<div class="alg-wc-msrp-card alg-wc-msrp-pro-box">' .
				'<h2>' . esc_html__( 'Do more with Pro', 'msrp-for-woocommerce' ) . '</h2>' .
				'<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $features ) ) . '</li></ul>' .
				'<a class="button button-primary" target="_blank" href="' . esc_url( self::get_pro_url() ) . '">' . esc_html__( 'Get the Pro version', 'msrp-for-woocommerce' ) . '</a>' .
			'</div>'
		);
	}

}

endif;
