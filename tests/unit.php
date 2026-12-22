<?php
/** Pure overlap logic tests; no WordPress installation required. */
define( 'ABSPATH', __DIR__ );
function wp_strip_all_tags( $s ) {
	return strip_tags( $s ); }
function wp_parse_url( $s, $component = -1 ) {
	return parse_url( $s, $component ); }
require __DIR__ . '/../includes/Content/Overlap.php';
use SEOContentEngine\Content\Overlap;
$n = 0;
function check( $value, $label ) {
	global $n;
	if ( ! $value ) {
		throw new RuntimeException( $label );
	} ++$n; }
check( Overlap::similarity( '', 'abc' ) === 0.0, 'empty input' );
check( Overlap::similarity( 'Website development', 'website DEVELOPMENT' ) === 1.0, 'case normalization' );
check( Overlap::similarity( 'Разработка сайтов', 'разработка сайтов Алматы' ) > .6 && Overlap::similarity( 'Разработка сайтов', 'разработка сайтов Алматы' ) < .8, 'Unicode Russian' );
check( Overlap::similarity( '网站 开发', '网站 开发 服务' ) > .6 && Overlap::similarity( '网站 开发', '网站 开发 服务' ) < .8, 'CJK tokens' );
check( Overlap::similarity( 'one one two', 'two' ) === .5, 'deduplicated tokens' );
check( Overlap::similarity( 'alpha beta', 'gamma delta' ) === 0.0, 'unrelated topics' );
check( Overlap::level( .8 ) === 'high', 'high boundary' );
check( Overlap::level( .45 ) === 'medium', 'medium boundary' );
check( Overlap::level( .44 ) === 'low', 'low boundary' );
check( count( Overlap::tokens( '<b>Hello</b>, world!' ) ) === 2, 'HTML stripped' );
check(
	Overlap::score(
		'blue widgets',
		array(
			'title'    => 'Other title',
			'h1'       => 'Other heading',
			'keywords' => 'blue widgets',
			'url'      => 'https://example.org/other',
		)
	) === 1.0,
	'keyword comparison'
);
foreach ( array( array( 'website development services miami', 'Services' ), array( 'contact form plugin for WordPress', 'Contact' ), array( 'how to choose a crm for a team', 'How to' ) ) as $pair ) { check( Overlap::level( Overlap::similarity( $pair[0], $pair[1] ) ) === 'low', 'Generic short title cannot block: ' . $pair[1] ); }
check( Overlap::similarity( 'crm automation workflows', 'crm automation workflows' ) === 1.0, 'Exact substantive topic retained' );
// Directional containment must catch short substantive topics before a paid request.
foreach ( array(
    array( 'website development', 'Website Development Services for Small Businesses in Miami' ),
    array( 'kaspi pay integration', 'Kaspi Pay integration for WooCommerce online stores' ),
    array( 'разработка сайтов', 'Разработка сайтов для малого бизнеса в Алматы' ),
) as $pair ) {
    $candidate = array( 'title' => $pair[1], 'h1' => '', 'keywords' => '', 'url' => 'https://example.org/unrelated' );
    check( Overlap::level( Overlap::score( $pair[0], $candidate ) ) === 'high', 'Full substantive topic containment: ' . $pair[0] );
    $candidate['title'] = $pair[0];
    check( Overlap::level( Overlap::score( $pair[1], $candidate ) ) !== 'high', 'Containment is directional: ' . $pair[0] );
}
foreach ( array(
    array( 'website development services miami', 'Services' ),
    array( 'contact form plugin setup', 'Contact' ),
    array( 'how to choose a crm for a team', 'How to' ),
    array( 'website website', 'Website Services for Small Businesses in Miami' ),
    array( 'website development automation', 'Website Development Services for Small Businesses in Miami' ),
) as $pair ) {
    $candidate = array( 'title' => $pair[1], 'h1' => '', 'keywords' => '', 'url' => 'https://example.org/unrelated' );
    check( Overlap::level( Overlap::score( $pair[0], $candidate ) ) !== 'high', 'Generic or partial containment cannot force a pause: ' . $pair[0] );
}
check( Overlap::level( Overlap::score( 'website development', array( 'title' => 'Website', 'h1' => 'Development', 'keywords' => '', 'url' => 'https://example.org/unrelated' ) ) ) !== 'high', 'Topic coverage cannot combine unrelated candidate fields' );
echo "$n unit assertions passed.\n";
