<?php
/**
 * GitHub Handbook Sync Class
 *
 * @package ts-gfm-block
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class for syncing markdown files from GitHub to WordPress posts.
 */
class Ts_Gfm_Sync {

	/**
	 * Meta key for file path.
	 */
	const META_FILE_PATH = '_github_file_path';

	/**
	 * Meta key for file SHA.
	 */
	const META_FILE_SHA = '_github_file_sha';

	/**
	 * Meta key for synced timestamp.
	 */
	const META_SYNCED_AT = '_github_synced_at';

	/**
	 * Sync status constants.
	 */
	const STATUS_SYNCED    = 'synced';
	const STATUS_OUTDATED  = 'outdated';
	const STATUS_NOT_FOUND = 'not_found';
	const STATUS_UNSYNCED  = 'unsynced';
	const STATUS_NO_PATH   = 'no_path';

	/**
	 * Singleton instance.
	 *
	 * @var Ts_Gfm_Sync|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Ts_Gfm_Sync
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Parse GitHub file path into components.
	 *
	 * @param string $file_path Full path in format: owner/repo/path/to/file.md.
	 * @return array|WP_Error Array with 'owner', 'repo', 'path' on success, WP_Error on failure.
	 */
	public function parse_file_path( $file_path ) {
		$file_path = ltrim( $file_path, '/' );
		$parts     = explode( '/', $file_path );

		if ( count( $parts ) < 3 ) {
			return new WP_Error(
				'invalid_path',
				__( '無効なパス形式です。owner/repo/path/to/file.md の形式で指定してください。', 'ts-gfm' )
			);
		}

		$owner = array_shift( $parts );
		$repo  = array_shift( $parts );
		$path  = implode( '/', $parts );

		if ( empty( $owner ) || empty( $repo ) || empty( $path ) ) {
			return new WP_Error(
				'invalid_path',
				__( '無効なパス形式です。owner/repo/path/to/file.md の形式で指定してください。', 'ts-gfm' )
			);
		}

		return array(
			'owner' => $owner,
			'repo'  => $repo,
			'path'  => $path,
		);
	}

	/**
	 * Get file content from GitHub API.
	 *
	 * @param string $file_path Full path in format: owner/repo/path/to/file.md.
	 * @return array|WP_Error Array with 'content', 'sha', 'name' on success, WP_Error on failure.
	 */
	public function get_github_file( $file_path ) {
		$token = ts_gfm_get_github_token();
		if ( empty( $token ) ) {
			return new WP_Error(
				'no_token',
				__( 'GitHub APIトークンが設定されていません。', 'ts-gfm' )
			);
		}

		$parsed = $this->parse_file_path( $file_path );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$api_url = sprintf(
			'https://api.github.com/repos/%s/%s/contents/%s',
			$parsed['owner'],
			$parsed['repo'],
			$parsed['path']
		);

		$response = wp_remote_get(
			$api_url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/vnd.github.v3+json',
					'User-Agent'    => 'WordPress/ts-gfm-block',
				),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			return new WP_Error(
				'not_found',
				sprintf(
					/* translators: %s: file path */
					__( 'ファイルが見つかりません: %s', 'ts-gfm' ),
					$file_path
				)
			);
		}

		if ( 200 !== $code ) {
			return new WP_Error(
				'api_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'GitHub APIエラー: HTTP %d', 'ts-gfm' ),
					$code
				)
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body ) || ! isset( $body['content'] ) ) {
			return new WP_Error(
				'invalid_response',
				__( 'GitHub APIから無効なレスポンスを受信しました。', 'ts-gfm' )
			);
		}

		// Base64 decode the content.
		$content = base64_decode( $body['content'] );
		if ( false === $content ) {
			return new WP_Error(
				'decode_error',
				__( 'ファイル内容のデコードに失敗しました。', 'ts-gfm' )
			);
		}

		return array(
			'content' => $content,
			'sha'     => $body['sha'],
			'name'    => $body['name'],
			'path'    => $body['path'],
		);
	}

	/**
	 * Download binary file from GitHub API.
	 *
	 * @param string $file_path Full path in format: owner/repo/path/to/file.
	 * @return string|WP_Error Binary content on success, WP_Error on failure.
	 */
	public function download_github_file( $file_path ) {
		$token = ts_gfm_get_github_token();
		if ( empty( $token ) ) {
			return new WP_Error( 'no_token', __( 'GitHub APIトークンが設定されていません。', 'ts-gfm' ) );
		}

		$parsed = $this->parse_file_path( $file_path );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		// Use raw.githubusercontent.com for binary files.
		$raw_url = sprintf(
			'https://raw.githubusercontent.com/%s/%s/master/%s',
			$parsed['owner'],
			$parsed['repo'],
			$parsed['path']
		);

		$response = wp_remote_get(
			$raw_url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'User-Agent'    => 'WordPress/ts-gfm-block',
				),
				'timeout' => 60,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new WP_Error( 'download_failed', sprintf( __( '画像のダウンロードに失敗しました: HTTP %d', 'ts-gfm' ), $code ) );
		}

		return wp_remote_retrieve_body( $response );
	}

	/**
	 * Process images in markdown content.
	 * Downloads relative images from GitHub and saves them locally.
	 *
	 * @param string $markdown   Markdown content.
	 * @param string $file_path  Full GitHub file path (owner/repo/path/to/file.md).
	 * @return string Markdown with updated image URLs.
	 */
	public function process_images( $markdown, $file_path ) {
		$parsed = $this->parse_file_path( $file_path );
		if ( is_wp_error( $parsed ) ) {
			return $markdown;
		}

		// Get the directory of the markdown file.
		$base_dir = dirname( $parsed['path'] );

		// Find all image references: ![alt](path) or <img src="path">
		$pattern = '/!\[([^\]]*)\]\(([^)]+)\)|<img[^>]+src=["\']([^"\']+)["\']/';

		return preg_replace_callback(
			$pattern,
			function ( $matches ) use ( $parsed, $base_dir ) {
				// Get the image path from either markdown or HTML format.
				$img_path = ! empty( $matches[2] ) ? $matches[2] : $matches[3];
				$alt_text = $matches[1] ?? '';

				// Skip absolute URLs and data URIs.
				if ( preg_match( '/^(https?:|data:)/i', $img_path ) ) {
					return $matches[0];
				}

				// Resolve relative path.
				$resolved_path = $this->resolve_relative_path( $base_dir, $img_path );
				$full_github_path = $parsed['owner'] . '/' . $parsed['repo'] . '/' . $resolved_path;

				// Download and save the image.
				$local_url = $this->save_github_image( $full_github_path );

				if ( is_wp_error( $local_url ) ) {
					// Keep original reference if download fails.
					return $matches[0];
				}

				// Return updated markdown image reference.
				if ( ! empty( $matches[2] ) ) {
					return '![' . $alt_text . '](' . $local_url . ')';
				} else {
					return str_replace( $matches[3], $local_url, $matches[0] );
				}
			},
			$markdown
		);
	}

	/**
	 * Resolve relative path from base directory.
	 *
	 * @param string $base_dir Base directory path.
	 * @param string $relative Relative path (may start with ./ or ../).
	 * @return string Resolved path.
	 */
	private function resolve_relative_path( $base_dir, $relative ) {
		// Remove leading ./
		$relative = preg_replace( '/^\.\//', '', $relative );

		// Handle ../ paths.
		$parts = explode( '/', $base_dir );
		$rel_parts = explode( '/', $relative );

		foreach ( $rel_parts as $part ) {
			if ( '..' === $part ) {
				array_pop( $parts );
			} elseif ( '.' !== $part && '' !== $part ) {
				$parts[] = $part;
			}
		}

		return implode( '/', $parts );
	}

	/**
	 * Save GitHub image to local uploads directory.
	 *
	 * @param string $github_path Full GitHub path (owner/repo/path/to/image.png).
	 * @return string|WP_Error Local URL on success, WP_Error on failure.
	 */
	private function save_github_image( $github_path ) {
		// Download the image.
		$content = $this->download_github_file( $github_path );
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		// Prepare local path.
		$upload_dir = wp_upload_dir();
		$gfm_dir    = $upload_dir['basedir'] . '/gfm';
		$local_path = $gfm_dir . '/' . $github_path;
		$local_dir  = dirname( $local_path );

		// Create directory if needed.
		if ( ! file_exists( $local_dir ) ) {
			wp_mkdir_p( $local_dir );
		}

		// Save the file.
		$result = file_put_contents( $local_path, $content );
		if ( false === $result ) {
			return new WP_Error( 'save_failed', __( '画像の保存に失敗しました。', 'ts-gfm' ) );
		}

		// Return the URL.
		return $upload_dir['baseurl'] . '/gfm/' . $github_path;
	}

	/**
	 * Get sync status for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array Status array with 'status', 'message', 'synced_at', 'file_path'.
	 */
	public function get_sync_status( $post_id ) {
		$file_path = get_post_meta( $post_id, self::META_FILE_PATH, true );
		$file_sha  = get_post_meta( $post_id, self::META_FILE_SHA, true );
		$synced_at = get_post_meta( $post_id, self::META_SYNCED_AT, true );

		// No path set.
		if ( empty( $file_path ) ) {
			return array(
				'status'    => self::STATUS_NO_PATH,
				'message'   => __( 'GitHubファイルパス未設定', 'ts-gfm' ),
				'synced_at' => null,
				'file_path' => null,
			);
		}

		// Path set but never synced.
		if ( empty( $file_sha ) ) {
			return array(
				'status'    => self::STATUS_UNSYNCED,
				'message'   => __( '未同期', 'ts-gfm' ),
				'synced_at' => null,
				'file_path' => $file_path,
			);
		}

		// Check current file status on GitHub.
		$github_file = $this->get_github_file( $file_path );
		if ( is_wp_error( $github_file ) ) {
			if ( 'not_found' === $github_file->get_error_code() ) {
				return array(
					'status'    => self::STATUS_NOT_FOUND,
					'message'   => __( '同期切れ（ファイルが存在しない）', 'ts-gfm' ),
					'synced_at' => $synced_at ? (int) $synced_at : null,
					'file_path' => $file_path,
				);
			}
			return array(
				'status'    => self::STATUS_UNSYNCED,
				'message'   => $github_file->get_error_message(),
				'synced_at' => $synced_at ? (int) $synced_at : null,
				'file_path' => $file_path,
			);
		}

		// Compare SHA.
		if ( $github_file['sha'] !== $file_sha ) {
			return array(
				'status'    => self::STATUS_OUTDATED,
				'message'   => __( '更新あり（GitHub側が新しい）', 'ts-gfm' ),
				'synced_at' => $synced_at ? (int) $synced_at : null,
				'file_path' => $file_path,
			);
		}

		return array(
			'status'    => self::STATUS_SYNCED,
			'message'   => sprintf(
				/* translators: %s: formatted date */
				__( '同期済み（%s）', 'ts-gfm' ),
				wp_date( 'Y-m-d H:i', (int) $synced_at )
			),
			'synced_at' => (int) $synced_at,
			'file_path' => $file_path,
		);
	}

	/**
	 * Sync a post with GitHub file.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $force   Force sync even if SHA matches.
	 * @return array|WP_Error Result array on success, WP_Error on failure.
	 */
	public function sync_post( $post_id, $force = false ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error(
				'invalid_post',
				__( '投稿が見つかりません。', 'ts-gfm' )
			);
		}

		$file_path = get_post_meta( $post_id, self::META_FILE_PATH, true );
		if ( empty( $file_path ) ) {
			return new WP_Error(
				'no_path',
				__( 'GitHubファイルパスが設定されていません。', 'ts-gfm' )
			);
		}

		// Get file from GitHub.
		$github_file = $this->get_github_file( $file_path );
		if ( is_wp_error( $github_file ) ) {
			return $github_file;
		}

		// Check if update is needed.
		$current_sha = get_post_meta( $post_id, self::META_FILE_SHA, true );
		if ( ! $force && $current_sha === $github_file['sha'] ) {
			return array(
				'updated' => false,
				'message' => __( 'すでに最新です。', 'ts-gfm' ),
				'sha'     => $github_file['sha'],
			);
		}

		// Extract title from H1 and remove H1 from content.
		$markdown_content = $github_file['content'];
		$title            = $this->extract_h1_title( $markdown_content );
		$markdown_content = $this->remove_h1_from_markdown( $markdown_content );

		// Process images: download relative images and update URLs.
		$markdown_content = $this->process_images( $markdown_content, $file_path );

		// Build block content.
		$block_content = $this->build_gfm_block( $markdown_content );

		// Prepare update data.
		$update_data = array(
			'ID'           => $post_id,
			'post_content' => wp_slash( $block_content ),
		);

		// Update title if H1 was found.
		if ( ! empty( $title ) ) {
			$update_data['post_title'] = $title;
		}

		// Update post.
		// wp_slash() is needed because wp_update_post() calls wp_unslash() internally.
		$update_result = wp_update_post( $update_data, true );

		if ( is_wp_error( $update_result ) ) {
			return $update_result;
		}

		// Update meta.
		update_post_meta( $post_id, self::META_FILE_SHA, $github_file['sha'] );
		update_post_meta( $post_id, self::META_SYNCED_AT, time() );

		// Clear GFM cache for this content.
		$cache_key = 'ts_gfm_' . md5( $github_file['content'] );
		delete_transient( $cache_key );

		return array(
			'updated' => true,
			'message' => __( '同期が完了しました。', 'ts-gfm' ),
			'sha'     => $github_file['sha'],
		);
	}

	/**
	 * Extract H1 title from markdown content.
	 *
	 * @param string $markdown Markdown content.
	 * @return string|null H1 title or null if not found.
	 */
	public function extract_h1_title( $markdown ) {
		if ( preg_match( '/^#\s+(.+)$/m', $markdown, $matches ) ) {
			return trim( $matches[1] );
		}
		return null;
	}

	/**
	 * Remove H1 heading from markdown content.
	 *
	 * @param string $markdown Markdown content.
	 * @return string Markdown without H1.
	 */
	public function remove_h1_from_markdown( $markdown ) {
		// Remove the first H1 line and any following blank lines.
		$markdown = preg_replace( '/^#\s+.+\n*/', '', $markdown, 1 );
		return ltrim( $markdown, "\n" );
	}

	/**
	 * Build GFM block content from markdown.
	 *
	 * @param string $markdown Markdown content.
	 * @return string Block content.
	 */
	private function build_gfm_block( $markdown ) {
		// Escape for JSON attribute, preserving Unicode characters.
		$escaped = wp_json_encode( $markdown, JSON_UNESCAPED_UNICODE );
		// Remove surrounding quotes added by wp_json_encode.
		$escaped = substr( $escaped, 1, -1 );

		// Escape --> to prevent breaking the HTML comment block.
		// Use Unicode escape sequence for the hyphens.
		$escaped = str_replace( '-->', '\\u002d\\u002d>', $escaped );

		return sprintf(
			'<!-- wp:tarosky/gfm {"markdown":"%s"} /-->',
			$escaped
		);
	}

	/**
	 * Get enabled post types for sync feature.
	 *
	 * @return array Array of post type names.
	 */
	public static function get_enabled_post_types() {
		$saved = get_option( 'ts_gfm_sync_post_types', array() );
		if ( empty( $saved ) || ! is_array( $saved ) ) {
			return array( 'post' ); // Default to 'post'.
		}
		return $saved;
	}

	/**
	 * Check if a post type is enabled for sync.
	 *
	 * @param string $post_type Post type name.
	 * @return bool True if enabled.
	 */
	public static function is_post_type_enabled( $post_type ) {
		return in_array( $post_type, self::get_enabled_post_types(), true );
	}

	/**
	 * Get all posts with GitHub file path set.
	 *
	 * @return WP_Post[] Array of posts.
	 */
	public function get_synced_posts() {
		$post_types = self::get_enabled_post_types();

		$args = array(
			'post_type'      => $post_types,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'     => self::META_FILE_PATH,
					'compare' => 'EXISTS',
				),
				array(
					'key'     => self::META_FILE_PATH,
					'value'   => '',
					'compare' => '!=',
				),
			),
		);

		return get_posts( $args );
	}

	/**
	 * Create a draft post with a GitHub file path.
	 *
	 * @param string $file_path GitHub file path (owner/repo/path/to/file.md).
	 * @param string $title     Optional post title.
	 * @param string $post_type Optional post type. Defaults to first enabled type.
	 * @return int|WP_Error Post ID on success, WP_Error on failure.
	 */
	public function create_post_from_path( $file_path, $title = '', $post_type = '' ) {
		// Verify file exists.
		$github_file = $this->get_github_file( $file_path );
		if ( is_wp_error( $github_file ) ) {
			return $github_file;
		}

		// Determine post type.
		if ( empty( $post_type ) ) {
			$enabled_types = self::get_enabled_post_types();
			$post_type     = ! empty( $enabled_types ) ? $enabled_types[0] : 'post';
		}

		// Generate title from filename if not provided.
		if ( empty( $title ) ) {
			$title = pathinfo( $github_file['name'], PATHINFO_FILENAME );
			$title = str_replace( array( '-', '_' ), ' ', $title );
			$title = ucwords( $title );
		}

		// Create draft post.
		$post_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_status' => 'draft',
				'post_type'   => $post_type,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Set file path meta.
		update_post_meta( $post_id, self::META_FILE_PATH, $file_path );

		return $post_id;
	}
}
