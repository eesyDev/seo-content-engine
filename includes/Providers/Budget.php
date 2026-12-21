<?php
namespace SEOContentEngine\Providers;

use SEOContentEngine\Core\Settings;
use SEOContentEngine\Database\Schema;
defined( 'ABSPATH' ) || exit;
final class Budget {
	public static function spent( string $since ): float {
		global $wpdb;
		return (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(COALESCE(cost,reserved)),0) FROM %i WHERE created_at >= %s', Schema::table( 'usage' ), $since ) );
	}
	public static function estimate( int $bytes ): float {
		$s = Settings::get();
		// UTF-8 bytes + framing is a conservative input token bound, not a word/token heuristic.
		return ( ( $bytes + 4096 ) * (float) $s['input_rate'] + (int) $s['max_output'] * (float) $s['output_rate'] ) / 1000000;
	}
	/** Caller MUST hold the site-wide worker lock for reservation and the complete API attempt. */
	public static function reserve( int $job, int $bytes ): int|\WP_Error {
		global $wpdb;
		$s      = Settings::get();
		$amount = self::estimate( $bytes );
		if ( $s['input_rate'] <= 0 || $s['output_rate'] <= 0 || $s['daily_limit'] <= 0 || $s['monthly_limit'] <= 0 ) {
			return new \WP_Error( 'rates', 'Set verified model prices and positive daily/monthly limits in USD.' ); }
		if ( self::spent( gmdate( 'Y-m-d 00:00:00' ) ) + $amount > $s['daily_limit'] || self::spent( gmdate( 'Y-m-01 00:00:00' ) ) + $amount > $s['monthly_limit'] ) {
			return new \WP_Error( 'budget', 'Daily or monthly budget exceeded, including unresolved reservations.' ); }
		$ok = $wpdb->insert(
			Schema::table( 'usage' ),
			array(
				'job_id'     => $job,
				'model'      => $s['model'],
				'reserved'   => $amount,
				'state'      => 'reserved',
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : new \WP_Error( 'database', 'Unable to reserve budget.' );
	}
	public static function failed( int $id, \WP_Error $error ): void {
		$data = $error->get_error_data();
		if ( is_array( $data ) && 'none' === ( $data['charge'] ?? '' ) ) {
			global $wpdb;
			$wpdb->update(
				Schema::table( 'usage' ),
				array(
					'state'    => 'not_charged',
					'reserved' => 0,
					'cost'     => 0,
				),
				array( 'id' => $id )
			); }
	}
	public static function settle( int $id, array $r, array $s ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'usage' ),
			array(
				'input_tokens'  => $r['input_tokens'],
				'output_tokens' => $r['output_tokens'],
				'cost'          => ( $r['input_tokens'] * $s['input_rate'] + $r['output_tokens'] * $s['output_rate'] ) / 1000000,
				'state'         => 'charged',
			),
			array( 'id' => $id )
		);
	}
}
