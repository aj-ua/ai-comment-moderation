<?php
/**
 * Plugin Name: AI Comment Moderation
 * Description: Low-cost AI-based comment moderation and intent classification.
 * Version: 0.1.0
 * Author: aj-ua
 * Author URI: https://aj-ua.com
 */

if (!defined('ABSPATH')) {
	exit;
}

class AI_Comment_Moderation {

	const OPTION_KEY = 'ai_comment_moderation_api_key';
	const META_KEY   = '_ai_comment_moderation_result';

	public function __construct() {
		add_action('admin_menu', [$this, 'register_settings_page']);
		add_action('admin_init', [$this, 'register_settings']);
		add_filter('preprocess_comment', [$this, 'moderate_comment'], 10, 1);
		add_action('admin_init', [$this, 'handle_recheck_existing_comments']);
		add_action('admin_notices', [$this, 'render_recheck_notice']);
		add_filter('manage_edit-comments_columns', [$this, 'add_comment_column']);
		add_action('manage_comments_custom_column', [$this, 'render_comment_column'], 10, 2);
	}

	/** --------------------
	 * Settings
	 * -------------------- */

	public function register_settings_page() {
		add_options_page(
			'AI Comment Moderation',
			'AI Comment Moderation',
			'manage_options',
			'ai-comment-moderation',
			[$this, 'render_settings_page']
		);
	}

	public function register_settings() {
		register_setting('ai_comment_moderation', self::OPTION_KEY);
	}

	public function render_settings_page() {
		?>
		<div class="wrap">
			<h1>AI Comment Moderation</h1>
			<form method="post" action="options.php">
				<?php settings_fields('ai_comment_moderation'); ?>
				<table class="form-table">
					<tr>
						<th scope="row">OpenAI API Key</th>
						<td>
							<input type="password"
							       name="<?php echo esc_attr(self::OPTION_KEY); ?>"
							       value="<?php echo esc_attr(get_option(self::OPTION_KEY)); ?>"
							       class="regular-text" />
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<form method="post">
				<?php wp_nonce_field('ai_cm_recheck', 'ai_cm_recheck_nonce'); ?>

				<h2>Recheck Existing Comments</h2>
				<p class="description">
					This action will analyze existing comments that have not yet been processed by AI.
					Each comment will be classified as <strong>spam</strong>, <strong>question</strong>,
					or <strong>legit</strong>, and its moderation status will be updated accordingly.
					The process runs immediately and affects a limited number of comments per click
					to avoid performance issues.
				</p>

				<input type="hidden" name="ai_cm_recheck_existing" value="1">

				<?php submit_button(
					'Recheck Existing Comments',
					'secondary',
					'ai_cm_recheck_submit',
					false,
					['id' => 'ai-cm-recheck-submit']
				); ?>

			</form>
		</div>
		<?php
	}

	/** --------------------
	 * Comment moderation
	 * -------------------- */

	public function moderate_comment($commentdata) {
		$api_key = get_option(self::OPTION_KEY);

		if (empty($api_key)) {
			return $commentdata;
		}

		if (empty($commentdata['comment_content'])) {
			return $commentdata;
		}

		$content = trim(wp_strip_all_tags($commentdata['comment_content']));
		if ($content === '') {
			return $commentdata;
		}

		$hash = md5($content);
		$cached = get_transient('ai_cm_' . $hash);

		if ($cached) {
			return $this->apply_decision($commentdata, $cached);
		}

		$result = $this->classify_comment($content, $api_key);

		if (!$result) {
			return $commentdata; // fail open
		}

		set_transient('ai_cm_' . $hash, $result, DAY_IN_SECONDS);

		return $this->apply_decision($commentdata, $result);
	}

	private function classify_comment($content, $api_key) {
		$body = [
			'model' => 'gpt-4.1-mini',
			'temperature' => 0,
			'max_tokens' => 50,
			'messages' => [
				[
					'role' => 'system',
					'content' =>
						'Classify the comment into one label only: spam, question, legit.
Return strict JSON: {"label":"spam|question|legit","confidence":0-1}'
				],
				[
					'role' => 'user',
					'content' => $content
				]
			],
		];

		$response = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			[
				'headers' => [
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				],
				'body'    => wp_json_encode($body),
				'timeout' => 5,
			]
		);

		if (is_wp_error($response)) {
			return false;
		}

		$data = json_decode(wp_remote_retrieve_body($response), true);

		if (
			empty($data['choices'][0]['message']['content'])
		) {
			return false;
		}

		$decoded = json_decode($data['choices'][0]['message']['content'], true);

		if (!isset($decoded['label'])) {
			return false;
		}

		return $decoded;
	}

	private function apply_decision($commentdata, $result) {
		$label = $result['label'] ?? 'legit';

		switch ($label) {
			case 'spam':
				$commentdata['comment_approved'] = 'spam';
				break;
			case 'question':
				$commentdata['comment_approved'] = 0;
				break;
			case 'legit':
			default:
				$commentdata['comment_approved'] = 1;
				break;
		}

		$commentdata['comment_meta'][self::META_KEY] = $result;

		return $commentdata;
	}

	/** --------------------
	 * Admin column
	 * -------------------- */

	public function add_comment_column($columns) {
		$columns['ai_moderation'] = 'AI';
		return $columns;
	}

	public function render_comment_column($column, $comment_id) {
		if ($column !== 'ai_moderation') {
			return;
		}

		$meta = get_comment_meta($comment_id, self::META_KEY, true);

		if (empty($meta['label'])) {
			echo '—';
			return;
		}

		echo esc_html($meta['label']);
	}

	/**
	 * Recheck Existing Comments
	 * @return void
	 */
	public function handle_recheck_existing_comments() {
		$processed = 0;
		$failed    = 0;

		if (
			empty($_POST['ai_cm_recheck_existing']) ||
			!isset($_POST['ai_cm_recheck_nonce']) ||
			!wp_verify_nonce($_POST['ai_cm_recheck_nonce'], 'ai_cm_recheck') ||
			!current_user_can('manage_options')
		) {
			return;
		}

		$api_key = get_option(self::OPTION_KEY);
		if (empty($api_key)) {
			return;
		}

		$comments = get_comments([
			'status' => 'all',
			'number' => 50,
			'meta_query' => [
				[
					'key'     => self::META_KEY,
					'compare' => 'NOT EXISTS',
				],
			],
		]);

		foreach ($comments as $comment) {
			$content = trim(wp_strip_all_tags($comment->comment_content));
			if ($content === '') {
				continue;
			}

			$result = $this->classify_comment($content, $api_key);
			if (!$result) {
				$failed++;
				continue;
			}

			update_comment_meta($comment->comment_ID, self::META_KEY, $result);
			$this->apply_existing_decision($comment->comment_ID, $result);

			$processed++;
		}

		set_transient(
			'ai_cm_recheck_notice',
			[
				'processed' => $processed,
				'failed'    => $failed,
			],
			30
		);
	}

	public function render_recheck_notice() {
		$notice = get_transient('ai_cm_recheck_notice');
		if (!$notice) {
			return;
		}

		delete_transient('ai_cm_recheck_notice');

		$processed = (int) ($notice['processed'] ?? 0);
		$failed    = (int) ($notice['failed'] ?? 0);

		?>
		<div class="notice notice-success is-dismissible">
			<p>
				AI Comment Moderation finished.
				Processed: <strong><?php echo esc_html($processed); ?></strong>,
				Failed: <strong><?php echo esc_html($failed); ?></strong>.
			</p>
		</div>
		<?php
	}


}

new AI_Comment_Moderation();
