<?php
namespace SEOContentEngine\Content;

use SEOContentEngine\InternalLinks\Engine;
defined( 'ABSPATH' ) || exit;
final class Validator {
	public const FIELDS = array( 'title', 'h1', 'slug', 'seo_title', 'meta_description', 'excerpt', 'primary_keyword', 'secondary_keywords', 'search_intent', 'content_html', 'internal_links', 'faq', 'image_prompt', 'image_alt', 'cta', 'warnings' );
	public static function validate( string $json, array $allowed, array $payload, array $profile ): array|\WP_Error {
		$d = json_decode( $json, true );
		if ( ! is_array( $d ) || json_last_error() ) {
			return new \WP_Error( 'invalid_json', 'AI returned invalid JSON.' ); }
		foreach ( self::FIELDS as $k ) {
			if ( ! array_key_exists( $k, $d ) ) {
				return new \WP_Error( 'missing_field', 'AI response is missing required fields.' ); }
			if ( in_array( $k, array( 'secondary_keywords', 'internal_links', 'faq', 'warnings' ), true ) ) {
				if ( ! is_array( $d[ $k ] ) ) {
					return new \WP_Error( 'invalid_type', 'Invalid JSON field types.' ); }
			} elseif ( ! is_string( $d[ $k ] ) ) {
				return new \WP_Error( 'invalid_type', 'Invalid JSON field types.' ); }
		}
		foreach ( array( 'title', 'h1', 'seo_title', 'meta_description', 'content_html', 'cta', 'primary_keyword', 'search_intent' ) as $k ) {
			if ( '' === trim( $d[ $k ] ) ) {
				return new \WP_Error( 'empty_field', 'Required content is empty.' ); }
		}
		if ( mb_strlen( wp_strip_all_tags( $d['content_html'] ) ) < 800 ) {
			return new \WP_Error( 'thin', 'Content is too short to be a useful draft.' ); }
		// Forbid executable markup, embeds, images, CSS, arbitrary data attributes and shortcodes.
		$tags = array(
			'p'          => array(),
			'h2'         => array(),
			'h3'         => array(),
			'h4'         => array(),
			'ul'         => array(),
			'ol'         => array(),
			'li'         => array(),
			'strong'     => array(),
			'em'         => array(),
			'blockquote' => array(),
			'table'      => array(),
			'thead'      => array(),
			'tbody'      => array(),
			'tr'         => array(),
			'th'         => array(),
			'td'         => array(),
			'br'         => array(),
			'a'          => array( 'href' => true ),
		);
		$raw  = preg_replace( '/<h1\b[^>]*>.*?<\/h1>/is', '', $d['content_html'] );
		if ( preg_match( '/<\s*(script|iframe|object|embed|form|input|style|img)\b/i', $raw ) ) {
			return new \WP_Error( 'unsafe_html', 'Executable or embedded content rejected.' ); }
		$html          = wp_kses( $raw, $tags );
		$was_sanitized = $html !== $raw;
		if ( ! empty( get_shortcode_regex() ) && preg_match( '/' . get_shortcode_regex() . '/s', $html ) ) {
			return new \WP_Error( 'unsafe_html', 'Executable registered shortcode rejected.' ); }
		$dom  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$body       = $dom->getElementsByTagName( 'body' )->item( 0 );
		$normalized = '';
		if ( $body ) {
			foreach ( $body->childNodes as $node ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API. // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property.
				$normalized .= $dom->saveHTML( $node ); }
		}
		$html    = wp_kses( $normalized, $tags );
		$url_map = array();
		foreach ( $allowed as $entry ) {
			$url_map[ Engine::normalize( $entry['url'] ) ] = $entry['url']; }
		$urls = array_column( $allowed, 'url' );
		$seen = array();
		foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
			$u = html_entity_decode( $a->getAttribute( 'href' ) );
			if ( ! isset( $url_map[ Engine::normalize( $u ) ] ) ) {
				return new \WP_Error( 'unknown_url', 'Content contains a URL outside the verified link list.' ); }
			$a->setAttribute( 'href', $url_map[ Engine::normalize( $u ) ] );
			$seen[] = $url_map[ Engine::normalize( $u ) ];
		}
		$normalized = '';
		if ( $body ) {
			foreach ( $body->childNodes as $node ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API.
				$normalized .= $dom->saveHTML( $node ); }
		} // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API.
		$html = wp_kses( $normalized, $tags );
		if ( count( $seen ) > 7 ) {
			return new \WP_Error( 'links', 'Too many internal links.' ); }
		foreach ( $d['internal_links'] as $l ) {
			if ( ! is_array( $l ) || ! isset( $l['url'] ) || ! is_string( $l['url'] ) || ! isset( $url_map[ Engine::normalize( $l['url'] ) ] ) ) {
				return new \WP_Error( 'unknown_url', 'Invalid internal link declaration.' ); }
		}
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		preg_match_all( '~https?://[^\s<>\"\']+~u', $text, $plain_urls );
		foreach ( $plain_urls[0] as $plain_url ) {
			if ( ! isset( $url_map[ Engine::normalize( rtrim( $plain_url, '.,;)' ) ) ] ) ) {
				return new \WP_Error( 'unknown_url', 'Unverified URL in visible text.' ); }
		}
		preg_match_all( '/(?:[$€£₸₽]\s*\d[\d,.]*|\d[\d,.]*\s*(?:USD|KZT|EUR|руб|тенге|доллар))/iu', $text, $prices );
		foreach ( $prices[0] as $price ) {
			if ( ! str_contains( (string) ( $profile['prices'] ?? '' ), $price ) ) {
				return new \WP_Error( 'price', 'Unverified price detected; add verified prices to the business profile.' ); }
		}
		foreach ( preg_split( '/\R/', $profile['forbidden_claims'] ?? '', -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $claim ) {
			if ( mb_stripos( $text, trim( $claim ) ) !== false ) {
				return new \WP_Error( 'claim', 'A forbidden claim was detected.' ); }
		}
		preg_match_all( '/<h[2-4]\b[^>]*>(.*?)<\/h[2-4]>/is', $html, $heads );
		$norm = array_map( static fn( $s ) => mb_strtolower( trim( wp_strip_all_tags( $s ) ) ), $heads[1] );
		if ( count( $norm ) !== count( array_unique( $norm ) ) ) {
			return new \WP_Error( 'repetition', 'Duplicate section headings detected.' ); }
		if ( ! str_contains( $text, wp_strip_all_tags( $d['cta'] ) ) ) {
			return new \WP_Error( 'cta', 'CTA must appear in visible content.' ); }
		foreach ( $d['faq'] as $faq ) {
			if ( ! is_array( $faq ) || empty( $faq['question'] ) || empty( $faq['answer'] ) || ! str_contains( $text, $faq['question'] ) || ! str_contains( $text, wp_strip_all_tags( $faq['answer'] ) ) ) {
				return new \WP_Error( 'faq', 'FAQ must match the visible content.' ); }
		}
		if ( ! isset( $d['quality_review'] ) || ! is_array( $d['quality_review'] ) || ( $d['quality_review']['language_match'] ?? false ) !== true || ( $d['quality_review']['intent_match'] ?? false ) !== true || ( $d['quality_review']['unverified_claims'] ?? true ) !== false ) {
			return new \WP_Error( 'quality', 'AI quality review failed. Human verification is still required.' ); }
		foreach ( $d as $k => $v ) {
			if ( is_string( $v ) && 'content_html' !== $k ) {
				$d[ $k ] = sanitize_text_field( $v ); }
		}
		$d['_used_links']  = array_values( array_unique( $seen ) );
		$d['h1']           = $d['title'];
		$d['content_html'] = $html;
		$d['slug']         = sanitize_title( $d['slug'] ?: $d['title'] );
		$d['warnings']     = array_map( 'sanitize_text_field', array_filter( $d['warnings'], 'is_string' ) );
		if ( $was_sanitized ) {
			$d['warnings'][] = 'HTML was sanitized; inspect the resulting draft.'; }
		$d['warnings'][] = 'Human review required: facts, language, intent, claims, link relevance and business data.';
		return $d;
	}
}
