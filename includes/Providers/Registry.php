<?php
namespace SEOContentEngine\Providers;

use SEOContentEngine\Core\Settings;
defined( 'ABSPATH' ) || exit;
final class Registry {
	public static function all(): array {
		return apply_filters( 'sce_providers', array( 'openai' => new OpenAI\Client() ) ); }
	public static function current(): Provider {
		$p = self::all()[ Settings::get()['provider'] ] ?? null;
		if ( ! $p instanceof Provider ) {
			throw new \RuntimeException( 'Provider unavailable' ); }
		return $p;
	}
}
