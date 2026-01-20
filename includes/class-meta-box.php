<?php
/**
 * GitHub Handbook Meta Box Class
 *
 * @package ts-gfm-block
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class for adding GitHub sync meta box to post editor.
 */
class Ts_Gfm_Meta_Box {

	/**
	 * Singleton instance.
	 *
	 * @var Ts_Gfm_Meta_Box|null
	 */
	private static $instance = null;

	/**
	 * Sync class instance.
	 *
	 * @var Ts_Gfm_Sync
	 */
	private $sync;

	/**
	 * Get singleton instance.
	 *
	 * @return Ts_Gfm_Meta_Box
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->sync = Ts_Gfm_Sync::get_instance();
	}

	/**
	 * Initialize hooks.
	 */
	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_ts_gfm_sync_post', array( $this, 'ajax_sync_post' ) );
		add_action( 'wp_ajax_ts_gfm_get_status', array( $this, 'ajax_get_status' ) );
	}

	/**
	 * Add meta box to post editor.
	 */
	public function add_meta_box() {
		$post_types = Ts_Gfm_Sync::get_enabled_post_types();

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'ts_gfm_github_sync',
				__( 'GitHub Markdown同期', 'ts-gfm' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render meta box content.
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'ts_gfm_meta_box', 'ts_gfm_meta_box_nonce' );

		$file_path = get_post_meta( $post->ID, Ts_Gfm_Sync::META_FILE_PATH, true );
		?>
		<div id="ts-gfm-sync-box">
			<p>
				<label for="ts_gfm_file_path">
					<?php esc_html_e( 'GitHubファイルパス:', 'ts-gfm' ); ?>
				</label>
				<input
					type="text"
					id="ts_gfm_file_path"
					name="ts_gfm_file_path"
					value="<?php echo esc_attr( $file_path ); ?>"
					class="widefat"
					placeholder="owner/repo/path/to/file.md"
				/>
				<span class="description">
					<?php esc_html_e( '例: tarosky/doc/handbook/cron.md', 'ts-gfm' ); ?>
				</span>
			</p>

			<div id="ts-gfm-status-container">
				<?php $this->render_status_display( $post->ID ); ?>
			</div>

			<?php if ( ! empty( $file_path ) ) : ?>
				<p>
					<button
						type="button"
						id="ts-gfm-sync-button"
						class="button button-primary"
						data-post-id="<?php echo esc_attr( $post->ID ); ?>"
					>
						<?php esc_html_e( '今すぐ同期', 'ts-gfm' ); ?>
					</button>
					<span id="ts-gfm-sync-spinner" class="spinner"></span>
				</p>
			<?php endif; ?>

			<div id="ts-gfm-sync-result"></div>
		</div>
		<?php
	}

	/**
	 * Render status display.
	 *
	 * @param int $post_id Post ID.
	 */
	private function render_status_display( $post_id ) {
		$file_path = get_post_meta( $post_id, Ts_Gfm_Sync::META_FILE_PATH, true );

		if ( empty( $file_path ) ) {
			echo '<p class="ts-gfm-status ts-gfm-status-no-path">';
			echo '<span class="dashicons dashicons-minus"></span> ';
			esc_html_e( 'ファイルパスを入力して保存してください', 'ts-gfm' );
			echo '</p>';
			return;
		}

		$file_sha  = get_post_meta( $post_id, Ts_Gfm_Sync::META_FILE_SHA, true );
		$synced_at = get_post_meta( $post_id, Ts_Gfm_Sync::META_SYNCED_AT, true );

		if ( empty( $file_sha ) ) {
			echo '<p class="ts-gfm-status ts-gfm-status-unsynced">';
			echo '<span class="dashicons dashicons-clock"></span> ';
			esc_html_e( '未同期（パス設定済み、未実行）', 'ts-gfm' );
			echo '</p>';
			return;
		}

		// Show last sync time without checking GitHub (for performance).
		echo '<p class="ts-gfm-status ts-gfm-status-synced">';
		echo '<span class="dashicons dashicons-yes-alt"></span> ';
		printf(
			/* translators: %s: formatted date */
			esc_html__( '最終同期: %s', 'ts-gfm' ),
			esc_html( wp_date( 'Y-m-d H:i', (int) $synced_at ) )
		);
		echo '</p>';
		echo '<p class="description">';
		echo '<a href="#" id="ts-gfm-check-status" data-post-id="' . esc_attr( $post_id ) . '">';
		esc_html_e( 'GitHubと比較して確認', 'ts-gfm' );
		echo '</a>';
		echo '</p>';
	}

	/**
	 * Save meta box data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_meta_box( $post_id, $post ) {
		// Check nonce.
		if ( ! isset( $_POST['ts_gfm_meta_box_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( $_POST['ts_gfm_meta_box_nonce'], 'ts_gfm_meta_box' ) ) {
			return;
		}

		// Check autosave.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Check permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Check post type is enabled.
		if ( ! Ts_Gfm_Sync::is_post_type_enabled( $post->post_type ) ) {
			return;
		}

		// Sanitize and save file path.
		if ( isset( $_POST['ts_gfm_file_path'] ) ) {
			$file_path = sanitize_text_field( wp_unslash( $_POST['ts_gfm_file_path'] ) );
			$file_path = ltrim( $file_path, '/' );

			if ( empty( $file_path ) ) {
				delete_post_meta( $post_id, Ts_Gfm_Sync::META_FILE_PATH );
			} else {
				update_post_meta( $post_id, Ts_Gfm_Sync::META_FILE_PATH, $file_path );
			}
		}
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		global $post;
		if ( ! $post || ! Ts_Gfm_Sync::is_post_type_enabled( $post->post_type ) ) {
			return;
		}

		wp_enqueue_script(
			'ts-gfm-meta-box',
			plugins_url( 'assets/js/meta-box.js', __DIR__ ),
			array( 'jquery' ),
			filemtime( plugin_dir_path( __DIR__ ) . 'assets/js/meta-box.js' ),
			true
		);

		wp_localize_script(
			'ts-gfm-meta-box',
			'tsGfmSync',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ts_gfm_sync' ),
				'strings' => array(
					'syncing'        => __( '同期中...', 'ts-gfm' ),
					'syncComplete'   => __( '同期が完了しました。', 'ts-gfm' ),
					'syncError'      => __( '同期に失敗しました。', 'ts-gfm' ),
					'checking'       => __( '確認中...', 'ts-gfm' ),
					'statusSynced'   => __( '同期済み', 'ts-gfm' ),
					'statusOutdated' => __( '更新あり（GitHub側が新しい）', 'ts-gfm' ),
					'statusNotFound' => __( '同期切れ（ファイルが存在しない）', 'ts-gfm' ),
				),
			)
		);

		wp_enqueue_style(
			'ts-gfm-meta-box',
			plugins_url( 'assets/css/meta-box.css', __DIR__ ),
			array(),
			filemtime( plugin_dir_path( __DIR__ ) . 'assets/css/meta-box.css' )
		);
	}

	/**
	 * AJAX handler for syncing a post.
	 */
	public function ajax_sync_post() {
		check_ajax_referer( 'ts_gfm_sync', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error(
				array( 'message' => __( '権限がありません。', 'ts-gfm' ) )
			);
		}

		$result = $this->sync->sync_post( $post_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array( 'message' => $result->get_error_message() )
			);
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX handler for getting sync status.
	 */
	public function ajax_get_status() {
		check_ajax_referer( 'ts_gfm_sync', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error(
				array( 'message' => __( '権限がありません。', 'ts-gfm' ) )
			);
		}

		$status = $this->sync->get_sync_status( $post_id );
		wp_send_json_success( $status );
	}
}
