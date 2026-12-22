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
$connection_tests = 0;
function verify( $value, $label ) { global $n; if ( ! $value ) { throw new RuntimeException( $label ); } ++$n; echo "PASS $label\n"; }
add_filter( 'pre_http_request', static function( $pre, $args, $url ) use ( &$connection_tests ) {
 if ( ! str_starts_with( $url, 'https://api.openai.com/' ) ) { return $pre; }
 if ( str_contains( $url, '/models/' ) ) { ++$connection_tests; return array( 'headers' => array(), 'response' => array( 'code' => 200 ), 'body' => '{}' ); }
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
// Reproduce the actual lost-profile path using controls owned by the bottom Save button.
$_GET = array( 'page' => 'sce-settings' ); ob_start(); $admin->render(); $settings_html = ob_get_clean();
$settings_dom = new DOMDocument(); $settings_dom->loadHTML( '<?xml encoding="UTF-8">' . $settings_html ); $settings_xpath = new DOMXPath( $settings_dom );
$save_buttons = $settings_xpath->query( '//button[normalize-space(.)="Save profile and AI settings"]' );
verify( $save_buttons->length === 2, 'Both visible Save buttons clearly save profile and AI together' );
$bottom_save_form = $settings_xpath->query( 'ancestor::form', $save_buttons->item( 1 ) )->item( 0 );
verify( $settings_xpath->query( './/*[@name="profile[company_name]"]', $bottom_save_form )->length === 1 && $settings_xpath->query( './/*[@name="settings[model]"]', $bottom_save_form )->length === 1, 'Bottom Save button owns both profile and AI controls' );
$settings_xpath->query( './/*[@name="profile[company_name]"]', $bottom_save_form )->item( 0 )->setAttribute( 'value', 'Unified save test company' );
$settings_xpath->query( './/*[@name="settings[model]"]', $bottom_save_form )->item( 0 )->setAttribute( 'value', 'unified-save-test-model' );
$settings_xpath->query( './/*[@name="profile[description]"]', $bottom_save_form )->item( 0 )->nodeValue = 'A verified test business description.';
$settings_xpath->query( './/*[@name="profile[services]"]', $bottom_save_form )->item( 0 )->nodeValue = "Website development\nCRM integration";
$settings_xpath->query( './/*[@name="profile[cta]"]', $bottom_save_form )->item( 0 )->nodeValue = 'Discuss your project.';
$serialized_controls = array();
foreach ( $settings_xpath->query( './/input[@name] | .//textarea[@name] | .//select[@name]', $bottom_save_form ) as $control ) {
 $name = $control->getAttribute( 'name' );
 if ( $control->tagName === 'input' ) {
  if ( in_array( $control->getAttribute( 'type' ), array( 'checkbox', 'radio' ), true ) && ! $control->hasAttribute( 'checked' ) ) { continue; }
  $value = $control->getAttribute( 'value' );
 } elseif ( $control->tagName === 'select' ) {
  $option = $settings_xpath->query( './/option[@selected]', $control )->item( 0 ) ?: $settings_xpath->query( './/option', $control )->item( 0 ); $value = $option ? $option->getAttribute( 'value' ) : '';
 } else { $value = $control->textContent; }
 $serialized_controls[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
}
parse_str( implode( '&', $serialized_controls ), $configuration_post );
verify( ( $configuration_post['op'] ?? '' ) === 'configuration', 'Browser submits one unified configuration operation' );
function submit_configuration( $admin, $values ) {
 $previous_post = $_POST; $previous_request = $_REQUEST;
 $values['action'] = 'sce_action'; $values['op'] = 'configuration'; $values['return_page'] = 'settings'; $values['_wpnonce'] = wp_create_nonce( 'sce_action' );
 $_POST = wp_slash( $values ); $_REQUEST = $_POST;
 $redirect = static function( $url ) { throw new RuntimeException( 'settings-test-redirect' ); }; add_filter( 'wp_redirect', $redirect );
 try { $admin->handle(); throw new RuntimeException( 'Missing redirect' ); }
 catch ( RuntimeException $e ) { if ( $e->getMessage() !== 'settings-test-redirect' ) { throw $e; } }
 finally { remove_filter( 'wp_redirect', $redirect ); $_POST = $previous_post; $_REQUEST = $previous_request; }
}
submit_configuration( $admin, $configuration_post );
verify( get_option( 'sce_profile' )['company_name'] === 'Unified save test company' && get_option( 'sce_settings' )['model'] === 'unified-save-test-model', 'Actual handler persists profile and AI values from the bottom button together' );
$stored_profile = get_option( 'sce_profile' );
verify( $stored_profile['description'] === 'A verified test business description.' && $stored_profile['services'] === "Website development\nCRM integration" && $stored_profile['cta'] === 'Discuss your project.', 'Business description, multiline services and CTA all survive the combined save' );
verify( str_contains( get_transient( 'sce_notice_' . get_current_user_id() ), 'Business profile and AI settings saved' ), 'Save confirmation explicitly names both sections' );
$_GET = array( 'page' => 'sce-settings' ); ob_start(); $admin->render(); $saved_html = ob_get_clean();
verify( str_contains( $saved_html, 'Unified save test company' ) && str_contains( $saved_html, 'unified-save-test-model' ), 'Reloaded settings display both saved values' );
$profile_before_failure = get_option( 'sce_profile' ); $ai_before_failure = get_option( 'sce_settings' );
$invalid_configuration = $configuration_post; $invalid_configuration['profile']['company_name'] = 'Retained after validation error'; $invalid_configuration['settings']['provider'] = 'unknown-provider'; $invalid_configuration['api_key'] = 'never-cache-this-test-key';
submit_configuration( $admin, $invalid_configuration );
verify( get_option( 'sce_profile' ) === $profile_before_failure && get_option( 'sce_settings' ) === $ai_before_failure, 'Both sections validate before either is written' );
$draft = get_transient( 'sce_configuration_draft_' . get_current_user_id() );
verify( $draft['profile']['company_name'] === 'Retained after validation error' && ! str_contains( wp_json_encode( $draft ), 'never-cache-this-test-key' ), 'Validation failure retains profile and settings without caching the API key' );
ob_start(); $admin->render(); $failure_html = ob_get_clean();
verify( str_contains( $failure_html, 'Retained after validation error' ) && ! str_contains( $failure_html, 'never-cache-this-test-key' ), 'Failed save repopulates entered profile without exposing the key' );
submit_configuration( $admin, $configuration_post );
verify( false === get_transient( 'sce_configuration_draft_' . get_current_user_id() ), 'Successful retry clears the temporary unsaved copy' );
$busy_lock = new SEOContentEngine\Security\Lock(); verify( $busy_lock->acquire(), 'Simulated background worker owns settings lock' );
$busy_configuration = $configuration_post; $busy_configuration['profile']['company_name'] = 'Retained while worker is busy'; $busy_configuration['api_key'] = 'never-cache-busy-test-key';
try { submit_configuration( $admin, $busy_configuration ); } finally { $busy_lock->release(); }
$draft = get_transient( 'sce_configuration_draft_' . get_current_user_id() );
verify( get_option( 'sce_profile' ) === $profile_before_failure && $draft['profile']['company_name'] === 'Retained while worker is busy' && ! str_contains( wp_json_encode( $draft ), 'never-cache-busy-test-key' ), 'Busy worker preserves entered values without changing saved configuration or caching keys' );
$configuration_post['api_key'] = 'unified-save-only-test-key'; $configuration_post['configuration_action'] = 'test';
submit_configuration( $admin, $configuration_post );
verify( $connection_tests === 1 && get_option( 'sce_api_key' ) === 'unified-save-only-test-key', 'Save and test persists the selected provider key before testing access' );
verify( false === get_transient( 'sce_configuration_draft_' . get_current_user_id() ), 'Save and test also clears the pending input copy' );
$configuration_post['api_key'] = ''; unset( $configuration_post['configuration_action'] ); submit_configuration( $admin, $configuration_post );
verify( get_option( 'sce_api_key' ) === 'unified-save-only-test-key', 'Blank key retains the existing provider credential' );
// Test guards on the real handler without reaching its redirect/exit path.
add_filter( 'wp_die_handler', static fn() => static function( $message, $title, $args ) { throw new RuntimeException( 'denied:' . (int) ( $args['response'] ?? 0 ) ); } );
wp_set_current_user( 0 );
try { $admin->handle(); throw new RuntimeException( 'Access guard missing' ); } catch ( RuntimeException $e ) { verify( $e->getMessage() === 'denied:403', 'Admin mutation denies anonymous users' ); }
wp_set_current_user( get_user_by( 'login', 'sce_admin' )->ID ); $_REQUEST['_wpnonce'] = 'invalid'; $_REQUEST['_wp_http_referer'] = ''; ob_start();
try { $admin->handle(); throw new RuntimeException( 'Nonce guard missing' ); } catch ( RuntimeException $e ) { ob_end_clean(); verify( str_starts_with( $e->getMessage(), 'denied:' ), 'Admin mutation rejects invalid nonce' ); }
echo "$n admin assertions passed.\n";
