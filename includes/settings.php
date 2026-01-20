<?php
/**
 * Settings page for GitHub Flavored Markdown Block
 *
 * @package ts-gfm-block
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register settings
 */
function ts_gfm_register_settings() {
	// Register GitHub token setting.
	register_setting(
		'ts_gfm_settings',
		'ts_gfm_github_token',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'ts_gfm_sanitize_token',
			'default'           => '',
		)
	);

	// Register post types setting.
	register_setting(
		'ts_gfm_settings',
		'ts_gfm_sync_post_types',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'ts_gfm_sanitize_post_types',
			'default'           => array( 'post' ),
		)
	);

	// Add GitHub API settings section.
	add_settings_section(
		'ts_gfm_api_settings',
		__( 'GitHub API設定', 'ts-gfm' ),
		'ts_gfm_api_settings_section_callback',
		'ts-gfm-settings'
	);

	// Add sync settings section.
	add_settings_section(
		'ts_gfm_sync_settings',
		__( 'マークダウン同期設定', 'ts-gfm' ),
		'ts_gfm_sync_settings_section_callback',
		'ts-gfm-settings'
	);

	// Add GitHub token field.
	add_settings_field(
		'ts_gfm_github_token',
		__( 'GitHub Personal Access Token', 'ts-gfm' ),
		'ts_gfm_github_token_field_callback',
		'ts-gfm-settings',
		'ts_gfm_api_settings'
	);

	// Add post types field.
	add_settings_field(
		'ts_gfm_sync_post_types',
		__( '同期機能を利用する投稿タイプ', 'ts-gfm' ),
		'ts_gfm_sync_post_types_field_callback',
		'ts-gfm-settings',
		'ts_gfm_sync_settings'
	);
}
add_action( 'admin_init', 'ts_gfm_register_settings' );

/**
 * Sanitize post types setting.
 *
 * @param mixed $input Input value.
 * @return array Sanitized post types.
 */
function ts_gfm_sanitize_post_types( $input ) {
	if ( ! is_array( $input ) ) {
		return array( 'post' );
	}

	$valid_post_types = get_post_types( array( 'public' => true ), 'names' );
	$sanitized        = array();

	foreach ( $input as $post_type ) {
		$post_type = sanitize_key( $post_type );
		if ( in_array( $post_type, $valid_post_types, true ) ) {
			$sanitized[] = $post_type;
		}
	}

	return ! empty( $sanitized ) ? $sanitized : array( 'post' );
}

/**
 * Sync settings section callback.
 */
function ts_gfm_sync_settings_section_callback() {
	echo '<p>' . esc_html__( 'GitHubリポジトリからマークダウンファイルを同期する機能の設定です。', 'ts-gfm' ) . '</p>';
}

/**
 * Post types field callback.
 */
function ts_gfm_sync_post_types_field_callback() {
	$saved_types = get_option( 'ts_gfm_sync_post_types', array( 'post' ) );
	if ( ! is_array( $saved_types ) ) {
		$saved_types = array( 'post' );
	}

	$post_types = get_post_types( array( 'public' => true ), 'objects' );

	echo '<fieldset>';
	foreach ( $post_types as $post_type ) {
		// Skip attachment.
		if ( 'attachment' === $post_type->name ) {
			continue;
		}

		$checked = in_array( $post_type->name, $saved_types, true ) ? 'checked' : '';
		printf(
			'<label style="display: block; margin-bottom: 0.5em;"><input type="checkbox" name="ts_gfm_sync_post_types[]" value="%s" %s /> %s <code>%s</code></label>',
			esc_attr( $post_type->name ),
			esc_attr( $checked ),
			esc_html( $post_type->label ),
			esc_html( $post_type->name )
		);
	}
	echo '</fieldset>';
	echo '<p class="description">' . esc_html__( '選択した投稿タイプでGitHub同期機能が利用できます。', 'ts-gfm' ) . '</p>';
}

/**
 * Sanitize token input.
 *
 * @param string $input Token input value.
 * @return string Sanitized token.
 */
function ts_gfm_sanitize_token( $input ) {
	// トークンの基本的なバリデーション
	if ( empty( $input ) ) {
		return '';
	}

	// 空白を削除
	$input = trim( $input );

	// GitHubトークンの形式をチェック
	// - Classic PAT: ghp_ + 36文字以上の英数字
	// - Fine-grained PAT: github_pat_ + 英数字とアンダースコア（22文字以上）
	if ( ! preg_match( '/^(ghp_[a-zA-Z0-9]{36,}|github_pat_[a-zA-Z0-9_]{22,})$/', $input ) ) {
		add_settings_error(
			'ts_gfm_github_token',
			'invalid_token',
			__( '無効なGitHub Personal Access Tokenです。正しい形式のトークンを入力してください。', 'ts-gfm' ),
			'error'
		);
		// 既存の値を保持
		return get_option( 'ts_gfm_github_token', '' );
	}

	return sanitize_text_field( $input );
}

/**
 * Settings section callback
 */
function ts_gfm_api_settings_section_callback() {
	echo '<p>' . esc_html__( 'GitHub APIを使用してMarkdownをHTMLに変換します。レート制限を緩和するためにPersonal Access Tokenを設定できます。', 'ts-gfm' ) . '</p>';
	echo '<p>' . esc_html__( 'トークンがない場合でも動作しますが、1時間あたり60リクエストの制限があります。', 'ts-gfm' ) . '</p>';
}

/**
 * GitHub token field callback
 */
function ts_gfm_github_token_field_callback() {
	$token               = get_option( 'ts_gfm_github_token', '' );
	$is_constant_defined = defined( 'TS_GFM_GITHUB_TOKEN' );

	if ( $is_constant_defined ) {
		echo '<input type="text" value="' . esc_attr__( '定数で設定済み', 'ts-gfm' ) . '" class="regular-text" disabled />';
		echo '<p class="description">' . esc_html__( 'wp-config.phpでTS_GFM_GITHUB_TOKEN定数が定義されています。', 'ts-gfm' ) . '</p>';
	} else {
		// トークンが設定されている場合は最後の4文字のみ表示
		$display_value = '';
		if ( ! empty( $token ) ) {
			$display_value = str_repeat( '•', strlen( $token ) - 4 ) . substr( $token, -4 );
		}
		?>
		<input 
			type="password" 
			id="ts_gfm_github_token" 
			name="ts_gfm_github_token" 
			value="<?php echo esc_attr( $token ); ?>" 
			class="regular-text" 
			placeholder="ghp_xxxxxxxxxxxxx"
			autocomplete="new-password"
		/>
		<?php if ( ! empty( $token ) ) : ?>
			<p class="description">
				<?php echo esc_html__( '現在のトークン: ', 'ts-gfm' ) . esc_html( $display_value ); ?>
			</p>
		<?php endif; ?>
		<p class="description">
			<?php
			printf(
				/* translators: %s: GitHub settings URL */
				esc_html__( 'GitHubの%sから新しいトークンを生成できます。スコープは不要です（Public access）。', 'ts-gfm' ),
				'<a href="https://github.com/settings/tokens" target="_blank" rel="noopener noreferrer">' . esc_html__( '設定ページ', 'ts-gfm' ) . '</a>'
			);
			?>
		</p>
		<?php
	}
}

/**
 * Add admin menu
 */
function ts_gfm_add_admin_menu() {
	add_options_page(
		__( 'GFM Block設定', 'ts-gfm' ),
		__( 'GFM Block', 'ts-gfm' ),
		'manage_options',
		'ts-gfm-settings',
		'ts_gfm_settings_page'
	);
}
add_action( 'admin_menu', 'ts_gfm_add_admin_menu' );

/**
 * Settings page output
 */
function ts_gfm_settings_page() {
	// Check user capabilities
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		
		<?php settings_errors( 'ts_gfm_settings' ); ?>
		
		<form action="options.php" method="post">
			<?php
			settings_fields( 'ts_gfm_settings' );
			do_settings_sections( 'ts-gfm-settings' );
			submit_button();
			?>
		</form>
		
		<hr />
		
		<h2><?php esc_html_e( 'キャッシュ管理', 'ts-gfm' ); ?></h2>
		<p><?php esc_html_e( '変換済みのHTMLは1日間キャッシュされます。キャッシュをクリアする場合は下記のボタンをクリックしてください。', 'ts-gfm' ); ?></p>
		
		<form method="post" action="">
			<?php wp_nonce_field( 'ts_gfm_clear_cache', 'ts_gfm_clear_cache_nonce' ); ?>
			<p>
				<input type="submit" name="ts_gfm_clear_cache" class="button" value="<?php esc_attr_e( 'キャッシュをクリア', 'ts-gfm' ); ?>" />
			</p>
		</form>
		
		<?php
		// Handle cache clear
		if ( isset( $_POST['ts_gfm_clear_cache'] ) && wp_verify_nonce( $_POST['ts_gfm_clear_cache_nonce'], 'ts_gfm_clear_cache' ) ) {
			ts_gfm_clear_all_cache();
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'キャッシュをクリアしました。', 'ts-gfm' ) . '</p></div>';
		}
		?>
		
		<hr />
		
		<h2><?php esc_html_e( 'トークン設定の優先順位', 'ts-gfm' ); ?></h2>
		<ol>
			<li><code>TS_GFM_GITHUB_TOKEN</code> <?php esc_html_e( '定数（wp-config.php）', 'ts-gfm' ); ?></li>
			<li><?php esc_html_e( 'この設定画面で保存された値', 'ts-gfm' ); ?></li>
			<li><?php esc_html_e( '認証なし（レート制限: 60リクエスト/時）', 'ts-gfm' ); ?></li>
		</ol>
		
		<h2><?php esc_html_e( '現在の状態', 'ts-gfm' ); ?></h2>
		<?php
		$token_status = ts_gfm_get_token_status();
		?>
		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'トークン設定', 'ts-gfm' ); ?></th>
				<td>
					<?php if ( $token_status['source'] === 'constant' ) : ?>
						<span class="dashicons dashicons-yes-alt" style="color: green;"></span> 
						<?php esc_html_e( '定数で設定済み', 'ts-gfm' ); ?>
					<?php elseif ( $token_status['source'] === 'option' ) : ?>
						<span class="dashicons dashicons-yes-alt" style="color: green;"></span> 
						<?php esc_html_e( '設定画面で設定済み', 'ts-gfm' ); ?>
					<?php else : ?>
						<span class="dashicons dashicons-warning" style="color: orange;"></span> 
						<?php esc_html_e( '未設定（認証なしで動作）', 'ts-gfm' ); ?>
					<?php endif; ?>
				</td>
			</tr>
		</table>
	</div>
	<?php
}

/**
 * Get token status
 */
function ts_gfm_get_token_status() {
	if ( defined( 'TS_GFM_GITHUB_TOKEN' ) && ! empty( TS_GFM_GITHUB_TOKEN ) ) {
		return array(
			'source'    => 'constant',
			'has_token' => true,
		);
	}

	$option_token = get_option( 'ts_gfm_github_token', '' );
	if ( ! empty( $option_token ) ) {
		return array(
			'source'    => 'option',
			'has_token' => true,
		);
	}

	return array(
		'source'    => 'none',
		'has_token' => false,
	);
}

/**
 * Get GitHub token
 */
function ts_gfm_get_github_token() {
	// 1. 定数が定義されていれば最優先で使う
	if ( defined( 'TS_GFM_GITHUB_TOKEN' ) && ! empty( TS_GFM_GITHUB_TOKEN ) ) {
		return TS_GFM_GITHUB_TOKEN;
	}

	// 2. 設定画面に保存された値があればそれを使う
	$option_token = get_option( 'ts_gfm_github_token', '' );
	if ( ! empty( $option_token ) ) {
		return $option_token;
	}

	// 3. なにもなければ空文字（認証なし）
	return '';
}

/**
 * Clear all GFM cache
 */
function ts_gfm_clear_all_cache() {
	global $wpdb;

	// ts_gfm_で始まるすべてのトランジェントを削除
	$wpdb->query(
		"DELETE FROM {$wpdb->options} 
		WHERE option_name LIKE '_transient_ts_gfm_%' 
		OR option_name LIKE '_transient_timeout_ts_gfm_%'"
	);

	// オブジェクトキャッシュもクリア
	wp_cache_flush();
}