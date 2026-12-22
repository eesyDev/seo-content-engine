<?php
/** Claude (Anthropic) provider on a disposable local WP. Run: SCE_TEST_ALLOW_RESET=1 php tests/anthropic.php /path/to/wp-load.php */
if ( '1' !== getenv( 'SCE_TEST_ALLOW_RESET' ) || ! isset( $argv[1] ) ) {
	exit( "Explicit disposable test environment required.\n" ); }
require $argv[1];
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', 'sce.test' ), true ) ) {
	exit( "Refusing non-local test site.\n" ); }
use SEOContentEngine\Core\Settings;
use SEOContentEngine\Database\Schema;
use SEOContentEngine\Content\{Inventory, Planner};
use SEOContentEngine\Scheduler\Queue;
use SEOContentEngine\Providers\Registry;
use SEOContentEngine\Providers\Anthropic\Client;
$n = 0;
function check( $value, $label ) {
	global $n;
	if ( ! $value ) {
		throw new RuntimeException( 'FAILED: ' . $label ); }
	++$n;
	echo "PASS $label\n";
}
global $wpdb;
foreach ( array( 'generation_jobs', 'content_plan', 'content_inventory', 'usage', 'logs' ) as $table ) {
	$wpdb->query( 'DELETE FROM ' . Schema::table( $table ) ); }
foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_sce_test_fixture', 'fields' => 'ids' ) ) as $fixture ) {
	wp_delete_post( $fixture, true ); }
foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_sce_job_id', 'fields' => 'ids' ) ) as $fixture ) {
	wp_delete_post( $fixture, true ); }
delete_option( 'sce_worker_lock' );
wp_set_current_user( get_user_by( 'login', 'sce_admin' )->ID );
update_option( 'blog_public', 1 );
$s = array_merge(
	Settings::defaults(),
	array(
		'provider'      => 'anthropic',
		'model'         => 'claude-opus-5-6',
		'max_output'    => 16000,
		'input_rate'    => 4,
		'output_rate'   => 20,
		'consent'       => true,
		'daily_limit'   => 20,
		'monthly_limit' => 100,
		'retries'       => 1,
	)
);
update_option( 'sce_settings', $s, false );
update_option( 'sce_api_key', 'openai-test-key-not-a-secret', false );
update_option( 'sce_anthropic_api_key', 'anthropic-test-key-not-a-secret', false );
update_option( 'sce_profile', array( 'description' => 'A test company with verified service facts.', 'language' => 'en_US', 'cta' => 'Contact our team.' ), false );

check( isset( Registry::all()['anthropic'] ) && Registry::current() instanceof Client, 'Claude provider registered and selected' );
check( Settings::key() === 'anthropic-test-key-not-a-secret' && Settings::key( 'openai' ) === 'openai-test-key-not-a-secret', 'keys resolve per provider' );

$mode     = 'ok';
$requests = array();
$mock     = function ( $pre, $args, $url ) use ( &$mode, &$requests ) {
	if ( ! str_starts_with( $url, Client::ENDPOINT ) ) {
		return wp_parse_url( $url, PHP_URL_HOST ) === 'localhost' ? array( 'headers' => array(), 'body' => '<html></html>', 'response' => array( 'code' => 200 ) ) : $pre; }
	$requests[] = array( 'url' => $url, 'args' => $args );
	if ( str_contains( $url, '/models/' ) ) {
		return array( 'headers' => array(), 'body' => '{}', 'response' => array( 'code' => 'bad_key' === $mode ? 401 : 200 ) ); }
	if ( in_array( $mode, array( 'bad_key', 'overloaded' ), true ) ) {
		return array( 'headers' => array(), 'body' => 'secret-remote-body', 'response' => array( 'code' => 'bad_key' === $mode ? 401 : 529 ) ); }
	$brief = json_decode( json_decode( $args['body'], true )['messages'][0]['content'], true );
	$p     = $brief['request'];
	$para  = 'A useful explanation of the process, limitations, alternatives and next steps to help the reader make a decision. ';
	$d     = array(
		'title'              => 'A practical guide ' . $p['keyword'],
		'h1'                 => 'A practical guide',
		'slug'               => 'practical-guide',
		'seo_title'          => 'A practical guide',
		'meta_description'   => $para,
		'excerpt'            => $para,
		'primary_keyword'    => $p['keyword'],
		'secondary_keywords' => array(),
		'search_intent'      => $p['intent'],
		'content_html'       => '<h2>Working process</h2><p>' . str_repeat( $para, 14 ) . '</p><p>Contact our team.</p>',
		'internal_links'     => array(),
		'faq'                => array(),
		'image_prompt'       => 'Abstract illustration',
		'image_alt'          => 'Illustration',
		'cta'                => 'Contact our team.',
		'warnings'           => array(),
		'overlap_review'     => array( 'level' => 'low', 'reason' => 'Different intent.' ),
		'quality_review'     => array( 'language_match' => true, 'intent_match' => true, 'unverified_claims' => false ),
	);
	$stop = array( 'max_tokens' => 'max_tokens', 'refusal' => 'refusal' )[ $mode ] ?? 'end_turn';
	return array(
		'headers'  => array(),
		'response' => array( 'code' => 200 ),
		'body'     => wp_json_encode(
			array(
				'model'       => 'claude-opus-5-6',
				'stop_reason' => $stop,
				'content'     => 'refusal' === $mode ? array() : array(
					array( 'type' => 'thinking', 'thinking' => '', 'signature' => 'sig' ),
					array( 'type' => 'text', 'text' => "Here is the draft:\n```json\n" . ( 'max_tokens' === $mode ? substr( wp_json_encode( $d ), 0, 300 ) : wp_json_encode( $d ) ) . "\n```" ),
				),
				'usage'       => array( 'input_tokens' => 1000, 'cache_creation_input_tokens' => 200, 'cache_read_input_tokens' => 300, 'output_tokens' => 5000 ),
			)
		),
	);
};
add_filter( 'pre_http_request', $mock, 10, 3 );

check( Registry::current()->test() === true, 'connection test succeeds' );
$h = $requests[0]['args']['headers'];
check( Client::ENDPOINT . 'models/claude-opus-5-6' === $requests[0]['url'] && 'anthropic-test-key-not-a-secret' === $h['x-api-key'] && Client::VERSION === $h['anthropic-version'] && ! isset( $h['Authorization'] ), 'test uses free Models endpoint with x-api-key and API version' );
$mode = 'bad_key';
check( is_wp_error( Registry::current()->test() ), 'invalid key rejected by connection test' );
$mode = 'ok';

wp_insert_post( array( 'post_title' => 'Unrelated landscaping page', 'post_status' => 'publish', 'post_type' => 'page', 'meta_input' => array( '_sce_test_fixture' => 1 ) ) );
Inventory::start();
while ( get_option( 'sce_scan_active' ) ) {
	Inventory::batch(); }

function run_job( string $keyword ): array {
	global $wpdb;
	$id = Queue::enqueue( Planner::clean( array( 'keyword' => $keyword ) ) );
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( 'enqueue failed: ' . $id->get_error_message() ); }
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET available_at=%s WHERE id<>%d AND status=%s', Schema::table( 'generation_jobs' ), '2099-01-01 00:00:00', $id, 'queued' ) );
	Queue::tick();
	$job           = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Schema::table( 'generation_jobs' ), $id ), ARRAY_A );
	$job['usage']  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE job_id=%d ORDER BY id DESC LIMIT 1', Schema::table( 'usage' ), $id ), ARRAY_A );
	$job['result'] = json_decode( $job['result'], true );
	return $job;
}

$requests = array();
$job      = run_job( 'crm automation guide' );
check( 'draft' === $job['status'] && $job['post_id'] && 'draft' === get_post_status( $job['post_id'] ), 'Claude creates a draft from a fenced JSON answer after a thinking block' );
$body = json_decode( $requests[0]['args']['body'], true );
$h    = $requests[0]['args']['headers'];
check( Client::ENDPOINT . 'messages' === $requests[0]['url'] && 'claude-opus-5-6' === $body['model'] && 16000 === $body['max_tokens'] && is_string( $body['system'] ) && 1 === count( $body['messages'] ) && 'user' === $body['messages'][0]['role'], 'Messages request shape: model, max_tokens, top-level system, one user turn' );
check( ! isset( $body['temperature'] ) && ! isset( $body['top_p'] ) && ! isset( $body['top_k'] ) && ! isset( $body['thinking'] ), 'no sampling or thinking parameters that current models reject' );
check( 'default' === $body['fallbacks'] && 'server-side-fallback-2026-07-01' === $h['anthropic-beta'], 'server-side refusal fallback enabled for Claude Opus 5.6' );
check( 0 === (int) $requests[0]['args']['redirection'] && 0 === count( array_filter( $requests, static fn( $r ) => ! str_starts_with( $r['url'], Client::ENDPOINT ) ) ), 'fixed endpoint, redirects disabled' );
check( 'charged' === $job['usage']['state'] && 1500 === (int) $job['usage']['input_tokens'] && 5000 === (int) $job['usage']['output_tokens'] && abs( (float) $job['usage']['cost'] - ( 1500 * 4 + 5000 * 20 ) / 1000000 ) < 1e-9, 'usage includes cache tokens and settles at configured rates' );
$seo_key = array( 'yoast' => '_yoast_wpseo_title', 'rankmath' => 'rank_math_title' )[ \SEOContentEngine\SEO\Metadata::active() ] ?? '_sce_seo_title';
check( 'A practical guide' === get_post_meta( $job['post_id'], $seo_key, true ), 'SEO title written for the active SEO mode (' . \SEOContentEngine\SEO\Metadata::active() . ')' );

$mode = 'max_tokens';
$job  = run_job( 'truncated answer topic' );
check( 'failed' === $job['status'] && 'truncated' === $job['result']['code'] && 'charged' === $job['usage']['state'] && ! $job['post_id'], 'cut-off answer fails clearly, is charged, creates no draft' );
$mode = 'refusal';
$job  = run_job( 'declined answer topic' );
check( 'failed' === $job['status'] && 'refusal' === $job['result']['code'] && ! $job['post_id'], 'refusal stop reason fails clearly without a draft' );
$mode = 'bad_key';
$job  = run_job( 'invalid key topic' );
check( 'failed' === $job['status'] && 'not_charged' === $job['usage']['state'] && 0.0 === (float) $job['usage']['reserved'], 'HTTP 401 releases the budget reservation' );
$mode = 'overloaded';
$job  = run_job( 'overloaded topic' );
check( 'queued' === $job['status'] && 'retry_scheduled' === $job['result']['code'], 'HTTP 529 overloaded schedules a retry' );
$mode = 'ok';

$s['model'] = 'claude-haiku-5-5';
update_option( 'sce_settings', $s, false );
$requests = array();
$job      = run_job( 'haiku model topic' );
$body     = json_decode( $requests[0]['args']['body'], true );
check( 'draft' === $job['status'] && ! isset( $body['fallbacks'] ) && ! isset( $requests[0]['args']['headers']['anthropic-beta'] ), 'no fallback parameter for Haiku, which has none' );

check( Client::json_object( '{"a":1}' ) === '{"a":1}' && Client::json_object( "```json\n{\"a\":1}\n```" ) === '{"a":1}' && Client::json_object( 'no json here' ) === 'no json here', 'JSON extraction from plain, fenced and invalid text' );

$logs = wp_json_encode( $wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'logs' ) ) ) . wp_json_encode( $wpdb->get_results( 'SELECT result FROM ' . Schema::table( 'generation_jobs' ) ) );
check( ! str_contains( $logs, 'anthropic-test-key' ) && ! str_contains( $logs, 'secret-remote-body' ), 'key and remote bodies never logged' );

$admin    = new SEOContentEngine\Admin\Admin();
$dispatch = new ReflectionMethod( $admin, 'dispatch' );
delete_option( 'sce_anthropic_api_key' );
$dispatch->invoke( $admin, 'settings', array( 'settings' => array_merge( $s, array( 'model' => 'claude-sonnet-5-6' ) ), 'api_key' => 'new-anthropic-key-not-a-secret' ) );
check( 'new-anthropic-key-not-a-secret' === get_option( 'sce_anthropic_api_key' ) && 'openai-test-key-not-a-secret' === get_option( 'sce_api_key' ), 'admin stores a key only for the selected provider' );
ob_start();
$render = new ReflectionMethod( $admin, 'settings' );
$render->invoke( $admin );
$html = ob_get_clean();
check( ! str_contains( $html, 'new-anthropic-key' ) && str_contains( $html, 'value="anthropic"' ), 'settings page offers Claude and never prints the key' );
$dispatch->invoke( $admin, 'clear_key', array() );
check( ! get_option( 'sce_anthropic_api_key' ) && 'openai-test-key-not-a-secret' === get_option( 'sce_api_key' ), 'removing the stored key affects only the selected provider' );

$s['provider'] = 'openai';
$s['model']    = 'test-model';
update_option( 'sce_settings', $s, false );
check( Registry::current() instanceof SEOContentEngine\Providers\OpenAI\Client && Settings::key() === 'openai-test-key-not-a-secret', 'switching back to OpenAI keeps its own key' );

remove_filter( 'pre_http_request', $mock, 10 );
delete_option( 'sce_anthropic_api_key' );
foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_sce_test_fixture', 'fields' => 'ids' ) ) as $fixture ) {
	wp_delete_post( $fixture, true ); }
echo "$n Claude provider assertions passed.\n";
