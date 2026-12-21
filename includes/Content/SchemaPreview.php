<?php
/** Structured data for editorial review only; never registered on wp_head. */
namespace SEOContentEngine\Content;

defined( 'ABSPATH' ) || exit;
final class SchemaPreview {
	public static function build( int $id, array $data, array $profile, string $type ): array {
		$url   = get_permalink( $id );
		$graph = array();
		if ( ! empty( $profile['company_name'] ) ) {
			$graph[] = array(
				'@type' => 'Organization',
				'@id'   => home_url( '/#organization' ),
				'name'  => $profile['company_name'],
				'url'   => esc_url_raw( $profile['website'] ?? home_url( '/' ) ),
			);
		}
		$is_service                                  = in_array( $type, array( 'service_page', 'commercial_landing_page', 'industry_landing_page' ), true );
		$entity                                      = array(
			'@type'       => $is_service ? 'Service' : 'BlogPosting',
			'@id'         => $url . '#content',
			'url'         => $url,
			'description' => $data['meta_description'],
		);
		$entity[ $is_service ? 'name' : 'headline' ] = $data['title'];
		if ( ! $is_service ) {
			$entity['inLanguage'] = get_post_meta( $id, '_sce_language', true ); }
		if ( ! empty( $profile['company_name'] ) ) {
			$entity[ $is_service ? 'provider' : 'publisher' ] = array( '@id' => home_url( '/#organization' ) ); }
		$graph[] = $entity;
		$graph[] = array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => array(
				array(
					'@type'    => 'ListItem',
					'position' => 1,
					'name'     => get_bloginfo( 'name' ),
					'item'     => home_url( '/' ),
				),
				array(
					'@type'    => 'ListItem',
					'position' => 2,
					'name'     => $data['title'],
					'item'     => $url,
				),
			),
		);
		if ( ! empty( $data['faq'] ) ) {
			$graph[] = array(
				'@type'      => 'FAQPage',
				'mainEntity' => array_map(
					static fn( $faq ) => array(
						'@type'          => 'Question',
						'name'           => $faq['question'],
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => wp_strip_all_tags( $faq['answer'] ),
						),
					),
					$data['faq']
				),
			);
		}
		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}
}
