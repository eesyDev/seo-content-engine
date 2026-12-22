<?php
namespace SEOContentEngine\Providers\OpenAI;

use SEOContentEngine\Core\Settings;
use SEOContentEngine\Providers\Provider;
defined( 'ABSPATH' ) || exit;
final class Client implements Provider {
	public function test(): bool|\WP_Error {
		$s = Settings::get();
		if ( ! Settings::key() || ! $s['model'] ) {
			return new \WP_Error( 'configuration', 'Set API key and model.' ); }
		$r = wp_safe_remote_get(
			'https://api.openai.com/v1/models/' . rawurlencode( $s['model'] ),
			array(
				'headers'     => array( 'Authorization' => 'Bearer ' . Settings::key() ),
				'timeout'     => 15,
				'redirection' => 0,
			)
		);
		return ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) ? true : new \WP_Error( 'connection', 'Connection or model access failed. Check server networking, key and model.' );
	}
	public function generate( string $system, string $user ): array|\WP_Error {
		$s       = Settings::get();
		$timeout = \SEOContentEngine\Core\Runtime::timeout( (int) $s['timeout'] );
		if ( $timeout < 5 ) {
			return new \WP_Error( 'runtime_budget', 'Not enough worker runtime remains. Use CLI cron or increase the hosting execution limit.', array( 'charge' => 'none' ) ); }
		$r = wp_safe_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'headers'             => array(
					'Authorization' => 'Bearer ' . Settings::key(),
					'Content-Type'  => 'application/json',
				),
				'timeout'             => $timeout,
				'redirection'         => 0,
				'limit_response_size' => 1000000,
				'body'                => wp_json_encode(
					array(
						'model'                 => $s['model'],
						'store'                 => false,
						'max_completion_tokens' => $s['max_output'],
						'response_format'       => array( 'type' => 'json_object' ),
						'messages'              => array(
							array(
								'role'    => 'system',
								'content' => $system,
							),
							array(
								'role'    => 'user',
								'content' => $user,
							),
						),
					)
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return new \WP_Error( 'uncertain_charge', 'Remote request failed; reserved cost retained. Review provider usage before retrying.' ); }
		$status = wp_remote_retrieve_response_code( $r );
		if ( 200 !== $status ) {
			return new \WP_Error(
				in_array( $status, array( 429, 500, 502, 503, 504 ), true ) ? 'temporary' : 'api_error',
				'AI request failed (HTTP ' . (int) $status . ').',
				array(
					'charge'      => in_array( $status, array( 400, 401 ), true ) ? 'none' : 'unknown',
					'http_status' => $status,
				)
			); }
		$b = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $b ) || ! isset( $b['usage']['prompt_tokens'], $b['usage']['completion_tokens'] ) ) {
			return new \WP_Error( 'uncertain_charge', 'Missing usage; reserved cost retained.' ); }
		return array(
			'content'       => (string) ( $b['choices'][0]['message']['content'] ?? '' ),
			'input_tokens'  => max( 0, (int) $b['usage']['prompt_tokens'] ),
			'output_tokens' => max( 0, (int) $b['usage']['completion_tokens'] ),
			'stop_reason'   => array(
				'length'         => 'max_tokens',
				'content_filter' => 'refusal',
			)[ (string) ( $b['choices'][0]['finish_reason'] ?? '' ) ] ?? (string) ( $b['choices'][0]['finish_reason'] ?? '' ),
		);
	}
}
