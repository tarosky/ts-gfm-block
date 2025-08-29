=== Tarosky GitHub Flavored Markdown Block ===
Contributors: fumikito
Tags: markdown, github, block, gutenberg, gfm
Requires at least: 6.6
Tested up to: 6.8
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

GitHub Flavored Markdown (GFM) block for the WordPress block editor with syntax highlighting support.

== Description ==

This plugin adds a GitHub Flavored Markdown (GFM) block to your WordPress block editor. It allows you to write markdown content that gets rendered using the GitHub API, ensuring 100% compatibility with GitHub's markdown rendering.

**Features:**

* **GitHub API Integration**: Uses the official GitHub API for accurate markdown rendering
* **Syntax Highlighting**: Powered by Prism.js for beautiful code syntax highlighting
* **Caching System**: Intelligent caching reduces API calls and improves performance
* **Token Management**: Optional GitHub Personal Access Token support for higher rate limits
* **Clean Data**: Stores original markdown in the database, not converted HTML
* **GitHub-style CSS**: Authentic GitHub styling for all markdown elements

**Supported Markdown Features:**

* Headers, paragraphs, and text formatting
* Code blocks with syntax highlighting (40+ languages supported)
* Tables with GitHub-style formatting
* Task lists and regular lists
* Blockquotes and horizontal rules
* Links and images
* And all other GitHub Flavored Markdown features

**Rate Limits:**

Without a token: 60 requests per hour
With GitHub token: 5,000 requests per hour (authenticated)

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/ts-gfm-block` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. (Optional) Go to Settings > GFM Block to configure your GitHub Personal Access Token for higher rate limits.
4. Start using the "GitHub Flavored Markdown" block in the block editor.

== Frequently Asked Questions ==

= Do I need a GitHub account to use this plugin? =

No, the plugin works without authentication, but you'll be limited to 60 API requests per hour. For higher usage, you can optionally configure a GitHub Personal Access Token.

= How do I get a GitHub Personal Access Token? =

1. Go to [GitHub Settings > Personal Access Tokens](https://github.com/settings/tokens)
2. Click "Generate new token (classic)"
3. No scopes are required - just public access
4. Copy the token and paste it in the plugin settings

= What languages are supported for syntax highlighting? =

The plugin supports 40+ programming languages including JavaScript, TypeScript, Python, PHP, Java, C++, Go, Rust, and many more.

= Is the markdown content cached? =

Yes, converted HTML is cached for 24 hours to improve performance and reduce API calls. You can clear the cache from the plugin settings page.

== Screenshots ==

1. The GitHub Flavored Markdown block in the editor
2. Plugin settings page with token configuration
3. Example of rendered markdown with syntax highlighting
4. Cache management interface

== Changelog ==

= 1.0.0 =
* Initial release
* GitHub API integration for markdown conversion
* Prism.js syntax highlighting support
* WordPress Settings API integration
* Caching system for improved performance
* Complete GitHub-style CSS styling

== Upgrade Notice ==

= 1.0.0 =
Initial release of the GitHub Flavored Markdown Block plugin.