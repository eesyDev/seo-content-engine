<?php
namespace SEOContentEngine\Scheduler;

use SEOContentEngine\Core\Settings;
use SEOContentEngine\Database\Schema;
use SEOContentEngine\Content\{Assistant, Generator, Inventory, Planner};
use SEOContentEngine\Security\Lock;
defined( 'ABSPATH' ) || exit;
final class Queue {
	public static function enqueue( array $d, int $plan = 0 ): int|\WP_Error {
		global $wpdb;
		$d['language'] = \SEOContentEngine\Core\Language::resolve( $d['language'] );
		if ( is_wp_error( $d['language'] ) ) {
			return $d['language']; }
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('queued','generating')", Schema::table( 'generation_jobs' ) ) ) >= 100 ) {
			return new \WP_Error( 'queue_full', 'Queue limited to 100 pending jobs.' ); }
		$fingerprint = hash( 'sha256', implode( '|', array( implode( ' ', \SEOContentEngine\Content\Overlap::tokens( $d['keyword'] ) ), $d['language'], $d['intent'] ) ) );
		$previous    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE fingerprint=%s', Schema::table( 'generation_jobs' ), $fingerprint ), ARRAY_A );
		if ( $previous ) {
			$post = $previous['post_id'] ? get_post( $previous['post_id'] ) : null;
			if ( 'rejected' === $previous['status'] || ( $previous['post_id'] && ( ! $post || 'trash' === $post->post_status ) ) ) {
				self::retire( (int) $previous['id'] );
			} elseif ( 'completed' === $previous['status'] ) {
				// Finished planning work has no draft to protect: keep its history, allow a new run.
				self::retire( (int) $previous['id'], 'completed' ); } else {
				return new \WP_Error( 'duplicate', 'An active job or retained draft already exists for this keyword, intent and locale. Retry the existing failed job or cancel it first.' ); }
		}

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
	public static function retire( int $id, string $status = 'rejected' ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'generation_jobs' ),
			array(
				'fingerprint' => hash( 'sha256', 'retired-job:' . $id ),
				'status'      => $status,
			),
			array( 'id' => $id )
		);
	}
	public static function deleted( int $post_id ): void {
		$id = (int) get_post_meta( $post_id, '_sce_job_id', true );
		if ( $id ) {
			global $wpdb;
			$owned_post = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM %i WHERE id=%d', Schema::table( 'generation_jobs' ), $id ) );
			if ( $owned_post === $post_id ) {
				self::retire( $id ); }
		}
	}
	public static function enqueue_smart( array $rows ): int|\WP_Error {
		$payload = array(
			'topic'    => 'Smart content plan (' . count( $rows ) . ' keywords)',
			'keyword'  => 'smart-plan:' . hash( 'sha256', wp_json_encode( $rows ) ),
			'language' => get_locale(),
			'intent'   => 'planning',
			'_kind'    => 'smart',
			'rows'     => $rows,
		);
		return self::enqueue( $payload );
	}
	/** Planning work: proposals, interview questions or style rules, never posts. */
	private static function run_helper( array $job, string $kind ): array|\WP_Error {
		if ( ! user_can( (int) $job['author_id'], 'manage_options' ) ) {
			return new \WP_Error( 'permission', 'Planning author no longer has permission.' ); }
		return 'smart' === $kind ? self::run_smart( $job ) : Assistant::run( json_decode( $job['payload'], true ), (int) $job['id'] );
	}
	private static function run_smart( array $job ): array|\WP_Error {
		$payload = json_decode( $job['payload'], true );
		$rows    = \SEOContentEngine\Content\SmartPlanner::propose( $payload['rows'], true, (int) $job['id'] );
		if ( is_wp_error( $rows ) ) {
			return $rows; }
		$ids = array();
		foreach ( $rows as $row ) {
			$id = Planner::create( $row );
			if ( is_wp_error( $id ) ) {
				return $id;
			} $ids[] = $id; }
		return array(
			'post_id'  => 0,
			'plan_ids' => $ids,
			'code'     => 'smart_plan_created',
		);
	}
	public static function post_status( string $new_status, string $old, $post ): void {
		$id = (int) get_post_meta( $post->ID, '_sce_job_id', true );
		if ( ! $id || $new_status === $old ) {
			return; }
		global $wpdb;
		$j = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Schema::table( 'generation_jobs' ), $id ), ARRAY_A );
		if ( ! $j || (int) $j['post_id'] !== (int) $post->ID ) {
			return; }
		if ( 'trash' === $new_status ) {
			self::retire( $id ); }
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
	/** A failed attempt keeps its paid answer; a later attempt without one keeps the earlier answer. */
	private static function with_answer( array $result, array $j, ?\WP_Error $error = null ): array {
		$data   = $error ? $error->get_error_data() : null;
		$answer = is_array( $data ) ? (string) ( $data['answer'] ?? '' ) : '';
		if ( '' === trim( $answer ) ) {
			$answer = (string) ( json_decode( $j['result'], true )['answer'] ?? '' ); }
		return '' === trim( $answer ) ? $result : array_merge( $result, array( 'answer' => $answer ) );
	}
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
					self::with_answer(
						array(
							'code'    => $existing ? 'recovered' : 'interrupted',
							'message' => 'Interrupted worker. Review draft and provider usage before explicit retry.',
						),
						$stale
					),
					(int) ( $existing[0] ?? 0 )
				);
			}
			if ( get_option( 'sce_scan_active' ) ) {
				Inventory::batch();
				if ( ! get_option( 'sce_scan_complete' ) ) {
					return; }
			}
			$j = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'queued' AND available_at <= %s ORDER BY id LIMIT 1", $t, current_time( 'mysql', true ) ), ARRAY_A );
			if ( ! $j ) {
				delete_option( 'sce_runtime_blocked' );
				return; }
			\SEOContentEngine\Core\Runtime::extend();
			if ( ! \SEOContentEngine\Core\Runtime::ready() ) {
				update_option( 'sce_runtime_blocked', time(), false );
				return; }
			delete_option( 'sce_runtime_blocked' );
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
			$kind = (string) ( json_decode( $j['payload'], true )['_kind'] ?? '' );
			$r    = '' !== $kind ? self::run_helper( $j, $kind ) : Generator::run( $j );
			if ( is_wp_error( $r ) ) {
				$code = $r->get_error_code();
				if ( 'temporary' === $code && (int) $j['attempts'] < (int) Settings::get()['retries'] ) {
					$wpdb->update(
						$t,
						array(
							'status'       => 'queued',
							'available_at' => gmdate( 'Y-m-d H:i:s', time() + min( 3600, 60 * ( 2 ** (int) $j['attempts'] ) ) ),
							'result'       => wp_json_encode(
								self::with_answer(
									array(
										'code'    => 'retry_scheduled',
										'message' => 'Transient failure; previous cost reservation retained.',
									),
									$j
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
						self::with_answer(
							array(
								'code'    => $code,
								'message' => $r->get_error_message(),
							),
							$j,
							$r
						)
					); }
			} else {
				self::finish( $j, '' !== $kind ? 'completed' : 'draft', $r, (int) $r['post_id'] ); }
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
			if ( 'rejected' === $status ) {
				self::retire( $id ); }
			Settings::log( $action, 'editor_action', $id );
			return true;
		} finally {
			$lock->release(); }
	}
}
