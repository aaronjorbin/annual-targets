=== Annual Targets ===
Contributors: jorbin
Tags: goals, writing, blocks, dashboard widget, progress
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set a yearly goal for posts or words published, and track it on a page with blocks.

== Description ==

Annual Targets is for setting a goal for the year and tracking it in public, such as shipping 100 things in 2027.

A target can count:

* **Total posts**: every post published in the year.
* **Posts in a taxonomy**: posts published in the year with a chosen tag, category or other term. Child terms are included.
* **Words published**: the words in every post published in the year, counted as the editor does. For languages written without spaces between words, WordPress counts characters instead.

Only published posts (the `post` type) count. The year is that of the publish date, in the site's time zone.

Two blocks work on any page or post:

* **Target Progress** shows "42/100 posts for 2027 have been published" and a progress bar.
* **Target Posts** lists the posts that count, up to 500, with its order and dates configurable.

A dashboard widget shows the targets for this year and later, whether each is on pace, and what it will take to reach it: "To hit this goal, you need to publish a post every 3.5 days left this year."

= Source code =

The source code, including the tests, is available at [github.com/aaronjorbin/annual-targets](https://github.com/aaronjorbin/annual-targets). Bug reports and contributions are welcome there.

== Installation ==

1. Install and activate the plugin.
2. Go to **Annual Targets > Add Target**, fill in the fields and publish it. Anyone who can edit pages can do this.
3. Choose **Create landing page**. This makes a draft page with both blocks, ready to edit and publish.

== Frequently Asked Questions ==

= Which posts count towards a target? =

Published posts of the `post` type whose publish date is in the target's year, in the site's time zone. Pages and other post types do not count.

= How are words counted? =

The same way the editor counts them. For languages written without spaces between words, WordPress counts characters instead.

== Changelog ==

= 0.1.1 =
* Fixed a crash on the dashboard when a target had an extremely high goal. Goals are now limited to 1 billion.
* Totals are now cached, and the Target Posts block lists at most 500 posts, so that pages with many posts load faster.
* Comments and pings are now always closed on targets, and the Discussion box is never shown when adding or editing one.
* Targets are never selected by the random redirects in WordPress 7.2.

= 0.1.0 =
* Initial release.
