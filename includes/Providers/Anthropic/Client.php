<?php
/**
 * Claude (Anthropic) Messages API adapter.
 *
 * Uses the WordPress HTTP API instead of the PHP SDK so the plugin stays
 * dependency-free (a bundled Guzzle often conflicts with other plugins) and keeps
 * the same fixed-endpoint, no-redirect, SSRF-safe transport as the OpenAI adapter.
 */
namespace SEOContentEngine\Providers\Anthropic;

use SEOContentEngine\Core\Settings;
use SEOContentEngine\Providers\Provider;
defined( 'ABSPATH' ) || exit;
final class Client implements Provider {
	public const ENDPOINT = 'https://api.anthropic.com/v1/';
	public const VERSION  = '2026-10-21';
	private static function headers(): array {
		return array(
			'x-api-key'         => Settings::key( 'anthropic' ),
			'anthropic-version' => self::VERSION,
			'content-type'      => 'application/json',
		);
	}
	/** Server-side refusal fallbacks exist on the Claude 5 Opus/Sonnet/Fable/Mythos families, not on Haiku. */
	public static function uses_fallbacks( string $model ): bool {
		return (bool) apply_filters( 'sce_anthropic_fallbacks', (bool) preg_match( '/^claude-(?:opus|sonnet|fable|mythos)-5(?:-|$)/', $model ), $model );
	}
	public function test(): bool|\WP_Error {
		$s = Settings::get();
		if ( ! Settings::key( 'anthropic' ) || ! $s['model'] ) {
			return new \WP_Error( 'configuration', 'Set API key and model.' ); }
		// The Models endpoint is free: it verifies the key and that the account can use this model ID.
		$r = wp_safe_remote_get(
			self::ENDPOINT . 'models/' . rawurlencode( $s['model'] ),
			array(
				'headers'     => self::headers(),
				'timeout'     => 15,
				'redirection' => 0,
			)
		);
		return ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) ? true : new \WP_Error( 'connection', 'Connection or model access failed. Check server networking, key and model ID.' );
	}
	public function generate( string $system, string $user ): array|\WP_Error {
		$s       = Settings::get();
		$timeout = \SEOContentEngine\Core\Runtime::timeout( (int) $s['timeout'] );
		if ( $timeout < 5 ) {
			return new \WP_Error( 'runtime_budget', 'Not enough worker runtime remains. Use CLI cron or increase the hosting execution limit.', array( 'charge' => 'none' ) ); }
		$headers = self::headers();
		$body    = array(
			'model'      => $s['model'],
			// Covers thinking and the visible answer together; the budget reservation uses the same bound.
			'max_tokens' => (int) $s['max_output'],
			'system'     => $system,
			'messages'   => array(
				array(
					'role'    => 'user',
					'content' => $user,
				),
			),
		);
		if ( self::uses_fallbacks( (string) $s['model'] ) ) {
			$headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
			$body['fallbacks']         = 'default';
		}
		$r = wp_safe_remote_post(
			self::ENDPOINT . 'messages',
			array(
				'headers'             => $headers,
				'timeout'             => $timeout,
				'redirection'         => 0,
				'limit_response_size' => 2000000,
				'body'                => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $r ) ) {
			return new \WP_Error( 'uncertain_charge', 'Remote request failed; reserved cost retained. Review provider usage before retrying.' ); }
		$status = (int) wp_remote_retrieve_response_code( $r );
		if ( 200 !== $status ) {
			return new \WP_Error(
				in_array( $status, array( 429, 500, 502, 503, 504, 529 ), true ) ? 'temporary' : 'api_error',
				'AI request failed (HTTP ' . $status . ').',
				array(
					// Requests the API rejects before running the model are not billed.
					'charge'      => in_array( $status, array( 400, 401, 403, 404, 413 ), true ) ? 'none' : 'unknown',
					'http_status' => $status,
				)
			); }
		$b = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $b ) || ! isset( $b['usage']['input_tokens'], $b['usage']['output_tokens'] ) ) {
			return new \WP_Error( 'uncertain_charge', 'Missing usage; reserved cost retained.' ); }
		$text = '';
		foreach ( (array) ( $b['content'] ?? array() ) as $block ) {
			// Thinking and fallback blocks are skipped; only the visible answer is used.
			if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) && is_string( $block['text'] ?? null ) ) {
				$text .= $block['text']; }
		}
		$usage = $b['usage'];
		return array(
			'content'       => self::json_object( $text ),
			'input_tokens'  => max( 0, (int) $usage['input_tokens'] + (int) ( $usage['cache_creation_input_tokens'] ?? 0 ) + (int) ( $usage['cache_read_input_tokens'] ?? 0 ) ),
			'output_tokens' => max( 0, (int) $usage['output_tokens'] ),
			'stop_reason'   => (string) ( $b['stop_reason'] ?? '' ),
		);
	}
	/** Accept a JSON object wrapped in a Markdown fence or short prose; the validator still decides. */
	public static function json_object( string $text ): string {
		$text = trim( $text );
		if ( is_array( json_decode( $text, true ) ) ) {
			return $text; }
		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		return false !== $start && false !== $end && $end > $start ? substr( $text, $start, $end - $start + 1 ) : $text;
	}
}
