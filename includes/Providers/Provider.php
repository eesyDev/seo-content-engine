<?php
namespace SEOContentEngine\Providers;

defined( 'ABSPATH' ) || exit;
interface Provider {
	/** Return content (JSON string), input_tokens and output_tokens, or a safe WP_Error. */
	public function generate( string $system, string $user ): array|\WP_Error;
	public function test(): bool|\WP_Error;
}
