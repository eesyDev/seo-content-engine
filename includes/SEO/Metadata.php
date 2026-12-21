<?php
namespace SEOContentEngine\SEO;

defined( 'ABSPATH' ) || exit;
final class Metadata {
	public static function active(): string {
		$yoast = defined( 'WPSEO_VERSION' );
		$rank  = defined( 'RANK_MATH_VERSION' );
		return $yoast && $rank ? 'conflict' : ( $yoast ? 'yoast' : ( $rank ? 'rankmath' : 'none' ) );
	}
	public static function read( int $id ): array {
		$p = self::active();
		$m = static fn( $k ) => get_post_meta( $id, $k, true );
		$d = array(
			'seo_title'   => '',
			'description' => '',
			'keywords'    => '',
			'canonical'   => get_permalink( $id ),
			'robots'      => '',
		);
		if ( 'yoast' === $p ) {
			$d = array(
				'seo_title'   => $m( '_yoast_wpseo_title' ),
				'description' => $m( '_yoast_wpseo_metadesc' ),
				'keywords'    => $m( '_yoast_wpseo_focuskw' ),
				'canonical'   => $m( '_yoast_wpseo_canonical' ) ?: get_permalink( $id ),
				'robots'      => '1' === (string) $m( '_yoast_wpseo_meta-robots-noindex' ) ? 'noindex' : '',
			);
			if ( '2' !== (string) $m( '_yoast_wpseo_meta-robots-noindex' ) && class_exists( '\WPSEO_Options' ) ) {
				$t = \WPSEO_Options::get( 'wpseo_titles' );
				if ( ! empty( $t[ 'noindex-' . get_post_type( $id ) ] ) ) {
					$d['robots'] = 'noindex'; }
			}
		} elseif ( 'rankmath' === $p ) {
			$raw_robots = $m( 'rank_math_robots' );
			$r          = is_array( $raw_robots ) ? array_filter( $raw_robots, 'is_string' ) : array();
			if ( ! $r ) {
				$options = (array) get_option( 'rank-math-options-titles', array() );
				$custom  = $options[ 'pt_' . get_post_type( $id ) . '_custom_robots' ] ?? false;
				$r       = (array) ( in_array( $custom, array( true, 1, '1', 'on' ), true ) ? ( $options[ 'pt_' . get_post_type( $id ) . '_robots' ] ?? array() ) : ( $options['robots_global'] ?? array() ) ); }
			$d = array(
				'seo_title'   => $m( 'rank_math_title' ),
				'description' => $m( 'rank_math_description' ),
				'keywords'    => $m( 'rank_math_focus_keyword' ),
				'canonical'   => $m( 'rank_math_canonical_url' ) ?: get_permalink( $id ),
				'robots'      => implode( ',', array_filter( $r, 'is_string' ) ),
			);
		}
		if ( 'conflict' === $p || ! get_option( 'blog_public' ) || $m( '_sce_excluded' ) ) {
			$d['robots'] = 'noindex'; }
		return apply_filters( 'sce_inventory_seo', $d, $id );
	}
	/** Only called for the new draft created by this job. Never writes canonical or robots. */
	public static function write( int $id, array $d ): void {
		$p    = self::active();
		$keys = 'yoast' === $p ? array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw' ) : ( 'rankmath' === $p ? array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' ) : array( '_sce_seo_title', '_sce_meta_description', '_sce_primary_keyword' ) );
		foreach ( array( 'seo_title', 'meta_description', 'primary_keyword' ) as $i => $field ) {
			update_post_meta( $id, $keys[ $i ], $d[ $field ] ); }
	}
}
