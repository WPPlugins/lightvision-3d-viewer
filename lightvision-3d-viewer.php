<?php
/**
 * Plugin Name:       LightVision 3D & AR Viewer
 * Plugin URI:        https://lightvision.pl/en/3d-product-configurator/
 * Description:       Show 3D models (GLB, glTF, USDZ) on your site and let visitors place them in their room with AR. Block, shortcode and WooCommerce product viewer. No account needed.
 * Version:           0.4.4
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            LightVision
 * Author URI:        https://lightvision.pl/en/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lightvision-3d-viewer
 */

defined( 'ABSPATH' ) || exit;

define( 'LV3D_VERSION', '0.4.4' );
define( 'LV3D_FILE', __FILE__ );
define( 'LV3D_PATH', plugin_dir_path( __FILE__ ) );
define( 'LV3D_URL', plugin_dir_url( __FILE__ ) );

require_once LV3D_PATH . 'includes/class-lv3d-settings.php';
require_once LV3D_PATH . 'includes/class-lv3d-files.php';
require_once LV3D_PATH . 'includes/class-lv3d-viewer.php';
require_once LV3D_PATH . 'includes/class-lv3d-block.php';
require_once LV3D_PATH . 'includes/class-lv3d-woo.php';
require_once LV3D_PATH . 'includes/class-lv3d-converter.php';

// Tłumaczenia: WordPress (od 4.6) wczytuje je sam z translate.wordpress.org (wymóg recenzji wordpress.org, 20.11.2026).

add_action( 'plugins_loaded', static function () {
	LV3D_Settings::init();
	LV3D_Files::init();
	LV3D_Viewer::init();
	LV3D_Block::init();
	LV3D_Converter::init();
	if ( class_exists( 'WooCommerce' ) ) {
		LV3D_Woo::init();
	}
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), static function ( array $links ): array {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=lv3d' ) ) . '">' . esc_html__( 'Settings', 'lightvision-3d-viewer' ) . '</a>' );
	return $links;
} );
