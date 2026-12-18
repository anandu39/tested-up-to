=== Tested Up To ===
Contributors: ananduravi
Tags: wp-cli, cli, plugins, compatibility, maintenance
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A WP-CLI command that checks active plugins' declared "Tested up to" versions against an upcoming WordPress release.

== Description ==

Tested Up To helps WordPress developers, agencies, and site owners review plugin compatibility declarations before updating WordPress core.

Run one WP-CLI command to inspect active plugins and see which plugins declare that they have been tested with the target WordPress version.

The report includes each plugin's name, installed version, declared "Tested up to" version, and a status:

* OK - The plugin declares a tested version equal to or newer than the target.
* Untested - The plugin is one WordPress release behind the target.
* At risk - The plugin is two or more releases behind, or is one release behind and has not been updated for at least two years (when update-date information is available).
* Unknown - No usable tested version is available, or the release distance cannot be determined.

The command can optionally refresh plugin update information, include must-use plugins, filter results, select report fields, and output JSON, CSV, or YAML for automation.

Important: "Tested up to" is a compatibility declaration supplied by the plugin author. It is not proof that a plugin is compatible or incompatible with a particular WordPress release. This plugin does not execute compatibility tests.

== Features ==

* Scans active plugins.
* Includes network-activated plugins on multisite installations.
* Optionally includes must-use (MU) plugins.
* Reads the "Tested up to" header from a plugin's local readme.txt (first 8 KB).
* Falls back to the tested version stored in WordPress plugin update data.
* Compares major.minor WordPress versions using release positions.
* Supports status filtering and custom output fields.
* Supports table, JSON, CSV, and YAML output.
* Can refresh plugin update data before reporting.
* Supports CI workflows with --fail-on.

== Requirements ==

* WordPress 6.0 or later.
* PHP 7.4 or later.
* WP-CLI.

== Installation ==

1. Upload the tested-up-to directory to the /wp-content/plugins/ directory, or install the plugin through the WordPress Plugins screen when it is available in the WordPress.org directory.
2. Activate Tested Up To.
3. Make sure WP-CLI is installed and available for the WordPress installation.
4. Run wp help tested-up-to to view the command help.

The plugin registers a WP-CLI command. It does not add a dashboard screen.

== Usage ==

Check active plugins against the automatically detected target:

    wp tested-up-to check

Check against an explicit WordPress version:

    wp tested-up-to check --target=7.2

Refresh plugin update information before checking:

    wp tested-up-to check --check-updates

Show only plugins with a particular status:

    wp tested-up-to check --status=at-risk

Include must-use plugins:

    wp tested-up-to check --include-mu

Choose report fields:

    wp tested-up-to check --fields=plugin,version,tested_up_to,status,source

Output JSON:

    wp tested-up-to check --format=json

Output CSV:

    wp tested-up-to check --format=csv

Output YAML:

    wp tested-up-to check --format=yaml

Fail a CI check when plugins with a selected status are found:

    wp tested-up-to check --fail-on=at-risk

Combine options:

    wp tested-up-to check --target=7.2 --check-updates --status=untested --format=json

== Command Options ==

wp tested-up-to check [--target=<version>] [--check-updates] [--status=<status>] [--fields=<fields>] [--format=<format>] [--fail-on=<status>] [--include-mu]

* --target=<version> - Target WordPress version. When omitted, the command attempts to discover a beta or release-candidate version and otherwise falls back to the next major.minor version after the installed WordPress core version.
* --check-updates - Refresh plugin update information before generating the report. Adds the update field to the default report.
* --status=<status> - Filter the report to ok, untested, at-risk, or unknown.
* --fields=<fields> - Comma-separated fields. Available fields: plugin, slug, version, tested_up_to, status, source, update.
* --format=<format> - Output format: table (default), json, csv, or yaml.
* --fail-on=<status> - Return a non-zero WP-CLI exit status when at least one reported plugin has the selected status.
* --include-mu - Include must-use plugins in the report.

== Status Details ==

* ok: The declared tested version is equal to or newer than the target.
* untested: The declared tested version is exactly one release behind the target.
* at-risk: The declared tested version is at least two releases behind, or it is one release behind and the plugin's last-updated date is at least two years old when that date is available.
* unknown: The tested version is missing or invalid, or the release distance cannot be calculated from the available release sequence.

Release distance is based on the position of releases in the ordered major.minor sequence. For example, 6.9 to 7.0 is one release, not a difference of minor-version numbers.

== Data Sources ==

The command checks sources in this order:

1. The plugin's local readme.txt, limited to the first 8 KB.
2. The tested value already stored in WordPress's plugin update transient.
3. If neither source provides a usable value, the result is unknown.

The Checker does not scrape plugin pages or make network requests. The optional --check-updates flag asks WordPress to refresh plugin update information before the stored update data is read. Automatic target detection may contact the WordPress.org core version-check service to look for a beta or release-candidate offer.

== Multisite ==

On multisite installations, network-activated plugins are included along with plugins active on the current site. Must-use plugins are excluded unless --include-mu is supplied.

== Frequently Asked Questions ==

= Does an "OK" status guarantee compatibility? =

No. The status only indicates that the plugin author has declared a tested version equal to or newer than the selected target. It does not run tests or guarantee compatibility.

= Why is a plugin marked "Unknown"? =

The plugin may not have a readable Tested up to header in its local readme, and WordPress may not have a usable tested value stored in its plugin update data.

= Does the command update plugins? =

No. --check-updates refreshes WordPress's plugin update information and reports available updates. It does not install or update plugins.

= Does it scan inactive plugins? =

No. The command scans active plugins, including network-activated plugins on multisite. Must-use plugins can be included with --include-mu.

= Does it make compatibility tests? =

No. It reads compatibility declarations and classifies how far behind those declarations are.

== Changelog ==

= 1.0.0 =

* Initial release.
* Added the wp tested-up-to check command.
* Added active and network-activated plugin scanning.
* Added optional must-use plugin scanning.
* Added readme and stored update-transient tested-version sources.
* Added status classification, report formats, filtering, and CI failure option.
