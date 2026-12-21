=== Delta-QA Safe Updates ===
Contributors: deltaqa
Tags: updates, maintenance, woocommerce, visual regression, testing
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Update WordPress, plugins and themes without fear: Delta-QA checks your pages after each update and shows you exactly what changed.

== Description ==

A plugin update breaks the « Add to cart » button. You learn it three days later, from a customer. With Delta-QA, you know it within minutes of the update, before your visitors do.

After each update of WordPress, of a plugin or of the theme, Delta-QA checks the pages of your site and shows you exactly what changed. You decide: an evolution you wanted, or a regression to fix.

* **Connect in one window**: you sign in, or you create your account. No key to copy.
* **One page of each type** is proposed at once: the home page, a post, a page, a product, a category, the shop and the cart with WooCommerce. You add and remove pages in Delta-QA.
* **You choose which updates launch a verification**: WordPress itself, plugins, the theme. All three are ticked at first. « Verify now » is always there.
* **Updates made by WordPress on its own, at night, are checked too**: when a page changed, the people of your workspace get an email with the link.
* **A notice in the admin** says when a page changed, with a « 1 » on the menu, until you judge it.
* **Nothing slows your admin**: the plugin takes no photo; it sends one call, in the background.

= For agencies =

All your sites on one screen in Delta-QA, the ones that changed first. Each site is checked after its own updates, even those made by WordPress alone.

= External service =

This plugin talks to Delta-QA, a service of Delta-QA ([delta-qa.com](https://delta-qa.com?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=readme)), at `https://app.delta-qa.com`:

* when you choose « Connect to Delta-QA », your browser opens a window of Delta-QA where you sign in and link the site; the plugin registers the site as an application of Delta-QA (the name of the site and the address of its admin page) and receives an access token;
* once the site is linked, the plugin sends Delta-QA the address of the site, its name, the version of WordPress, its language and its time zone, and the address of one published page of each type (post, page, product, category…), with the name of its type; Delta-QA then visits these public pages;
* the page of the plugin reads from Delta-QA the state of the verifications of the site and the latest photo of its home page: the server of the site reads it, the access token never reaches your browser;
* while a person who manages the site uses its admin, the server of the site reads from Delta-QA, at most every two minutes and in the background (WP-Cron), whether the latest verification waits for a judgement;
* when you delete the plugin, it withdraws its access at Delta-QA, then deletes its settings.

Nothing is sent before you choose « Connect to Delta-QA ». Terms of service: [delta-qa.com/terms](https://delta-qa.com/terms?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=terms) — privacy policy: [delta-qa.com/privacy](https://delta-qa.com/privacy?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=privacy)

An On-Premise installation of Delta-QA names its own address in `wp-config.php`:

`define( 'DELTA_QA_APP_URL', 'https://delta-qa.example.com' );`

== Installation ==

1. Install and activate the plugin.
2. Open « Delta-QA » in the menu of the admin and choose « Connect to Delta-QA ».

The admin of the site must be served in https: Delta-QA sends the connection window back only to an https address.

== Frequently Asked Questions ==

= Where is the access token kept? =

In the database of the site, sealed with a key drawn from the secret keys of `wp-config.php`. It is never shown nor logged. You withdraw it from Delta-QA at any time; deleting the plugin withdraws it too. When Delta-QA cannot be reached at that moment, the plugin is deleted all the same and says it in the PHP error log: withdraw the access in Delta-QA.

= My time zone is an offset, like UTC+5:30 =

Delta-QA names a time zone by its place. Most offsets have one; a few that no place keeps all year (UTC+10:30, for example) are refused: choose a city in Settings > General, then connect again.

== Screenshots ==

1. Before the site is linked: one button, « Connect to Delta-QA ».
2. The site linked: the latest photo of the home page, and the updates that launch a verification.
3. A page changed after an update: a notice in the admin, and a « 1 » on the black bar and on the menu.
4. The three boxes that say which updates launch a verification, and « Verify now ».

== Changelog ==

= 0.1.0 =
* Connect the site to Delta-QA in one window; one page of each type is proposed, and their first photos follow.
* The page of the plugin shows the latest photo of the home page.
* A notice in the admin, and a « 1 » on the black bar and on the menu, while the latest verification waits for a judgement.
* Deleting the plugin withdraws its access at Delta-QA.
