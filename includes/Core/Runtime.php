<?php
namespace SEOContentEngine\Core;
defined( 'ABSPATH' ) || exit;
final class Runtime {
	public static function timeout( int $configured ): int {
		$limit   = (int) ini_get( 'max_execution_time' );
		$elapsed = max( 0, microtime( true ) - (float) ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime( true ) ) );
		return $limit > 0 ? max( 0, min( $configured, (int) floor( $limit - $elapsed - 8 ) ) ) : $configured;
	}
	public static function ready(): bool {
		return self::timeout( (int) Settings::get()['timeout'] ) >= 5; }
}
