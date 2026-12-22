<?php
/** Interview, brand voice, repeated planning, plan editing and closed staging sites. Run: SCE_TEST_ALLOW_RESET=1 php tests/assistant.php /path/to/wp-load.php */
if ( '1' !== getenv( 'SCE_TEST_ALLOW_RESET' ) || ! isset( $argv[1] ) ) {
	exit( "Explicit disposable test environment required.\n" ); }
require $argv[1];
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', 'sce.test' ), true ) ) {
	exit( "Refusing non-local test site.\n" ); }
use SEOContentEngine\Core\Settings;
use SEOContentEngine\Database\Schema;
use SEOContentEngine\Content\{Assistant, Inventory, Planner};
use SEOContentEngine\InternalLinks\Engine;
use SEOContentEngine\Scheduler\Queue;
$n = 0;
function check( $value, $label ) {
	global $n;
	if ( ! $value ) {
		throw new RuntimeException( 'FAILED: ' . $label ); }
	++$n;
	echo "PASS $label\n";
}
function row( string $table, int $id ): array {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Schema::table( $table ), $id ), ARRAY_A ); }
function last_job(): array {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 1', Schema::table( 'generation_jobs' ) ), ARRAY_A ); }
function plan_data( int $id ): array {
	return json_decode( row( 'content_plan', $id )['data'], true ); }
function screen( array $get ): string {
	$_GET = $get;
	ob_start();
	( new SEOContentEngine\Admin\Admin() )->render();
	return ob_get_clean(); }
foreach ( array( 'generation_jobs', 'content_plan', 'content_inventory', 'usage', 'logs' ) as $table ) {
	$wpdb->query( 'DELETE FROM ' . Schema::table( $table ) ); }
foreach ( array( '_sce_test_fixture', '_sce_job_id' ) as $key ) {
	foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => $key, 'fields' => 'ids' ) ) as $id ) {
		wp_delete_post( $id, true ); }
}
delete_option( 'sce_worker_lock' );
delete_option( 'sce_voice' );
wp_set_current_user( get_user_by( 'login', 'sce_admin' )->ID );
update_option( 'blog_public', 1 );
update_option( 'sce_settings', array_merge( Settings::defaults(), array( 'model' => 'test-model', 'input_rate' => 1, 'output_rate' => 4, 'consent' => true, 'daily_limit' => 20, 'monthly_limit' => 100 ) ), false );
update_option( 'sce_api_key', 'fake-test-key-not-a-secret', false );
update_option( 'sce_profile', array( 'description' => 'Verified facts.', 'language' => 'en_US', 'cta' => 'Contact our team.', 'prices' => 'Audit $100' ), false );
$mode  = 'ok';
$calls = 0;
$brief = array();
$mock  = function ( $pre, $args, $url ) use ( &$mode, &$calls, &$brief ) {
	if ( wp_parse_url( $url, PHP_URL_HOST ) === 'localhost' ) {
		return array( 'headers' => array(), 'body' => '<meta name="robots" content="noindex, nofollow">', 'response' => array( 'code' => 200 ) ); }
	if ( ! str_starts_with( $url, 'https://api.openai.com/' ) ) {
		return $pre; }
	++$calls;
	$request = json_decode( $args['body'], true );
	$system  = $request['messages'][0]['content'];
	$brief   = json_decode( $request['messages'][1]['content'], true );
	if ( str_contains( $system, 'prepare an interview' ) ) {
		$d = array( 'questions' => 'few' === $mode ? array( 'Only one?' ) : array( 'Which case do you remember?', 'What did it cost?', 'What do clients get wrong?', 'When is it not needed?', 'What do you advise?', 'Extra question?' ) );
	} elseif ( str_contains( $system, 'writing style' ) ) {
		$d = array( 'rules' => array( 'Address the reader directly.', 'Keep sentences short.', 'Open with an example.', array( 'not a string' ) ) );
	} elseif ( isset( $brief['keywords'] ) ) {
		$d = array( 'groups' => array_map( static fn( $item ) => array( 'keywords' => array( $item['keyword'] ), 'language' => $item['language'], 'topic' => $item['keyword'], 'intent' => 'commercial', 'recommendation' => 'Update the existing page first.' ), $brief['keywords'] ) );
	} else {
		$d = array(
			'title'              => 'Practical guide',
			'h1'                 => 'Practical guide',
			'slug'               => 'practical-guide',
			'seo_title'          => 'Practical guide',
			'meta_description'   => 'Useful.',
			'excerpt'            => 'Useful.',
			'primary_keyword'    => 'x',
			'secondary_keywords' => array(),
			'search_intent'      => 'informational',
			'content_html'       => '<h2>Process</h2><p>' . str_repeat( 'A useful explanation of the process. ', 30 ) . '</p><p>One client paid $777. Path C:\\new.</p><p>Contact our team.</p>',
			'internal_links'     => array(),
			'faq'                => array(),
			'image_prompt'       => 'x',
			'image_alt'          => 'x',
			'cta'                => 'Contact our team.',
			'warnings'           => array(),
			'overlap_review'     => array( 'level' => 'low', 'reason' => '' ),
			'quality_review'     => array( 'language_match' => true, 'intent_match' => true, 'unverified_claims' => false ),
		);
	}
	return array( 'headers' => array(), 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => wp_json_encode( $d ) ) ) ), 'usage' => array( 'prompt_tokens' => 400, 'completion_tokens' => 300 ) ) ) );
};
add_filter( 'pre_http_request', $mock, 10, 3 );
$page = wp_insert_post( array( 'post_title' => 'Boiler repair checklist', 'post_status' => 'publish', 'post_type' => 'page', 'meta_input' => array( '_sce_test_fixture' => 1 ) ) );
Inventory::start();
while ( get_option( 'sce_scan_active' ) ) {
	Inventory::batch(); }
$dispatch = static fn( string $op, array $raw ) => ( new ReflectionMethod( SEOContentEngine\Admin\Admin::class, 'dispatch' ) )->invoke( new SEOContentEngine\Admin\Admin(), $op, $raw );

// Closed staging site.
update_option( 'blog_public', 0 );
check( Engine::valid( get_permalink( $page ), 'en_US' ), 'closed staging site still suggests links' );
update_option( 'sce_link_pending', array( $page => $page ), false );
Engine::verify_next();
check( 'verified' === Engine::health( $page ) && Engine::valid( get_permalink( $page ), 'en_US' ), 'site-wide noindex of a closed site does not exclude its pages' );
check( str_contains( screen( array( 'page' => 'sce-dashboard' ) ), 'closed to search engines' ), 'dashboard explains a closed site' );
update_option( 'blog_public', 1 );
check( 'local_only' === Engine::health( $page ), 'opening the site invalidates checks made while it was closed' );
update_option( 'sce_link_pending', array( $page => $page ), false );
Engine::verify_next();
check( 'noindex' === Engine::health( $page ) && ! Engine::valid( get_permalink( $page ), 'en_US' ), 'rendered noindex still excludes a page on an open site' );

// Repeated Smart planning.
$smart = array( 'mode' => 'smart', 'keywords' => "boiler repair cost\nheating service", 'topic' => '', 'language' => 'en_US' );
check( ! is_wp_error( $dispatch( 'generate', $smart ) ), 'Smart plan queued' );
check( is_wp_error( $dispatch( 'generate', $smart ) ), 'waiting Smart plan cannot be duplicated' );
$first = (int) last_job()['id'];
Queue::tick();
check( 'completed' === row( 'generation_jobs', $first )['status'], 'Smart plan completed' );
check( ! is_wp_error( $dispatch( 'generate', $smart ) ), 'completed Smart plan can be repeated' );
check( 'completed' === row( 'generation_jobs', $first )['status'], 'repeating keeps the earlier history' );
Queue::action( (int) last_job()['id'], 'cancel' );

// Editing keeps planning notes.
$plan   = (int) json_decode( row( 'generation_jobs', $first )['result'], true )['plan_ids'][0];
$before = plan_data( $plan );
check( ! empty( $before['planning_overlap'] ) && ! empty( $before['planning_recommendation'] ), 'Smart idea has planning notes' );
$dispatch( 'edit_plan', array( 'id' => $plan, 'status' => 'approved', 'plan' => array_merge( array_filter( $before, 'is_scalar' ), array( 'words' => 900 ) ) ) );
$after = plan_data( $plan );
check( 900 === $after['words'] && $after['planning_overlap'] === $before['planning_overlap'] && $after['planning_recommendation'] === $before['planning_recommendation'], 'editing keeps overlap warnings and recommendation' );
$dispatch( 'edit_plan', array( 'id' => $plan, 'status' => 'approved', 'plan' => array_merge( array_filter( $after, 'is_scalar' ), array( 'keyword' => 'boiler repair checklist' ) ) ) );
check( 'high' === plan_data( $plan )['planning_overlap'][0]['level'], 'changed keyword recalculates overlap' );

// Interview.
$mode   = 'few';
$before = $calls;
$r      = $dispatch( 'generate', array( 'mode' => 'interview', 'keywords' => 'heat pump installation', 'topic' => '', 'language' => 'en_US' ) );
check( is_string( $r ) && $calls === $before, 'interview mode only queues work' );
$interview_job = (int) last_job()['id'];
$plan          = (int) json_decode( last_job()['payload'], true )['interview_plan'];
Queue::tick();
check( 'failed' === row( 'generation_jobs', $interview_job )['status'] && 'idea' === row( 'content_plan', $plan )['status'], 'too few questions fail without touching the idea' );
$mode = 'ok';
Queue::action( $interview_job, 'retry' );
Queue::tick();
check( 'completed' === row( 'generation_jobs', $interview_job )['status'] && 5 === count( plan_data( $plan )['interview'] ), 'five questions saved to the idea' );
check( ! get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'meta_key' => '_sce_job_id' ) ), 'helper jobs create no posts' );
check( is_wp_error( $dispatch( 'interview', array( 'id' => $plan ) ) ), 'existing questions are not overwritten' );
$html = screen( array( 'page' => 'sce-planner', 'edit' => $plan ) );
$dom  = new DOMDocument();
libxml_use_internal_errors( true );
$dom->loadHTML( '<?xml encoding="UTF-8">' . $html );
$form = ( new DOMXPath( $dom ) )->query( '//form[.//input[@value="edit_plan"]]' )->item( 0 );
$post = array();
foreach ( ( new DOMXPath( $dom ) )->query( './/input[@name]|.//textarea[@name]', $form ) as $control ) {
	$value  = 'textarea' === $control->nodeName ? $control->textContent : $control->getAttribute( 'value' );
	$post[] = rawurlencode( $control->getAttribute( 'name' ) ) . '=' . rawurlencode( $value ); }
parse_str( implode( '&', $post ), $raw );
check( 5 === count( $raw['plan']['interview'] ), 'plan form shows every question' );
$dispatch( 'edit_plan', array( 'id' => $plan, 'status' => 'idea', 'plan' => array_diff_key( $raw['plan'], array( 'interview' => 1 ) ) ) );
check( 5 === count( plan_data( $plan )['interview'] ), 'form opened before the questions arrived does not erase them' );
$raw['plan']['interview'][0]['answer'] = 'Клиент из посёлка сэкономил 30% за зиму.';
$raw['plan']['interview'][1]['answer'] = 'It cost $777.';
$raw['status']                         = 'approved';
check( true === $dispatch( 'edit_plan', $raw ), 'interview answers saved through the real form' );
check( str_contains( screen( array( 'page' => 'sce-planner' ) ), '2 of 5 answered' ), 'planner shows interview progress' );

// Brand voice.
check( is_wp_error( $dispatch( 'voice_analyze', array( 'samples' => 'Too short' ) ) ), 'short samples rejected before payment' );
$samples = str_repeat( 'Our own text about heating. ', 60 );
check( is_string( $dispatch( 'voice_analyze', array( 'samples' => $samples ) ) ), 'voice analysis queued' );
Queue::tick();
check( 'completed' === last_job()['status'] && '' === Assistant::voice()['rules'] && 3 === count( explode( "\n", Assistant::voice()['suggested'] ) ), 'suggested rules wait for approval' );
check( str_contains( screen( array( 'page' => 'sce-settings' ) ), 'Keep sentences short.' ), 'settings show the suggestion' );
$dispatch( 'voice_save', array( 'rules' => Assistant::voice()['suggested'] ) );
check( str_contains( Assistant::voice()['rules'], 'Keep sentences short.' ) && '' === Assistant::voice()['suggested'], 'saved rules become active' );
check( is_wp_error( $dispatch( 'voice_save', array( 'rules' => str_repeat( 'a', 5000 ) ) ) ), 'overlong rules rejected' );

// Article with both.
$dispatch( 'queue_plan', array( 'ids' => array( $plan ) ) );
Queue::tick();
$job = last_job();
check( 'draft' === $job['status'], 'article generated from an interviewed idea' );
check( array( 'Клиент из посёлка сэкономил 30% за зиму.', 'It cost $777.' ) === array_column( $brief['expert_interview'], 'answer' ) && ! isset( $brief['request']['interview'] ), 'only answered questions reach the model' );
check( str_contains( $brief['brand_voice'], 'Keep sentences short.' ), 'brand voice reaches the model' );
check( array() === json_decode( $job['result'], true )['issues'], 'price from an interview answer counts as verified' );
check( str_contains( get_post( $job['post_id'] )->post_content, 'C:\\new' ), 'backslashes in the text survive saving' );
check( is_wp_error( $dispatch( 'interview', array( 'id' => $plan ) ) ), 'no interview for an already generated plan' );
$log = wp_json_encode( $wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'logs' ), ARRAY_A ) );
check( ! str_contains( $log, '777' ) && ! str_contains( $log, 'Our own text' ), 'answers and samples never reach the log' );
delete_option( 'sce_voice' );
echo "\n$n assistant assertions passed.\n";
