<?php
namespace SEOContentEngine\Security;

defined( 'ABSPATH' ) || exit;
final class Lock {
	private string $token = '';
	public function acquire(): bool {
		global $wpdb;
		$old = get_option( 'sce_worker_lock' );
		if ( is_array( $old ) && (int) $old['expires'] < time() ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", 'sce_worker_lock', maybe_serialize( $old ) ) );
			wp_cache_delete( 'sce_worker_lock', 'options' );
		}
		$this->token = wp_generate_uuid4();
		return add_option(
			'sce_worker_lock',
			array(
				'token'   => $this->token,
				'expires' => time() + 900,
			),
			'',
			false
		);
	}
	public function release(): void {
		global $wpdb;
		$old = get_option( 'sce_worker_lock' );
		if ( is_array( $old ) && $this->token === $old['token'] ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", 'sce_worker_lock', maybe_serialize( $old ) ) );
			wp_cache_delete( 'sce_worker_lock', 'options' );
		}
	}
}
