# GFMブロック Development.md

> 目的：AIや開発者が **GFM (GitHub Flavored Markdown)** で本文を入力し、**保存時にHTMLへ確定変換**、**表示時は保存済みHTMLを出す**。将来的にエディタ側でのカラーリングとプレビューも提供する。

---

## 0. ゴール & 非ゴール

* ゴール
	* ブロックエディタに **textarea 型のカスタムブロック** `tarosky/gfm` を追加。
	* 投稿保存時に **GitHub Markdown API（GFM）** でHTMLへ変換し、ブロック属性に保持。
	* 表示（フロント/プレビュー）では **保存済みHTML** を `render_callback` で返す。
	* Raw Markdown を **常に属性に保持** し、再編集可能にする（ソース・オブ・トゥルース）。
* 非ゴール
	* ブロック→コアブロック変換（表やコードブロックの分解）は行わない。
	* エディタ内ライブプレビュー、カラーリングは **将来的な拡張** とする（v1ではオフ）。

---

## 1. アーキテクチャ概要

```
Editor(Gutenberg)
  └─ tarosky/gfm (textarea)
       └─ attributes.id(ブロックが生成されたときに割り当てられる)

Save(REST API 経由)
  └─ rest_pre_insert_post フィルタで post_content を parse_blocks
       └─ tarosky/gfm を走査 → GitHub Markdown API でHTML生成
            └─ ts_fgm_cace_[attributes.id] でパース結果をpost_metaに保存

Render(表示)
  └─ register_block_type( render_callback )
       └─ blockのidを使ってpost_metaを取得する
```

---

## 2. データモデル

* ブロック属性（`block.json`）
	* `id: string` …… ブロックの作成時に割り出されるユニークID

> 複数GFMブロックが同一投稿に存在しても、**各ブロックが自己完結**（IDごとにレンダリング結果を保持する）するため。

---

## 3. GitHub Markdown API 連携

* エンドポイント: `POST https://api.github.com/markdown`
* Body:

  ```json
  { "text": "<markdown>", "mode": "gfm" }
  ```
* 認証: `Authorization: Bearer <GITHUB_TOKEN>`（クラシックPATのrepo権限不要。`read:org`等も不要。レート緩和目的）
* レート/可用性対策:
	* 変換は **保存時のみ** 実行（表示時は未実行）。
	* レスポンス失敗時はrawデータのマークダウンとして表示

### 3.1 セキュアなトークン管理

* `Settings → Writing → GFM` のような管理画面にトークン入力欄を作成。
* `update_option('hametuha_gfm_token', $masked_or_encrypted)` で保存。（DBには平文で入るため**権限チェック/非表示**を徹底）
* 管理画面では最後の4桁のみ表示、再入力で更新。
* REST経由では **絶対に返さない**。

---

## 4. ブロック実装（最小）

### 4.1 block.json（例）

```json
{
	"apiVersion": 2,
	"name": "taroksy/gfm",
	"title": "GFM",
	"category": "text",
	"icon": "editor-code",
	"attributes": {
		"id": {
			"type": "string",
			"default": "",
			"source": "attribute",
			"selector": ""
		}
	},
	"supports": {
		"html": false
	}
}
```

### 4.2 editor（最小：textarea）

```js
import { registerBlockType } from '@wordpress/blocks';
import { TextareaControl, PanelBody, SelectControl } from '@wordpress/components';
import { InspectorControls } from '@wordpress/block-editor';

registerBlockType('taroksy/gfm', {
  edit: ({ attributes, setAttributes }) => (
    <>
      <InspectorControls>
        <PanelBody title="Renderer">
          <SelectControl
            label="Engine"
            value={attributes.engine}
            options={[
              { label: 'GitHub API (GFM)', value: 'github-api' },
              { label: 'CommonMark (local)', value: 'commonmark@2' },
            ]}
            onChange={(v)=> setAttributes({ engine: v })}
          />
        </PanelBody>
      </InspectorControls>
      <TextareaControl
        label="Markdown (GFM)"
        help="保存時にGFM→HTMLへ確定変換されます"
        value={attributes.markdown}
        onChange={(v)=> setAttributes({ markdown: v })}
        rows={16}
      />
    </>
  ),
  save: () => null // 動的ブロック
});
```

### 4.3 PHP登録（render\_callback）

```php
register_block_type( __DIR__ . '/build', [
  'render_callback' => function( $attrs ) {
    $html = isset($attrs['rendered_html']) ? (string)$attrs['rendered_html'] : '';
    return $html; // 保存済みHTMLをそのまま出す
  }
]);
```

---

## 5. 保存時フック（GFM API で確定変換）

* タイミング: `rest_pre_insert_post`（ブロックJSONに反映される前に加工）
* 手順:

	1. `$prepared['post_content']` を `parse_blocks()`
	2. `taroksy/gfm` を列挙
	3. `attrs.markdown` のSHA256が直近と同じならスキップ
	4. 変換: GitHub API（失敗時はCommonMark）
	5. サニタイズ（`wp_kses_post`）
	6. `attrs.rendered_html / md_sha256 / rendered_at` を更新
	7. `serialize_blocks()` で戻す

### 5.1 概念コード

```php
add_filter('rest_pre_insert_post', function($prepared, $request, $creating){
    if ( empty($prepared['post_content']) ) return $prepared;
    $blocks = parse_blocks( $prepared['post_content'] );
    $updated = [];
    foreach ($blocks as $b) {
        if (($b['blockName'] ?? '') !== 'taroksy/gfm') { $updated[] = $b; continue; }
        $attrs = $b['attrs'] ?? [];
        $md = (string)($attrs['markdown'] ?? '');
        $hash = hash('sha256', $md);
        if (($attrs['md_sha256'] ?? '') === $hash && !empty($attrs['rendered_html'])) {
            $updated[] = $b; // 変更なし
            continue;
        }
        $engine = $attrs['engine'] ?? 'github-api';
        $html = hametuha_gfm_render($md, $engine);
        $b['attrs']['rendered_html'] = wp_kses_post($html);
        $b['attrs']['md_sha256'] = $hash;
        $b['attrs']['rendered_at'] = gmdate('c');
        $updated[] = $b;
    }
    $prepared['post_content'] = serialize_blocks($updated);
    return $prepared;
}, 10, 3);

function hametuha_gfm_render( string $md, string $engine ): string {
    if ($engine === 'github-api') {
        $token = get_option('hametuha_gfm_token');
        if ($token) {
            $body = wp_json_encode(['text'=>$md, 'mode'=>'gfm']);
            $resp = wp_remote_post('https://api.github.com/markdown', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                    'User-Agent'    => 'hametuha-gfm-block'
                ],
                'body' => $body,
                'timeout' => 10,
            ]);
            if (!is_wp_error($resp) && wp_remote_retrieve_response_code($resp) === 200) {
                return (string) wp_remote_retrieve_body($resp);
            }
        }
        // フォールバック
        $engine = 'commonmark@2';
    }
    // ローカル CommonMark + GFM
    if (!class_exists('League\\CommonMark\\MarkdownConverter')) return esc_html($md);
    $env = new League\\CommonMark\\Environment\\Environment(['html_input'=>'allow','allow_unsafe_links'=>false]);
    $env->addExtension(new League\\CommonMark\\Extension\\CommonMark\\CommonMarkCoreExtension());
    $env->addExtension(new League\\CommonMark\\Extension\\GithubFlavoredMarkdownExtension\\GithubFlavoredMarkdownExtension());
    $converter = new League\\CommonMark\\MarkdownConverter($env);
    $html = (string) $converter->convert($md);
    // オプショナル後処理（表ラップなど）
    $html = preg_replace('/<table>/', '<figure class="wp-block-table"><table>', $html);
    $html = preg_replace('/<\\/table>/', '</table></figure>', $html);
    return $html;
}
```

> 注：`League\\CommonMark` は Composer 依存。`composer require league/commonmark:^2` をプラグインに同梱。

---

## 6. セキュリティ & 品質

* **サニタイズ**：`wp_kses_post` で保存済みHTMLを制限。
* **リンク安全性**：CommonMark設定の `allow_unsafe_links=false`。GitHub APIは既に適切に処理。
* **レート制限**：保存時のみ変換。大量一括時はAction Schedulerなどでバッチ化。
* **監査**：`rendered_at` / `engine` / `md_sha256` を属性に残し、差分検出と再変換抑制。

---

## 7. エディタ拡張（将来）

* **カラーリング（GFMシンタックス）**

	* 代替1：`<textarea>` を CodeMirror6 に差し替え（`@codemirror/state`, `@codemirror/view`, `@codemirror/language`）。
	* 代替2：Monaco Editor を埋め込み（ビルドサイズ増）。
	* 初期は **等幅フォント + 行番号風CSS** の軽量実装で開始。
* **プレビュー（将来）**

	* `gfm/v1/preview` エンドポイント（サーバ側で変換）→ エディタ側で100msデバウンスしてHTMLを表示。
	* トークンはサーバ側のみ保持（クライアントへ露出しない）。

---

## 8. 設定画面（管理）

* メニュー: `設定 → 投稿 → GFM`（またはプラグインの独自ページ）。
* 項目

	* GitHub Token（保存時にマスク表示/再入力で更新）
	* 既定のレンダラ（`github-api` / `commonmark@2`）
	* 表ラップやコードハイライトの有無（Prism.js 等との整合）
* 機能

	* 一括再変換ボタン（内部で WP-CLI `gfm render-all` を叩くか、Action Schedulerで非同期）

---

## 9. テスト方針

* ユニット
	* `hametuha_gfm_render()`：GFMの代表パターン（表、打消し、タスクリスト、フェンスコード、リンク自動化）。
* E2E（Playwright）
	* ブロック挿入→Markdown入力→保存→再オープンで Raw が保持されているか。
	* 表示で保存済みHTMLが出ているか（動的変換が走っていないこと）。

---

## 10. リリース計画

* v1.0.0
	* textarea ブロック + 保存時変換 + 表示は保存済みHTML
	* GitHub API + CommonMark フォールバック
	* 設定画面でトークン保存
* v1.1.x
	* エディタカラーリング（CodeMirror）
	* シンプルプレビュー（サーバ変換）
* v1.2.x
	* 一括再変換（UI/CLI）
	* ハイライト（Prism/Highlight.js）オプション

---

## 11. 既知の課題・検討事項

* GitHub API障害時のユーザー通知（管理画面にアラート）。
* 画像/相対リンクの扱い（将来：アップロード・置換パイプライン）。
* 多数ブロックの同時変換時のタイムアウト（バッチ化）。

---

## 付録：WP-CLI（一括再変換）

```php
if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('gfm render-all', function(){
        $q = new WP_Query([
            'post_type' => 'any',
            'posts_per_page' => -1,
            'post_status' => ['publish','draft','future','pending','private']
        ]);
        foreach ($q->posts as $p) {
            $blocks = parse_blocks($p->post_content);
            $changed = false; $updated = [];
            foreach ($blocks as $b) {
                if (($b['blockName'] ?? '') !== 'taroksy/gfm') { $updated[] = $b; continue; }
                $md = (string)($b['attrs']['markdown'] ?? '');
                $hash = hash('sha256', $md);
                if (($b['attrs']['md_sha256'] ?? '') === $hash && !empty($b['attrs']['rendered_html'])) {
                    $updated[] = $b; continue;
                }
                $b['attrs']['rendered_html'] = wp_kses_post( hametuha_gfm_render($md, $b['attrs']['engine'] ?? 'github-api') );
                $b['attrs']['md_sha256'] = $hash;
                $b['attrs']['rendered_at'] = gmdate('c');
                $updated[] = $b; $changed = true;
            }
            if ($changed) {
                wp_update_post(['ID'=>$p->ID, 'post_content'=> serialize_blocks($updated)]);
                WP_CLI::log("Rendered post #{$p->ID}");
            }
        }
    });
}
```
