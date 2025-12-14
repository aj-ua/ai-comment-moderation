=== AI Comment Moderation ===
Contributors: YourName
Tags: AI, moderation, comments, OpenAI, classification
Requires at least: 6.0
Tested up to: 6.4
Stable tag: 0.1.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

== Description ==

AI Comment Moderation is a lightweight WordPress plugin that uses OpenAI's API
to automatically classify comments as spam, question, or legit. It helps
website administrators quickly moderate both new and existing comments
while keeping API token costs minimal.

Key features:
* Low-cost AI classification of comments
* Automatic moderation decisions based on classification
* Recheck existing comments via a single button
* Admin-only settings and secure API key storage
* Cache results to minimize API calls
* Simple display of classification in the admin comments list

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **Settings → AI Comment Moderation** to enter your OpenAI API key.
4. Optionally, use the **Recheck Existing Comments** button to classify
   unprocessed comments.

== Frequently Asked Questions ==

= Does this plugin automatically delete comments? =
No. Comments classified as spam are marked as spam. Legit and question
labels are approved or held for moderation. Human oversight remains.

= Can I use this plugin without an API key? =
No. The OpenAI API key is required to perform classification.

= Is there a limit to how many comments are rechecked at once? =
Yes. The recheck process handles a limited number of unprocessed comments per
click to avoid performance issues.

== Screenshots ==

1. Settings page with API key and Recheck Existing Comments button
2. Admin comments list showing AI labels

== Changelog ==

= 0.1.0 =
* Initial release
* New comment classification
* Recheck existing comments
* Admin column for AI labels

== Upgrade Notice ==

None.

== License ==

GPLv2 or later
