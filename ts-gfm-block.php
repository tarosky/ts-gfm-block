<?php
/**
 * Plugin Name:       Tarosky GitHub Flavored Markdown Block
 * Plugin URI:        https://github.com/fumikito/ts-gfm-block
 * Description:       GitHub Flavored Markdown (GFM) block for the WordPress block editor with syntax highlighting support.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Fumiki Takahashi
 * Author URI:        https://tarosky.co.jp
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ts-gfm
 * Domain Path:       /languages
 * Network:           false
 *
 * @package TaroskyGFMBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Load includes.
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/class-sync.php';
require_once __DIR__ . '/includes/class-meta-box.php';
require_once __DIR__ . '/includes/class-admin.php';

// Load WP-CLI commands.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/cli/class-cli.php';
}

// Initialize sync features.
add_action( 'init', 'ts_gfm_init_sync_features' );

/**
 * Initialize GitHub Handbook sync features.
 */
function ts_gfm_init_sync_features() {
	// Only load admin features in admin context.
	if ( is_admin() ) {
		Ts_Gfm_Meta_Box::get_instance()->init();
		Ts_Gfm_Admin::get_instance()->init();
	}
}
/**
 * Registers the block using a `blocks-manifest.php` file, which improves the performance of block type registration.
 * Behind the scenes, it also registers all assets so they can be enqueued
 * through the block editor in the corresponding context.
 *
 * @see https://make.wordpress.org/core/2025/03/13/more-efficient-block-type-registration-in-6-8/
 * @see https://make.wordpress.org/core/2024/10/17/new-block-type-registration-apis-to-improve-performance-in-wordpress-6-7/
 */
function create_block_ts_gfm_block_block_init() {

	/**
	 * Registers the block(s) metadata from the `blocks-manifest.php` file.
	 * Added to WordPress 6.7 to improve the performance of block type registration.
	 *
	 * @see https://make.wordpress.org/core/2024/10/17/new-block-type-registration-apis-to-improve-performance-in-wordpress-6-7/
	 */
	if ( function_exists( 'wp_register_block_metadata_collection' ) ) {
		wp_register_block_metadata_collection( __DIR__ . '/build', __DIR__ . '/build/blocks-manifest.php' );
	}
	/**
	 * Registers the block type(s) in the `blocks-manifest.php` file.
	 *
	 * @see https://developer.wordpress.org/reference/functions/register_block_type/
	 */
	$manifest_data = require __DIR__ . '/build/blocks-manifest.php';
	foreach ( array_keys( $manifest_data ) as $block_type ) {
		register_block_type( __DIR__ . "/build/{$block_type}", array(
			'render_callback' => 'ts_gfm_render_callback'
		) );
	}
	// Register related assets.
	// Prism.js core
	wp_register_script(
		'prism-core',
		'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-core.min.js',
		array(),
		'1.29.0',
		true
	);

	// 基本的な言語（多くの言語が依存）
	wp_register_script(
		'prism-markup',
		'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-markup.min.js',
		array( 'prism-core' ),
		'1.29.0',
		true
	);

	wp_register_script(
		'prism-clike',
		'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-clike.min.js',
		array( 'prism-core' ),
		'1.29.0',
		true
	);

	wp_register_script(
		'prism-css',
		'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-css.min.js',
		array( 'prism-core' ),
		'1.29.0',
		true
	);

	// GitHub like theme
	wp_register_style(
		'prism-theme',
		'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism.min.css',
		array(),
		'1.29.0'
	);
}
add_action( 'init', 'create_block_ts_gfm_block_block_init' );

/**
 * Render callback for the GFM block
 *
 * @param array $attributes The block attributes.
 * @return string The rendered HTML.
 */
function ts_gfm_render_callback( $attributes ) {
	$markdown = isset( $attributes['markdown'] ) ? $attributes['markdown'] : '';

	if ( empty( $markdown ) ) {
		return '';
	}

	// キャッシュキーを生成（マークダウンのハッシュを使用）
	$cache_key = 'ts_gfm_' . md5( $markdown );
	$html = get_transient( $cache_key );
	// キャッシュがある場合はそれを使用
	if ( false === $html ) {
		// GitHub APIで変換
		$html = ts_gfm_convert_with_github_api( $markdown );
		if ( empty( $html ) ) {
			// GitHub APIが失敗した場合はマークダウンをエスケープして表示
			$html = '<pre>' . esc_html( $markdown ) . '</pre>';
		} else {
			// Restore camo-proxied URLs to local URLs.
			$html = ts_gfm_restore_camo_urls( $html );
			// 成功した場合はキャッシュに保存（24時間）
			set_transient( $cache_key, $html, DAY_IN_SECONDS );
		}
	}
	return sprintf( '<div class="wp-block-tarosky-gfm">%s</div>', ts_gfm_convert_to_prism_html( $html ) );
}

/**
 * Restore camo-proxied URLs to original local URLs.
 *
 * GitHub's Markdown API proxies all image URLs through camo.githubusercontent.com.
 * This function decodes the hex-encoded original URLs and restores local wp-content URLs.
 *
 * @param string $html HTML content with camo URLs.
 * @return string HTML with restored local URLs.
 */
function ts_gfm_restore_camo_urls( $html ) {
	// Pattern to match camo URLs: https://camo.githubusercontent.com/<hash>/<hex-encoded-url>
	$pattern = '/https:\/\/camo\.githubusercontent\.com\/[a-f0-9]+\/([a-f0-9]+)/i';

	return preg_replace_callback(
		$pattern,
		function ( $matches ) {
			$hex_url = $matches[1];

			// Decode hex to string.
			$decoded_url = '';
			$length      = strlen( $hex_url );
			for ( $i = 0; $i < $length; $i += 2 ) {
				$decoded_url .= chr( hexdec( substr( $hex_url, $i, 2 ) ) );
			}

			// Only restore URLs pointing to local wp-content/uploads/gfm.
			if ( strpos( $decoded_url, '/wp-content/uploads/gfm/' ) !== false ) {
				return $decoded_url;
			}

			// Keep camo URL for external images.
			return $matches[0];
		},
		$html
	);
}

/**
 * Convert markdown to HTML using GitHub API
 *
 * @param string $markdown The markdown text.
 * @return string|false The HTML output or false on failure.
 */
function ts_gfm_convert_with_github_api( $markdown ) {
	// GitHub Personal Access Tokenを取得（settings.phpの関数を使用）
	$token = ts_gfm_get_github_token();

	$api_url = 'https://api.github.com/markdown';
	$body = wp_json_encode( array(
		'text' => $markdown,
		'mode' => 'gfm'
	) );

	// ヘッダーを準備（トークンがある場合は認証ヘッダーを追加）
	$headers = array(
		'Content-Type'  => 'application/json',
		'Accept'        => 'application/vnd.github.v3+json',
		'User-Agent'    => 'WordPress/ts-gfm-block'
	);

	// トークンがある場合は認証ヘッダーを追加（レート制限緩和のため）
	if ( ! empty( $token ) ) {
		$headers['Authorization'] = 'Bearer ' . $token;
	}

	$response = wp_remote_post( $api_url, array(
		'headers' => $headers,
		'body'    => $body,
		'timeout' => 10,
	) );

	if ( is_wp_error( $response ) ) {
		error_log( 'GFM API Error: ' . $response->get_error_message() );
		return false;
	}

	$response_code = wp_remote_retrieve_response_code( $response );
	if ( $response_code !== 200 ) {
		error_log( 'GFM API HTTP Error: ' . $response_code );
		return false;
	}

	$html = wp_remote_retrieve_body( $response );

	// サニタイズ
	return wp_kses_post( $html );
}

/**
 * 言語マッピング（GitHubの言語名をPrism.jsの言語名に変換）
 *
 * @see
 * @param string $language
 * @return string
 */
function ts_gfm_get_prism_language( $language ) {
	$language_map = array(
		'js' => 'javascript',
		'javascript' => 'javascript',
		'ts' => 'typescript',
		'typescript' => 'typescript',
		'yml' => 'yaml',
		'yaml' => 'yaml',
		'rb' => 'ruby',
		'ruby' => 'ruby',
		'py' => 'python',
		'python' => 'python',
		'sh' => 'bash',
		'bash' => 'bash',
		'shell' => 'bash',
		'dockerfile' => 'docker',
		'php' => 'php',
		'css' => 'css',
		'html' => 'markup',
		'xml' => 'markup',
		'json' => 'json',
		'c' => 'c',
		'cpp' => 'cpp',
		'java' => 'java',
		'go' => 'go',
		'rust' => 'rust',
		'swift' => 'swift',
		'kotlin' => 'kotlin',
		'scala' => 'scala',
	);
	return isset( $language_map[$language] ) ? $language_map[$language] : $language;

}

/**
 * Convert GitHub API HTML to Prism.js compatible HTML
 *
 * @param string $html
 * @return string
 */
function ts_gfm_convert_to_prism_html( $html ) {
	// 読み込み済みの言語
	$enqueued_languages = array();

	// Prisma用にdivを変換し、対象ファイルを読み込む
	$html = preg_replace_callback(
		'/(<div class="highlight highlight-source-)([^"]+)(">)<pre([^>]*?)>/s',
		function( $matches ) use ( &$enqueued_languages ) {
			list( $all, $prefix, $language, $suffix, $attr ) = $matches;
			$prism_language = ts_gfm_get_prism_language( $language );
			// まだ読み込まれていなかったら、enqueueする
			if ( ! in_array( $prism_language, $enqueued_languages, true ) ) {
				// 依存関係を設定
				$dependencies = array( 'prism-core' );

				// 特定の言語の依存関係
				switch ( $prism_language ) {
					case 'javascript':
					case 'typescript':
					case 'php':
					case 'java':
					case 'c':
					case 'cpp':
					case 'go':
						$dependencies[] = 'prism-clike';
						break;
					case 'markup':
					case 'xml':
					case 'html':
						$dependencies[] = 'prism-markup';
						break;
				}

				wp_enqueue_script(
					"prism-{$prism_language}",
					"https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-{$prism_language}.min.js",
					$dependencies,
					'1.29.0',
					true
				);
				$enqueued_languages[] = $prism_language;
			}

			return $prefix . $language . $suffix . sprintf( '<pre data-lang="%s"%s>', esc_attr( $prism_language ), $attr );
		},
		$html
	);
	return $html;
}
