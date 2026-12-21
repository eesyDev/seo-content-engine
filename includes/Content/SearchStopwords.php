<?php
namespace SEOContentEngine\Content;
defined( 'ABSPATH' ) || exit;
final class SearchStopwords extends \WP_Query {
	public function words(): array {
		return (array) apply_filters( 'sce_stopwords', $this->get_search_stopwords() ); }
}
