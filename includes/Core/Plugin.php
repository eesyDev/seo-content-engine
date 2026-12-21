<?php
namespace SEOContentEngine\Core;

use SEOContentEngine\Database\Schema;
use SEOContentEngine\Content\Inventory;
use SEOContentEngine\Scheduler\Queue;
defined( 'ABSPATH' ) || exit;
final class Plugin {
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide ) {
			wp_die( esc_html__( 'Activate separately on each site; network activation is not supported.', 'seo-content-engine' ) ); }
		add_filter( 'cron_schedules', array( self::class, 'intervals' ) );
		Schema::migrate();
		self::schedule();
		self::ensure_index();
	}
	public static function ensure_index(): void {
		if ( '2' !== get_option( 'sce_index_version' ) ) {
			Inventory::start();
			update_option( 'sce_index_version', '2', false ); } elseif ( ! get_option( 'sce_scan_complete' ) && ! get_option( 'sce_scan_active' ) ) {
			Inventory::start(); }
	}
	public static function intervals( array $s ): array {
		$s['sce_minute'] = array(
			'interval' => 60,
			'display'  => 'SCE every minute',
		);
		return $s; }
	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'sce_link_tick' ) ) {
			wp_schedule_event( time() + 30, 'sce_minute', 'sce_link_tick' ); }
		if ( ! wp_next_scheduled( 'sce_tick' ) ) {
			wp_schedule_event( time() + 60, 'sce_minute', 'sce_tick' ); }
	}
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'sce_tick' );
		wp_clear_scheduled_hook( 'sce_manual_tick' );
		wp_clear_scheduled_hook( 'sce_link_tick' ); }
	public static function boot(): void {
		load_plugin_textdomain( 'seo-content-engine', false, dirname( plugin_basename( SCE_FILE ) ) . '/languages' );
		add_filter( 'cron_schedules', array( self::class, 'intervals' ) );
		if ( is_admin() ) {
			Schema::migrate();
			self::ensure_index();
			self::schedule();
			( new \SEOContentEngine\Admin\Admin() )->register(); }
		add_action( 'transition_post_status', array( Queue::class, 'post_status' ), 20, 3 );
		add_action( 'sce_link_tick', array( \SEOContentEngine\InternalLinks\Engine::class, 'verify_next' ) );
		add_action( 'sce_manual_tick', array( Queue::class, 'tick' ) );
		add_action( 'sce_tick', array( Queue::class, 'tick' ) );
		add_action( 'save_post', array( Inventory::class, 'saved' ), 99, 3 );
		add_action( 'before_delete_post', array( Inventory::class, 'remove' ) );
		add_action( 'before_delete_post', array( Queue::class, 'deleted' ) );
		add_action( 'updated_post_meta', array( Inventory::class, 'meta_changed' ), 99, 4 );
		add_action( 'added_post_meta', array( Inventory::class, 'meta_changed' ), 99, 4 );
		add_action( 'deleted_post_meta', array( Inventory::class, 'meta_changed' ), 99, 4 );
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'seo-content-engine/v1',
					'/status',
					array(
						'methods'             => 'GET',
						'permission_callback' => static fn() => current_user_can( 'manage_options' ),
						'callback'            => static fn() => rest_ensure_response(
							array(
								'version'   => SCE_VERSION,
								'seo'       => \SEOContentEngine\SEO\Metadata::active(),
								'inventory' => Inventory::count(),
							)
						),
					)
				);
			}
		);
	}
}
