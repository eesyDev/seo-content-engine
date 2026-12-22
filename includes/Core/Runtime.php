<?php
namespace SEOContentEngine\Core;
defined( 'ABSPATH' ) || exit;
final class Runtime {
	/** Seconds kept for validation and saving after the provider answers. */
	private const CLEANUP = 8;
	/** A full article rarely arrives faster; a shorter window risks a paid request with no draft. */
	private const USEFUL = 60;
	private static function elapsed(): float {
		return max( 0, microtime( true ) - (float) ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime( true ) ) );
	}
	/** Background worker only: ask PHP for enough time to wait for the configured provider timeout. */
	public static function extend(): void {
		$wanted = (int) Settings::get()['timeout'];
		if ( self::timeout( $wanted ) >= $wanted || ! apply_filters( 'sce_extend_runtime', true ) || ! function_exists( 'set_time_limit' ) ) {
			return; }
		// PHP restarts its timer here. Including the elapsed time keeps timeout() correct, which counts from the request start.
		@set_time_limit( (int) ceil( self::elapsed() ) + $wanted + self::CLEANUP + 30 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Hosting may forbid it; ready() then keeps the job queued.
	}
	public static function timeout( int $configured ): int {
		$limit = (int) ini_get( 'max_execution_time' );
		return $limit > 0 ? max( 0, min( $configured, (int) floor( $limit - self::elapsed() - self::CLEANUP ) ) ) : $configured;
	}
	/** False means a paid request would probably be cut off, so it must not start. A lower configured timeout is an explicit choice. */
	public static function ready(): bool {
		$wanted = (int) Settings::get()['timeout'];
		return self::timeout( $wanted ) >= min( $wanted, self::USEFUL ); }
}
