<?php
namespace SEOContentEngine\Providers;

use SEOContentEngine\Core\Settings;
defined( 'ABSPATH' ) || exit;
final class Registry {
	public static function all(): array {
		return apply_filters(
			'sce_providers',
			array(
				'openai'    => new OpenAI\Client(),
				'anthropic' => new Anthropic\Client(),
			)
		); }
	/** After usage is settled: a cut-off or declined answer is a clear, explained failure, not "invalid JSON". */
	public static function incomplete( array $response ): ?\WP_Error {
		$stop = (string) ( $response['stop_reason'] ?? '' );
		if ( 'max_tokens' === $stop ) {
			return new \WP_Error( 'truncated', 'The AI answer hit the maximum completion tokens and was cut off. Increase "Maximum completion tokens" (16000 is a good start for Claude) and retry.' ); }
		if ( 'refusal' === $stop ) {
			return new \WP_Error( 'refusal', 'The AI model declined this request. Rephrase the topic or instructions, or try another model.' ); }
		return null;
	}
	public static function current(): Provider {
		$p = self::all()[ Settings::get()['provider'] ] ?? null;
		if ( ! $p instanceof Provider ) {
			throw new \RuntimeException( 'Provider unavailable' ); }
		return $p;
	}
}
