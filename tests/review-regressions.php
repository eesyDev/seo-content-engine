<?php
/** Reproduce the review's failures on a disposable local WordPress installation. */
require __DIR__ . '/integration.php';
use SEOContentEngine\Core\{Language,Runtime,Settings,Plugin};
use SEOContentEngine\Content\{Planner,Inventory,Validator,Overlap};
use SEOContentEngine\InternalLinks\Engine;
use SEOContentEngine\Scheduler\Queue;
use SEOContentEngine\Database\Schema;
use SEOContentEngine\Providers\Registry;
$regression_start = $n;
$mode = 'ok';
check( Planner::clean( array( 'keyword' => 'locale alias', 'language' => 'en' ) )['language'] === 'en_US', 'en resolves to site locale' );
check( Planner::clean( array( 'keyword' => 'locale alias', 'language' => 'en-US' ) )['language'] === 'en_US', 'hyphenated locale canonicalized' );
$locale_override = static fn() => 'ru_RU'; add_filter( 'locale', $locale_override );
$prior_profile = get_option( 'sce_profile' ); update_option( 'sce_profile', array_merge( $prior_profile, array( 'language' => 'ru' ) ), false );
check( Planner::clean( array( 'keyword' => 'разработка сайтов' ) )['language'] === 'ru_RU', 'ru business profile resolves on ru_RU site' );
$regression_ru = wp_insert_post( array( 'post_title' => 'Разработка интеграций для бизнеса', 'post_status' => 'publish', 'meta_input' => array( '_sce_test_fixture' => 1 ) ) );
check( count( Inventory::candidates( 'разработка интеграций', 'ru' ) ) > 0, 'ru alias finds indexed candidates' );
check( Engine::valid( get_permalink( $regression_ru ), 'ru' ), 'ru alias accepts same-locale link' );
remove_filter( 'locale', $locale_override ); update_option( 'sce_profile', $prior_profile, false );
check( is_wp_error( Language::resolve( 'zz' ) ), 'unknown base language reports an error' );
foreach ( array( array( 'website development services miami', 'Services' ), array( 'contact form plugin setup', 'Contact' ), array( 'how to choose a crm', 'How to' ) ) as $pair ) { check( 'low' === Overlap::level( Overlap::similarity( $pair[0], $pair[1] ) ), 'review short-title example: ' . $pair[1] ); }
check( Overlap::similarity( 'how to', 'how to choose a crm' ) === 0.0, 'translated WordPress stopwords removed' );
foreach ( array(
    array( 'website development', 'Website Development Services for Small Businesses in Miami' ),
    array( 'kaspi pay integration', 'Kaspi Pay integration for WooCommerce online stores' ),
) as $containment_pair ) {
    $containment_post = wp_insert_post( array( 'post_title' => $containment_pair[1], 'post_type' => 'page', 'post_status' => 'publish', 'meta_input' => array( '_sce_test_fixture' => 1 ) ) );
    $containment_brief = Planner::clean( array( 'keyword' => $containment_pair[0], 'language' => 'en' ) );
    $containment_job = Queue::enqueue( $containment_brief );
    $containment_calls = $calls;
    Queue::tick();
    $containment_result = job( $containment_job );
    check( 'review' === $containment_result['status'], 'contained topic pauses before generation: ' . $containment_pair[0] );
    check( $calls === $containment_calls && 0 === (int) $containment_result['post_id'], 'contained topic creates no paid request or draft: ' . $containment_pair[0] );
    check( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE job_id=%d', Schema::table( 'usage' ), $containment_job ) ), 'contained topic reserves no API budget' );
    $containment_report = json_decode( json_decode( $containment_result['result'], true )['message'], true );
    check( in_array( $containment_post, array_map( 'intval', array_column( $containment_report, 'post_id' ) ), true ), 'pause identifies the existing long-title page' );
    Queue::action( $containment_job, 'cancel' );
}
foreach ( array( 'website website', 'how to website' ) as $insufficient_topic ) {
    check( Overlap::level( Overlap::score( $insufficient_topic, array( 'title' => 'Website Services for Small Businesses in Miami', 'h1' => '', 'keywords' => '', 'url' => 'https://example.org/unrelated' ) ) ) !== 'high', 'repeated words or stopwords cannot satisfy two-term containment: ' . $insufficient_topic );
}

$junk = array();
for ( $i = 0; $i < 160; ++$i ) { $junk[] = wp_insert_post( array( 'post_title' => 'Ignored revision ' . $i, 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $regression_ru ) ); }
for ( $i = 0; $i < 60; ++$i ) { $junk[] = wp_insert_post( array( 'post_title' => 'Ignored media ' . $i, 'post_type' => 'attachment', 'post_status' => 'inherit' ) ); }
Inventory::start(); $eligible = Inventory::batch();
check( ! get_option( 'sce_scan_active' ) && $eligible < 100, 'scan skips revisions/media in SQL rather than consuming batch slots' );
$admin = new SEOContentEngine\Admin\Admin(); $dispatch = new ReflectionMethod( $admin, 'dispatch' );
$before_settings = Settings::get(); update_option( 'sce_scan_cursor', 12345, false ); update_option( 'sce_scan_active', false, false );
$result = $dispatch->invoke( $admin, 'settings', array( 'settings' => $before_settings ) );
check( ! is_wp_error( $result ) && ! get_option( 'sce_scan_active' ) && 12345 === (int) get_option( 'sce_scan_cursor' ), 'saving API settings preserves index cursor' );
$changed_settings = $before_settings; $changed_settings['excluded_ids'] = (string) $regression_ru;
$dispatch->invoke( $admin, 'settings', array( 'settings' => $changed_settings ) );
check( (bool) get_option( 'sce_scan_active' ) && 0 === (int) get_option( 'sce_scan_cursor' ), 'index settings changes trigger targeted rescan' );
update_option( 'sce_settings', $before_settings, false ); Inventory::start(); while ( get_option( 'sce_scan_active' ) ) { Inventory::batch(); }
$focus = wp_insert_post( array( 'post_title' => 'CRM estimate follow up automation', 'post_status' => 'publish', 'meta_input' => array( '_sce_test_fixture' => 1 ) ) );
$related = wp_insert_post( array( 'post_title' => 'CRM estimate follow up workflow', 'post_status' => 'publish', 'meta_input' => array( '_sce_test_fixture' => 1 ) ) );
$remote_count = 0; $own_http = static function( $pre, $args, $url ) use ( &$remote_count ) { if ( wp_parse_url( $url, PHP_URL_HOST ) === 'localhost' ) { ++$remote_count; return new WP_Error( 'blocked_loopback', 'Test hosting blocks loopback' ); } return $pre; }; add_filter( 'pre_http_request', $own_http, 20, 3 );
delete_transient( 'sce_link_health_' . $focus ); delete_transient( 'sce_link_health_' . $related );
$recommended = Engine::suggest( 'crm estimate follow up automation', 'en' );
check( 0 === $remote_count && in_array( get_permalink( $focus ), array_column( $recommended, 'url' ), true ), 'recommendations use no synchronous HTTP and survive blocked loopback' );
update_option( 'sce_link_pending', array( $focus ), false ); Engine::verify_next();
check( 1 === $remote_count && 'unreachable' === Engine::health( $focus ) && Engine::valid( get_permalink( $focus ), 'en' ), 'background network failure is explicit and preserves local eligibility' );
remove_filter( 'pre_http_request', $own_http, 20 );
$irrelevant = array();
for ( $i = 0; $i < 6; ++$i ) { $irrelevant[] = wp_insert_post( array( 'post_title' => 'Unrelated landscaping package ' . $i, 'post_status' => 'publish', 'meta_input' => array( '_sce_test_fixture' => 1 ) ) ); }
update_option( 'sce_profile', array_merge( $prior_profile, array( 'commercial_pages' => implode( "\n", array_map( 'get_permalink', $irrelevant ) ) ) ), false );
$recommended = Engine::suggest( 'crm estimate follow up automation', 'en_US' ); $chosen = array_column( $recommended, 'url' );
check( ! array_intersect( array_map( 'get_permalink', $irrelevant ), $chosen ), 'six unrelated commercial pages cannot consume link slots' );
check( in_array( get_permalink( $related ), $chosen, true ), 'related editorial article remains recommended' );
$relevant_commercial = array();
for ( $i = 0; $i < 5; ++$i ) { $relevant_commercial[] = wp_insert_post( array( 'post_title' => 'CRM estimate follow up service ' . $i, 'post_status' => 'publish', 'meta_input' => array( '_sce_test_fixture' => 1 ) ) ); }
update_option( 'sce_profile', array_merge( $prior_profile, array( 'commercial_pages' => implode( "\n", array_map( 'get_permalink', $relevant_commercial ) ) ) ), false );
$chosen = array_column( Engine::suggest( 'crm estimate follow up automation', 'en_US' ), 'url' );
check( count( array_intersect( array_map( 'get_permalink', $relevant_commercial ), $chosen ) ) <= 2 && in_array( get_permalink( $related ), $chosen, true ), 'configured priority cannot crowd out related articles' );
$dispatch->invoke( $admin, 'links', array( 'source_id' => $focus, 'topic' => 'ignored', 'language' => 'en' ) );
check( ! in_array( get_permalink( $focus ), array_column( get_transient( 'sce_links_' . get_current_user_id() ), 'url' ), true ), 'existing-post recommendations exclude their source post' );
update_option( 'sce_profile', $prior_profile, false );
// Check that the admin Smart action only queues; exactly one paid call runs in the worker.
$before_calls = $calls;
$smart_status = $dispatch->invoke( $admin, 'generate', array( 'mode' => 'smart', 'keywords' => "regression smart alpha\nregression smart beta", 'topic' => '', 'language' => 'en' ) );
check( ! is_wp_error( $smart_status ) && str_contains( $smart_status, 'queued' ) && $calls === $before_calls, 'Smart admin action performs zero AI requests' );
Queue::tick();
$smart_job = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 1', Schema::table( 'generation_jobs' ) ), ARRAY_A );
check( 'completed' === $smart_job['status'] && $calls === $before_calls + 1 && count( json_decode( $smart_job['result'], true )['plan_ids'] ) === 2, 'Smart worker creates plan in background without article drafts' );
$renewable = Planner::clean( array( 'keyword' => 'repeat after explicit cancellation', 'language' => 'en' ) );
$first_attempt = Queue::enqueue( $renewable ); Queue::action( $first_attempt, 'cancel' ); $second_attempt = Queue::enqueue( $renewable );
check( is_int( $second_attempt ) && $second_attempt !== $first_attempt, 'cancelled keyword can be queued again' );
check( is_wp_error( Queue::enqueue( $renewable ) ), 'active duplicate remains blocked' );
$trash_draft = wp_insert_post( array( 'post_title' => 'Disposable generated draft', 'post_status' => 'draft', 'meta_input' => array( '_sce_job_id' => $second_attempt, '_sce_test_fixture' => 1 ) ) );
$wpdb->update( Schema::table( 'generation_jobs' ), array( 'status' => 'draft', 'post_id' => $trash_draft ), array( 'id' => $second_attempt ) ); $copied_draft = wp_insert_post( array( 'post_title' => 'Duplicate metadata fixture', 'post_status' => 'draft', 'meta_input' => array( '_sce_job_id' => $second_attempt, '_sce_test_fixture' => 1 ) ) );
wp_delete_post( $copied_draft, true ); check( is_wp_error( Queue::enqueue( $renewable ) ), 'deleting a copied job marker cannot release the original job' );
wp_trash_post( $trash_draft );
$third_attempt = Queue::enqueue( $renewable );
check( is_int( $third_attempt ), 'trashed generated draft releases keyword' ); Queue::action( $third_attempt, 'cancel' );
check( 'not_charged' === $wpdb->get_var( $wpdb->prepare( 'SELECT state FROM %i WHERE job_id=%d ORDER BY id DESC LIMIT 1', Schema::table( 'usage' ), $failed['bad_key'] ) ), 'HTTP 401 releases reserved spend' );
$mode = 'bad_request'; $bad_request_job = Queue::enqueue( Planner::clean( array( 'keyword' => 'request error 400' ) ) ); Queue::tick();
check( 'failed' === job( $bad_request_job )['status'] && 0.0 === (float) $wpdb->get_var( $wpdb->prepare( 'SELECT reserved FROM %i WHERE job_id=%d ORDER BY id DESC LIMIT 1', Schema::table( 'usage' ), $bad_request_job ) ), 'HTTP 400 releases reservation without a draft' ); $mode = 'ok';
$brackets = $base; $brackets['content_html'] .= '<p>A reference [1] and an estimate [subject to review].</p>';
$checked = Validator::validate( wp_json_encode( $brackets ), array(), $data, Settings::profile() );
check( ! is_wp_error( $checked ), 'ordinary square brackets accepted after paid response' );
check( ! in_array( 'HTML was sanitized; inspect the resulting draft.', $checked['warnings'], true ), 'DOM formatting does not produce a false sanitization warning' );
$slash = $base; $slash['content_html'] .= '<p><a href="http://localhost:8098/existing-target">Related target</a></p>'; $slash['internal_links'] = array( array( 'url' => 'http://localhost:8098/existing-target' ) );
$checked = Validator::validate( wp_json_encode( $slash ), array( array( 'url' => 'http://localhost:8098/existing-target/' ) ), $data, Settings::profile() );
check( ! is_wp_error( $checked ) && str_contains( $checked['content_html'], 'existing-target/"' ), 'allowlisted trailing-slash variant normalized instead of rejected' );
add_shortcode( 'sce_executable', static fn() => 'unused' ); $shortcode = $base; $shortcode['content_html'] .= '[sce_executable]';
check( is_wp_error( Validator::validate( wp_json_encode( $shortcode ), array(), $data, Settings::profile() ) ), 'registered executable shortcodes remain forbidden' ); remove_shortcode( 'sce_executable' );
$unknown_intent = $wpdb->get_var( $wpdb->prepare( 'SELECT intent FROM %i WHERE post_id=%d', Schema::table( 'content_inventory' ), $focus ) );
check( 'unknown' === $unknown_intent, 'unclassified existing post is explicitly unknown' );
$focus_content = get_post( $focus )->post_content;
$dispatch->invoke( $admin, 'intent', array( 'source_id' => $focus, 'intent' => 'commercial' ) );
check( 'commercial' === $wpdb->get_var( $wpdb->prepare( 'SELECT intent FROM %i WHERE post_id=%d', Schema::table( 'content_inventory' ), $focus ) ) && get_post( $focus )->post_content === $focus_content, 'editor can confirm intent without changing existing content' );
if ( 'rankmath' === \SEOContentEngine\SEO\Metadata::active() ) {
 $old_rank_options = get_option( 'rank-math-options-titles', array() );
 $rank_settings = $old_rank_options; $rank_settings['pt_post_custom_robots'] = 'on'; $rank_settings['pt_post_robots'] = array( 'noindex' );
 update_option( 'rank-math-options-titles', $rank_settings, false ); delete_post_meta( $focus, 'rank_math_robots' );
 check( str_contains( \SEOContentEngine\SEO\Metadata::read( $focus )['robots'], 'noindex' ), 'Rank Math missing post robots inherits type noindex' );
 $rank_settings['pt_post_custom_robots'] = 'off'; $rank_settings['robots_global'] = array( 'noindex' ); update_option( 'rank-math-options-titles', $rank_settings, false );
 check( str_contains( \SEOContentEngine\SEO\Metadata::read( $focus )['robots'], 'noindex' ), 'Rank Math inherits global noindex when type override is off' );
 update_option( 'rank-math-options-titles', $old_rank_options, false );
}
$old_limit = ini_get( 'max_execution_time' ); $old_started = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
ini_set( 'max_execution_time', '30' ); $_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
check( Runtime::timeout( 180 ) <= 22, 'HTTP timeout leaves worker cleanup time within 30 second PHP limit' );
update_option( 'sce_settings', array_merge( Settings::get(), array( 'timeout' => 90 ) ), false );
check( ! Runtime::ready(), 'a 30 second PHP limit is too short to start a paid article' );
Runtime::extend();
check( Runtime::ready() && 90 === Runtime::timeout( 90 ), 'worker extends the PHP limit to the configured timeout' );
add_filter( 'sce_extend_runtime', '__return_false' ); ini_set( 'max_execution_time', '30' );
$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true ) - 27;
check( ! Runtime::ready(), 'worker refuses paid request without remaining execution budget' );
$runtime_waiter = Queue::enqueue( Planner::clean( array( 'keyword' => 'wait for worker runtime' ) ) ); $runtime_calls = $calls; Queue::tick();
check( 'queued' === job( $runtime_waiter )['status'] && $calls === $runtime_calls, 'insufficient runtime leaves job queued without making a paid request' );
check( (bool) get_option( 'sce_runtime_blocked' ), 'blocked queue is reported to the administrator' ); remove_filter( 'sce_extend_runtime', '__return_false' );
ini_set( 'max_execution_time', $old_limit ); $_SERVER['REQUEST_TIME_FLOAT'] = $old_started; Queue::action( $runtime_waiter, 'cancel' );
global $wp_filter; $saved_intervals = $wp_filter['cron_schedules'] ?? null; unset( $wp_filter['cron_schedules'] ); Plugin::deactivate(); Plugin::activate();
check( (bool) wp_next_scheduled( 'sce_tick' ) && (bool) wp_next_scheduled( 'sce_link_tick' ), 'activation registers its own intervals before scheduling' );
if ( $saved_intervals ) { $wp_filter['cron_schedules'] = $saved_intervals; }
foreach ( $junk as $junk_id ) { wp_delete_post( $junk_id, true ); }
echo ( $n - $regression_start ) . " review regression assertions passed; $n combined assertions.\n";
