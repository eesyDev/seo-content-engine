<?php
namespace SEOContentEngine\Content;

defined( 'ABSPATH' ) || exit;
final class Overlap {
	public static function tokens( string $text ): array {
		return array_values( array_unique( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( urldecode( wp_strip_all_tags( $text ) ) ), -1, PREG_SPLIT_NO_EMPTY ) ?: array() ) );
	}
	private static function significant_tokens( string $text ): array {
		$stops = class_exists( '\WP_Query' ) ? ( new SearchStopwords() )->words() : array();
		return array_values( array_unique( array_map( array( self::class, 'stem' ), array_diff( self::tokens( $text ), $stops ) ) ) );
	}
	/**
	 * Light, conservative inflection folding for Cyrillic words only, so that
	 * "разработка сайтов" and "разработку сайта" compare as the same topic.
	 * Strips one common case/number ending; the stem must keep at least 3 letters.
	 * Latin-script and other tokens are returned unchanged.
	 */
	public static function stem( string $token ): string {
		if ( ! preg_match( '/^\p{Cyrillic}+$/u', $token ) || mb_strlen( $token ) < 4 ) {
			return $token; }
		foreach ( array( 'иями', 'ями', 'ами', 'ией', 'иям', 'иях', 'ого', 'его', 'ому', 'ему', 'ыми', 'ими', 'ия', 'ии', 'ию', 'ий', 'ов', 'ев', 'ей', 'ом', 'ем', 'ам', 'ям', 'ах', 'ях', 'ой', 'ый', 'ая', 'яя', 'ое', 'ее', 'ые', 'ие', 'ую', 'юю', 'а', 'я', 'ы', 'и', 'у', 'ю', 'е', 'о', 'ь' ) as $ending ) {
			if ( str_ends_with( $token, $ending ) && mb_strlen( $token ) - mb_strlen( $ending ) >= 3 ) {
				return mb_substr( $token, 0, mb_strlen( $token ) - mb_strlen( $ending ) ); }
		}
		return $token;
	}
	public static function similarity( string $a, string $b ): float {
		$x = self::significant_tokens( $a );
		$y = self::significant_tokens( $b );
		return $x && $y ? count( array_intersect( $x, $y ) ) / count( array_unique( array_merge( $x, $y ) ) ) : 0;
	}
	public static function score( string $topic, array $r ): float {
		$score = max( self::similarity( $topic, $r['title'] ), self::similarity( $topic, $r['h1'] ), self::similarity( $topic, $r['keywords'] ), self::similarity( $topic, (string) wp_parse_url( $r['url'], PHP_URL_PATH ) ) );
		$terms = self::significant_tokens( $topic );
		// A short substantive topic can be fully covered by a longer existing title.
		// Direction matters: a generic short candidate must not match every longer topic.
		if ( count( $terms ) >= 2 ) {
			foreach ( array( 'title', 'h1', 'keywords' ) as $field ) {
				if ( ! array_diff( $terms, self::significant_tokens( $r[ $field ] ) ) ) {
					return 1.0;
				}
			}
		}
		return $score;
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
