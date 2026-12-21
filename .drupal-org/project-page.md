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
| Issues | Drupal.org issue queue of the project |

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
  <li><strong>Your visitors see no slowdown.</strong> The module adds nothing to the pages your visitors see. Its calls to Delta-QA leave from the queue of Drupal, at cron, or once a page of the admin has been sent.</li>
  <li><strong>Only your public pages are visited.</strong> The module proposes only pages an anonymous visitor may see, and Delta-QA opens them like a visitor who is not signed in: no password, no access to your admin, an empty cart.</li>
  <li><strong>No customer or order data is sent.</strong> The module sends the address and name of your site, a few facts about it (Drupal version, language, time zone), the addresses of the pages to check, and the name and version of each update.</li>
  <li><strong>Updates are never undone.</strong> Delta-QA shows you what changed; you decide what to do.</li>
  <li><strong>Nothing is sent before you choose "Connect to Delta-QA".</strong> Your data is hosted in France, by OVH.</li>
  <li><strong>Nothing to build.</strong> The module picks the pages and tells Delta-QA about each update: you only review what changed.</li>
</ul>
<p>The module speaks English and French.</p>

<h3>How it works</h3>
<ul>
  <li><strong>Connect in one window</strong>: sign in, or create your free account. No key to copy.</li>
  <li><strong>Your main pages are picked for you</strong>: the home page, the latest content of each content type, the most used term of each vocabulary and, with Commerce, a product page and the cart. You add or remove pages in Delta-QA.</li>
  <li><strong>Every way of updating counts</strong>: the admin, the Automatic Updates module, or Composer on the command line, seen at the next cron run.</li>
  <li><strong>You choose which updates start a check</strong>: Drupal core, modules, theme. "Check now" is always there.</li>
  <li><strong>Automatic updates are checked too.</strong> When a page changed after an update the Automatic Updates module installed on its own, you and the people you invited to Delta-QA get an email that names the update.</li>
  <li><strong>A message in the admin</strong> names the update after which a page changed, with a "1" on Delta-QA in the toolbar, until you review it.</li>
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
  <li>Drupal 10.3 or later, or Drupal 11; PHP 8.1 or later, with sodium;</li>
  <li>a site in HTTPS: its address starts with <code>https://</code>. If it does not, ask your host to turn HTTPS on. Plain <code>http</code> works only on the computer itself (<code>localhost</code>), for testing;</li>
  <li>cron running, as on any Drupal site;</li>
  <li>a Delta-QA account: a free one is created in the connection window.</li>
</ul>

<h3>Installation</h3>
<pre>composer require drupal/delta_qa</pre>
<p>Install the module, then open <em>Configuration &gt; Web services &gt; Delta-QA</em> and choose "Connect to Delta-QA". In the window, sign in or create your free account, then allow the site. The first screenshots of your pages follow within minutes: they are the ones the next check compares with.</p>

<h3>Questions</h3>
<p><strong>Will it see that my checkout or my payment is broken?</strong> Delta-QA looks at your pages, as a visitor sees them, and shows what changed on them: a button that disappeared or lost its color, a broken layout, a page that shows an error. It does not place an order nor pay: a payment that fails while the page looks the same is not seen.</p>
<p><strong>How soon after an update is my site checked?</strong> At the next cron run: the module tells Delta-QA from the queue of Drupal. The check itself takes a few minutes.</p>
<p><strong>Will I get an alert when I publish new content?</strong> Yes, when the page you changed is one of the pages checked. Delta-QA compares each page with the screenshots of the last check whose changes you marked as enhancements. A page whose content you changed since then shows as changed after the next update: mark it as an enhancement, and the next checks compare with it.</p>
<p><strong>Does Delta-QA undo an update that broke something?</strong> No, it never undoes nor blocks an update. When something is broken, go back to the previous version of the module or theme, or restore your backup. If you do not know how, ask your host or the person who built your site.</p>
<p><strong>Who gets the emails?</strong> After an update the Automatic Updates module installed on its own, when a page changed: you and the people you invited to Delta-QA. After an update made in the admin or with Composer, or after "Check now", no email is sent: the message in the admin says it. On the Starter plan, you are the only user.</p>
<p><strong>Where is my data hosted?</strong> In France, by OVH. See the questions of the <a href="https://delta-qa.com/pricing?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=faq-hosting">pricing page</a>.</p>
<p><strong>What happens when I reach the limit of my plan?</strong> Nothing is billed. Checks stop until the next month, and your site works as before.</p>

<h3>Support</h3>
<p>The issue queue of the project, or support@delta-qa.com. When an error message gives a reference, add it to your message.</p>

<h3>For technicians</h3>
<p>The details below are for developers and system administrators. You do not need them to use the module.</p>

<h4>External services</h4>
<p>This module connects to Delta-QA (<a href="https://delta-qa.com?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=project-page">delta-qa.com</a>), at <code>https://app.delta-qa.com</code>. Nothing is sent before you choose "Connect to Delta-QA".</p>
<ul>
  <li>The connection window of Delta-QA registers the site as an application and gives it an access token. The token is kept sealed in the state of the site, with a key derived from <code>hash_salt</code>; it never goes into the exported configuration. Changing <code>hash_salt</code> asks to connect again.</li>
  <li>Once the site is connected, the module sends the address of the site, its name, the version of Drupal, its language and time zone, and the address of the proposed public pages with their type. Delta-QA then visits these public pages.</li>
  <li>After an update, the module sends the name of each piece of software updated, with its version before and after. These calls leave from the queue of Drupal, at cron.</li>
  <li>The settings page reads the state of the checks and the latest screenshot of the home page through the server of the site: the token never reaches the browser. At cron, the module reads whether a check waits for a review, at most every two minutes.</li>
  <li>Uninstalling the module withdraws its access at Delta-QA and forgets the connection.</li>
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

The script pushes the history of `packages/drupal` to the branch `1.0.x` of `git.drupal.org:project/delta_qa.git`,
and the tag `1.0.0` on it. Then, on the project page of Drupal.org, « Add release » on that tag publishes the version.

Drupal sites get the translations from localize.drupal.org, never from the module: once a release exists, import each
`packages/drupal/translations/delta_qa.<language>.po` on the page of its language for the project at localize.drupal.org
(French, German, Spanish, Brazilian Portuguese, Russian, Simplified Chinese, Arabic).
