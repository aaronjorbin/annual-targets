# Annual Targets

A WordPress plugin for setting a goal for the year and tracking it in public, such as shipping 100
things in 2027.

A target can count:

- **Total posts**: every post published in the year.
- **Posts in a taxonomy**: posts published in the year with a chosen tag, category or other term.
  Child terms are included.
- **Words published**: the words in every post published in the year, counted as the editor does.
  For languages written without spaces between words, WordPress counts characters instead.

Only published posts (the `post` type) count. The year is that of the publish date, in the site's
time zone.

## Using it

1. Go to **Annual Targets > Add Target**, fill in the fields and publish it. Anyone who can edit
   pages can do this.
2. Choose **Create landing page**. This makes a draft page with both blocks, ready to edit and publish.

The blocks work on any page or post:

- **Target Progress** shows "42/100 posts for 2027 have been published" and a progress bar.
- **Target Posts** lists the posts that count, up to 500, with its order and dates configurable.

A dashboard widget shows the targets for this year and later, whether each is on pace, and what it
will take to reach it: "To hit this goal, you need to publish a post every 3.5 days left this year."

Requires WordPress 6.9 and PHP 7.4 or later. There is no build step: copy or symlink this directory
into `wp-content/plugins`.

## Development

The tests need PHP 8.3+ with PCOV or Xdebug, Composer, Node.js, `curl` and `unzip`. They run against
a real WordPress using SQLite, which is downloaded to `.cache` the first time, so they need no
database server.

```sh
composer install
npm install
npm test        # Every test, with coverage. Fails below 100%.
composer lint   # WordPress coding standards.
```

`WP_VERSION=6.9 composer test` tests another WordPress release, and `WP_VERSION=nightly` the latest
nightly build. Delete `.cache` to pick up a new latest release or nightly build.

`bin/build-dist.sh` assembles the plugin as it is distributed, without the files that `.distignore`
lists, in `dist/annual-targets` and `dist/annual-targets.zip`.

GitHub Actions runs the tests, the coding standards and
[Plugin Check](https://wordpress.org/plugins/plugin-check/) on every pull request and push to `main`.
Publishing a GitHub release attaches the zip to it. The tag must be the version of the plugin.

PHPUnit is on 12.5, not the latest, because newer major versions need a newer PHP than the 8.3 this
was developed with.
