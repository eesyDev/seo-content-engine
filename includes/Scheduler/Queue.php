<?php
namespace SEOContentEngine\Scheduler;

use SEOContentEngine\Core\Settings;
use SEOContentEngine\Database\Schema;
use SEOContentEngine\Content\{Generator, Inventory, Planner};
use SEOContentEngine\Security\Lock;
defined( 'ABSPATH' ) || exit;
final class Queue {
	public static function enqueue( array $d, int $plan = 0 ): int|\WP_Error {
		global $wpdb;
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('queued','generating')", Schema::table( 'generation_jobs' ) ) ) >= 100 ) {
			return new \WP_Error( 'queue_full', 'Queue limited to 100 pending jobs.' ); }
		$fingerprint = hash( 'sha256', implode( '|', array( implode( ' ', \SEOContentEngine\Content\Overlap::tokens( $d['keyword'] ) ), $d['language'], $d['intent'] ) ) );
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE fingerprint=%s', Schema::table( 'generation_jobs' ), $fingerprint ) ) ) {
			return new \WP_Error( 'duplicate', 'This keyword, intent and language already has a job. Review the existing job.' ); }
		$previous_errors = $wpdb->suppress_errors( true );
		$ok              = $wpdb->insert(
			Schema::table( 'generation_jobs' ),
			array(
				'plan_id'      => $plan,
				'fingerprint'  => $fingerprint,
				'status'       => 'queued',
				'payload'      => wp_json_encode( $d ),
				'result'       => '{}',
				'author_id'    => get_current_user_id(),
				'available_at' => current_time( 'mysql', true ),
				'created_at'   => current_time( 'mysql', true ),
				'updated_at'   => current_time( 'mysql', true ),
			)
		);
		$wpdb->suppress_errors( $previous_errors );
		if ( ! $ok ) {
			return new \WP_Error( 'duplicate', 'This keyword, intent and language already has a job. Review the existing job.' ); }
		$id = (int) $wpdb->insert_id;
		self::plan_status( $plan, 'queued' );
		Settings::log( 'queued', 'job_queued', $id );
		return $id;
	}
	public static function post_status( string $new_status, string $old, $post ): void {
		$id = (int) get_post_meta( $post->ID, '_sce_job_id', true );
		if ( ! $id || $new_status === $old ) {
			return; }
		global $wpdb;
		$j = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Schema::table( 'generation_jobs' ), $id ), ARRAY_A );
		if ( ! $j || (int) $j['post_id'] !== (int) $post->ID ) {
			return; }
		$status = 'publish' === $new_status ? 'published' : ( 'draft' === $new_status ? 'draft' : ( 'trash' === $new_status ? 'rejected' : 'review' ) );
		$wpdb->update(
			Schema::table( 'generation_jobs' ),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id )
		);
		self::plan_status( (int) $j['plan_id'], $status );
	}

	public static function plan_status( int $id, string $status ): void {
		if ( $id ) {
			global $wpdb;
			$wpdb->update( Schema::table( 'content_plan' ), array( 'status' => $status ), array( 'id' => $id ) ); } }
	private static function finish( array $j, string $status, array $result, int $post = 0 ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'generation_jobs' ),
			array(
				'status'     => $status,
				'result'     => wp_json_encode( $result ),
				'post_id'    => $post,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $j['id'] )
		);
		self::plan_status( (int) $j['plan_id'], $status );
		Settings::log( $status, $result['code'] ?? 'draft_created', (int) $j['id'] );
	}
	public static function tick(): void {
		$lock = new Lock();
		if ( ! $lock->acquire() ) {
			return; }
		try {
			global $wpdb;
			$t = Schema::table( 'generation_jobs' );
			// Any previous generating job without the lease is ambiguous. Recover existing draft; never repeat remote calls silently.
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'generating'", $t ), ARRAY_A ) as $stale ) {
				$existing = get_posts(
					array(
						'post_type'      => 'any',
						'post_status'    => array( 'draft', 'publish', 'pending', 'future', 'private', 'trash' ),
						'meta_key'       => '_sce_job_id',
						'meta_value'     => $stale['id'],
						'fields'         => 'ids',
						'posts_per_page' => 1,
					)
				);
				self::finish(
					$stale,
					$existing ? 'draft' : 'failed',
					array(
						'code'    => $existing ? 'recovered' : 'interrupted',
						'message' => 'Interrupted worker. Review draft and provider usage before explicit retry.',
					),
					(int) ( $existing[0] ?? 0 )
				);
			}
			if ( get_option( 'sce_scan_active' ) ) {
				Inventory::batch();
				return; }
			$j = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'queued' AND available_at <= %s ORDER BY id LIMIT 1", $t, current_time( 'mysql', true ) ), ARRAY_A );
			if ( ! $j ) {
				return; }
			$ok = $wpdb->update(
				$t,
				array(
					'status'     => 'generating',
					'attempts'   => (int) $j['attempts'] + 1,
					'updated_at' => current_time( 'mysql', true ),
				),
				array(
					'id'     => $j['id'],
					'status' => 'queued',
				)
			);
			if ( 1 !== $ok ) {
				return;
			} self::plan_status( (int) $j['plan_id'], 'generating' );
			$r = Generator::run( $j );
			if ( is_wp_error( $r ) ) {
				$code = $r->get_error_code();
				if ( 'temporary' === $code && (int) $j['attempts'] < (int) Settings::get()['retries'] ) {
					$wpdb->update(
						$t,
						array(
							'status'       => 'queued',
							'available_at' => gmdate( 'Y-m-d H:i:s', time() + min( 3600, 60 * ( 2 ** (int) $j['attempts'] ) ) ),
							'result'       => wp_json_encode(
								array(
									'code'    => 'retry_scheduled',
									'message' => 'Transient failure; previous cost reservation retained.',
								)
							),
						),
						array( 'id' => $j['id'] )
					);
					self::plan_status( (int) $j['plan_id'], 'queued' );
				} else {
					self::finish(
						$j,
						'overlap' === $code ? 'review' : 'failed',
						array(
							'code'    => $code,
							'message' => $r->get_error_message(),
						)
					); }
			} else {
				self::finish( $j, 'draft', $r, (int) $r['post_id'] ); }
		} catch ( \Throwable $e ) {
			Settings::log( 'worker_error', 'unexpected_error_review_usage' ); } finally {
			$lock->release(); }
	}
	public static function action( int $id, string $action ): bool|\WP_Error {
		$lock = new Lock();
		if ( ! $lock->acquire() ) {
			return new \WP_Error( 'busy', 'Worker is active. Try again after it finishes.' ); }
		try {
			global $wpdb;
			$t = Schema::table( 'generation_jobs' );
			$j = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ), ARRAY_A );
			if ( ! $j || (int) $j['post_id'] || ! in_array( $j['status'], array( 'queued', 'failed', 'review' ), true ) ) {
				return new \WP_Error( 'state', 'Job cannot be changed in this state.' ); }
			$d = json_decode( $j['payload'], true );
			if ( 'acknowledge' === $action && 'review' === $j['status'] ) {
				$d['overlap_ack'] = true; }
			if ( 'retry' === $action && 'failed' !== $j['status'] ) {
				return new \WP_Error( 'state', 'Only failed jobs can be retried.' ); }
			$status = 'cancel' === $action ? 'rejected' : 'queued';
			$wpdb->update(
				$t,
				array(
					'status'       => $status,
					'payload'      => wp_json_encode( $d ),
					'available_at' => current_time( 'mysql', true ),
				),
				array( 'id' => $id )
			);
			self::plan_status( (int) $j['plan_id'], $status );
			Settings::log( $action, 'editor_action', $id );
			return true;
		} finally {
			$lock->release(); }
	}
}
