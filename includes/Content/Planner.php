<?php
namespace SEOContentEngine\Content;

use SEOContentEngine\Core\Settings;
use SEOContentEngine\Database\Schema;
defined( 'ABSPATH' ) || exit;
final class Planner {
	public const TYPES    = array( 'informational_article', 'commercial_landing_page', 'service_page', 'comparison_article', 'pricing_guide', 'case_study', 'faq_article', 'integration_guide', 'industry_landing_page', 'content_update' );
	public const INTENTS  = array( 'informational', 'commercial', 'transactional', 'navigational' );
	public const STATUSES = array( 'idea', 'approved', 'queued', 'generating', 'draft', 'review', 'published', 'failed', 'rejected' );
	public static function clean( array $raw ): array|\WP_Error {
		$d = array();
		foreach ( array( 'topic', 'keyword', 'secondary_keywords', 'intent', 'content_type', 'country', 'city', 'target_url', 'priority', 'planned_at', 'estimated_cost', 'audience', 'language', 'instructions', 'template', 'post_type', 'words' ) as $k ) {
			$d[ $k ] = sanitize_textarea_field( is_scalar( $raw[ $k ] ?? '' ) ? (string) ( $raw[ $k ] ?? '' ) : '' );
		}
		$d['topic']   = $d['topic'] ?: $d['keyword'];
		$d['keyword'] = $d['keyword'] ?: $d['topic'];
		if ( ! $d['topic'] || mb_strlen( $d['topic'] ) > 300 || mb_strlen( $d['keyword'] ) > 300 ) {
			return new \WP_Error( 'topic', 'Topic and keyword required, maximum 300 characters.' ); }
		$d['intent']       = in_array( $d['intent'], self::INTENTS, true ) ? $d['intent'] : 'informational';
		$d['content_type'] = in_array( $d['content_type'], self::TYPES, true ) ? $d['content_type'] : self::TYPES[0];
		$d['post_type']    = $d['post_type'] ?: 'post';
		if ( ! in_array( $d['post_type'], Settings::types(), true ) ) {
			return new \WP_Error( 'post_type', 'Select an enabled public post type.' ); }
		$d['language'] = $d['language'] ?: ( Settings::profile()['language'] ?? get_locale() );
		$d['language'] = \SEOContentEngine\Core\Language::resolve( $d['language'] );
		if ( is_wp_error( $d['language'] ) ) {
			return $d['language']; }
		if ( $d['target_url'] && ( wp_parse_url( $d['target_url'], PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! url_to_postid( $d['target_url'] ) ) ) {
			return new \WP_Error( 'target_url', 'Commercial target must be an existing local publication.' ); }
		$d['words']          = max( 400, min( 5000, (int) ( $d['words'] ?: 1200 ) ) );
		$d['priority']       = max( 0, min( 10, (int) $d['priority'] ) );
		$d['estimated_cost'] = max( 0, (float) $d['estimated_cost'] );
		$d['planned_at']     = $d['planned_at'] && strtotime( $d['planned_at'] ) !== false ? gmdate( 'Y-m-d H:i:s', strtotime( $d['planned_at'] ) ) : null;
		$d['template']       = isset( Settings::get()['templates'][ $d['template'] ] ) ? $d['template'] : 'default';
		$d['overlap_ack']    = ! empty( $raw['overlap_ack'] );
		if ( strlen( wp_json_encode( $d ) ) > 20000 ) {
			return new \WP_Error( 'size', 'Brief too large.' ); }
		$d['interview'] = Assistant::clean_interview( $raw['interview'] ?? array() );
		if ( strlen( wp_json_encode( $d['interview'], JSON_UNESCAPED_UNICODE ) ) > 16000 ) {
			return new \WP_Error( 'size', 'Interview answers are too long; shorten them to 16 KB in total (about 8,000 Russian or 16,000 English characters).' ); }
		return $d;
	}
	/** Changed brief of an existing idea. Planning notes, overlap warnings and interview questions survive an ordinary edit. */
	public static function revise( array $raw, array $old ): array|\WP_Error {
		if ( ! isset( $raw['interview'] ) ) {
			$raw['interview'] = $old['interview'] ?? array(); }
		$d = self::clean( $raw );
		if ( is_wp_error( $d ) ) {
			return $d; }
		$same_topic = array( $d['keyword'], $d['language'] ) === array( $old['keyword'] ?? '', $old['language'] ?? '' );
		if ( ! empty( $old['planning_recommendation'] ) ) {
			$d['planning_recommendation'] = $old['planning_recommendation']; }
		if ( $same_topic ) {
			$d['overlap_ack'] = ! empty( $old['overlap_ack'] ); }
		if ( isset( $old['planning_overlap'] ) ) {
			$d['planning_overlap'] = $same_topic ? $old['planning_overlap'] : Overlap::report( Inventory::candidates( $d['keyword'], $d['language'], 3 ) ); }
		return $d;
	}
	public static function create( array $d ): int|\WP_Error {
		global $wpdb;
		$ok = $wpdb->insert(
			Schema::table( 'content_plan' ),
			array(
				'topic'      => $d['topic'],
				'keyword'    => $d['keyword'],
				'data'       => wp_json_encode( $d ),
				'status'     => 'idea',
				'planned_at' => $d['planned_at'],
				'priority'   => $d['priority'],
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : new \WP_Error( 'database', 'Unable to create plan.' );
	}
	public static function csv( string $file, array $defaults ): array|\WP_Error {
		$h = fopen( $file, 'r' );
		if ( ! $h ) {
			return new \WP_Error( 'csv', 'Cannot read CSV.' ); }
		$header = fgetcsv( $h, 0, ',', '"', '' );
		if ( ! $header ) {
			fclose( $h );
			return new \WP_Error( 'csv', 'CSV header missing.' ); }
		$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] );
		$header    = array_map( 'sanitize_key', $header );
		if ( ! in_array( 'keyword', $header, true ) ) {
			fclose( $h );
			return new \WP_Error( 'csv', 'CSV must have a keyword column.' ); }
		$rows = array();
		while ( true ) {
			$row = fgetcsv( $h, 0, ',', '"', '' );
			if ( false === $row ) {
				break; }
			if ( array( null ) === $row ) {
				continue; }
			if ( count( $row ) !== count( $header ) || count( $rows ) >= 100 ) {
				fclose( $h );
				return new \WP_Error( 'csv', 'Maximum 100 rows; each row must match the header.' ); }
			$d = self::clean( array_merge( $defaults, array_combine( $header, $row ) ) );
			if ( is_wp_error( $d ) ) {
				fclose( $h );
				return $d;
			} $rows[] = $d;
		}
		fclose( $h );
		return $rows;
	}
	/** Proposals only. Locale-independent lexical clustering; intent is editor supplied, never inferred as fact. */
	public static function smart( array $rows ): array {
		$groups = array();
		foreach ( $rows as $r ) {
			$found = false;
			foreach ( $groups as &$g ) {
				if ( $g['intent'] === $r['intent'] && $g['language'] === $r['language'] && Overlap::similarity( $g['keyword'], $r['keyword'] ) >= .65 ) {
					$g['secondary_keywords'] = trim( $g['secondary_keywords'] . ', ' . $r['keyword'], ', ' );
					$found                   = true;
					break; }
			} unset( $g );
			if ( ! $found ) {
				$groups[] = $r; }
		}
		foreach ( $groups as &$g ) {
			$g['planning_overlap'] = Overlap::report( Inventory::candidates( $g['keyword'], $g['language'], 3 ) );
		} unset( $g );
		return $groups;
	}
}
