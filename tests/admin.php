<?php
/** Smoke tests of real admin markup and mutation services in a disposable WordPress install. */
if ( '1' !== getenv( 'SCE_TEST_ALLOW_RESET' ) || ! isset( $argv[1] ) ) { exit( "Explicit disposable test environment required.\n" ); }
require $argv[1];
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', 'sce.test' ), true ) ) { exit( "Refusing non-local site.\n" ); }
require_once ABSPATH . 'wp-admin/includes/template.php';
require_once ABSPATH . 'wp-admin/includes/post.php';
wp_set_current_user( get_user_by( 'login', 'sce_admin' )->ID );
$admin = new SEOContentEngine\Admin\Admin();
$dispatch = new ReflectionMethod( $admin, 'dispatch' );
$n = 0;
function verify( $value, $label ) { global $n; if ( ! $value ) { throw new RuntimeException( $label ); } ++$n; echo "PASS $label\n"; }
add_filter( 'pre_http_request', static function( $pre, $args, $url ) {
 if ( ! str_starts_with( $url, 'https://api.openai.com/' ) ) { return $pre; }
 $request = json_decode( $args['body'], true ); $input = json_decode( $request['messages'][1]['content'], true ); $groups = array();
 foreach ( $input['keywords'] as $item ) { $groups[] = array( 'keywords' => array( $item['keyword'] ), 'language' => $item['language'], 'topic' => $item['keyword'], 'intent' => 'commercial', 'recommendation' => 'Review this intent and existing content.' ); }
 return array( 'headers' => array(), 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => wp_json_encode( array( 'groups' => $groups ) ) ) ) ), 'usage' => array( 'prompt_tokens' => 200, 'completion_tokens' => 300 ) ) ) );
}, 10, 3 );
$r = $dispatch->invoke( $admin, 'generate', array( 'mode' => 'smart', 'keywords' => "admin lexical group\nadmin lexical group example\nother idea", 'topic' => '', 'language' => 'en_US' ) );
verify( ! is_wp_error( $r ) && str_contains( $r, 'queued' ), 'Smart admin queues background work' );
\SEOContentEngine\Scheduler\Queue::tick();
foreach ( array( 'dashboard', 'planner', 'generate', 'inventory', 'links', 'settings', 'logs' ) as $page ) {
 $_GET = array( 'page' => 'sce-' . $page ); ob_start(); $admin->render(); $html = ob_get_clean();
 verify( str_contains( $html, 'SEO CONTENT ENGINE' ), 'Rendered ' . $page );
 verify( ! str_contains( $html, 'fake-test-key-not-a-secret' ), 'Key absent from ' . $page );
 $dom = new DOMDocument(); libxml_use_internal_errors( true ); $dom->loadHTML( '<?xml encoding="UTF-8">' . $html ); libxml_clear_errors(); $xpath = new DOMXPath( $dom );
 verify( $xpath->query( '//form[@method="post"][not(.//input[@name="_wpnonce"])]' )->length === 0, 'Nonce in all ' . $page . ' mutation forms' );
 if ( 'planner' === $page ) { verify( $xpath->query( '//input[@name="ids[]"]' )->length > 0, 'Selectable editorial tasks' ); }
}
$r = $dispatch->invoke( $admin, 'generate', array( 'mode' => 'bulk', 'keywords' => "admin bulk alpha\nadmin bulk beta", 'topic' => '', 'language' => 'en_US' ) );
verify( ! is_wp_error( $r ) && str_starts_with( $r, '2 tasks' ), 'Bulk queues two jobs' );
$r = $dispatch->invoke( $admin, 'generate', array( 'mode' => 'single', 'keywords' => "one\ntwo", 'topic' => '' ) ); verify( is_wp_error( $r ), 'Single rejects multiple keywords' );
$r = $dispatch->invoke( $admin, 'templates', array( 'templates' => '{"default":"Explain verified facts.","custom":"Compare reader options."}' ) ); verify( ! is_wp_error( $r ), 'Reusable templates saved' );
$r = $dispatch->invoke( $admin, 'templates', array( 'templates' => 'not json' ) ); verify( is_wp_error( $r ), 'Malformed templates rejected' );
$r = $dispatch->invoke( $admin, 'job', array( 'id' => 1, 'job_action' => 'malicious' ) ); verify( is_wp_error( $r ), 'Unknown job action rejected' );
// Test guards on the real handler without reaching its redirect/exit path.
add_filter( 'wp_die_handler', static fn() => static function( $message, $title, $args ) { throw new RuntimeException( 'denied:' . (int) ( $args['response'] ?? 0 ) ); } );
wp_set_current_user( 0 );
try { $admin->handle(); throw new RuntimeException( 'Access guard missing' ); } catch ( RuntimeException $e ) { verify( $e->getMessage() === 'denied:403', 'Admin mutation denies anonymous users' ); }
wp_set_current_user( get_user_by( 'login', 'sce_admin' )->ID ); $_REQUEST['_wpnonce'] = 'invalid'; $_REQUEST['_wp_http_referer'] = ''; ob_start();
try { $admin->handle(); throw new RuntimeException( 'Nonce guard missing' ); } catch ( RuntimeException $e ) { ob_end_clean(); verify( str_starts_with( $e->getMessage(), 'denied:' ), 'Admin mutation rejects invalid nonce' ); }
echo "$n admin assertions passed.\n";
