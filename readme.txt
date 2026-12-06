=== CookieOfficer ===
Contributors: wojciechbed
Tags: cookies, consent, gdpr, rodo, cookie banner
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cookie banner compliant with GDPR, CCPA and other regulations. Google Consent Mode v2 integration. Free plan available.

== Description ==

This is the official WordPress plugin for CookieOfficer, a consent management platform (CMP). It connects your WordPress site to your CookieOfficer project. You need a CookieOfficer account: there is a free plan for smaller sites, and paid plans can be tested free for 14 days.

The plugin adds the CookieOfficer script at the very top of the head section on every page. The banner, the cookie scan, consent categories, languages and the consent log are managed in the CookieOfficer panel, so you change them there and the site picks them up without clearing the cache.

What the plugin does on your site:

* adds the CookieOfficer cookie banner to every page,
* sets the Google Consent Mode v2 default state before Google tags (you can turn this off; when Consent Mode is enabled in Site Kit by Google, Site Kit sets it instead). In Advanced options you can set denied or granted for each signal and change wait_for_update,
* passes the visitor's choice to the WP Consent API when that plugin is installed, so plugins that read it, such as Site Kit by Google, follow the visitor's decision,
* adds exceptions for the CookieOfficer script in WP Rocket, LiteSpeed Cache, Autoptimize and SiteGround Optimizer, so the banner is not delayed,
* matches the banner language to the page language with WPML or Polylang,
* checks the setup: it loads your home page and tells you if the script is missing, runs after other scripts or was changed by an optimizer,
* gives you the [cookieofficer_declaration] shortcode for the cookie declaration and the [cookieofficer_settings] shortcode or a menu link for "Cookie settings",
* WP-CLI: wp cookieofficer connect, status and disconnect.

What you manage in the CookieOfficer panel: banner look and texts in 71 languages, geo rules, the cookie scan and categories, the consent log with downloadable proof of consent and consent analytics.

== Installation ==

1. Install and activate the plugin.
2. Open CookieOfficer in the admin menu and paste your project ID (format: co-xxxxxxxx)
   or the whole code from the Installation page of the CookieOfficer panel.
3. Done - the banner appears automatically on your site.

== External services ==

This plugin connects to CookieOfficer (https://cookieofficer.pl), a service run by DataWolves. The service is required: without a CookieOfficer project the plugin adds nothing to your site.

* On every page of your site, the visitor's browser loads the CookieOfficer script from https://cdn.cookieofficer.com (the address contains your project ID).
* On every page view, before the visitor decides, the script asks the service for the visitor's country (worked out from the IP address), so the banner can follow the geo rules set in the panel. It also sends a page view record with your project ID, the site host name and the banner language, and sometimes the page path (without the query string). The record contains no visitor identifier.
* When the banner is shown, the script sends a banner display record with your project ID, the site host name and the banner language.
* When the visitor makes a choice in the banner, the decision is sent to the service and stored in the consent log of your project.
* On pages with the [cookieofficer_declaration] shortcode, the visitor's browser also loads https://cdn.cookieofficer.com/declaration.js, which downloads the cookie list of your project from the service.
* Like every web request, the requests above carry technical data such as the IP address and the browser user agent.
* In the WordPress admin, when you save a project ID (also with `wp cookieofficer connect`) and when you run the setup check, the plugin asks https://cdn.cookieofficer.com whether a project with this ID exists. The request contains the project ID and, like every request WordPress makes, your site address and WordPress version.
* The setup check also loads the home page of your own site. That request does not go to the service.

Terms of service: https://cookieofficer.com/terms
Privacy policy: https://cookieofficer.com/privacy-policy

== Frequently Asked Questions ==

= Where do I configure the banner? =

In the CookieOfficer panel (https://app.cookieofficer.com), not in this plugin.

= Does the plugin work on multisite? =

Yes - the site ID is stored per site, so each site in the network can use its own ID.

= How do I show the cookie declaration? =

Add the [cookieofficer_declaration] shortcode to your privacy policy page (in the block editor use the Shortcode block). The cookie table comes from the CookieOfficer scan.

= How do I add a "Cookie settings" link? =

Use the [cookieofficer_settings] shortcode, or [cookieofficer_settings text="Change consent"] for your own text. You can also add a link with the address #cookieofficer-settings in a menu or anywhere in your content.


= Can I connect the site from the command line? =

Yes, with WP-CLI: wp cookieofficer connect co-xxxxxxxx (status and disconnect are also available).

= Does it work with Site Kit by Google? =

Yes. Install the WP Consent API plugin as well. CookieOfficer passes the visitor's
consent to it, and Site Kit updates Google Consent Mode from there.

= Where is the source code? =

Everything in this plugin is human-readable source code: the PHP files and the JavaScript and CSS files in the assets folder. There is no build step and nothing is minified. The banner script itself is part of the CookieOfficer service and is loaded from cdn.cookieofficer.com (see External services).

== Screenshots ==

1. Connecting the plugin to a CookieOfficer project in two steps.
2. Overview: setup status of the CookieOfficer script on the site and shortcodes for the cookie declaration and the cookie settings link.
3. Settings: Google Consent Mode v2 with advanced options for each signal and wait_for_update.
4. The cookie banner on a site. Its look and texts are edited in the CookieOfficer panel.

== Changelog ==

= 1.0.0 =
* First release.
* Connect in two steps: create an account or paste your project ID. You can paste the whole code from the panel; the plugin picks out the ID and checks that the project exists.
* The CookieOfficer script at the top of the head section on every page, with a fallback block for when the service is unreachable.
* Google Consent Mode v2 default state before Google tags. Not added twice when Consent Mode is enabled in Site Kit by Google.
* Advanced options for Consent Mode: denied or granted for each signal and wait_for_update (all denied and 2000 ms by default).
* WP Consent API integration: opt-in consent type and the visitor's choice for each category.
* Cache exclusions for WP Rocket, LiteSpeed Cache, Autoptimize and SiteGround Optimizer.
* Banner language from WPML or Polylang.
* Setup check: the plugin loads your home page and checks that the script is there, runs before other scripts and was not changed by an optimizer.
* [cookieofficer_declaration] shortcode for the cookie declaration and a Cookie settings link ([cookieofficer_settings] shortcode or a link with the address #cookieofficer-settings in a menu or in your content).
* Hiding the banner for logged-in administrators and a debug mode link.
* WP-CLI: wp cookieofficer connect co-xxxxxxxx, status and disconnect.
* English and Polish. The Plus Jakarta Sans and IBM Plex Mono fonts (SIL Open Font License) ship with the plugin, so nothing is loaded from Google Fonts.
