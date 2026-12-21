<?php
namespace SEOContentEngine\Core;
defined( 'ABSPATH' ) || exit;
final class Language {
	public static function canonical( string $language ): string {
		$parts = explode( '_', str_replace( '-', '_', trim( $language ) ) );
		foreach ( $parts as $i => &$part ) {
			$part = 0 === $i ? strtolower( $part ) : ( 4 === strlen( $part ) ? ucfirst( strtolower( $part ) ) : strtoupper( $part ) );
		} unset( $part );
		return implode( '_', $parts );
	}
	public static function resolve( string $language ): string|\WP_Error {
		$language = self::canonical( $language ?: get_locale() );
		if ( ! preg_match( '/^[a-z]{2,3}(?:_[A-Za-z0-9]{2,8})*$/', $language ) ) {
			return new \WP_Error( 'language', 'Use a valid site locale.' ); }
		if ( str_contains( $language, '_' ) ) {
			return $language; }
		$site = self::canonical( get_locale() );
		if ( explode( '_', $site )[0] === $language ) {
			return $site; }
		$locales = array_merge( get_available_languages(), array( 'en_US' ) ); // WordPress ships this built-in locale.
		if ( function_exists( 'pll_languages_list' ) ) {
			$locales = array_merge( $locales, pll_languages_list( array( 'fields' => 'locale' ) ) ); }
		foreach ( (array) apply_filters( 'wpml_active_languages', null, array() ) as $item ) {
			if ( ! empty( $item['default_locale'] ) ) {
				$locales[] = $item['default_locale']; }
		}
		$profile = get_option( 'sce_profile', array() );
		if ( ! empty( $profile['language'] ) && str_contains( self::canonical( $profile['language'] ), '_' ) ) {
			$locales[] = $profile['language']; }
		$matches = array_values( array_unique( array_filter( array_map( array( self::class, 'canonical' ), $locales ), static fn( $locale ) => explode( '_', $locale )[0] === $language ) ) );
		return 1 === count( $matches ) ? $matches[0] : new \WP_Error( 'language', 'Language is unknown or ambiguous on this site. Select an explicit locale, such as the detected site locale: ' . $site );
	}
}
