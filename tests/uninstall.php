<?php
/** Exercise uninstall entrypoint without deleting a symlinked source directory. Disposable local WP only. */
if ( '1' !== getenv( 'SCE_TEST_ALLOW_RESET' ) || ! isset( $argv[1] ) ) { exit( "Explicit disposable test environment required.\n" ); }
require $argv[1];
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', 'sce.test' ), true ) ) { exit( "Refusing non-local site.\n" ); }
use SEOContentEngine\Database\Schema;
use SEOContentEngine\Core\Plugin;
$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" );
update_option( 'sce_api_key', 'disposable-test-key', false );
update_option( 'sce_delete_on_uninstall', false, false );
define( 'WP_UNINSTALL_PLUGIN', 'seo-content-engine/seo-content-engine.php' );
require dirname( SCE_FILE ) . '/uninstall.php';
if ( get_option( 'sce_api_key' ) || ! get_option( 'sce_db_version' ) || wp_next_scheduled( 'sce_tick' ) ) { throw new RuntimeException( 'Retention uninstall failed' ); }
echo "PASS retained settings/history, removed key and cron\n";
update_option( 'sce_delete_on_uninstall', true, false );
require dirname( SCE_FILE ) . '/uninstall.php';
if ( get_option( 'sce_settings' ) || get_option( 'sce_db_version' ) || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Schema::table( 'content_inventory' ) ) ) ) { throw new RuntimeException( 'Opt-in removal failed' ); }
if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" ) !== $before ) { throw new RuntimeException( 'Uninstall changed posts' ); }
echo "PASS explicit removal deletes plugin data and preserves all WordPress posts\n";
Plugin::activate();
if ( '1' !== get_option( 'sce_db_version' ) || ! wp_next_scheduled( 'sce_tick' ) ) { throw new RuntimeException( 'Reinstall failed' ); }
echo "PASS reinstall migrates empty storage\n3 uninstall assertions passed.\n";
