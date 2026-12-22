<?php
namespace SEOContentEngine\Admin;

use SEOContentEngine\Core\Settings;
use SEOContentEngine\Database\Schema;
use SEOContentEngine\Content\{Assistant, Planner, Inventory};
use SEOContentEngine\Scheduler\Queue;
use SEOContentEngine\Providers\{Budget, Registry};
use SEOContentEngine\SEO\Metadata;
use SEOContentEngine\InternalLinks\Engine;
defined( 'ABSPATH' ) || exit;
function sce_escape( $v ): string {
		return esc_html( is_scalar( $v ) ? (string) $v : wp_json_encode( $v, JSON_UNESCAPED_UNICODE ) ); }
final class Admin {
	private const PAGES = array(
		'dashboard' => 'Dashboard',
		'planner'   => 'Content Planner',
		'generate'  => 'Generate Content',
		'inventory' => 'Content Inventory',
		'links'     => 'Internal Linking',
		'settings'  => 'Settings',
		'logs'      => 'Activity Log',
	);
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) {
				if ( str_contains( $hook, 'sce-' ) ) {
					wp_enqueue_style( 'sce-admin', plugins_url( 'assets/css/admin.css', SCE_FILE ), array(), SCE_VERSION );
				} }
		);
		add_action( 'admin_post_sce_action', array( $this, 'handle' ) );
		add_action(
			'add_meta_boxes',
			static function () {
				add_meta_box( 'sce-review', __( 'SEO Content Engine — Editorial Review', 'seo-content-engine' ), array( self::class, 'review' ), null, 'normal' );
			}
		);
	}
	public function menu(): void {
		add_menu_page( 'SEO Content Engine', 'SEO Content Engine', 'manage_options', 'sce-dashboard', array( $this, 'render' ), 'dashicons-edit-page', 58 );
		foreach ( self::PAGES as $slug => $label ) {
			add_submenu_page( 'sce-dashboard', $label, $label, 'manage_options', 'sce-' . $slug, array( $this, 'render' ) ); }
	}

	private static function form( string $op, string $page ): void {
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sce_action"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="return_page" value="' . esc_attr( $page ) . '">';
		wp_nonce_field( 'sce_action' );
	}
	private static function button( string $label ): void {
		echo '<button class="button button-primary" type="submit">' . sce_escape( $label ) . '</button>'; }
	private static function field( string $name, string $label, $value = '', string $type = 'text', string $help = '' ): void {
		echo '<label class="sce-field"><span>' . sce_escape( $label ) . '</span>';
		if ( 'textarea' === $type ) {
			echo '<textarea name="' . esc_attr( $name ) . '" rows="3">' . esc_textarea( (string) $value ) . '</textarea>'; } else {
			echo '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . ( 'number' === $type ? ' min="0" step="any"' : '' ) . '>'; }
			if ( $help ) {
				echo '<small>' . sce_escape( $help ) . '</small>';
			} echo '</label>';
	}
	private static function select( string $name, string $label, array $options, string $selected = '' ): void {
		echo '<label class="sce-field"><span>' . sce_escape( $label ) . '</span><select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $key => $value ) {
			if ( is_int( $key ) ) {
				$key = $value;
			} echo '<option value="' . esc_attr( $key ) . '" ' . selected( $selected, $key, false ) . '>' . sce_escape( str_replace( '_', ' ', $value ) ) . '</option>';
		} echo '</select></label>';
	}
	private static function table( array $headers, array $rows ): void {
		echo '<div class="sce-table"><table class="widefat striped"><thead><tr>';
		foreach ( $headers as $h ) {
			echo '<th>' . sce_escape( $h ) . '</th>';
		} echo '</tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="' . (int) count( $headers ) . '">' . esc_html__( 'No data yet.', 'seo-content-engine' ) . '</td></tr>'; }
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td>' . wp_kses(
					(string) $cell,
					array_merge(
						wp_kses_allowed_html( 'post' ),
						array(
							'input' => array(
								'type'       => true,
								'name'       => true,
								'value'      => true,
								'aria-label' => true,
							),
						)
					)
				) . '</td>';
			} echo '</tr>';
		} echo '</tbody></table></div>';
	}
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'seo-content-engine' ) ); }
		$page = sanitize_key( wp_unslash( $_GET['page'] ?? 'sce-dashboard' ) );
		$slug = substr( $page, 4 );
		if ( ! isset( self::PAGES[ $slug ] ) ) {
			return; }
		echo '<div class="wrap sce"><header><div><p class="sce-eyebrow">SEO CONTENT ENGINE · ' . sce_escape( SCE_VERSION ) . '</p><h1>' . sce_escape( self::PAGES[ $slug ] ) . '</h1></div><span class="sce-badge">Drafts only</span></header>';
		$notice = get_transient( 'sce_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'sce_notice_' . get_current_user_id() );
			echo '<div class="notice notice-info"><p>' . sce_escape( $notice ) . '</p></div>'; }
		echo '<nav class="sce-nav">';
		foreach ( self::PAGES as $k => $v ) {
			echo '<a class="' . ( $k === $slug ? 'active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=sce-' . $k ) ) . '">' . sce_escape( $v ) . '</a>';
		} echo '</nav>';
		if ( 'conflict' === Metadata::active() ) {
			echo '<p class="notice notice-error">' . esc_html__( 'Both Yoast and Rank Math are active. Resolve the conflict; this plugin will use its own SEO fields.', 'seo-content-engine' ) . '</p>'; }
		match ( $slug ) {
			'dashboard' => $this->dashboard(), 'settings' => $this->settings(), 'generate' => $this->generate(), 'planner' => $this->planner(), 'inventory' => $this->inventory(), 'links' => $this->links(), 'logs' => $this->logs() };
		echo '</div>';
	}
	private function dashboard(): void {
		global $wpdb;
		$j     = Schema::table( 'generation_jobs' );
		$stats = array(
			'Pages'                          => (int) ( wp_count_posts( 'page' )->publish ?? 0 ),
			'Articles'                       => (int) ( wp_count_posts( 'post' )->publish ?? 0 ),
			'Planned'                        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('idea','approved','queued','generating')", Schema::table( 'content_plan' ) ) ),
			'Generated drafts'               => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i j INNER JOIN %i p ON j.post_id=p.ID WHERE p.post_status='draft'", $j, $wpdb->posts ) ),
			'Generated published'            => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i j INNER JOIN %i p ON j.post_id=p.ID WHERE p.post_status='publish'", $j, $wpdb->posts ) ),
			'Failed jobs'                    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status='failed'", $j ) ),
			'Today USD · incl. reservations' => number_format( Budget::spent( gmdate( 'Y-m-d 00:00:00' ) ), 4 ),
			'Month USD · incl. reservations' => number_format( Budget::spent( gmdate( 'Y-m-01 00:00:00' ) ), 4 ),
		);
		echo '<div class="sce-stats">';
		foreach ( $stats as $label => $v ) {
			echo '<article><strong>' . sce_escape( $v ) . '</strong><span>' . sce_escape( $label ) . '</span></article>';
		} echo '</div><section class="sce-panel"><h2>Background processing</h2><p>One job per tick. WP-Cron depends on site traffic. Use a server cron on low-traffic sites. AI work runs outside this admin request.</p>';
		if ( get_option( 'sce_runtime_blocked' ) ) {
			echo '<p class="notice notice-error">Waiting jobs were not started: this server stops PHP before an article can arrive, and the request would be paid for nothing. Run WP-Cron from the command line, raise max_execution_time, or lower the timeout in Settings if your model answers quickly.</p>'; }
		if ( ! get_option( 'blog_public' ) ) {
			echo '<p class="notice notice-warning">This site is closed to search engines (Settings → Reading). Internal links are still suggested, so staging works as usual; open the site before launch.</p>'; }
		self::form( 'tick', 'dashboard' );
		self::button( 'Request background processing' );
		echo '</form></section>';
		$this->jobs();
		$this->logs( 8 );
	}
	private function settings(): void {
		$s     = Settings::get();
		$p     = Settings::profile();
		$draft = get_transient( 'sce_configuration_draft_' . get_current_user_id() );
		if ( is_array( $draft ) ) {
			$p = array_merge( $p, $draft['profile'] ?? array() );
			$s = array_merge( $s, $draft['settings'] ?? array() ); }
		self::form( 'configuration', 'settings' );
		echo '<section class="sce-panel"><h2>Business profile</h2><p>Use verified facts only. This profile is sent with every generation. Do not enter private customer information.</p>';
		if ( is_array( $draft ) ) {
			echo '<p class="notice notice-warning">Unsaved changes restored. Save again to apply them. Unsaved API keys are not restored.</p>'; }
		echo '<div class="sce-grid">';
		foreach ( Settings::PROFILE as $k ) {
			self::field( 'profile[' . $k . ']', ucwords( str_replace( '_', ' ', $k ) ), $p[ $k ] ?? '', in_array( $k, array( 'company_name', 'website', 'language', 'country', 'currency' ), true ) ? 'text' : 'textarea', 'commercial_pages' === $k ? 'Existing public URLs, one per line.' : '' ); }
		echo '</div>';
		self::button( 'Save profile and AI settings' );
		echo '</section><section class="sce-panel"><h2>AI, costs and inventory</h2><p>Both Save buttons save the business profile and all AI settings together. Save and test also saves these fields before checking the connection.</p>';
		echo '<div class="sce-grid">';
		self::select( 'settings[provider]', 'Provider', array_combine( array_keys( Registry::all() ), array_keys( Registry::all() ) ), $s['provider'] );
		self::field( 'api_key', 'API key · leave empty to retain', '', 'password', 'Saved for the selected provider. ' . ( Settings::key( (string) $s['provider'] ) ? 'A server-side key is configured for ' . $s['provider'] . '. Never returned to the browser.' : 'Prefer SCE_OPENAI_API_KEY (OpenAI) or SCE_ANTHROPIC_API_KEY (Claude) in wp-config.php or environment.' ) );
		self::field( 'settings[model]', 'Model ID', $s['model'], 'text', 'Exact provider model ID, e.g. claude-opus-5-6 or claude-sonnet-5-6 for Claude. Enter that model\'s current prices below.' );
		foreach ( array(
			'max_output'    => 'Maximum completion tokens',
			'timeout'       => 'Timeout seconds (15–180)',
			'retries'       => 'Temporary error retries (0–3)',
			'input_rate'    => 'Input price USD per 1M tokens',
			'output_rate'   => 'Output price USD per 1M tokens',
			'daily_limit'   => 'Daily limit USD (UTC)',
			'monthly_limit' => 'Monthly limit USD (UTC)',
		) as $k => $label ) {
			self::field( 'settings[' . $k . ']', $label, $s[ $k ], 'number' ); }
		self::field( 'settings[excluded_ids]', 'Excluded post IDs', $s['excluded_ids'] );
		echo '<fieldset><legend>Enabled public post types</legend>';
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			} echo '<label><input type="checkbox" name="settings[post_types][]" value="' . esc_attr( $type->name ) . '" ' . checked( in_array( $type->name, $s['post_types'], true ), true, false ) . '>' . sce_escape( $type->label ) . '</label> ';
		} echo '</fieldset></div>';
		echo '<p><label><input type="checkbox" name="settings[consent]" value="1" ' . checked( $s['consent'], true, false ) . '> I authorize sending the business profile, editor brief with interview answers, brand voice texts I paste, and selected public page titles/keywords to the AI provider. No leads or private post content.</label></p><p>Verify model prices before enabling generation. Failed/uncertain requests retain their full reservation. This is an estimate, not provider billing.</p>';
		self::button( 'Save profile and AI settings' );
		echo ' <button class="button" type="submit" name="configuration_action" value="test">Save and test connection</button>';
		echo ' <button class="button" type="submit" name="configuration_action" value="clear_key">Save and remove stored API key</button>';
		echo '</section></form><section class="sce-panel"><h2>Reusable prompt templates</h2>';
		self::form( 'templates', 'settings' );
		self::field( 'templates', 'JSON object: template name → instructions', wp_json_encode( $s['templates'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ), 'textarea' );
		self::button( 'Save templates' );
		echo '</form></section><section class="sce-panel"><h2>Export / uninstall retention</h2>';
		self::form( 'export', 'settings' );
		self::button( 'Export settings without secrets' );
		echo '</form>';
		self::form( 'retention', 'settings' );
		echo '<p><label><input type="checkbox" name="delete_data" value="1" ' . checked( get_option( 'sce_delete_on_uninstall' ), true, false ) . '> Delete plugin tables/settings only when WordPress uninstalls this plugin. Published content and drafts remain.</label></p>';
		self::button( 'Save uninstall preference' );
		echo '</form></section>';
		$this->voice();
	}
	private function voice(): void {
		$voice = Assistant::voice();
		echo '<section class="sce-panel"><h2>Brand voice</h2><p>Style rules added to every article. Write them yourself or let the AI derive them from your best texts. They affect style only, never facts.</p>';
		if ( '' !== $voice['suggested'] ) {
			echo '<p class="notice notice-warning">New rules from your texts are in the field below. They are not active yet: edit them and save.</p>'; }
		self::form( 'voice_save', 'settings' );
		self::field( 'rules', 'Style rules · one per line', $voice['suggested'] ?: $voice['rules'], 'textarea', 'Leave empty to write without a brand voice.' );
		self::button( 'Save brand voice' );
		echo '</form>';
		if ( '' !== $voice['suggested'] && '' !== $voice['rules'] ) {
			echo '<details><summary>Rules active now</summary><pre>' . sce_escape( $voice['rules'] ) . '</pre></details>'; }
		self::form( 'voice_analyze', 'settings' );
		self::field( 'samples', 'Your 3–5 best texts', '', 'textarea', 'Paste texts you wrote yourself, without client data. They are sent to the AI provider in one paid background request.' );
		self::button( 'Derive rules from texts (paid)' );
		echo '</form></section>';
	}
	private function brief(): void {
		$p = Settings::profile();
		$s = Settings::get();
		echo '<div class="sce-grid">';
		self::select( 'content_type', 'Content type', Planner::TYPES );
		self::select( 'intent', 'Search intent · editor supplied', Planner::INTENTS );
		self::select( 'post_type', 'WordPress post type', Settings::types() );
		self::field( 'language', 'Language locale', $p['language'] ?? get_locale(), 'text', 'Detected: ' . get_locale() . '. WPML/Polylang locale supported.' );
		self::field( 'secondary_keywords', 'Secondary keywords' );
		self::field( 'target_url', 'Target commercial page URL', '', 'url' );
		self::field( 'audience', 'Target audience', $p['audience'] ?? '' );
		self::field( 'words', 'Desired words', 1200, 'number' );
		self::field( 'country', 'Country', $p['country'] ?? '' );
		self::field( 'city', 'City' );
		self::field( 'priority', 'Priority (0–10)', 0, 'number' );
		self::field( 'planned_at', 'Editorial date (UTC)', '', 'datetime-local' );
		self::field( 'estimated_cost', 'Editorial cost estimate USD', '', 'number' );
		self::select( 'template', 'Prompt template', array_combine( array_keys( $s['templates'] ), array_keys( $s['templates'] ) ) );
		self::field( 'instructions', 'Additional instructions', '', 'textarea' );
		echo '</div>';
	}
	private function generate(): void {
		echo '<section class="sce-panel"><h2>Single / Bulk / Smart</h2><p>Enter one keyword per line or upload UTF-8 CSV (maximum 100 items / 1 MB). Smart queues a paid background AI request to infer intents, group keywords and propose editable tasks with inventory overlap warnings. Review inferred intents yourself. Interview first makes a small paid request for 5 questions; answer them in Content Planner, then queue the article. Content updates create a separate draft; existing pages are never overwritten.</p>';
		self::form( 'generate', 'generate' );
		self::select(
			'mode',
			'Mode',
			array(
				'single'    => 'Single generation',
				'bulk'      => 'Bulk generation',
				'smart'     => 'Smart content plan',
				'interview' => 'Interview first (one keyword)',
			)
		);
		self::field( 'topic', 'Optional topic for single generation' );
		self::field( 'keywords', 'Keywords · one per line', '', 'textarea' );
		self::field( 'csv', 'CSV file', '', 'file', 'Header: keyword,topic,secondary_keywords,intent,content_type,language,country,city,target_url,priority,planned_at,estimated_cost' );
		$this->brief();
		self::button( 'Prepare / queue' );
		echo '</form></section>';
		$this->jobs();
	}
	private function planner(): void {
		global $wpdb;
		$edit = absint( $_GET['edit'] ?? 0 );
		if ( $edit ) {
			$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Schema::table( 'content_plan' ), $edit ), ARRAY_A );
			if ( $r && in_array( $r['status'], array( 'idea', 'approved', 'rejected' ), true ) ) {
				self::form( 'edit_plan', 'planner' );
				echo '<section class="sce-panel"><h2>Edit plan #' . (int) $edit . '</h2><input type="hidden" name="id" value="' . (int) $edit . '">';
				$d = json_decode( $r['data'], true );
				if ( ! empty( $d['planning_recommendation'] ) ) {
					echo '<p><strong>AI recommendation:</strong> ' . sce_escape( $d['planning_recommendation'] ) . '</p>'; }
				foreach ( $d as $k => $v ) {
					if ( ! in_array( $k, array( 'planning_recommendation', 'overlap_ack' ), true ) && ( is_scalar( $v ) || null === $v ) ) {
						self::field( 'plan[' . $k . ']', $k, $v ?? '', 'instructions' === $k ? 'textarea' : 'text' ); }
				}
				if ( ! empty( $d['interview'] ) ) {
					echo '<h3>Expert interview</h3><p>Answer in 2–4 sentences with real cases and numbers. Empty answers are ignored. Do not enter personal data of clients: answers are sent to the AI provider and may appear in the article.</p>';
					foreach ( $d['interview'] as $i => $pair ) {
						echo '<input type="hidden" name="plan[interview][' . (int) $i . '][question]" value="' . esc_attr( $pair['question'] ) . '">';
						self::field( 'plan[interview][' . (int) $i . '][answer]', $pair['question'], $pair['answer'], 'textarea' ); }
				}
				self::select( 'status', 'Status', array( 'idea', 'approved', 'rejected' ), $r['status'] );
				self::button( 'Save plan' );
				echo '</section></form>';
				if ( empty( $d['interview'] ) ) {
					self::form( 'interview', 'planner' );
					echo '<section class="sce-panel"><h2>Expert interview</h2><p>The AI prepares 5 questions about this topic. Your answers give the article real experience that competitors do not have. Save other changes first.</p><input type="hidden" name="id" value="' . (int) $edit . '">';
					self::button( 'Prepare questions (paid)' );
					echo '</section></form>'; }
			}
		}
		echo '<section class="sce-panel"><h2>Editorial calendar</h2><p>Planned dates are editorial targets. Queueing starts background draft generation now; it never schedules publication.</p>';
		self::form( 'queue_plan', 'planner' );
		$rows = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY planned_at ASC, priority DESC, id DESC LIMIT 200', Schema::table( 'content_plan' ) ), ARRAY_A ) as $r ) {
			$d         = json_decode( $r['data'], true );
			$available = in_array( $r['status'], array( 'idea', 'approved' ), true );
			$rows[]    = array(
				$available ? '<input aria-label="Select task ' . (int) $r['id'] . '" type="checkbox" name="ids[]" value="' . (int) $r['id'] . '">' : '',
				'<a href="' . esc_url( admin_url( 'admin.php?page=sce-planner&edit=' . (int) $r['id'] ) ) . '">' . sce_escape( $r['topic'] ) . '</a>' . ( empty( $d['interview'] ) ? '' : '<br><small>Interview: ' . count( Assistant::answered( $d['interview'] ) ) . ' of ' . count( $d['interview'] ) . ' answered</small>' ),
				sce_escape( $r['keyword'] ),
				sce_escape( $d['intent'] ?? '' ),
				sce_escape( $d['content_type'] ?? '' ),
				sce_escape( $r['priority'] ),
				sce_escape( $r['planned_at'] ),
				sce_escape( $r['status'] ),
				sce_escape(
					array(
						'candidates'     => $d['planning_overlap'] ?? array(),
						'recommendation' => $d['planning_recommendation'] ?? '',
					)
				),
			);
		}
		self::table( array( '', 'Topic / Edit', 'Keyword', 'Intent', 'Type', 'Priority', 'Date UTC', 'Status', 'Overlap candidates' ), $rows );
		self::button( 'Approve and queue selected (up to 100)' );
		echo '</form></section>';
		self::form( 'import', 'planner' );
		echo '<section class="sce-panel"><h2>Import CSV to ideas</h2>';
		self::field( 'csv', 'CSV', '', 'file' );
		$this->brief();
		self::button( 'Import ideas' );
		echo '</section></form>';
	}
	private function jobs(): void {
		global $wpdb;
		echo '<section class="sce-panel"><h2>Generation jobs</h2><p>High overlap pauses for review. Consider updating or merging an existing page, changing intent or rejecting the idea. Scores do not prove search cannibalization. Retrying makes a new paid request; unresolved reservations remain counted.</p>';
		$rows = array(); foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 100', Schema::table( 'generation_jobs' ) ), ARRAY_A ) as $j ) {
			$d       = json_decode( $j['payload'], true );
			$actions = '';
			if ( ! $j['post_id'] && in_array( $j['status'], array( 'queued', 'failed', 'review' ), true ) ) {
				ob_start();
				self::form( 'job', 'generate' );
				echo '<input type="hidden" name="id" value="' . (int) $j['id'] . '">';
				if ( 'review' === $j['status'] ) {
					echo '<button class="button" name="job_action" value="acknowledge">Acknowledge overlap & retry</button>'; }
				if ( 'failed' === $j['status'] ) {
					echo '<button class="button" name="job_action" value="retry">Reviewed provider costs · retry</button>'; }
				echo '<button class="button" name="job_action" value="cancel">Reject / cancel</button></form>';
				$actions = ob_get_clean();
			}
			$result = json_decode( $j['result'], true );
			$answer = (string) ( $result['answer'] ?? '' );
			$issues = count( (array) ( $result['issues'] ?? array() ) );
			unset( $result['answer'] );
			$rows[] = array( (int) $j['id'], sce_escape( $d['topic'] ?? '' ), '<span class="sce-badge">' . sce_escape( $j['status'] ) . '</span>', (int) $j['attempts'], $j['post_id'] ? '<a href="' . esc_url( get_edit_post_link( $j['post_id'] ) ?: '#' ) . '">Review draft #' . (int) $j['post_id'] . '</a>' . ( $issues ? ' <strong>' . (int) $issues . ' to fix</strong>' : '' ) : '', '<details><summary>Details</summary><pre>' . sce_escape( $result ) . '</pre></details>' . ( '' !== $answer ? '<details><summary>Paid AI answer (not saved as a draft)</summary><pre>' . sce_escape( $answer ) . '</pre></details>' : '' ), $actions );
		}
		// Forms are built here from fixed local markup; table() intentionally strips forms, so render this table separately.
		echo '<div class="sce-table"><table class="widefat striped"><thead><tr>';
		foreach ( array( 'ID', 'Topic', 'Status', 'Attempts', 'Draft', 'Result', 'Action' ) as $h ) {
			echo '<th>' . sce_escape( $h ) . '</th>';
		} echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td>' . $cell . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Cells are escaped text, integer casts or fixed local form markup built above.
			} echo '</tr>';
		} if ( ! $rows ) {
			echo '<tr><td colspan="7">No jobs yet.</td></tr>';
		} echo '</tbody></table></div></section>';
	}
	private function inventory(): void {
		global $wpdb;
		echo '<section class="sce-panel"><h2>' . (int) Inventory::count() . ' indexed publications</h2><p>Main content remains in WordPress; inventory stores short searchable summaries. Theme templates/builders may require an extractor filter. Exclusions never change the source publication.</p><p>Status: ' . ( get_option( 'sce_scan_active' ) ? 'Scanning · cursor ' . (int) get_option( 'sce_scan_cursor' ) : 'Idle' ) . '</p>';
		self::form( 'scan', 'inventory' );
		self::button( 'Start / restart full scan' );
		echo '</form>';
		self::form( 'tick', 'inventory' );
		self::button( 'Request next background batch' );
		echo '</form>';
		$filter = sanitize_key( $_GET['status'] ?? '' );
		echo '<form method="get"><input type="hidden" name="page" value="sce-inventory">';
		self::select(
			'status',
			'Status filter',
			array(
				''        => 'All',
				'publish' => 'Published',
				'draft'   => 'Draft',
				'private' => 'Private',
				'pending' => 'Pending',
				'future'  => 'Scheduled',
			),
			$filter
		);
		self::button( 'Filter' );
		echo '</form>';
		$t     = Schema::table( 'content_inventory' );
		$query = $filter ? $wpdb->prepare( 'SELECT * FROM %i WHERE status=%s ORDER BY post_id DESC LIMIT 200', $t, $filter ) : $wpdb->prepare( 'SELECT * FROM %i ORDER BY post_id DESC LIMIT 200', $t );
		$rows  = array();
		foreach ( $wpdb->get_results( $query, ARRAY_A ) /* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both branches above prepare all query identifiers and values. */ as $r ) {
			$rows[] = array( (int) $r['post_id'], '<a href="' . esc_url( get_edit_post_link( $r['post_id'] ) ?: '#' ) . '">' . sce_escape( $r['title'] ) . '</a>', sce_escape( $r['post_type'] ), sce_escape( $r['status'] ), sce_escape( $r['language'] ), sce_escape( $r['robots'] ), sce_escape( $r['intent'] ), '<details><summary>Index data</summary><pre>' . sce_escape( $r ) . '</pre></details>' );
		} self::table( array( 'ID', 'Title', 'Type', 'Status', 'Language', 'Robots', 'Intent', 'Details' ), $rows );
		self::form( 'intent', 'inventory' );
		self::field( 'source_id', 'Post ID to classify', '', 'number' );
		self::select( 'intent', 'Confirmed search intent (metadata only)', array_merge( array( 'unknown' ), Planner::INTENTS ) );
		self::button( 'Confirm and save search intent' );
		echo '</form>';
		echo '</section>';
	}
	private function links(): void {
		echo '<section class="sce-panel"><h2>Internal linking recommendations</h2><p>Recommendations only. Published content is never modified. Local publication, language, canonical and SEO rules are checked immediately. Known HTTP redirects/noindex/deletions are excluded from cached background checks. local_only means HTTP is not checked yet; unreachable means hosting prevented verification. Neither is shown as verified.</p>';
		self::form( 'links', 'links' );
		self::field( 'topic', 'Topic / keyword' );
		self::field( 'source_id', 'Existing source post ID (optional)', '', 'number' );
		self::field( 'language', 'Language locale', get_locale() );
		self::button( 'Find relevant existing pages' );
		echo '</form>';
		$data = get_transient( 'sce_links_' . get_current_user_id() );
		if ( $data ) {
			$rows = array_map( static fn( $r ) => array( sce_escape( $r['title'] ), '<a href="' . esc_url( $r['url'] ) . '">' . sce_escape( $r['url'] ) . '</a>', sce_escape( $r['verification'] ?? 'local_only' ) ), $data );
			self::table( array( 'Page', 'URL', 'HTTP verification' ), $rows );
		} echo '</section>';
	}
	private function logs( int $limit = 100 ): void {
		global $wpdb;
		echo '<section class="sce-panel"><h2>Activity Log</h2>';
		$rows = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', Schema::table( 'logs' ), $limit ), ARRAY_A ) as $r ) {
			$rows[] = array( sce_escape( $r['created_at'] ), sce_escape( $r['event'] ), (int) $r['job_id'], sce_escape( $r['message'] ) );
		} self::table( array( 'UTC', 'Event', 'Job', 'Code' ), $rows );
		if ( 100 === $limit ) {
			$rows = array();
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 100', Schema::table( 'usage' ) ), ARRAY_A ) as $r ) {
				$rows[] = array( (int) $r['job_id'], sce_escape( $r['model'] ), sce_escape( $r['state'] ), sce_escape( $r['input_tokens'] ), sce_escape( $r['output_tokens'] ), sce_escape( $r['reserved'] ), sce_escape( $r['cost'] ?? 'Unknown · reserved' ) );
			} echo '<h2>API cost ledger · USD</h2>';
			self::table( array( 'Job', 'Model', 'State', 'Input', 'Output', 'Reserved', 'Actual estimate' ), $rows );
		} echo '</section>';
	}
	public static function review( $post ): void {
		$d = get_post_meta( $post->ID, '_sce_review', true );
		if ( ! $d ) {
			echo '<p>No generated editorial review for this publication.</p>';
			return; }
		echo '<p>Verify facts, business claims, language, search intent, usefulness and links before publishing. No schema is injected.</p>';
		if ( ! empty( $d['issues'] ) ) {
			echo '<div class="notice notice-error inline"><p><strong>Fix before publishing:</strong></p><ul style="list-style:disc;padding-left:20px">';
			foreach ( $d['issues'] as $issue ) {
				echo '<li>' . sce_escape( $issue ) . '</li>'; }
			echo '</ul></div>'; }
		echo '<pre style="white-space:pre-wrap">' . sce_escape( $d ) . '</pre>';
	}
	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'seo-content-engine' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'sce_action' );
		$raw  = wp_unslash( $_POST );
		$op   = sanitize_key( $raw['op'] ?? '' );
		$page = sanitize_key( $raw['return_page'] ?? 'dashboard' );
		if ( ! isset( self::PAGES[ $page ] ) ) {
			$page = 'dashboard'; }
		$rate = 'sce_action_rate_' . get_current_user_id();
		$n    = (int) get_transient( $rate );
		if ( $n >= 30 ) {
			wp_die( 'Rate limit. Try again in one minute.', '', array( 'response' => 429 ) );
		} set_transient( $rate, $n + 1, 60 );
		$message = 'Saved.';

		$settings_lock = null;
		if ( in_array( $op, array( 'configuration', 'settings', 'profile', 'templates', 'clear_key', 'scan', 'voice_save' ), true ) ) {
			$settings_lock = new \SEOContentEngine\Security\Lock();
			if ( ! $settings_lock->acquire() ) {
				$message = 'Worker is active. Retry saving after it finishes.';
				if ( 'configuration' === $op ) {
					$this->remember_configuration( $raw );
					$message .= ' Your profile and AI fields have been retained. An unsaved API key must be entered again.'; }
				set_transient( 'sce_notice_' . get_current_user_id(), $message, 120 );
				wp_safe_redirect( admin_url( 'admin.php?page=sce-' . $page ) );
				exit; }
		}
		$failed = false;
		try {
			$r = $this->dispatch( $op, $raw );
			if ( is_wp_error( $r ) ) {
				$failed  = true;
				$message = $r->get_error_message();
			} elseif ( is_string( $r ) ) {
				$message = $r; }
		} catch ( \Throwable $e ) {
			$failed  = true;
			$message = 'Operation failed. Check configuration and activity log.';
			Settings::log( 'admin_error', 'operation_failed' ); }
		if ( 'configuration' === $op ) {
			if ( $failed ) {
				$this->remember_configuration( $raw );
				$message .= ' Entered profile and AI fields were retained. Re-enter any unsaved API key.'; } else {
				delete_transient( 'sce_configuration_draft_' . get_current_user_id() ); }
		}
		if ( $settings_lock ) {
			$settings_lock->release(); }
		set_transient( 'sce_notice_' . get_current_user_id(), $message, 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=sce-' . $page ) );
		exit;
	}
	private function clean_profile( array $raw ): array|\WP_Error {
		$profile = array();
		foreach ( Settings::PROFILE as $key ) {
			if ( isset( $raw[ $key ] ) && ! is_scalar( $raw[ $key ] ) ) {
				return new \WP_Error( 'profile', 'Business profile fields must contain text.' ); }
			$profile[ $key ] = sanitize_textarea_field( (string) ( $raw[ $key ] ?? '' ) );
		}
		$profile['website'] = esc_url_raw( $profile['website'] );
		$language           = \SEOContentEngine\Core\Language::resolve( $profile['language'] );
		if ( is_wp_error( $language ) ) {
			return $language; }
		$profile['language'] = $language;
		if ( strlen( wp_json_encode( $profile ) ) > 30000 ) {
			return new \WP_Error( 'size', 'Profile too large; maximum 30KB.' ); }
		return $profile;
	}
	private function clean_settings( array $raw ): array|\WP_Error {
		$settings = Settings::get();
		foreach ( array( 'model', 'provider', 'excluded_ids' ) as $key ) {
			$settings[ $key ] = sanitize_text_field( $raw[ $key ] ?? '' ); }
		if ( ! isset( Registry::all()[ $settings['provider'] ] ) ) {
			return new \WP_Error( 'provider', 'Unknown provider.' ); }
		foreach ( array( 'input_rate', 'output_rate', 'daily_limit', 'monthly_limit' ) as $key ) {
			$settings[ $key ] = min( 100000, max( 0, (float) ( $raw[ $key ] ?? 0 ) ) ); }
		$settings['timeout']    = max( 15, min( 180, (int) ( $raw['timeout'] ?? 90 ) ) );
		$settings['max_output'] = max( 512, min( 32000, (int) ( $raw['max_output'] ?? 6000 ) ) );
		$settings['retries']    = max( 0, min( 3, (int) ( $raw['retries'] ?? 1 ) ) );
		$settings['post_types'] = array_values( array_diff( array_intersect( (array) ( $raw['post_types'] ?? array() ), get_post_types( array( 'public' => true ) ) ), array( 'attachment' ) ) );
		$settings['consent']    = ! empty( $raw['consent'] );
		return $settings;
	}
	private function store_settings( array $settings, array $raw ): bool|\WP_Error {
		$previous = Settings::get();
		update_option( 'sce_settings', $settings, false );
		if ( get_option( 'sce_settings' ) !== $settings ) {
			return new \WP_Error( 'save', 'AI settings could not be saved. Please retry.' ); }
		if ( ! empty( $raw['api_key'] ) ) {
			update_option( Settings::KEYS[ $settings['provider'] ][1] ?? 'sce_api_key', sanitize_text_field( $raw['api_key'] ), false ); }
		if ( array( $settings['post_types'], $settings['excluded_ids'] ) !== array( $previous['post_types'], $previous['excluded_ids'] ) ) {
			Inventory::start(); }
		return true;
	}
	private function remember_configuration( array $raw ): void {
		$draft = array(
			'profile'  => array(),
			'settings' => array(),
		);
		foreach ( Settings::PROFILE as $key ) {
			if ( isset( $raw['profile'][ $key ] ) && is_scalar( $raw['profile'][ $key ] ) ) {
				$draft['profile'][ $key ] = sanitize_textarea_field( (string) $raw['profile'][ $key ] ); }
		}
		foreach ( array( 'provider', 'model', 'excluded_ids', 'input_rate', 'output_rate', 'daily_limit', 'monthly_limit', 'timeout', 'max_output', 'retries', 'consent' ) as $key ) {
			if ( isset( $raw['settings'][ $key ] ) && is_scalar( $raw['settings'][ $key ] ) ) {
				$draft['settings'][ $key ] = sanitize_text_field( (string) $raw['settings'][ $key ] ); }
		}
		$draft['settings']['consent']    = ! empty( $raw['settings']['consent'] );
		$draft['settings']['post_types'] = array_map( 'sanitize_key', array_filter( (array) ( $raw['settings']['post_types'] ?? array() ), 'is_string' ) );
		// Never retain API keys or arbitrary POST fields in the temporary draft.
		set_transient( 'sce_configuration_draft_' . get_current_user_id(), $draft, DAY_IN_SECONDS );
	}
	private function dispatch( string $op, array $raw ): string|bool|\WP_Error {
		global $wpdb;
		if ( 'configuration' === $op ) {
			if ( ! isset( $raw['profile'], $raw['settings'] ) || ! is_array( $raw['profile'] ) || ! is_array( $raw['settings'] ) ) {
				return new \WP_Error( 'configuration', 'The form is incomplete. Reload Settings before saving.' ); }
			$profile = $this->clean_profile( $raw['profile'] );
			if ( is_wp_error( $profile ) ) {
				return $profile; }
			$settings = $this->clean_settings( $raw['settings'] );
			if ( is_wp_error( $settings ) ) {
				return $settings; }
			$action = sanitize_key( $raw['configuration_action'] ?? 'save' );
			if ( ! in_array( $action, array( 'save', 'test', 'clear_key' ), true ) ) {
				return new \WP_Error( 'configuration', 'Unknown configuration action.' ); }
			update_option( 'sce_profile', $profile, false );
			if ( get_option( 'sce_profile' ) !== $profile ) {
				return new \WP_Error( 'save', 'Business profile could not be saved. Please retry.' ); }
			$result = $this->store_settings( $settings, $raw );
			if ( is_wp_error( $result ) ) {
				return $result; }
			Settings::log( 'configuration', 'profile_and_ai_saved' );
			if ( 'test' === $action ) {
				$result = Registry::current()->test();
				return 'Business profile and AI settings saved. ' . ( is_wp_error( $result ) ? $result->get_error_message() : 'Connection and model access verified.' );
			}
			if ( 'clear_key' === $action ) {
				delete_option( Settings::KEYS[ $settings['provider'] ][1] ?? 'sce_api_key' );
				return 'Business profile and AI settings saved; stored key removed for the selected provider.'; }
			return 'Business profile and AI settings saved.';
		} elseif ( 'profile' === $op ) {
			$profile = $this->clean_profile( (array) ( $raw['profile'] ?? array() ) );
			if ( is_wp_error( $profile ) ) {
				return $profile; }
			update_option( 'sce_profile', $profile, false );
		} elseif ( 'settings' === $op ) {
			$settings = $this->clean_settings( (array) ( $raw['settings'] ?? array() ) );
			if ( is_wp_error( $settings ) ) {
				return $settings; }
			$result = $this->store_settings( $settings, $raw );
			if ( is_wp_error( $result ) ) {
				return $result; }
		} elseif ( 'templates' === $op ) {
			$t = json_decode( $raw['templates'] ?? '', true );
			if ( ! is_array( $t ) || ! $t || count( $t ) > 30 || strlen( $raw['templates'] ) > 20000 ) {
				return new \WP_Error( 'templates', 'Provide a JSON object, up to 30 templates / 20KB.' ); }
			$clean = array();
			foreach ( $t as $k => $v ) {
				if ( ! is_string( $v ) || ! sanitize_key( (string) $k ) ) {
					return new \WP_Error( 'templates', 'Template names and instructions must be strings.' );
				} $clean[ sanitize_key( (string) $k ) ] = sanitize_textarea_field( $v );
			} $s            = Settings::get();
			$s['templates'] = $clean;
			update_option( 'sce_settings', $s, false );
		} elseif ( 'test' === $op ) {
			$r = Registry::current()->test();
			return is_wp_error( $r ) ? $r : 'Connection and model access verified. No paid content generation performed.';
		} elseif ( 'clear_key' === $op ) {
			delete_option( Settings::KEYS[ Settings::get()['provider'] ][1] ?? 'sce_api_key' );
			return 'Stored key removed. Configuration/environment keys remain controlled by the server.';
		} elseif ( 'retention' === $op ) {
			update_option( 'sce_delete_on_uninstall', ! empty( $raw['delete_data'] ), false );
		} elseif ( 'export' === $op ) {
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="seo-content-engine-settings.json"' );
			echo wp_json_encode(
				array(
					'version'  => SCE_VERSION,
					'settings' => Settings::get(),
					'profile'  => Settings::profile(),
					'voice'    => Assistant::voice()['rules'],
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
			);
			exit;
		} elseif ( 'voice_save' === $op ) {
			$r = Assistant::save_voice( is_string( $raw['rules'] ?? null ) ? $raw['rules'] : '' );
			return is_wp_error( $r ) ? $r : 'Brand voice saved.';
		} elseif ( 'voice_analyze' === $op ) {
			$id = Assistant::enqueue_voice( is_string( $raw['samples'] ?? null ) ? $raw['samples'] : '' );
			return is_wp_error( $id ) ? $id : 'Brand voice analysis queued as job #' . $id . '. The suggested rules will appear in Settings for your approval.';
		} elseif ( 'interview' === $op ) {
			$id = Assistant::enqueue_interview( absint( $raw['id'] ?? 0 ) );
			return is_wp_error( $id ) ? $id : 'Interview questions queued as job #' . $id . '. Open the plan again in a minute to answer them.';
		} elseif ( 'scan' === $op ) {
			Inventory::start();
			return 'Scan started; background or manual batches process 100 eligible posts at a time.';
		} elseif ( 'tick' === $op ) {
			if ( ! wp_next_scheduled( 'sce_manual_tick' ) ) {
				wp_schedule_single_event( time(), 'sce_manual_tick' ); }
			if ( function_exists( 'spawn_cron' ) ) {
				spawn_cron(); }
			return 'Background processing requested. Review queue status; no AI request runs in this admin action.';
		} elseif ( 'job' === $op ) {
			$a = sanitize_key( $raw['job_action'] ?? '' );
			if ( ! in_array( $a, array( 'retry', 'acknowledge', 'cancel' ), true ) ) {
				return new \WP_Error( 'action', 'Unknown action.' );
			} return Queue::action( absint( $raw['id'] ?? 0 ), $a );
		} elseif ( 'intent' === $op ) {
			$id     = absint( $raw['source_id'] ?? 0 );
			$intent = sanitize_key( $raw['intent'] ?? 'unknown' );
			if ( ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) || ! in_array( $intent, array_merge( array( 'unknown' ), Planner::INTENTS ), true ) ) {
				return new \WP_Error( 'intent', 'Select an accessible publication and a valid intent.' ); }
			update_post_meta( $id, '_sce_intent', $intent );
			return 'Confirmed intent saved; post content was not changed.';
		} elseif ( 'links' === $op ) {
			$source_id = absint( $raw['source_id'] ?? 0 );
			$topic     = sanitize_text_field( $raw['topic'] ?? '' );
			$language  = \SEOContentEngine\Core\Language::resolve( sanitize_text_field( $raw['language'] ?? get_locale() ) );
			if ( is_wp_error( $language ) ) {
				return $language; }
			if ( $source_id ) {
				$source = get_post( $source_id );
				if ( ! $source || ! current_user_can( 'edit_post', $source_id ) ) {
					return new \WP_Error( 'source', 'Select an accessible source publication.' );
				} $topic  = $source->post_title . ' ' . get_post_meta( $source_id, '_sce_primary_keyword', true );
				$language = Settings::language( $source_id ); }
			$links = Engine::suggest( $topic, $language, '', $source_id );
			set_transient( 'sce_links_' . get_current_user_id(), $links, 300 );
			return count( $links ) . ' recommendations. WordPress status checked locally; HTTP checks run separately. Unchecked or unreachable status is shown explicitly.';
		} elseif ( 'edit_plan' === $op ) {
			$id  = absint( $raw['id'] ?? 0 );
			$t   = Schema::table( 'content_plan' );
			$old = $wpdb->get_row( $wpdb->prepare( 'SELECT status,data FROM %i WHERE id=%d', $t, $id ), ARRAY_A );
			if ( ! in_array( $old['status'] ?? '', array( 'idea', 'approved', 'rejected' ), true ) ) {
				return new \WP_Error( 'state', 'Only unqueued plans may be edited.' ); }
			$d = Planner::revise( (array) ( $raw['plan'] ?? array() ), (array) json_decode( $old['data'], true ) );
			if ( is_wp_error( $d ) ) {
				return $d;
			} $status = in_array( $raw['status'] ?? '', array( 'idea', 'approved', 'rejected' ), true ) ? $raw['status'] : 'idea';
			$wpdb->update(
				$t,
				array(
					'topic'      => $d['topic'],
					'keyword'    => $d['keyword'],
					'data'       => wp_json_encode( $d ),
					'status'     => $status,
					'planned_at' => $d['planned_at'],
					'priority'   => $d['priority'],
				),
				array( 'id' => $id )
			);
		} elseif ( 'queue_plan' === $op ) {
			$n      = 0;
			$errors = array(); foreach ( array_slice( wp_parse_id_list( $raw['ids'] ?? array() ), 0, 100 ) as $id ) {
				$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d AND status IN ('idea','approved')", Schema::table( 'content_plan' ), $id ), ARRAY_A );
				if ( ! $r ) {
					continue; }
				$d = Planner::clean( json_decode( $r['data'], true ) );
				$j = is_wp_error( $d ) ? $d : Queue::enqueue( $d, $id );
				if ( is_wp_error( $j ) ) {
					$errors[] = $j->get_error_message();
				} else {
					++$n; }
			} return $n . ' tasks queued. ' . implode( ' ', array_unique( $errors ) );
		} elseif ( in_array( $op, array( 'generate', 'import' ), true ) ) {
			$mode = 'import' === $op ? 'plan' : sanitize_key( $raw['mode'] ?? 'single' );
			$rows = array();
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- dispatch is private and called only after handle verifies capability and nonce.
			if ( ! empty( $_FILES['csv']['tmp_name'] ) ) {
				$upload = $_FILES['csv']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Temporary path must remain exact for is_uploaded_file validation.
				if ( ! isset( $upload['tmp_name'], $upload['error'], $upload['size'], $upload['name'] ) || ! is_string( $upload['tmp_name'] ) || ! is_string( $upload['name'] ) || ! is_uploaded_file( $upload['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $upload['error'] || (int) $upload['size'] > 1048576 || 'csv' !== strtolower( pathinfo( sanitize_file_name( $upload['name'] ), PATHINFO_EXTENSION ) ) ) {
					return new \WP_Error( 'csv', 'Upload a CSV file up to 1MB.' );
				} $rows = Planner::csv( $upload['tmp_name'], $raw );
				if ( is_wp_error( $rows ) ) {
					return $rows; }
			} else {
				$keywords = preg_split( '/\R/', trim( $raw['keywords'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ) ?: array();
				if ( ! $keywords && ! empty( $raw['topic'] ) ) {
					$keywords[] = $raw['topic']; }
				if ( ! $keywords || count( $keywords ) > 100 || ( in_array( $mode, array( 'single', 'interview' ), true ) && count( $keywords ) !== 1 ) ) {
					return new \WP_Error( 'keywords', 'Enter 1 keyword in Single/Interview or 1–100 keywords in Bulk/Smart.' ); }
				foreach ( $keywords as $kw ) {
					$d = Planner::clean(
						array_merge(
							$raw,
							array(
								'keyword' => $kw,
								'topic'   => in_array( $mode, array( 'single', 'interview' ), true ) ? ( $raw['topic'] ?: $kw ) : $kw,
							)
						)
					);
					if ( is_wp_error( $d ) ) {
						return $d;
					} $rows[] = $d; }
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( in_array( $mode, array( 'single', 'interview' ), true ) && count( $rows ) !== 1 ) {
				return new \WP_Error( 'single', 'Single and Interview modes require exactly one row.' ); }
			if ( 'smart' === $mode ) {
				$id = Queue::enqueue_smart( $rows );
				return is_wp_error( $id ) ? $id : 'Smart planning queued as job #' . $id . '. AI runs in the background; review the proposed ideas in Content Planner.';
			}

			if ( 'interview' === $mode ) {
				$id  = Planner::create( $rows[0] );
				$job = is_wp_error( $id ) ? $id : Assistant::enqueue_interview( $id );
				return is_wp_error( $job ) ? $job : 'Idea #' . $id . ' created, interview questions queued as job #' . $job . '. Answer them in Content Planner, then queue the article.';
			}
			$n      = 0;
			$errors = array();
			foreach ( $rows as $d ) {
				$id = Planner::create( $d );
				if ( is_wp_error( $id ) ) {
					$errors[] = $id->get_error_message();
					continue;
				} if ( in_array( $mode, array( 'single', 'bulk' ), true ) ) {
					$j = Queue::enqueue( $d, $id );
					if ( is_wp_error( $j ) ) {
						$errors[] = $j->get_error_message();
						continue;
					}
				} ++$n;
			} return $n . ' tasks prepared. Review Content Planner / Generation jobs. ' . implode( ' ', array_unique( $errors ) );
		} else {
			return new \WP_Error( 'operation', 'Unknown operation.' ); }
		Settings::log( $op, 'settings_or_plan_saved' );
		return true;
	}
}
