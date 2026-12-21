=== Delta-QA Safe Updates ===
Contributors: deltaqa
Tags: visual regression, safe updates, updates, screenshots, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Update without fear: after each WordPress, plugin or theme update, Delta-QA takes screenshots of your main pages and shows you what changed.

== Description ==

A plugin update breaks the "Add to cart" button. You learn it three days later, from a customer. With Delta-QA, you see it soon after the update, on a screenshot of the page before and after.

After each update of WordPress, a plugin or your theme, Delta-QA takes screenshots of the main pages of your site and compares them with the ones taken before. When a page looks different, you review it: an enhancement, or a regression. It is visual regression testing, run for you after each update.

= What stays the same on your site =

* **Your site is not modified.** The plugin changes no content, no theme and no setting of your site: it only keeps its own settings.
* **Your visitors see no slowdown.** The plugin adds nothing to the pages your visitors see, and never calls Delta-QA while a visitor loads a page: its calls run in the background tasks of WordPress.
* **Only your public pages are visited.** Delta-QA opens them like a visitor who is not signed in: no password, no access to your admin, an empty cart, no customer account.
* **No customer or order data is sent.** The plugin sends the address and name of your site, a few facts about it (WordPress version, language, time zone), the addresses of the pages to check, and the name and version of each update.
* **Updates are never undone.** Delta-QA shows you what changed; you decide what to do.
* **Nothing is sent before you choose "Connect to Delta-QA".** Your data is hosted in France, by OVH.
* **Nothing to build.** The plugin picks the pages and tells Delta-QA about each update: you only review what changed.

The plugin speaks English, French, German, Spanish, Brazilian Portuguese, Russian, Simplified Chinese and Arabic.

= How it works =

* **Connect in one window**: sign in, or create your free account. No key to copy.
* **Your main pages are picked for you**: the home page, the latest blog post, a page, a product, a category, and with WooCommerce the shop and the cart. You add or remove pages in Delta-QA.
* **You choose which updates start a check**: WordPress, plugins, theme. All three boxes are ticked at first. "Check now" is always there.
* **Every update counts**: the ones you make in the admin, the ones made with WP-CLI, and the automatic ones WordPress installs on its own while nobody is in the admin. When a page changed after one of them, you and the people you invited to Delta-QA get an email that names the update.
* **A notice in the admin** names the update after which a page changed, with a "1" on the Delta-QA menu and in the admin bar, until you review it.
* **Who sees it in the admin**: the notice and the Delta-QA page show to the users who can manage the settings of the site, the administrators. If your client is an administrator of their site, they see them too.

= For agencies =

Install the plugin on each client site and connect it in one window. All your sites then appear on one screen in Delta-QA, the ones waiting for your review at the top. Each site is checked after its own updates, the automatic ones included.

= Pricing =

The plugin is free. Delta-QA, the service behind it, has a free plan with no credit card: try it on your own site or on a client's site.

* **Starter**: free, no credit card — 1 user, up to 15 sites, 5,000 page checks a month.
* **Pro**: €99 excl. VAT a month — unlimited users, up to 100 sites, 35,000 page checks a month.
* **Business**: €249 excl. VAT a month — unlimited users, unlimited sites, 100,000 page checks a month.
* Each page counts once per check: checking a site of 7 pages uses 7 page checks. A shop of 7 pages checked 20 times in a month uses 140 of the 5,000 page checks of the free plan. An agency with 35 sites of 7 pages, each checked every week, uses about 1,000 page checks a month, in the Pro plan.
* Nothing is ever billed beyond your plan. When you reach its limit, checks stop until the next month.

Plans: [delta-qa.com/pricing](https://delta-qa.com/pricing?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=pricing)

= Requirements =

* WordPress 6.5 or later, PHP 8.1 or later.
* A site in HTTPS: its address starts with `https://`, and the browser shows a padlock. If it does not, ask your host to turn HTTPS on.
* A Delta-QA account: a free one is created in the connection window.
* Nothing else to set up.

= Support =

Write to support@delta-qa.com. When an error message gives a reference, add it to your email.

= For technicians =

The details below are for developers and system administrators. You do not need them to use the plugin.

The plugin needs WP-Cron, which runs by default: the calls to Delta-QA leave from it. A site in plain `http` cannot be connected, except on the computer itself (`localhost`), for testing.

= External services =

This plugin connects to Delta-QA ([delta-qa.com](https://delta-qa.com?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=readme)), at `https://app.delta-qa.com`:

* when you choose "Connect to Delta-QA", your browser opens a window of Delta-QA where you sign in and allow the site; the plugin registers the site as an application of Delta-QA (the name of the site and the address of its admin page) and receives an access token;
* once the site is connected, the plugin sends Delta-QA the address of the site, its name, the version of WordPress, its language and its time zone, and the address of one published page of each type (post, page, product, category…), with the name of its type; Delta-QA then visits these public pages;
* after an update, the plugin sends the name of each piece of software updated, with its version before and after;
* the page of the plugin reads from Delta-QA the state of the checks of the site and the latest screenshot of its home page: the server of the site reads it, the access token never reaches your browser;
* while an administrator uses the admin, the server of the site reads from Delta-QA, at most every two minutes and in the background (WP-Cron), whether the latest check waits for a review;
* when you delete the plugin, it withdraws its access at Delta-QA, then deletes its settings.

Nothing is sent before you choose "Connect to Delta-QA". Terms of service: [delta-qa.com/terms](https://delta-qa.com/terms?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=terms) — privacy policy: [delta-qa.com/privacy](https://delta-qa.com/privacy?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=privacy)

= The access token =

It is kept in the database of the site, sealed with a key drawn from the secret keys of `wp-config.php`. It is never shown nor logged. You withdraw it from Delta-QA at any time; deleting the plugin withdraws it too. When Delta-QA cannot be reached at that moment, the plugin is deleted all the same and says it in the PHP error log: withdraw the access in Delta-QA. When the secret keys of `wp-config.php` change, the token can no longer be opened: the plugin asks to connect again.

= The time zone =

Delta-QA names a time zone by its place. Most UTC offsets have one; a few that no place keeps all year (UTC+10:30, for example) are refused: choose a city in Settings > General, then connect again.

= On-Premise =

An On-Premise installation of Delta-QA names its own address in `wp-config.php`:

`define( 'DELTA_QA_APP_URL', 'https://delta-qa.example.com' );`

== Installation ==

1. Install and activate the plugin.
2. Open "Delta-QA" in the menu of the admin and choose "Connect to Delta-QA".
3. In the window, sign in or create your free account, then allow the site. The first screenshots of your pages follow within minutes: they are the ones the next check compares with.

== Frequently Asked Questions ==

= Will the plugin change or slow down my site? =

No. It changes no content, no theme and no setting of your site, and adds nothing to the pages your visitors see. Its calls to Delta-QA run in the background tasks of WordPress, never while a visitor loads a page.

= What does Delta-QA see of my shop? =

Your public pages, as a visitor who is not signed in sees them, with an empty cart. The plugin gives Delta-QA no password and no access to your admin, and sends no customer, order or user data.

= Will it see that my checkout or my payment is broken? =

Delta-QA looks at your pages, as a visitor sees them, and shows what changed on them: a button that disappeared or lost its color, a broken layout, a page that shows an error. It does not place an order nor pay: a payment that fails while the page looks the same is not seen.

= How soon after an update is my site checked? =

The plugin tells Delta-QA the next time WordPress runs its scheduled tasks, which it does when someone visits the site or the admin. The check itself takes a few minutes.

= Will I get an alert when I add a product or publish a post? =

Yes, when the page you changed is one of the pages checked. Delta-QA compares each page with the screenshots of the last check whose changes you marked as enhancements. A page whose content you changed since then (a new product, a new post, a promotion) shows as changed after the next update: mark it as an enhancement, and the next checks compare with it.

= Does Delta-QA undo an update that broke something? =

No, it never undoes nor blocks an update. It shows you what changed, and you decide. When something is broken, go back to the previous version of the plugin or theme, or restore your backup. If you do not know how, ask your host or the person who built your site.

= Who sees the notice in the admin? =

The users who can manage the settings of the site: the administrators. If your client is an administrator of their site, they see it too.

= Who gets the emails? =

When an automatic update, the kind WordPress installs on its own, changes a page, you and the people you invited to Delta-QA get an email. After an update you made yourself in the admin, or after "Check now", no email is sent: the notice in the admin says it. On the Starter plan, you are the only user.

= Where is my data hosted? =

In France, by OVH. See the questions of the [pricing page](https://delta-qa.com/pricing?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=faq-hosting).

= What happens when I reach the limit of my plan? =

Nothing is billed. Checks stop until the next month, and your site works as before.

= I look after many client sites. =

Install the plugin on each site and connect it in one window; the same Delta-QA account holds them all. In Delta-QA, all your sites are on one screen, the ones waiting for your review at the top. On Starter you check up to 15 sites, alone; Pro and Business add sites and users.

= How do I get help? =

Write to support@delta-qa.com. When an error message gives a reference, add it to your email.

== Screenshots ==

1. Before the site is connected: one button, "Connect to Delta-QA".
2. In Delta-QA, a page before (left) and after (right) an update: the "Proceed to checkout" button lost its color, and Delta-QA frames the change in red. You mark it as an enhancement, or as a regression.
3. The site connected: the latest screenshot of the home page, and the updates that start a check.
4. A page changed after an update: a notice in the admin names the update, with a "1" on the menu and in the admin bar.

== Changelog ==

= 0.1.0 =
* Connect the site to Delta-QA in one window; its main pages are picked, and their first screenshots follow.
* The page of the plugin shows the latest screenshot of the home page.
* A notice in the admin, and a "1" on the menu and in the admin bar, while the latest check waits for your review.
* Deleting the plugin withdraws its access at Delta-QA.
