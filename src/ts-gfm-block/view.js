/**
 * Use this file for JavaScript code that you want to run in the front-end
 * on posts/pages that contain this block.
 *
 */

document.addEventListener("DOMContentLoaded", function() {
	// 基本言語を先に読み込む
	function loadBasicLanguages() {
		// markup, clike, css を先に読み込み
		const basicLanguages = ['markup', 'clike', 'css'];
		let loadedCount = 0;
		
		basicLanguages.forEach(lang => {
			// スクリプトがすでに存在するかチェック
			if (document.querySelector(`script[src*="prism-${lang}"]`)) {
				const script = document.createElement('script');
				script.src = `https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-${lang}.min.js`;
				script.onload = () => {
					loadedCount++;
					if (loadedCount === basicLanguages.length) {
						processCodeBlocks();
					}
				};
				document.head.appendChild(script);
			} else {
				loadedCount++;
				if (loadedCount === basicLanguages.length) {
					processCodeBlocks();
				}
			}
		});
		
		if (basicLanguages.length === 0) {
			processCodeBlocks();
		}
	}
	
	function processCodeBlocks() {
		// Prismに該当する要素を全部取得
		document.querySelectorAll( '.wp-block-tarosky-gfm pre[data-lang]' ).forEach( ( pre ) => {
			const language = pre.getAttribute('data-lang');
			const content = pre.innerHTML;
			
			// 既にcode要素で囲まれている場合はスキップ
			if (pre.querySelector('code')) {
				return;
			}
			
			// preの中身をcode要素で囲む
			pre.innerHTML = `<code class="language-${language}">${content}</code>`;
		} );
		
		// Prism.jsが読み込まれるまで少し待つ
		function initPrism() {
			if (typeof Prism !== "undefined") {
				console.log("Prism.js found, highlighting code blocks");
				Prism.highlightAll();
			} else {
				console.log("Prism.js not found, retrying in 100ms");
				setTimeout(initPrism, 100);
			}
		}

		initPrism();
	}

	loadBasicLanguages();
});
