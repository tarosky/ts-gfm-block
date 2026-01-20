<?php
/**
 * GitHub Handbook Admin Class
 *
 * @package ts-gfm-block
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class for adding GitHub sync column to post list.
 */
class Ts_Gfm_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var Ts_Gfm_Admin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Ts_Gfm_Admin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize hooks.
	 */
	public function init() {
		$post_types = Ts_Gfm_Sync::get_enabled_post_types();

		foreach ( $post_types as $post_type ) {
			// For 'post' type, use manage_posts_columns.
			// For custom types, use manage_{$post_type}_posts_columns.
			if ( 'post' === $post_type ) {
				add_filter( 'manage_posts_columns', array( $this, 'add_column' ) );
				add_action( 'manage_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
			} else {
				add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_column' ) );
				add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
			}
		}

		add_action( 'admin_head-edit.php', array( $this, 'add_column_style' ) );
	}

	/**
	 * Add GitHub sync column to post list.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_column( $columns ) {
		$new_columns = array();

		foreach ( $columns as $key => $value ) {
			$new_columns[ $key ] = $value;

			// Add after title column.
			if ( 'title' === $key ) {
				$new_columns['github_sync'] = __( 'GitHub同期', 'ts-gfm' );
			}
		}

		return $new_columns;
	}

	/**
	 * Render GitHub sync column content.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public function render_column( $column, $post_id ) {
		if ( 'github_sync' !== $column ) {
			return;
		}

		$file_path = get_post_meta( $post_id, Ts_Gfm_Sync::META_FILE_PATH, true );

		if ( empty( $file_path ) ) {
			echo '<span class="dashicons dashicons-minus" title="';
			esc_attr_e( '未設定', 'ts-gfm' );
			echo '"></span>';
			return;
		}

		$file_sha  = get_post_meta( $post_id, Ts_Gfm_Sync::META_FILE_SHA, true );
		$synced_at = get_post_meta( $post_id, Ts_Gfm_Sync::META_SYNCED_AT, true );

		if ( empty( $file_sha ) ) {
			// Path set but never synced.
			echo '<span class="ts-gfm-col-status ts-gfm-col-unsynced" title="';
			esc_attr_e( '未同期', 'ts-gfm' );
			echo '">';
			echo '<span class="dashicons dashicons-clock"></span>';
			echo '</span>';
		} else {
			// Show synced status with last sync time.
			$sync_date = wp_date( 'Y-m-d H:i', (int) $synced_at );
			echo '<span class="ts-gfm-col-status ts-gfm-col-synced" title="';
			printf(
				/* translators: %s: formatted date */
				esc_attr__( '同期済み: %s', 'ts-gfm' ),
				esc_attr( $sync_date )
			);
			echo '">';
			echo '<span class="dashicons dashicons-yes-alt"></span>';
			echo '</span>';
		}

		// Show file path as tooltip-like text.
		echo '<br><code class="ts-gfm-col-path" title="' . esc_attr( $file_path ) . '">';
		echo esc_html( $this->truncate_path( $file_path ) );
		echo '</code>';
	}

	/**
	 * Truncate file path for display.
	 *
	 * @param string $path    File path.
	 * @param int    $max_len Maximum length.
	 * @return string Truncated path.
	 */
	private function truncate_path( $path, $max_len = 25 ) {
		if ( strlen( $path ) <= $max_len ) {
			return $path;
		}

		$filename = basename( $path );
		if ( strlen( $filename ) >= $max_len - 3 ) {
			return '...' . substr( $filename, -( $max_len - 3 ) );
		}

		$available = $max_len - strlen( $filename ) - 4; // 4 for ".../"
		return '...' . substr( dirname( $path ), -$available ) . '/' . $filename;
	}

	/**
	 * Add column styles.
	 */
	public function add_column_style() {
		global $post_type;

		if ( ! Ts_Gfm_Sync::is_post_type_enabled( $post_type ) ) {
			return;
		}
		?>
		<style>
			.column-github_sync {
				width: 120px;
			}
			.ts-gfm-col-status .dashicons {
				font-size: 18px;
				width: 18px;
				height: 18px;
			}
			.ts-gfm-col-synced .dashicons {
				color: #28a745;
			}
			.ts-gfm-col-unsynced .dashicons {
				color: #6c757d;
			}
			.ts-gfm-col-path {
				font-size: 11px;
				color: #666;
				display: inline-block;
				max-width: 110px;
				overflow: hidden;
				text-overflow: ellipsis;
				white-space: nowrap;
			}
		</style>
		<?php
	}
}
