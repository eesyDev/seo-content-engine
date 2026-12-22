<?php
namespace SEOContentEngine\Content;

use SEOContentEngine\InternalLinks\Engine;
defined( 'ABSPATH' ) || exit;
final class Validator {
	public const FIELDS = array( 'title', 'h1', 'slug', 'seo_title', 'meta_description', 'excerpt', 'primary_keyword', 'secondary_keywords', 'search_intent', 'content_html', 'internal_links', 'faq', 'image_prompt', 'image_alt', 'cta', 'warnings' );
	/** Sent to the model with every request: exact keys and value types that validate() reads. */
	public const FORMAT = array(
		'title'              => 'string',
		'h1'                 => 'string, equal to title',
		'slug'               => 'string',
		'seo_title'          => 'string',
		'meta_description'   => 'string',
		'excerpt'            => 'string',
		'primary_keyword'    => 'string',
		'secondary_keywords' => array( 'string' ),
		'search_intent'      => 'string: informational|commercial|transactional|navigational',
		'content_html'       => 'string, the full article HTML',
		'internal_links'     => array(
			array(
				'url'    => 'string, exact url from eligible_links that is used in content_html',
				'anchor' => 'string',
			),
		),
		'faq'                => array(
			array(
				'question' => 'string, plain text, same wording as in content_html',
				'answer'   => 'string, plain text, same wording as in content_html',
			),
		),
		'image_prompt'       => 'string',
		'image_alt'          => 'string',
		'cta'                => 'string, same wording as in content_html',
		'warnings'           => array( 'string' ),
		'overlap_review'     => array(
			'level'  => 'string: low|medium|high',
			'reason' => 'string',
		),
		'quality_review'     => array(
			'language_match'    => 'boolean',
			'intent_match'      => 'boolean',
			'unverified_claims' => 'boolean',
		),
	);
	/** Visible text with single spaces, so markup and line breaks do not affect comparisons. */
	private static function flat( string $html ): string {
		$html = preg_replace( '/<(?=\/?(?:p|h[2-4]|ul|ol|li|br|table|thead|tbody|tr|th|td|blockquote)\b)/i', ' <', $html );
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}
	/**
	 * The answer is already paid for. Only unusable or unsafe answers are errors;
	 * everything an editor can fix is returned in "issues" and still becomes a draft.
	 */
	public static function validate( string $json, array $allowed, array $payload, array $profile ): array|\WP_Error {
		$d = json_decode( $json, true );
		if ( ! is_array( $d ) || json_last_error() ) {
			return new \WP_Error( 'invalid_json', 'AI returned invalid JSON.' ); }
		foreach ( array( 'title', 'content_html' ) as $k ) {
			if ( ! isset( $d[ $k ] ) || ! is_string( $d[ $k ] ) || '' === trim( wp_strip_all_tags( $d[ $k ] ) ) ) {
				return new \WP_Error( 'missing_field', 'AI response has no title or content.' ); }
		}
		$issues   = array();
		$defaults = array(
			'h1'              => $d['title'],
			'seo_title'       => $d['title'],
			'primary_keyword' => (string) ( $payload['keyword'] ?? '' ),
			'search_intent'   => (string) ( $payload['intent'] ?? '' ),
			'cta'             => (string) ( $profile['cta'] ?? '' ),
		);
		$missing  = array();
		foreach ( self::FIELDS as $k ) {
			if ( in_array( $k, array( 'secondary_keywords', 'internal_links', 'faq', 'warnings' ), true ) ) {
				if ( ! is_array( $d[ $k ] ?? null ) ) {
					$d[ $k ]   = array();
					$missing[] = $k; }
			} elseif ( ! is_string( $d[ $k ] ?? null ) || ( '' === trim( $d[ $k ] ) && in_array( $k, array( 'h1', 'seo_title', 'meta_description', 'cta', 'primary_keyword', 'search_intent' ), true ) ) ) {
				$d[ $k ]   = $defaults[ $k ] ?? '';
				$missing[] = $k; }
		}
		if ( $missing ) {
			$issues[] = 'Fields missing or invalid in the AI answer, fill them in manually: ' . implode( ', ', $missing ) . '.'; }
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
			$issues[] = 'Too many internal links: ' . count( $seen ) . '.'; }
		$links = array();
		foreach ( $d['internal_links'] as $l ) {
			$link_url = is_array( $l ) ? ( $l['url'] ?? null ) : $l;
			$key      = is_string( $link_url ) ? Engine::normalize( $link_url ) : '';
			if ( ! isset( $url_map[ $key ] ) ) {
				$issues[] = 'The AI listed an internal link outside the verified list; it was dropped.';
				continue; }
			$links[] = array(
				'url'    => $url_map[ $key ],
				'anchor' => is_array( $l ) && is_string( $l['anchor'] ?? null ) ? sanitize_text_field( $l['anchor'] ) : '',
			);
		}
		$d['internal_links'] = $links;
		$text                = self::flat( $html );
		if ( mb_strlen( $text ) < 800 ) {
			$issues[] = 'Content is very short: ' . mb_strlen( $text ) . ' characters.'; }
		preg_match_all( '~https?://[^\s<>\"\']+~u', $text, $plain_urls );
		foreach ( $plain_urls[0] as $plain_url ) {
			if ( ! isset( $url_map[ Engine::normalize( rtrim( $plain_url, '.,;)' ) ) ] ) ) {
				return new \WP_Error( 'unknown_url', 'Unverified URL in visible text.' ); }
		}
		$prices = Prices::unverified( $text, (string) ( $profile['prices'] ?? '' ) );
		if ( $prices ) {
			$issues[] = 'Prices not found in the business profile, verify or remove: ' . implode( '; ', $prices ) . '.'; }
		foreach ( preg_split( '/\R/', $profile['forbidden_claims'] ?? '', -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $claim ) {
			$claim = self::flat( $claim );
			if ( '' !== $claim && mb_stripos( $text, $claim ) !== false ) {
				$issues[] = 'Forbidden claim found, remove it: ' . $claim; }
		}
		preg_match_all( '/<h[2-4]\b[^>]*>(.*?)<\/h[2-4]>/is', $html, $heads );
		$norm     = array_map( static fn( $s ) => mb_strtolower( self::flat( $s ) ), $heads[1] );
		$repeated = array_keys( array_filter( array_count_values( $norm ), static fn( $count ) => $count > 1 ) );
		if ( $repeated ) {
			$issues[] = 'Repeated section headings: ' . implode( '; ', $repeated ) . '.'; }
		if ( '' === trim( $d['cta'] ) || ! str_contains( $text, self::flat( $d['cta'] ) ) ) {
			$issues[] = 'The call to action is not visible in the content.'; }
		// Only questions visible on the page may reach the FAQ and its schema preview.
		$visible = array_filter(
			$d['faq'],
			static fn( $faq ) => is_array( $faq ) && is_string( $faq['question'] ?? null ) && is_string( $faq['answer'] ?? null ) && '' !== trim( $faq['question'] ) && '' !== trim( $faq['answer'] ) && str_contains( $text, self::flat( $faq['question'] ) ) && str_contains( $text, self::flat( $faq['answer'] ) )
		);
		if ( count( $visible ) !== count( $d['faq'] ) ) {
			$issues[] = 'FAQ items that do not match the visible content were dropped: ' . ( count( $d['faq'] ) - count( $visible ) ) . '.'; }
		$d['faq'] = array_values( $visible );
		$quality  = is_array( $d['quality_review'] ?? null ) ? $d['quality_review'] : array();
		foreach ( array(
			'language_match'    => array( true, 'The AI did not confirm that the language matches the request.' ),
			'intent_match'      => array( true, 'The AI did not confirm that the text matches the search intent.' ),
			'unverified_claims' => array( false, 'The AI reports possible unverified claims.' ),
		) as $k => [ $expected, $message ] ) {
			if ( ( $quality[ $k ] ?? null ) !== $expected ) {
				$issues[] = $message; }
		}
		$d['quality_review'] = $quality;
		$level               = is_array( $d['overlap_review'] ?? null ) ? ( $d['overlap_review']['level'] ?? null ) : null;
		if ( ! in_array( $level, array( 'low', 'medium', 'high' ), true ) ) {
			$d['overlap_review'] = array(
				'level'  => 'unknown',
				'reason' => '',
			);
			$issues[]            = 'The AI did not compare this topic with existing pages.';
		} elseif ( 'high' === $level && empty( $payload['overlap_ack'] ) ) {
			$reason   = $d['overlap_review']['reason'] ?? '';
			$issues[] = 'The AI sees a high overlap with an existing page. Consider updating or merging it instead of publishing: ' . sanitize_text_field( is_string( $reason ) ? $reason : '' ); }
		foreach ( $d as $k => $v ) {
			if ( is_string( $v ) && 'content_html' !== $k ) {
				$d[ $k ] = sanitize_text_field( $v ); }
		}
		$d['issues']       = array_values( array_unique( $issues ) );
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
