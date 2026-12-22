<?php
/** Disposable WP only. Run: SCE_TEST_ALLOW_RESET=1 php tests/integration.php /path/to/wp-load.php */
if ( '1' !== getenv( 'SCE_TEST_ALLOW_RESET' ) || ! isset( $argv[1] ) ) {
	exit( "Explicit disposable test environment required.\n" ); }
require $argv[1];
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', 'sce.test' ), true ) ) {
	exit( "Refusing non-local test site.\n" ); }
use SEOContentEngine\Core\{Settings, Plugin};
use SEOContentEngine\Database\Schema;
use SEOContentEngine\Content\{Inventory, Planner, Validator};
use SEOContentEngine\Scheduler\Queue;
use SEOContentEngine\Providers\{Budget, Registry};
use SEOContentEngine\Security\Lock;
use SEOContentEngine\SEO\Metadata;
use SEOContentEngine\InternalLinks\Engine;
$n = 0;
function check( $value, $label ) {
	global $n;
	if ( ! $value ) {
		throw new RuntimeException( 'FAILED: ' . $label );
	} ++$n;
	echo "PASS $label\n"; }
function job( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'generation_jobs' ) . ' WHERE id=%d', $id ), ARRAY_A ); }
foreach ( array( 'generation_jobs', 'content_plan', 'content_inventory', 'usage', 'logs', 'gsc_metrics' ) as $table ) {
	$wpdb->query( 'DELETE FROM ' . Schema::table( $table ) ); }
foreach ( get_posts(
	array(
		'post_type'   => 'any',
		'post_status' => 'any',
		'numberposts' => -1,
		'meta_key'    => '_sce_test_fixture',
		'fields'      => 'ids',
	)
) as $id ) {
	wp_delete_post( $id, true ); }
delete_option( 'sce_worker_lock' );
delete_option( 'sce_scan_active' );
delete_option( 'sce_scan_complete' );
wp_set_current_user( get_user_by( 'login', 'sce_admin' )->ID );
$s                  = Settings::defaults();
$s['model']         = 'test-model';
$s['input_rate']    = 1;
$s['output_rate']   = 4;
$s['consent']       = true;
$s['daily_limit']   = 20;
$s['monthly_limit'] = 100;
$s['retries']       = 1;
update_option( 'sce_settings', $s, false );
update_option( 'sce_api_key', 'fake-test-key-not-a-secret', false );
update_option(
	'sce_profile',
	array(
		'description'      => 'A test company with verified service facts.',
		'language'         => 'en_US',
		'cta'              => 'Contact our team.',
		'forbidden_claims' => 'Guaranteed first position',
	),
	false
);
update_option( 'blog_public', 1 );
$mode          = 'ok';
$calls         = 0;
$mock_noindex  = false;
$mock_redirect = false;
$last_brief    = array();
$mock          = function ( $pre, $args, $url ) use ( &$mode, &$calls, &$mock_noindex, &$mock_redirect, &$last_brief ) {
	if ( str_starts_with( $url, 'https://api.openai.com/' ) ) {
		if ( str_contains( $url, '/models/' ) ) {
			return array(
				'headers'  => array(),
				'body'     => '{}',
				'response' => array( 'code' => $mode === 'bad_key' ? 401 : 200 ),
			); }
		++$calls;
		if ( $mode === 'timeout' ) {
			return new WP_Error( 'http_request_failed', 'do-not-log-this-secret' );}
		if ( in_array( $mode, array( 'bad_key', 'bad_request' ), true ) ) {
			return array(
				'headers'  => array(),
				'body'     => 'secret-remote-body',
				'response' => array( 'code' => $mode === 'bad_request' ? 400 : 401 ),
			);}
		if ( $mode === 'temporary' ) {
			return array(
				'headers'  => array(),
				'body'     => 'rate limited',
				'response' => array( 'code' => 429 ),
			);}
		$request = json_decode( $args['body'], true );
		$brief   = json_decode( $request['messages'][1]['content'], true );
        if ( isset( $brief['keywords'] ) ) {
            $groups = array();
            foreach ( $brief['keywords'] as $item ) { $groups[] = array( 'keywords' => array( $item['keyword'] ), 'language' => $item['language'], 'topic' => $item['keyword'], 'intent' => 'commercial', 'recommendation' => 'Review existing pages first.' ); }
            if ( $mode === 'plan_invented' ) { $groups[0]['keywords'][0] = 'invented keyword'; }
            if ( $mode === 'plan_missing' ) { array_pop( $groups ); }
            if ( $mode === 'plan_repeat' ) { $groups[] = $groups[0]; }
            if ( $mode === 'plan_intent' ) { $groups[0]['intent'] = 'unknown'; }
            return array( 'headers' => array(), 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => wp_json_encode( array( 'groups' => $groups ) ) ) ) ), 'usage' => array( 'prompt_tokens' => 250, 'completion_tokens' => 450 ) ) ) );
        }
		$p       = $brief['request'];
		$russian = $p['language'] === 'ru_RU';
		$title   = $russian ? 'Практическое руководство' : 'A practical guide';
		$para    = $russian ? 'Полезное объяснение процесса, ограничений, вариантов выбора и последовательности действий для читателя. ' : 'A useful explanation of the process, limitations, alternatives and next steps to help the reader make a decision. ';
		$content = '<h2>' . ( $russian ? 'Этапы работы' : 'Working process' ) . '</h2><p>' . str_repeat( $para, 14 ) . '</p><p>Contact our team.</p>';
		$d       = array(
			'title'              => $title,
			'h1'                 => $title,
			'slug'               => 'practical-guide',
			'seo_title'          => $title,
			'meta_description'   => $para,
			'excerpt'            => $para,
			'primary_keyword'    => $p['keyword'],
			'secondary_keywords' => array(),
			'search_intent'      => $p['intent'],
			'content_html'       => $content,
			'internal_links'     => array(),
			'faq'                => array(),
			'image_prompt'       => 'Abstract educational illustration',
			'image_alt'          => 'Educational illustration',
			'cta'                => 'Contact our team.',
			'warnings'           => array(),
			'overlap_review'     => array(
				'level'  => $mode === 'ai_overlap' ? 'high' : 'low',
				'reason' => 'Compare intent manually.',
			),
			'quality_review'     => array(
				'language_match'    => true,
				'intent_match'      => true,
				'unverified_claims' => false,
			),
		);
		if ( 'unsafe' === $mode ) {
			$d['content_html'] .= '<script>alert(1)</script>'; }
		if ( 'fixable' === $mode ) {
			$d['content_html'] .= '<h2>Working process</h2><p>Only $9999.</p>';
			unset( $d['excerpt'], $d['overlap_review'] );
			$d['internal_links'] = array( 'https://invented.example/' );
			$d['faq']            = array( array( 'question' => 'Not visible', 'answer' => 'Missing' ) ); }
		$last_brief = $brief;
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'choices' => array( array( 'message' => array( 'content' => $mode === 'invalid_json' ? 'not json' : wp_json_encode( $d ) ) ) ),
					'usage'   => array(
						'prompt_tokens'     => 400,
						'completion_tokens' => 900,
					),
				)
			),
			'response' => array( 'code' => 200 ),
		);
	}
	if ( wp_parse_url( $url, PHP_URL_HOST ) === 'localhost' ) {
		return array(
			'headers'  => array(),
			'body'     => $mock_noindex ? '<meta name="robots" content="noindex">' : '<html><head></head><body>Published page</body></html>',
			'response' => array( 'code' => $mock_redirect ? 301 : 200 ),
		);}
	return $pre;
};
add_filter( 'pre_http_request', $mock, 10, 3 );
check( Metadata::active() !== 'conflict', 'SEO mode ' . Metadata::active() );
check( Registry::current()->test() === true, 'connection test' );
$mode = 'bad_key';
check( is_wp_error( Registry::current()->test() ), 'invalid API key' );
$mode     = 'ok';
$source   = wp_insert_post(
	array(
		'post_title'   => 'Published source',
		'post_content' => '<h1>Source heading</h1><p>Existing content must remain unchanged.</p>',
		'post_status'  => 'publish',
		'post_type'    => 'page',
		'meta_input'   => array( '_sce_test_fixture' => 1 ),
	)
);
$original = get_post( $source )->post_content;
$private  = wp_insert_post(
	array(
		'post_title'   => 'Private source',
		'post_content' => 'Private data',
		'post_status'  => 'private',
		'meta_input'   => array( '_sce_test_fixture' => 1 ),
	)
);
$draft    = wp_insert_post(
	array(
		'post_title'  => 'Draft source',
		'post_status' => 'draft',
		'meta_input'  => array( '_sce_test_fixture' => 1 ),
	)
);
register_post_type(
	'sce_product',
	array(
		'public'   => true,
		'label'    => 'Products',
		'supports' => array( 'title', 'editor' ),
	)
);
$s['post_types'][] = 'sce_product';
update_option( 'sce_settings', $s, false );
$cpt = wp_insert_post(
	array(
		'post_title'  => 'CPT source',
		'post_status' => 'publish',
		'post_type'   => 'sce_product',
		'meta_input'  => array( '_sce_test_fixture' => 1 ),
	)
);
Inventory::start();
$batches = 0;
while ( get_option( 'sce_scan_active' ) && ++$batches < 100 ) {
	Inventory::batch();}
check( (bool) get_option( 'sce_scan_complete' ), 'batched inventory complete' );
check( Inventory::count() >= 4, 'inventory posts pages CPTs' );
check( Engine::valid( get_permalink( $source ), 'en_US' ), 'published valid link' );
check( ! Engine::valid( get_permalink( $draft ), 'en_US' ), 'draft link rejected' );
check( ! Engine::valid( get_permalink( $private ), 'en_US' ), 'private link rejected' );
check( ! Engine::valid( get_permalink( $source ), 'ru_RU' ), 'other language rejected' );
check( ! Engine::valid( get_permalink( $source ), 'en_US', $source ), 'self link rejected' );
check( ! Engine::valid( 'https://external.example/x', 'en_US' ), 'external URL rejected' );
$mock_noindex = true;
update_option( 'sce_link_pending', array( $source => $source ), false ); Engine::verify_next();
check( ! Engine::valid( get_permalink( $source ), 'en_US' ), 'rendered noindex rejected' );
$mock_noindex  = false;
$mock_redirect = true;
update_option( 'sce_link_pending', array( $source => $source ), false ); Engine::verify_next();
check( ! Engine::valid( get_permalink( $source ), 'en_US' ), 'redirect rejected' );
$mock_redirect = false;
update_option( 'sce_link_pending', array( $source => $source ), false ); Engine::verify_next();
update_post_meta( $source, '_sce_excluded', 1 );
check( ! Engine::valid( get_permalink( $source ), 'en_US' ), 'excluded source rejected' );
delete_post_meta( $source, '_sce_excluded' );
$data = Planner::clean(
	array(
		'keyword'  => 'distinct editorial process',
		'language' => 'en_US',
	)
);
check( ! is_wp_error( $data ), 'brief normalized' );
$plan = Planner::create( $data );
$id   = Queue::enqueue( $data, $plan );
check( is_int( $id ), 'job queued' );
check( is_wp_error( Queue::enqueue( $data ) ), 'duplicate enqueue blocked' );
$lock = new Lock();
check( $lock->acquire(), 'worker lease acquired' );
$before = $calls;
Queue::tick();
check( $calls === $before, 'concurrent worker excluded' );
$lock->release();
Queue::tick();
$j = job( $id );
check( $j['status'] === 'draft', 'generation creates draft' );
$post = get_post( $j['post_id'] );
update_post_meta( $post->ID, '_sce_test_fixture', 1 );
check( $post->post_status === 'draft', 'never auto publish' );
check( get_post( $source )->post_content === $original, 'existing publication unchanged' );
check( (bool) get_post_meta( $post->ID, '_sce_review', true ), 'editorial review stored' );
$keys = match ( Metadata::active() ) {
	'yoast'=>array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw' ), 'rankmath'=>array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' ), default=>array( '_sce_seo_title', '_sce_meta_description', '_sce_primary_keyword' )};
foreach ( $keys as $key ) {
	check( (bool) get_post_meta( $post->ID, $key, true ), 'metadata ' . $key );}
check( ! get_post_meta( $post->ID, '_yoast_wpseo_canonical', true ) && ! get_post_meta( $post->ID, 'rank_math_canonical_url', true ), 'canonical untouched' );
check( Budget::spent( gmdate( 'Y-m-d 00:00:00' ) ) > 0, 'usage tracked' );
$before = $calls;
Queue::tick();
check( $calls === $before, 'completed job not repeated' );
$ru    = Planner::clean(
	array(
		'keyword'  => 'уникальный процесс работы',
		'language' => 'ru_RU',
	)
);
$ru_id = Queue::enqueue( $ru );
Queue::tick();
$ru_j = job( $ru_id );
check( $ru_j['status'] === 'draft', 'Russian generation' );
update_post_meta( $ru_j['post_id'], '_sce_test_fixture', 1 );
check( str_contains( get_post( $ru_j['post_id'] )->post_content, 'Полезное' ), 'Russian draft content' );
$failed = array();
foreach ( array( 'invalid_json', 'bad_key', 'timeout' ) as $case ) {
	$mode = $case;
	$d    = Planner::clean( array( 'keyword' => 'test fault ' . $case ) );
	$x    = Queue::enqueue( $d );
	Queue::tick();
	$failed[ $case ] = $x;
	check( job( $x )['status'] === 'failed', $case . ' fails safely' );
	check( ! (int) job( $x )['post_id'], $case . ' creates no post' );}
check( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'usage' ) . " WHERE state='reserved'" ) >= 1, 'unknown charges stay reserved' );
$mode = 'temporary';
$temp = Queue::enqueue( Planner::clean( array( 'keyword' => 'transient server failure' ) ) );
Queue::tick();
check( job( $temp )['status'] === 'queued', 'transient retry scheduled' );
$wpdb->update( Schema::table( 'generation_jobs' ), array( 'available_at' => gmdate( 'Y-m-d H:i:s', time() - 1 ) ), array( 'id' => $temp ) );
$mode = 'ok';
Queue::tick();
check( job( $temp )['status'] === 'draft', 'transient retry succeeds' );
update_post_meta( job( $temp )['post_id'], '_sce_test_fixture', 1 );
$mode = 'ai_overlap';
$ai   = Queue::enqueue( Planner::clean( array( 'keyword' => 'semantic content conflict' ) ) );
Queue::tick();
check( job( $ai )['status'] === 'draft', 'AI overlap keeps the paid draft' );
check( str_contains( implode( ' ', get_post_meta( job( $ai )['post_id'], '_sce_review', true )['issues'] ), 'high overlap' ), 'AI overlap is shown as an issue to fix' );
update_post_meta( job( $ai )['post_id'], '_sce_test_fixture', 1 );
check( Validator::FORMAT === $last_brief['response_format'] && ! array_diff( Validator::FIELDS, array_keys( Validator::FORMAT ) ), 'model receives the exact response format' );
$mode    = 'fixable';
$fixable = Queue::enqueue( Planner::clean( array( 'keyword' => 'fixable paid answer' ) ) );
Queue::tick();
check( job( $fixable )['status'] === 'draft', 'fixable problems do not discard a paid answer' );
update_post_meta( job( $fixable )['post_id'], '_sce_test_fixture', 1 );
$fix_issues = implode( ' ', get_post_meta( job( $fixable )['post_id'], '_sce_review', true )['issues'] );
foreach ( array( '$9999', 'excerpt', 'Repeated section headings', 'outside the verified list', 'FAQ items', 'did not compare' ) as $needle ) {
	check( str_contains( $fix_issues, $needle ), 'editor sees issue: ' . $needle ); }
$mode   = 'unsafe';
$unsafe = Queue::enqueue( Planner::clean( array( 'keyword' => 'unsafe paid answer' ) ) );
Queue::tick();
check( job( $unsafe )['status'] === 'failed' && ! (int) job( $unsafe )['post_id'], 'unsafe answer creates no post' );
check( str_contains( json_decode( job( $unsafe )['result'], true )['answer'], 'A practical guide' ), 'unsafe paid answer is kept for the editor' );
$mode = 'timeout';
Queue::action( $unsafe, 'retry' );
Queue::tick();
check( str_contains( json_decode( job( $unsafe )['result'], true )['answer'] ?? '', 'A practical guide' ), 'failed retry keeps the earlier paid answer' );
Queue::action( $unsafe, 'cancel' );
$mode = 'ok';
$exact  = Queue::enqueue( Planner::clean( array( 'keyword' => 'Published source' ) ) );
$before = $calls;
Queue::tick();
check( job( $exact )['status'] === 'review', 'lexical high overlap pauses' );
check( $calls === $before, 'lexical overlap makes no paid call' );
check( Queue::action( $exact, 'cancel' ) === true, 'review rejected' );
$s['daily_limit'] = .00001;
update_option( 'sce_settings', $s, false );
$over   = Queue::enqueue( Planner::clean( array( 'keyword' => 'expensive request over cap' ) ) );
$before = $calls;
Queue::tick();
check( job( $over )['status'] === 'failed', 'budget cap blocks' );
check( $calls === $before, 'budget cap before API call' );
$s['daily_limit'] = 20;
update_option( 'sce_settings', $s, false );
$zero               = $s;
$zero['input_rate'] = 0;
update_option( 'sce_settings', $zero, false );
check( is_wp_error( Budget::reserve( 999, 100 ) ), 'missing rates block spend' );
update_option( 'sce_settings', $s, false );
$stale = Queue::enqueue( Planner::clean( array( 'keyword' => 'interrupted uncertain job' ) ) );
$wpdb->update( Schema::table( 'generation_jobs' ), array( 'status' => 'generating' ), array( 'id' => $stale ) );
$before = $calls;
Queue::tick();
check( job( $stale )['status'] === 'failed', 'interrupted worker parked' );
check( $calls === $before, 'interrupted request not repeated' );
$recover  = Queue::enqueue( Planner::clean( array( 'keyword' => 'recover persisted draft' ) ) );
$existing = wp_insert_post(
	array(
		'post_title'  => 'Crash recovery draft',
		'post_status' => 'draft',
		'meta_input'  => array(
			'_sce_job_id'       => $recover,
			'_sce_test_fixture' => 1,
		),
	)
);
$wpdb->update( Schema::table( 'generation_jobs' ), array( 'status' => 'generating' ), array( 'id' => $recover ) );
Queue::tick();
check( (int) job( $recover )['post_id'] === $existing, 'persisted draft recovered' );
$csv = tempnam( sys_get_temp_dir(), 'sce' );
file_put_contents( $csv, "keyword,language,intent\nalpha beta,en_US,commercial\nalpha beta extra,en_US,commercial\nразработка,ru_RU,informational\n" );
$rows = Planner::csv( $csv, array() );
unlink( $csv );
check( count( $rows ) === 3, 'CSV imported English and Russian' );
check( count( Planner::smart( $rows ) ) === 2, 'smart groups by intent and language' );
$csv = tempnam( sys_get_temp_dir(), 'sce' );
file_put_contents( $csv, "topic\ninvalid\n" );
check( is_wp_error( Planner::csv( $csv, array() ) ), 'invalid CSV rejected' );
unlink( $csv );
$base = array_fill_keys( Validator::FIELDS, 'x' );
foreach ( array( 'secondary_keywords', 'internal_links', 'faq', 'warnings' )as$k ) {
	$base[ $k ] = array();
}$base['content_html']  = '<h2>Guide</h2><p>' . str_repeat( 'Useful verified information. ', 50 ) . '</p><p>Call us.</p>';
$base['cta']            = 'Call us.';
$base['overlap_review'] = array( 'level' => 'low', 'reason' => '' );
$base['quality_review'] = array(
	'language_match'    => true,
	'intent_match'      => true,
	'unverified_claims' => false,
);
check( ! is_wp_error( Validator::validate( wp_json_encode( $base ), array(), $data, Settings::profile() ) ), 'valid response accepted' );
foreach ( array(
	'unsafe_html' => '<script>alert(1)</script>',
	'unknown_url' => '<a href="https://invented.example/">Fake</a>',
)as$expected => $append ) {
	$bad                  = $base;
	$bad['content_html'] .= $append;
	check( is_wp_error( Validator::validate( wp_json_encode( $bad ), array(), $data, Settings::profile() ) ), $expected . ' rejected' );}
/** Issues of an answer that must still be accepted. */
function issues_of( array $answer ): string {
	global $data;
	$checked = Validator::validate( wp_json_encode( $answer ), array(), $data, Settings::profile() );
	return is_wp_error( $checked ) ? 'ERROR ' . $checked->get_error_code() : implode( ' ', $checked['issues'] );
}
check( '' === issues_of( $base ), 'clean answer has no issues' );
foreach ( array(
	'Prices not found'          => '<p>$9999</p>',
	'Repeated section headings' => '<h2>Guide</h2>',
	'Forbidden claim'           => '<p>Guaranteed first position</p>',
) as $expected => $append ) {
	$bad                  = $base;
	$bad['content_html'] .= $append;
	check( str_contains( issues_of( $bad ), $expected ), 'reported, not discarded: ' . $expected ); }
$bad        = $base;
$bad['content_html'] .= '<h3>How long?</h3><p>First part.</p><p>Second part.</p>';
$bad['faq'] = array( array( 'question' => 'How long?', 'answer' => 'First part. Second part.' ) );
check( '' === issues_of( $bad ), 'multi-paragraph FAQ answer matches the visible text' );
$bad                                     = $base;
$bad['quality_review']['language_match'] = false;
check( str_contains( issues_of( $bad ), 'language matches' ), 'language mismatch reported' );
$bad        = $base;
$bad['faq'] = array(
	array(
		'question' => 'Not visible',
		'answer'   => 'Missing',
	),
);
check( str_contains( issues_of( $bad ), 'FAQ items' ) && array() === Validator::validate( wp_json_encode( $bad ), array(), $data, Settings::profile() )['faq'], 'invisible FAQ dropped and reported' );
$bad = $base;
unset( $bad['title'] );
check( is_wp_error( Validator::validate( wp_json_encode( $bad ), array(), $data, Settings::profile() ) ), 'missing field rejected' );
wp_set_current_user( 0 );
do_action( 'rest_api_init' );
$response = rest_do_request( new WP_REST_Request( 'GET', '/seo-content-engine/v1/status' ) );
check( $response->get_status() === 401, 'REST anonymous denied' );
wp_set_current_user( get_user_by( 'login', 'sce_admin' )->ID );
$response = rest_do_request( new WP_REST_Request( 'GET', '/seo-content-engine/v1/status' ) );
check( $response->get_status() === 200, 'REST admin allowed' );
check( ! wp_verify_nonce( 'bad-value', 'sce_action' ), 'invalid nonce rejected' );
$before = Inventory::count();
Plugin::deactivate();
check( ! wp_next_scheduled( 'sce_tick' ), 'deactivation unschedules' );
check( get_post( $post->ID )->post_content === $post->post_content, 'deactivation keeps content' );
Plugin::activate();
check( Inventory::count() === $before, 'reactivation preserves inventory' );
check( (bool) wp_next_scheduled( 'sce_tick' ), 'reactivation schedules queue' );
$logs = wp_json_encode( $wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'logs' ), ARRAY_A ) );
check( ! str_contains( $logs, 'fake-test-key' ) && ! str_contains( $logs, 'secret-remote-body' ) && ! str_contains( $logs, 'do-not-log-this-secret' ), 'logs exclude keys and remote bodies' );
check( ! has_action( 'wp_head', 'sce_schema' ) && ! has_action( 'wp_head', 'sce_meta' ), 'no SEO output hooks' );

$preview = \SEOContentEngine\Content\SchemaPreview::build( $post->ID, array( 'title' => 'Draft title', 'meta_description' => 'Verified description', 'faq' => array() ), array( 'company_name' => 'Verified business', 'website' => home_url() ), 'informational_article' );
check( count( $preview['@graph'] ) === 3, 'review schema includes organization article breadcrumb' );
check( ! in_array( 'FAQPage', array_column( $preview['@graph'], '@type' ), true ), 'no invisible FAQ schema' );
$publication_test_post = (int) $post->ID;
$publication_test_job = (int) get_post_meta( $publication_test_post, '_sce_job_id', true );
wp_update_post( array( 'ID' => $publication_test_post, 'post_status' => 'publish' ) ); check( job( $publication_test_job )['status'] === 'published', 'explicit editor publication synchronizes job' );
wp_update_post( array( 'ID' => $publication_test_post, 'post_status' => 'draft' ) ); check( job( $publication_test_job )['status'] === 'draft', 'editor unpublishing synchronizes job' );
check( get_post_meta( $ru_j['post_id'], '_sce_language', true ) === 'ru_RU', 'per-post language retained without theme dependencies' );
$monthly = $s; $monthly['monthly_limit'] = .00001; update_option( 'sce_settings', $monthly, false ); check( is_wp_error( Budget::reserve( 999, 100 ) ), 'monthly budget enforced' ); update_option( 'sce_settings', $s, false );

$mode = 'ok';
$smart_inputs = array( Planner::clean( array( 'keyword' => 'smart commercial process', 'language' => 'en_US' ) ), Planner::clean( array( 'keyword' => 'умный план', 'language' => 'ru_RU' ) ) );
$smart_proposal = \SEOContentEngine\Content\SmartPlanner::propose( $smart_inputs );
check( is_array( $smart_proposal ) && count( $smart_proposal ) === 2, 'AI Smart plan covers exact input keywords' );
check( $smart_proposal[0]['intent'] === 'commercial', 'AI Smart infers intent' );
check( $smart_proposal[1]['language'] === 'ru_RU', 'AI Smart preserves locale' );
foreach ( array( 'plan_invented', 'plan_missing', 'plan_repeat', 'plan_intent' ) as $plan_case ) { $mode = $plan_case; check( is_wp_error( \SEOContentEngine\Content\SmartPlanner::propose( $smart_inputs ) ), $plan_case . ' rejected before saving' ); }
$mode = 'ok';
$held_lock = new Lock(); $held_lock->acquire(); check( is_wp_error( \SEOContentEngine\Content\SmartPlanner::propose( $smart_inputs ) ), 'Smart respects worker lock' ); $held_lock->release();

echo "\n$n integration assertions passed on WordPress " . get_bloginfo( 'version' ) . ' / PHP ' . PHP_VERSION . ' / SEO ' . Metadata::active() . ".\n";
