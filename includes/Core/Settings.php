<?php
namespace SEOContentEngine\Core;

defined( 'ABSPATH' ) || exit;
final class Settings {
	public const PROFILE = array( 'company_name', 'website', 'language', 'country', 'cities', 'currency', 'description', 'services', 'audience', 'verified_advantages', 'prices', 'cases', 'contacts', 'cta', 'tone', 'forbidden_claims', 'commercial_pages', 'service_pages', 'case_pages', 'contact_pages', 'competitors', 'instructions' );
	public static function defaults(): array {
		return array(
			'provider'      => 'openai',
			'model'         => '',
			'max_output'    => 6000,
			'timeout'       => 90,
			'retries'       => 1,
			'daily_limit'   => 2,
			'monthly_limit' => 20,
			'input_rate'    => 0,
			'output_rate'   => 0,
			'post_types'    => array( 'post', 'page' ),
			'excluded_ids'  => '',
			'consent'       => false,
			'templates'     => array( 'default' => 'Write useful content for the selected audience. Explain limitations and next steps.' ),
		);
	}
	public static function get(): array {
		return wp_parse_args( get_option( 'sce_settings', array() ), self::defaults() ); }
	public static function profile(): array {
		return wp_parse_args(
			get_option( 'sce_profile', array() ),
			array(
				'website'  => home_url( '/' ),
				'language' => get_locale(),
			)
		); }
	/** Provider => array( wp-config constant / environment variable, stored option ). */
	public const KEYS = array(
		'openai'    => array( 'SCE_OPENAI_API_KEY', 'sce_api_key' ),
		'anthropic' => array( 'SCE_ANTHROPIC_API_KEY', 'sce_anthropic_api_key' ),
	);
	public static function key( string $provider = '' ): string {
		$provider = $provider ?: (string) self::get()['provider'];
		if ( ! isset( self::KEYS[ $provider ] ) ) {
			return (string) apply_filters( 'sce_provider_key', '', $provider ); }
		[ $name, $option ] = self::KEYS[ $provider ];
		return defined( $name ) ? (string) constant( $name ) : ( getenv( $name ) ?: (string) get_option( $option, '' ) );
	}
	public static function types(): array {
		return array_values( array_intersect( self::get()['post_types'], get_post_types( array( 'public' => true ) ) ) );
	}
	public static function language( int $id = 0 ): string {
		if ( $id && function_exists( 'pll_get_post_language' ) ) {
			return Language::canonical( (string) ( pll_get_post_language( $id, 'locale' ) ?: get_locale() ) ); }
		if ( $id && has_filter( 'wpml_post_language_details' ) ) {
			$d = apply_filters( 'wpml_post_language_details', null, $id );
			if ( is_array( $d ) && ! empty( $d['locale'] ) ) {
				return Language::canonical( $d['locale'] ); }
		}
		return Language::canonical( $id && get_post_meta( $id, '_sce_language', true ) ? (string) get_post_meta( $id, '_sce_language', true ) : get_locale() );
	}
	public static function log( string $event, string $message, int $job = 0 ): void {
		global $wpdb;
		// Messages are local fixed codes; never persist remote bodies, prompts, content or exception text.
		$wpdb->insert(
			\SEOContentEngine\Database\Schema::table( 'logs' ),
			array(
				'event'      => sanitize_key( $event ),
				'message'    => sanitize_key( $message ),
				'job_id'     => $job,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}
}
