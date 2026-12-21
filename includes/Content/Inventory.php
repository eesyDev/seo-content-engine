<?php
namespace SEOContentEngine\Content;

use SEOContentEngine\Core\Settings;
use SEOContentEngine\Database\Schema;
use SEOContentEngine\SEO\Metadata;
defined( 'ABSPATH' ) || exit;
final class Inventory {
	public static function count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'content_inventory' ) ) ); }
	public static function remove( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'content_inventory' ), array( 'post_id' => $id ) ); }
	public static function meta_changed( $meta, $id, $key, $value ): void {
		if ( preg_match( '/^(?:_yoast_wpseo_|rank_math_|_sce_excluded|_sce_intent|_sce_primary_keyword|_sce_language)/', $key ) ) {
			self::saved( (int) $id, get_post( $id ), true ); }
	}
	public static function saved( int $id, $post, bool $update ): void {
		if ( ! $post || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return; }
		if ( ! in_array( $post->post_type, Settings::types(), true ) || in_array( $id, wp_parse_id_list( Settings::get()['excluded_ids'] ), true ) || get_post_meta( $id, '_sce_excluded', true ) || ! in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) ) {
			self::remove( $id );
			return; }
		global $wpdb;
		$seo     = Metadata::read( $id );
		$content = (string) apply_filters( 'sce_inventory_content', $post->post_content, $post );
		preg_match( '/<h1\b[^>]*>(.*?)<\/h1>/is', $content, $h );
		preg_match_all( '/href=["\']([^"\']+)["\']/i', $content, $links );
		$terms = wp_get_post_terms( $id, get_object_taxonomies( $post->post_type ), array( 'fields' => 'names' ) );
		$wpdb->replace(
			Schema::table( 'content_inventory' ),
			array(
				'post_id'      => $id,
				'url'          => get_permalink( $id ),
				'post_type'    => $post->post_type,
				'status'       => $post->post_status,
				'title'        => $post->post_title,
				'h1'           => wp_strip_all_tags( $h[1] ?? $post->post_title ),
				'seo_title'    => $seo['seo_title'],
				'description'  => $seo['description'],
				'keywords'     => $seo['keywords'] ?: get_post_meta( $id, '_sce_primary_keyword', true ),
				'intent'       => get_post_meta( $id, '_sce_intent', true ) ?: 'unknown',
				'excerpt'      => mb_substr( wp_strip_all_tags( strip_shortcodes( $content ) ), 0, 1600 ),
				'language'     => Settings::language( $id ),
				'canonical'    => $seo['canonical'],
				'robots'       => $seo['robots'],
				'categories'   => is_wp_error( $terms ) ? '' : implode( ', ', $terms ),
				'published_at' => $post->post_date_gmt,
				'modified_at'  => $post->post_modified_gmt,
				'links'        => wp_json_encode( array_values( array_filter( $links[1] ?? array(), static fn( $url ) => wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ),
				'content_hash' => hash( 'sha256', $content ),
			)
		);
	}
	public static function start(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id NOT IN (SELECT ID FROM %i)', Schema::table( 'content_inventory' ), $wpdb->posts ) );
		$types = Settings::types();
		if ( $types ) {
			$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$sql          = 'DELETE FROM %i WHERE post_type NOT IN (' . $placeholders . ')';
			$wpdb->query( $wpdb->prepare( $sql, array_merge( array( Schema::table( 'content_inventory' ) ), $types ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only generated placeholders, all values prepared.
		} else {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Schema::table( 'content_inventory' ) ) ); }
		foreach ( wp_parse_id_list( Settings::get()['excluded_ids'] ) as $id ) {
			self::remove( $id ); }
		update_option( 'sce_scan_cursor', 0, false );
		update_option( 'sce_scan_active', true, false );
	}
	public static function batch(): int {
		global $wpdb;
		$types  = Settings::types();
		$size   = 100;
		$cursor = (int) get_option( 'sce_scan_cursor', 0 );
		$ids    = array();
		if ( $types ) {
			$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$sql          = "SELECT ID FROM %i WHERE ID > %d AND post_type IN ($placeholders) AND post_status IN ('publish','draft','pending','future','private') ORDER BY ID LIMIT %d";
			$ids          = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( $wpdb->posts, $cursor ), $types, array( $size ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic list contains placeholders only.
		}
		foreach ( $ids as $id ) {
			self::saved( (int) $id, get_post( $id ), true ); }
		if ( $ids ) {
			update_option( 'sce_scan_cursor', (int) end( $ids ), false ); }
		if ( count( $ids ) < $size ) {
			update_option( 'sce_scan_active', false, false );
			update_option( 'sce_scan_complete', time(), false );
			Settings::log( 'inventory', 'scan_complete' );
		}
		return count( $ids );
	}
	public static function candidates( string $topic, string $language, int $limit = 8 ): array {
		global $wpdb;
		$language = \SEOContentEngine\Core\Language::resolve( $language );
		if ( is_wp_error( $language ) ) {
			throw new \InvalidArgumentException( esc_html( $language->get_error_message() ) ); }
		// Rank all IDs/titles in bounded batches; retain only top candidates, then hydrate short summaries.
		$cursor = 0;
		$top    = array();
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id,title,h1,keywords,intent,url FROM %i WHERE post_id > %d AND status = %s AND language = %s ORDER BY post_id LIMIT 250', Schema::table( 'content_inventory' ), $cursor, 'publish', $language ), ARRAY_A );
			foreach ( $rows as $r ) {
				$cursor     = (int) $r['post_id'];
				$r['score'] = Overlap::score( $topic, $r );
				$top[]      = $r; }
			usort( $top, static fn( $a, $b ) => $b['score'] <=> $a['score'] );
			$top = array_slice( $top, 0, $limit );
		} while ( count( $rows ) === 250 );
		foreach ( $top as &$r ) {
			$r = array_merge( $r, $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', Schema::table( 'content_inventory' ), $r['post_id'] ), ARRAY_A ) ?: array() ); }
		return $top;
	}
}
