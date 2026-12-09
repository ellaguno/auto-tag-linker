=== Auto Tag Linker ===
Contributors: ellaguno
Tags: tags, internal links, auto link, seo, linking
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.0
Stable tag: 1.5.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically links words in your posts to their tag archives, or to the URLs you choose, without touching your saved content.

== Description ==

Auto Tag Linker turns words in your posts into links when they match one of your WordPress tags or a word from your own list. Links are added when the post is displayed: your saved content is never modified, so you can change the settings or deactivate the plugin at any time.

Features:

* Link words to their tag archive automatically.
* Custom word list: link any word to a URL of your choice (or to a site search when no URL is given).
* Limit how many times the same word or tag is linked in each post.
* Blacklist of words that must never be linked.
* Choose the post types where linking is active, and turn it off for individual posts.
* Link appearance options (underline, color and bold), and optional opening in a new window.
* Works with accented and non-Latin words (Spanish, French, Portuguese…).
* Safe with your HTML: text inside existing links, code blocks, scripts and styles is never changed, and links are never nested.

The interface is in English and includes Spanish translations (Spain and Mexico).

== Installation ==

1. Upload the `auto-tag-linker` folder to `/wp-content/plugins/`, or install the plugin from the Plugins screen.
2. Activate the plugin.
3. Go to Settings → Auto Tag Linker to choose the link sources, post types and limits.

== Frequently Asked Questions ==

= Does it change my posts? =

No. Links are added on the fly when the post is shown, so the content stored in the database stays the same.

= Is matching case-sensitive? =

Yes. A tag or custom word is linked only where it appears with the same capitalization.

= Can I customize the link style? =

Yes. In the settings you can choose when links are underlined, their color (same as the text, the theme's link color or a color of your choice) and bold. Generated links use the `auto-tag-link` class, so you can also style them from Appearance → Customize → Additional CSS or the Site Editor.

= Can I prevent specific words from becoming links? =

Yes, add them to the blacklist in the settings, one per line. You can also disable linking for a single post from the "Auto Tag Linker" box in the editor.

= Does it slow down my site with many tags? =

The tag list is cached and only the tags that actually appear in each post are processed.

== Screenshots ==

1. Plugin settings page.
2. Example of auto-generated links.
3. Custom word list configuration.
4. Disabling auto-linking for a single post.

== Changelog ==

= 1.5.1 =
* The free-form "Custom CSS" setting was replaced by link appearance options (underline, color and bold). The plugin generates the CSS itself and only for its own links. For further styling, use the Additional CSS tool included in WordPress.

= 1.5.0 =
* Rewritten linking engine: the "Maximum links per word/tag" limit now applies to the whole post (it was applied per paragraph).
* Fixed: a tag could be linked inside the URL of a link created from the custom word list, producing broken HTML.
* Fixed: words starting or ending with accented letters (for example "Ética") were not linked.
* Text inside code, preformatted blocks, scripts, styles and HTML entities is no longer linked.
* Longer tags are matched first, so "Artificial Intelligence" is preferred over "Intelligence".
* Faster: the tag list is cached and only tags present in the post are checked.
* Settings are sanitized when saved; custom CSS is loaded as an inline stylesheet and no longer breaks selectors such as `>`.
* The per-post box only appears on the enabled post types.
* Uninstall removes only the plugin's own data (it no longer flushes the whole object cache).

= 1.4 =
* Added custom word list feature.
* Added blacklist functionality.
* Improved HTML processing.

== Upgrade Notice ==

= 1.5.1 =
"Custom CSS" was replaced by link appearance options. If you used custom CSS, move it to Appearance → Customize → Additional CSS.

= 1.5.0 =
More reliable linking: per-post link limit, no broken links inside URLs, support for accented words and a faster tag lookup.
