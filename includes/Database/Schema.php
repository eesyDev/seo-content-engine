<?php
namespace SEOContentEngine\Database;

defined( 'ABSPATH' ) || exit;
final class Schema {
	public static function table( string $name ): string {
		global $wpdb;
		if ( ! in_array( $name, array( 'content_inventory', 'content_plan', 'generation_jobs', 'usage', 'logs', 'gsc_metrics' ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown table' ); }
		return $wpdb->prefix . 'sce_' . $name;
	}
	public static function migrate(): void {
		if ( '1' === get_option( 'sce_db_version' ) ) {
			return; }
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c           = $wpdb->get_charset_collate();
		$definitions = array(
			'content_inventory' => 'post_id bigint(20) unsigned NOT NULL, url text NOT NULL, post_type varchar(64) NOT NULL, status varchar(32) NOT NULL, title text NOT NULL, h1 text NOT NULL, seo_title text NOT NULL, description text NOT NULL, excerpt text NOT NULL, keywords text NOT NULL, intent varchar(100) NOT NULL, language varchar(32) NOT NULL, categories text NOT NULL, published_at datetime NULL, modified_at datetime NULL, canonical text NOT NULL, robots text NOT NULL, links longtext NOT NULL, content_hash varchar(64) NOT NULL, PRIMARY KEY  (post_id), KEY type_status (post_type,status), KEY language (language)',
			'content_plan'      => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT, topic text NOT NULL, keyword text NOT NULL, data longtext NOT NULL, status varchar(32) NOT NULL DEFAULT 'idea', planned_at datetime NULL, priority int NOT NULL DEFAULT 0, created_at datetime NOT NULL, PRIMARY KEY  (id), KEY status_date (status,planned_at)",
			'generation_jobs'   => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT, plan_id bigint(20) unsigned NOT NULL DEFAULT 0, fingerprint varchar(64) NOT NULL, status varchar(32) NOT NULL, payload longtext NOT NULL, result longtext NOT NULL, attempts int NOT NULL DEFAULT 0, post_id bigint(20) unsigned NOT NULL DEFAULT 0, author_id bigint(20) unsigned NOT NULL, available_at datetime NOT NULL, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY  (id), UNIQUE KEY fingerprint (fingerprint), KEY status_available (status,available_at)',
			'usage'             => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT, job_id bigint(20) unsigned NOT NULL, model varchar(191) NOT NULL, input_tokens bigint(20) NOT NULL DEFAULT 0, output_tokens bigint(20) NOT NULL DEFAULT 0, reserved decimal(16,8) NOT NULL DEFAULT 0, cost decimal(16,8) NULL, state varchar(32) NOT NULL, created_at datetime NOT NULL, PRIMARY KEY  (id), KEY created_state (created_at,state), KEY job_id (job_id)',
			'logs'              => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT, event varchar(64) NOT NULL, job_id bigint(20) unsigned NOT NULL DEFAULT 0, message text NOT NULL, created_at datetime NOT NULL, PRIMARY KEY  (id), KEY created_at (created_at)',
			'gsc_metrics'       => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT, date date NOT NULL, page_hash varchar(64) NOT NULL, query_hash varchar(64) NOT NULL, data longtext NOT NULL, PRIMARY KEY  (id), UNIQUE KEY metric (date,page_hash,query_hash)',
		);
		foreach ( $definitions as $name => $definition ) {
			dbDelta( 'CREATE TABLE ' . self::table( $name ) . ' (' . str_replace( ', ', ",\n", $definition ) . ") $c;" );
		}
		update_option( 'sce_db_version', '1', false );
	}
}
