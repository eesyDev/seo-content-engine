<?php
namespace SEOContentEngine\Content;

defined( 'ABSPATH' ) || exit;
final class Overlap {
	public static function tokens( string $text ): array {
		return array_values( array_unique( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( urldecode( wp_strip_all_tags( $text ) ) ), -1, PREG_SPLIT_NO_EMPTY ) ?: array() ) );
	}
	public static function similarity( string $a, string $b ): float {
		$x = self::tokens( $a );
		$y = self::tokens( $b );
		return $x && $y ? count( array_intersect( $x, $y ) ) / max( 1, min( count( $x ), count( $y ) ) ) : 0;
	}
	public static function score( string $topic, array $r ): float {
		return max( self::similarity( $topic, $r['title'] ), self::similarity( $topic, $r['h1'] ), self::similarity( $topic, $r['keywords'] ), self::similarity( $topic, (string) wp_parse_url( $r['url'], PHP_URL_PATH ) ) );
	}
	public static function level( float $score ): string {
		return $score >= .8 ? 'high' : ( $score >= .45 ? 'medium' : 'low' ); }
	public static function report( array $rows ): array {
		return array_map(
			static fn( $r ) => array(
				'post_id' => $r['post_id'],
				'title'   => $r['title'],
				'url'     => $r['url'],
				'level'   => self::level( $r['score'] ),
				'score'   => round( $r['score'], 2 ),
			),
			$rows
		);
	}
}
