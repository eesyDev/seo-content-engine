<?php
/**
 * Plugin Name: SEO Content Engine
 * Description: Editorial planning, inventory and AI-assisted draft generation with budget controls.
 * Version: 0.2.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: seo-content-engine
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 */
namespace SEOContentEngine;

defined( 'ABSPATH' ) || exit;
define( 'SCE_VERSION', '0.2.0' );
define( 'SCE_FILE', __FILE__ );
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( str_starts_with( $class_name, $prefix ) ) {
			$file = __DIR__ . '/includes/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_file( $file ) ) {
				require_once $file; }
		}
	}
);
register_activation_hook( __FILE__, array( Core\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Core\Plugin::class, 'deactivate' ) );
add_action( 'plugins_loaded', array( Core\Plugin::class, 'boot' ) );
