# Drupal.org project page

The fields of the project page on Drupal.org, ready to paste.

| Field | Value |
|---|---|
| Project type | Module (full project) |
| Name | Delta-QA Safe Updates |
| Short name | `delta_qa` |
| Maintenance status | Actively maintained |
| Development status | Under active development |
| Module categories | Administration tools, Site monitoring |
| Ecosystem | Commerce (optional: product page and cart proposed when Commerce is installed) |
| Logo | `packages/drupal/logo.png`: Drupal.org reads `logo.png` at the root of the repository of the project, which holds `packages/drupal` alone |
| Screenshots | `.drupal-org/screenshot-1.png`, `.drupal-org/screenshot-2.png`, `.drupal-org/screenshot-3.png`, in this order, with the captions below |
| Homepage | https://delta-qa.com?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=homepage |
| Documentation | https://github.com/delta-qa-com/delta-qa-cms/tree/main/packages/drupal |
| Issues | https://git.drupalcode.org/project/delta_qa/-/work_items |

## Short description

Update without fear: after each Drupal, module or theme update, Delta-QA takes screenshots of your main pages and
shows you what changed.

## Screenshots

1. Before the site is connected: one button, "Connect to Delta-QA".
2. In Delta-QA, a page before (left) and after (right) an update: the "Proceed to checkout" button lost its color,
   and Delta-QA frames the change in red. You mark it as an enhancement, or as a regression.
3. The site connected: the latest screenshot of the home page, and the updates that start a check.

## Body (Full HTML)

```html
<p>A module update breaks the "Add to cart" button. You learn it three days later, from a customer. With Delta-QA, you see it soon after the update, on a screenshot of the page before and after.</p>

<p>After each update of Drupal core, a module or your theme, Delta-QA takes screenshots of the main pages of your site and compares them with the ones taken before. When a page looks different, you review it: an enhancement, or a regression. It is visual regression testing, run for you after each update.</p>

<h3>What stays the same on your site</h3>
<ul>
  <li><strong>Your site is not modified.</strong> The module changes no content, no theme and no setting of your site: it only keeps its own state.</li>
  <li><strong>Nothing is added to the pages your visitors see.</strong> The calls to Delta-QA leave at cron, once a page of the admin has been sent, or when an administrator uses the page of the module.</li>
  <li><strong>Only your public pages are visited.</strong> The module proposes your home page and pages an anonymous visitor may see, and Delta-QA opens them like a visitor who is not signed in: no password, no access to your admin, an empty cart.</li>
  <li><strong>No customer or order data is sent.</strong> The module sends the address and name of your site, a few facts about it (Drupal version, language, time zone), the addresses of the pages to check, and the name and version of each update.</li>
  <li><strong>Updates are never undone.</strong> Delta-QA shows you what changed; you decide what to do.</li>
  <li><strong>Nothing is sent before you choose "Connect to Delta-QA".</strong> Your data is hosted in France, by OVH.</li>
  <li><strong>Nothing to build.</strong> The module picks the pages and tells Delta-QA about each update: you only review what changed.</li>
</ul>
<p>The module speaks English, French, German, Spanish, Brazilian Portuguese, Russian, Simplified Chinese and Arabic.</p>

<h3>How it works</h3>
<ul>
  <li><strong>Connect in one window</strong>: sign in, or create your free account. No key to copy.</li>
  <li><strong>Your main pages are picked for you</strong>: the home page, the latest content of each content type, the most used term of each vocabulary and, with Commerce, a product page and the cart. You add or remove pages in Delta-QA.</li>
  <li><strong>Every way of updating counts</strong>: the admin, the Automatic Updates module, or Composer on the command line. The check starts at the next cron run. For a module or a theme of your own whose files give no version, choose "Check now" after you change it.</li>
  <li><strong>You choose which updates start a check</strong>: Drupal core, modules, theme. All three boxes are ticked at first. "Check now" is always there.</li>
  <li><strong>Automatic updates are checked too.</strong> When a page changed after an update the Automatic Updates module installed on its own, you and the people you invited to Delta-QA get an email that names the update.</li>
  <li><strong>A message in the admin</strong> names the updates after which a page changed, with a reminder in the toolbar or in the navigation bar, until you review it.</li>
  <li><strong>When a check could not take place</strong>, a message says why and what to do: a check that failed, an update Delta-QA did not take, a connection that was lost, or cron that no longer runs.</li>
  <li><strong>Who sees it in the admin</strong>: the users with the <em>Administer site configuration</em> permission. If your client has it, they see it too.</li>
</ul>

<h3>For agencies</h3>
<p>Install the module on each client site and connect it in one window. All your sites then appear on one screen in Delta-QA, the ones waiting for your review at the top. Each site is checked after its own updates.</p>

<h3>Pricing</h3>
<p>The module is free. Delta-QA, the service behind it, has a free plan with no credit card: try it on your own site or on a client's site.</p>
<ul>
  <li><strong>Starter</strong>: free, no credit card — 1 user, up to 15 sites, 5,000 page checks a month.</li>
  <li><strong>Pro</strong>: €99 excl. VAT a month — unlimited users, up to 100 sites, 35,000 page checks a month.</li>
  <li><strong>Business</strong>: €249 excl. VAT a month — unlimited users, unlimited sites, 100,000 page checks a month.</li>
  <li>Each page counts once per check: checking a site of 7 pages uses 7 page checks. A site of 7 pages checked 20 times in a month uses 140 of the 5,000 page checks of the free plan. An agency with 35 sites of 7 pages, each checked every week, uses about 1,000 page checks a month, in the Pro plan.</li>
  <li>Nothing is ever billed beyond your plan. When you reach its limit, checks stop until the next month.</li>
</ul>
<p>Plans: <a href="https://delta-qa.com/pricing?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=pricing">delta-qa.com/pricing</a>.</p>

<h3>Requirements</h3>
<ul>
  <li>Drupal 10.6 or later, or Drupal 11, and the sodium extension of PHP;</li>
  <li>a site your visitors can open, in HTTPS: its address starts with <code>https://</code>, and the browser shows a padlock. If it does not, ask your host to turn HTTPS on;</li>
  <li>a home page your visitors can open: the one of a new Drupal site may be a page of the admin. Choose another in <em>Configuration &gt; System &gt; Basic site settings</em>;</li>
  <li>cron running, as on any Drupal site;</li>
  <li>a Delta-QA account: a free one is created in the connection window.</li>
</ul>

<h3>Installation</h3>
<pre>composer require drupal/delta_qa</pre>
<p>Install the module, then open <em>Configuration &gt; Web services &gt; Delta-QA</em> and choose "Connect to Delta-QA". In the window, sign in or create your free account, then allow the site. The first screenshots of your pages follow within minutes: they are the ones the next check compares with.</p>

<h3>Questions</h3>
<p><strong>Will it see that my checkout or my payment is broken?</strong> Delta-QA looks at your pages, as a visitor sees them, and shows what changed on them: a button that disappeared or lost its color, a broken layout, a page that shows an error. It does not place an order nor pay: a payment that fails while the page looks the same is not seen.</p>
<p><strong>How soon after an update is my site checked?</strong> At the next cron run, once the site is out of maintenance mode and its database updates have run. The check itself takes a few minutes. If you would rather not wait, choose "Check now".</p>
<p><strong>What if an update breaks the whole site?</strong> Open your site after an update: when Drupal itself no longer starts, cron does not run either, and Delta-QA is told only once it runs again.</p>
<p><strong>My site uses a page cache.</strong> Delta-QA sees what your visitors see. While a cache serves the pages from before the update, the check finds no change. If your cache does not empty itself after an update, empty it, then choose "Check now".</p>
<p><strong>How do I know that a check could not take place?</strong> A message in the admin says it, with the reason and what to do. It leaves by itself once this is solved. If you know about it already, choose "Hide this message".</p>
<p><strong>I copied my site to a test address. Is the copy checked too?</strong> Not by itself. The module sees that the address changed: it reports nothing from there, and the connection of your site does not change. To check the copy too, choose "Connect to Delta-QA" in its admin.</p>
<p><strong>I restored a backup of my site. Is it still connected?</strong> Maybe not: a backup brings back an old connection, which Delta-QA may no longer accept. A message in the admin then asks you to choose "Connect to Delta-QA" again. Your pages and your past checks are kept in Delta-QA.</p>
<p><strong>Will I get an alert when I publish new content?</strong> Yes, when the page you changed is one of the pages checked. Delta-QA compares each page with the screenshots of the last check whose changes you marked as enhancements. A page whose content you changed since then shows as changed after the next update: mark it as an enhancement, and the next checks compare with it.</p>
<p><strong>Does Delta-QA undo an update that broke something?</strong> No, it never undoes nor blocks an update. When something is broken, go back to the previous version of the module or theme, or restore your backup. If you do not know how, ask your host or the person who built your site.</p>
<p><strong>Who gets the emails?</strong> After an update the Automatic Updates module installed on its own, when a page changed: you and the people you invited to Delta-QA. After an update made in the admin or with Composer, or after "Check now", no email is sent: the message in the admin says it. On the Starter plan, you are the only user.</p>
<p><strong>Where is my data hosted?</strong> In France, by OVH. See the questions of the <a href="https://delta-qa.com/pricing?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=faq-hosting">pricing page</a>.</p>
<p><strong>What happens when I reach the limit of my plan?</strong> Nothing is billed. Checks stop until the next month, and your site works as before.</p>

<h3>Support</h3>
<p>The <a href="https://git.drupalcode.org/project/delta_qa/-/work_items">issue queue</a> of the project, or support@delta-qa.com. When an error message gives a reference, add it to your message.</p>

<h3>For technicians</h3>
<p>The details below are for developers and system administrators. You do not need them to use the module.</p>

<h4>Cron</h4>
<p>Cron tells Delta-QA the updates: it must run at the address of the site. With Drush, name it, or write it in <code>drush/drush.yml</code>:</p>
<pre>drush --uri=https://example.com cron</pre>
<p>A site may run its cron during visits, with the Automated Cron module. On some servers, a visitor then waits for the tasks of cron, the calls to Delta-QA included: a crontab keeps them apart.</p>

<h4>HTTPS behind a proxy</h4>
<p>When HTTPS ends at a proxy in front of the site, declare this proxy in <code>settings.php</code>, as <code>default.settings.php</code> explains at <code>reverse_proxy</code>: Drupal otherwise believes that it is served in plain HTTP, and the module asks for HTTPS.</p>

<h4>External services</h4>
<p>This module connects to Delta-QA (<a href="https://delta-qa.com?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=project-page">delta-qa.com</a>), at <code>https://app.delta-qa.com</code>. Nothing is sent before you choose "Connect to Delta-QA".</p>
<ul>
  <li>The connection window of Delta-QA registers the site as an application and gives it an access token. The token is kept sealed in the state of the site, with a key derived from <code>hash_salt</code>; it never goes into the exported configuration. Changing <code>hash_salt</code> asks to connect again.</li>
  <li>Once the site is connected, the module sends the address of the site, its name, the version of Drupal, its language and time zone, and the address of the proposed public pages with their type. Delta-QA then visits these public pages.</li>
  <li>After an update, at cron, the module sends the name of each piece of software updated, its version before and after, and whether the Automatic Updates module installed it on its own.</li>
  <li>The settings page reads the state of the checks and the latest screenshot of the home page through the server of the site: the token never reaches the browser. At cron, and once a page of the admin has been sent to a person who administers the site, the module reads how the latest check ended, at most every two minutes.</li>
  <li>Uninstalling the module withdraws its access at Delta-QA and forgets the connection. When the access cannot be withdrawn (Delta-QA cannot be reached, or the address or the <code>hash_salt</code> of the site changed since it was connected), the log of the site says it: withdraw the access in Delta-QA.</li>
  <li>Delta-QA opens your pages from the Internet: it cannot check a site that only your computer or your private network can reach (<code>localhost</code>, an intranet), unless Delta-QA is installed On-Premise.</li>
</ul>
<p>Terms of service: <a href="https://delta-qa.com/terms?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=terms">delta-qa.com/terms</a> — privacy policy: <a href="https://delta-qa.com/privacy?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=privacy">delta-qa.com/privacy</a>.</p>

<h4>On-Premise</h4>
<p>An On-Premise installation of Delta-QA sets its address in <code>settings.php</code>:</p>
<pre>$settings['delta_qa_app_url'] = 'https://delta-qa.example.com';</pre>
```

## Publish a version

The repository of the project on Drupal.org holds `packages/drupal` alone. A tag `drupal-1.0.0` pushed to GitHub
starts the workflow `drupal-org.yml`, which runs, with the SSH key of its secret `DRUPAL_ORG_SSH_KEY`:

```sh
bash scripts/drupal-org-push.sh 1.0.0
```

The script builds the module as it ships and pushes it, as one commit, to the branch `1.0.x` of
`git.drupal.org:project/delta_qa.git`, with the tag `1.0.0` on it. Then, on the project page of Drupal.org, « Add release » on that tag publishes the version.

Drupal sites get the translations from localize.drupal.org, never from the module: once a release exists, import each
`packages/drupal/translations/delta_qa.<language>.po` on the page of its language for the project at localize.drupal.org
(French, German, Spanish, Brazilian Portuguese, Russian, Simplified Chinese, Arabic).
