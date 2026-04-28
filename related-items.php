<?php
/**
 * Plugin Name: Related Items Carousel
 * Description: Displays a "What You Might Also Like" product carousel filtered by user role and CommerceBuild group visibility.
 * Version:     1.0.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * Text Domain: related-items
 */

defined( 'ABSPATH' ) || exit;

define( 'RI_VERSION',  '1.0.0' );
define( 'RI_PATH',     plugin_dir_path( __FILE__ ) );
define( 'RI_URL',      plugin_dir_url( __FILE__ ) );

require_once RI_PATH . 'includes/class-product-visibility.php';
require_once RI_PATH . 'includes/class-carousel-shortcode.php';

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="error"><p>'
				. esc_html__( 'Related Items Carousel requires WooCommerce to be active.', 'related-items' )
				. '</p></div>';
		} );
		return;
	}

	new RI_Carousel_Shortcode();
} );
