<?php
/**
 * WP-CLI commands for GitHub Handbook Sync
 *
 * @package ts-gfm-block
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage GitHub Handbook synchronization.
 */
class Ts_Gfm_CLI {

	/**
	 * Sync class instance.
	 *
	 * @var Ts_Gfm_Sync
	 */
	private $sync;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->sync = Ts_Gfm_Sync::get_instance();
	}

	/**
	 * Sync posts with GitHub handbook files.
	 *
	 * ## OPTIONS
	 *
	 * [<post_id>]
	 * : Specific post ID to sync.
	 *
	 * [--all]
	 * : Sync all posts with GitHub file path set.
	 *
	 * [--force]
	 * : Force sync even if SHA matches.
	 *
	 * ## EXAMPLES
	 *
	 *     # Sync a specific post
	 *     wp handbook sync 123
	 *
	 *     # Sync all configured posts
	 *     wp handbook sync --all
	 *
	 *     # Force sync all posts
	 *     wp handbook sync --all --force
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function sync( $args, $assoc_args ) {
		$force = WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );
		$all   = WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false );

		// Check for GitHub token.
		$token = ts_gfm_get_github_token();
		if ( empty( $token ) ) {
			WP_CLI::error( 'GitHub APIトークンが設定されていません。TS_GFM_GITHUB_TOKEN定数を設定するか、管理画面で設定してください。' );
		}

		if ( $all ) {
			$this->sync_all( $force );
		} elseif ( ! empty( $args[0] ) ) {
			$this->sync_single( (int) $args[0], $force );
		} else {
			WP_CLI::error( '投稿IDを指定するか、--allオプションを使用してください。' );
		}
	}

	/**
	 * Sync a single post.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $force   Force sync.
	 */
	private function sync_single( $post_id, $force ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			WP_CLI::error( sprintf( '投稿ID %d が見つかりません。', $post_id ) );
		}

		$file_path = get_post_meta( $post_id, Ts_Gfm_Sync::META_FILE_PATH, true );
		if ( empty( $file_path ) ) {
			WP_CLI::error( sprintf( '投稿ID %d にはGitHubファイルパスが設定されていません。', $post_id ) );
		}

		WP_CLI::log( sprintf( '同期中: %s (ID: %d, Path: %s)', $post->post_title, $post_id, $file_path ) );

		$result = $this->sync->sync_post( $post_id, $force );

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		if ( $result['updated'] ) {
			WP_CLI::success( sprintf( '同期完了: %s', $post->post_title ) );
		} else {
			WP_CLI::log( sprintf( 'スキップ: %s - %s', $post->post_title, $result['message'] ) );
		}
	}

	/**
	 * Sync all configured posts.
	 *
	 * @param bool $force Force sync.
	 */
	private function sync_all( $force ) {
		$posts = $this->sync->get_synced_posts();

		if ( empty( $posts ) ) {
			WP_CLI::warning( 'GitHubファイルパスが設定された投稿がありません。' );
			return;
		}

		$count   = count( $posts );
		$updated = 0;
		$skipped = 0;
		$errors  = 0;

		WP_CLI::log( sprintf( '%d 件の投稿を同期します...', $count ) );

		$progress = WP_CLI\Utils\make_progress_bar( '同期中', $count );

		foreach ( $posts as $post ) {
			$result = $this->sync->sync_post( $post->ID, $force );

			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( sprintf(
					'エラー: %s (ID: %d) - %s',
					$post->post_title,
					$post->ID,
					$result->get_error_message()
				) );
				++$errors;
			} elseif ( $result['updated'] ) {
				++$updated;
			} else {
				++$skipped;
			}

			$progress->tick();
		}

		$progress->finish();

		WP_CLI::log( '' );
		WP_CLI::log( sprintf( '結果: 更新 %d件, スキップ %d件, エラー %d件', $updated, $skipped, $errors ) );

		if ( $errors > 0 ) {
			WP_CLI::warning( 'いくつかのエラーが発生しました。' );
		} else {
			WP_CLI::success( '同期が完了しました。' );
		}
	}

	/**
	 * Create a draft post from a GitHub file path.
	 *
	 * ## OPTIONS
	 *
	 * [<file_path>]
	 * : GitHub file path (e.g., owner/repo/path/to/file.md).
	 *
	 * [--file=<list_file>]
	 * : File containing list of paths to create (one per line).
	 *
	 * [--title=<title>]
	 * : Post title (only for single file creation).
	 *
	 * [--post-type=<post_type>]
	 * : Post type to create. Defaults to first enabled post type.
	 *
	 * ## EXAMPLES
	 *
	 *     # Create a post from a file path
	 *     wp handbook create tarosky/doc/handbook/cron.md
	 *
	 *     # Create with custom title
	 *     wp handbook create tarosky/doc/handbook/cron.md --title="Cron設定"
	 *
	 *     # Create as specific post type
	 *     wp handbook create tarosky/doc/handbook/cron.md --post-type=page
	 *
	 *     # Bulk create from a file list
	 *     wp handbook create --file=paths.txt
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function create( $args, $assoc_args ) {
		// Check for GitHub token.
		$token = ts_gfm_get_github_token();
		if ( empty( $token ) ) {
			WP_CLI::error( 'GitHub APIトークンが設定されていません。' );
		}

		$list_file = WP_CLI\Utils\get_flag_value( $assoc_args, 'file', '' );
		$post_type = WP_CLI\Utils\get_flag_value( $assoc_args, 'post-type', '' );

		if ( ! empty( $list_file ) ) {
			$this->create_from_file( $list_file, $post_type );
		} elseif ( ! empty( $args[0] ) ) {
			$title = WP_CLI\Utils\get_flag_value( $assoc_args, 'title', '' );
			$this->create_single( $args[0], $title, $post_type );
		} else {
			WP_CLI::error( 'ファイルパスを指定するか、--fileオプションを使用してください。' );
		}
	}

	/**
	 * Create a single post from file path.
	 *
	 * @param string $file_path File path.
	 * @param string $title     Optional title.
	 * @param string $post_type Optional post type.
	 */
	private function create_single( $file_path, $title, $post_type = '' ) {
		WP_CLI::log( sprintf( '作成中: %s', $file_path ) );

		$post_id = $this->sync->create_post_from_path( $file_path, $title, $post_type );

		if ( is_wp_error( $post_id ) ) {
			WP_CLI::error( $post_id->get_error_message() );
		}

		$post = get_post( $post_id );
		WP_CLI::success( sprintf(
			'下書き投稿を作成しました: %s (ID: %d, Type: %s)',
			$post->post_title,
			$post_id,
			$post->post_type
		) );
		WP_CLI::log( sprintf( '編集: %s', get_edit_post_link( $post_id, '' ) ) );
	}

	/**
	 * Create posts from a file list.
	 *
	 * @param string $list_file Path to list file.
	 * @param string $post_type Optional post type.
	 */
	private function create_from_file( $list_file, $post_type = '' ) {
		if ( ! file_exists( $list_file ) ) {
			WP_CLI::error( sprintf( 'ファイルが見つかりません: %s', $list_file ) );
		}

		$lines = file( $list_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		if ( empty( $lines ) ) {
			WP_CLI::error( 'ファイルが空です。' );
		}

		$count   = count( $lines );
		$created = 0;
		$errors  = 0;

		WP_CLI::log( sprintf( '%d 件のパスを処理します...', $count ) );

		foreach ( $lines as $line ) {
			$file_path = trim( $line );

			// Skip comments and empty lines.
			if ( empty( $file_path ) || '#' === $file_path[0] ) {
				continue;
			}

			$post_id = $this->sync->create_post_from_path( $file_path, '', $post_type );

			if ( is_wp_error( $post_id ) ) {
				WP_CLI::warning( sprintf(
					'エラー: %s - %s',
					$file_path,
					$post_id->get_error_message()
				) );
				++$errors;
			} else {
				$post = get_post( $post_id );
				WP_CLI::log( sprintf( '作成: %s (ID: %d, Type: %s)', $post->post_title, $post_id, $post->post_type ) );
				++$created;
			}
		}

		WP_CLI::log( '' );
		WP_CLI::log( sprintf( '結果: 作成 %d件, エラー %d件', $created, $errors ) );

		if ( $errors > 0 ) {
			WP_CLI::warning( 'いくつかのエラーが発生しました。' );
		} else {
			WP_CLI::success( '一括作成が完了しました。' );
		}
	}

	/**
	 * Show sync status for all configured posts.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format (table, csv, json). Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     # Show status table
	 *     wp handbook status
	 *
	 *     # Output as JSON
	 *     wp handbook status --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function status( $args, $assoc_args ) {
		$posts = $this->sync->get_synced_posts();

		if ( empty( $posts ) ) {
			WP_CLI::warning( 'GitHubファイルパスが設定された投稿がありません。' );
			return;
		}

		$format = WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );

		$items = array();
		foreach ( $posts as $post ) {
			$file_path = get_post_meta( $post->ID, Ts_Gfm_Sync::META_FILE_PATH, true );
			$file_sha  = get_post_meta( $post->ID, Ts_Gfm_Sync::META_FILE_SHA, true );
			$synced_at = get_post_meta( $post->ID, Ts_Gfm_Sync::META_SYNCED_AT, true );

			$status = '未同期';
			if ( ! empty( $file_sha ) ) {
				$status = '同期済み';
			}

			$items[] = array(
				'ID'     => $post->ID,
				'タイプ'    => $post->post_type,
				'タイトル'   => mb_strimwidth( $post->post_title, 0, 30, '...' ),
				'ファイルパス' => $file_path,
				'ステータス'  => $status,
				'最終同期'   => $synced_at ? wp_date( 'Y-m-d H:i', (int) $synced_at ) : '-',
			);
		}

		WP_CLI\Utils\format_items( $format, $items, array_keys( $items[0] ) );
	}
}

/**
 * Register WP-CLI commands.
 */
if ( class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_command( 'handbook', 'Ts_Gfm_CLI' );
}
