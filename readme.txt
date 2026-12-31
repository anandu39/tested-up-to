=== Tested Up To ===
Contributors: ananduravi
Tags: compatibility, plugins, wp-cli, updates, maintenance
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find out which active plugins have not been tested with the next WordPress release, before you update. Works in the admin and with WP-CLI.

== Description ==

Tested Up To helps site owners, developers and agencies review plugin compatibility declarations before updating WordPress core.

It reads the "Tested up to" version that each active plugin declares, compares it with the WordPress release you are preparing for, and shows a status for every plugin. You can use it in two ways:

* **Admin screen:** go to Tools > Tested Up To, press "Scan now", and read the results in a sortable, searchable table. Every plugin comes with a plain-words explanation and a suggested next step.
* **WP-CLI:** run `wp tested-up-to check` for a report in table, JSON, CSV or YAML form, including a CI-friendly exit status.

Each plugin gets one of four statuses:

* **OK:** the plugin declares a tested version equal to or newer than the target.
* **Untested:** the plugin is one WordPress release behind the target.
* **At risk:** the plugin is two or more releases behind, or one release behind and has not been updated for at least two years (when the update date is available).
* **Unknown:** no usable tested version is available, or the release distance cannot be worked out.

Important: "Tested up to" is a compatibility declaration written by the plugin author. It is not proof that a plugin works, or does not work, with a particular WordPress release. This plugin does not run compatibility tests.

= Updating plugins from the admin screen =

When a plugin has an update available, the admin screen can run that update for you, but only when the update looks low risk. An update is offered on the screen only when all of these are true:

* the new version says it was tested with the WordPress version you are checking against, or a newer one;
* WordPress has a download for it, and it fits your WordPress and PHP versions;
* it does not change the plugin's major version (for example 1.x to 2.x);
* it is a regular plugin, not a must-use or network-activated plugin, and not Tested Up To itself.

For every other update, the screen explains why and links to the Plugins page, where you can update it in the usual way.

Updates started from the screen are always done by WordPress's own plugin updater, one plugin at a time. There is no bulk update and no automatic update. Before an update starts, you must confirm that you have a recent backup. While it runs, the screen locks and asks you not to refresh or change anything, and only one update can run at a time. The person must have permission to update plugins, and file changes must be allowed on the site.

= What you get =

* **Plain-words results.** "Why?" explains each status, and "What to do next" suggests a step, with a link to the plugin's support page on WordPress.org when it is hosted there.
* **Update news.** A panel shows what the next WordPress release means for your site and which plugin updates are waiting.
* **Copy report and CSV download.** Share a scan with a client or a teammate. Spreadsheet formulas in plugin names are made safe in the CSV.
* **Site Health check.** A "Plugins tested with the next WordPress release" test appears under Tools > Site Health.
* **A "What's new" panel** after the plugin is updated, and a short, dismissible review request on the plugin's own screen. Both can be closed for good.
* **Command line sorting.** Sort the CLI report with `--orderby` and `--order`.

= Features =

* Scans active plugins, including network-activated plugins on multisite.
* Optionally includes must-use (MU) plugins.
* Reads the "Tested up to" header from each plugin's local readme.txt (first 8 KB).
* Falls back to the tested version stored in WordPress's plugin update data.
* Works out the target release automatically (a released update, a beta or release candidate, or the next release), or lets you choose one.
* Compares releases by their position in the release sequence, so 6.9 to 7.0 counts as one release.
* Filters by status, sorts, and chooses report fields on the command line.
* Can refresh plugin update information before reporting, and shows available plugin updates.
* Supports CI workflows with `--fail-on`.

= Requirements =

* WordPress 6.6 or later.
* PHP 7.4 or later.
* WP-CLI, only if you want to use the command line.

== Installation ==

1. Upload the `tested-up-to` folder to the `/wp-content/plugins/` directory, or install the plugin from the Plugins screen.
2. Activate Tested Up To.
3. Go to Tools > Tested Up To to use the admin screen, or run `wp help tested-up-to` to see the command line help.

== Usage ==

= Admin screen =

1. Go to Tools > Tested Up To.
2. Choose the WordPress version to check against. "Automatic" is the default and works it out for you. "Other version..." lets you type one, such as 7.3.
3. Press "Scan now".
4. Use the status filter, the search box and the column headings to explore the results. Press "Why?" on a row for a plain-words reason.

= WP-CLI =

Check active plugins against the automatically detected target:

    wp tested-up-to check

Check against a specific WordPress version:

    wp tested-up-to check --target=7.2

Refresh plugin update information before checking:

    wp tested-up-to check --check-updates

Sort the report (by plugin, slug, version, tested_up_to, status or scope; ascending or descending):

    wp tested-up-to check --orderby=tested_up_to --order=desc

Show only plugins with a particular status:

    wp tested-up-to check --status=at-risk

Include must-use plugins:

    wp tested-up-to check --include-mu

Choose report fields:

    wp tested-up-to check --fields=plugin,version,tested_up_to,status,source

Output JSON, CSV or YAML:

    wp tested-up-to check --format=json

Fail a CI check when plugins with a chosen status are found:

    wp tested-up-to check --fail-on=at-risk

Command syntax:

    wp tested-up-to check [--target=<version>] [--check-updates] [--status=<status>] [--orderby=<field>] [--order=<order>] [--fields=<fields>] [--format=<format>] [--fail-on=<status>] [--include-mu]

* `--target=<version>`: the WordPress version to check against. When omitted, the command looks for a beta or release candidate, and otherwise uses the next major.minor version after your installed one.
* `--check-updates`: refresh plugin update information first. Adds the update field to the default report.
* `--status=<status>`: show only ok, untested, at-risk or unknown.
* `--orderby=<field>`: sort by plugin, slug, version, tested_up_to, status or scope. The default is status, with the most serious first.
* `--order=<order>`: asc (default) or desc.
* `--fields=<fields>`: comma-separated fields. Available: plugin, slug, version, tested_up_to, status, source, update, scope.
* `--format=<format>`: table (default), json, csv or yaml.
* `--fail-on=<status>`: exit with a non-zero status when at least one reported plugin has that status.
* `--include-mu`: include must-use plugins.

== Data Sources ==

The plugin checks these sources in order:

1. The plugin's local readme.txt, limited to the first 8 KB.
2. The tested value already stored in WordPress's plugin update data.
3. If neither gives a usable value, the result is "unknown".

The checker does not scrape plugin pages. Release distance is measured by position in the ordered major.minor release sequence.

== External services ==

This plugin can contact the WordPress.org API to find out which WordPress versions exist. It does this to work out the target release and to measure how many releases a plugin is behind.

* **Core version check** (`https://api.wordpress.org/core/version-check/1.7/`): used to look for a beta or release candidate of the next WordPress release. It sends the WordPress version installed on your site. The result is cached for 12 hours.
* **Core stable check** (`https://api.wordpress.org/core/stable-check/1.0/`): used to get the list of WordPress releases. It sends no data about your site. The result is cached for a week.

These requests happen when a scan runs and the cached result has expired. The plugin sends its own name as the user agent and does not send your site address. As with any web request, the WordPress.org servers can see the IP address of your server.

Both services are provided by WordPress.org: [Privacy policy](https://wordpress.org/about/privacy/) and [Terms of use](https://wordpress.org/about/).

The optional "refresh plugin update data" setting and the `--check-updates` flag use WordPress's own update check, which is part of WordPress core and not of this plugin.

The plugin does not collect, store or send any other data, and it does not track you. The links in "What to do next" and the review request open pages on WordPress.org only when you click them. When you start a plugin update from the admin screen, the download comes from WordPress's own updater, not from this plugin.

== Source code ==

The admin screen is written in JavaScript (React). The files in the `build` folder are compiled from the human-readable source in the `src` folder, which is included in this plugin.

To rebuild them, install Node.js, open a terminal in the plugin folder, and run:

    npm install
    npm run build

The build uses `@wordpress/scripts`.

== Frequently Asked Questions ==

= Does an "OK" status guarantee compatibility? =

No. It only means the plugin's author declared a tested version equal to or newer than the target. This plugin does not run tests.

= Why is a plugin marked "Unknown"? =

The plugin may not have a readable "Tested up to" line in its local readme, and WordPress may not have a usable tested value in its plugin update data.

= Does the plugin update plugins on its own? =

No. Nothing is ever updated automatically. From the admin screen you can start an update yourself, one plugin at a time, after confirming that you have a backup. Only low-risk updates can be started there. Other updates link to the Plugins page. The WP-CLI command never installs or updates anything.

= Why is there no Update button for some plugins? =

The screen shows the reason on the row. Common reasons are that the new version has not been tested with your target WordPress version, it is a major version change, there is no download (a premium plugin may need a license), or the plugin is a must-use or network-activated plugin.

= Who can use the admin screen? =

Anyone who can update plugins (administrators on most sites). On multisite, network-activated plugins are updated from the Network Admin.

= Does it scan inactive plugins? =

No. It scans active plugins, including network-activated plugins on multisite. Must-use plugins can be added with the "Include must-use plugins" option or `--include-mu`.

= Can I change who can open the screen? =

Yes. Use the `wtut_capability` filter to return a different capability.

= Does it delete its data when I remove it? =

Yes. Deleting the plugin removes its saved scan, locks, cached release information, and the saved state of the review request and "What's new" panel. Deactivating it does not.

= Is there a paid version? =

Not at the moment. Everything in this plugin is free and nothing is locked. A separate add-on with extra features, such as scheduled scans and alerts, may be offered later. It would be a different plugin.

= Can I hide the review request? =

Yes. Choose "Never" on the banner and it will not come back. "Skip" hides it for a week and "No" for about three months.

= Can other plugins add to the report? =

Yes. Developers can use the `wtut_report` filter and the `wtut_scan_completed` action.

== Changelog ==

= 1.0.0 =

* Initial release.
* Added the Tools > Tested Up To admin screen with scanning, filtering, searching and sorting.
* Added updating of low-risk plugin updates from the admin screen, one plugin at a time, with a backup confirmation.
* Added the `wp tested-up-to check` command with table, JSON, CSV and YAML output, status filtering, field selection and `--fail-on`.
* Added active, network-activated and optional must-use plugin scanning.
* Added readme and stored update data as sources of the tested version.
* Added automatic detection of the target WordPress release.
* Added plain-words explanations, "What to do next" steps and an update news panel.
* Added Copy report and CSV download.
* Added a Site Health test.
* Added `--orderby` and `--order` to the command.
* Added a "What's new" panel and a dismissible review request.

== Upgrade Notice ==

= 1.0.0 =
First release.