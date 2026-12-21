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
| Logo | `.drupal-org/logo.png` |
| Screenshots | `.drupal-org/screenshot-1.png`, `.drupal-org/screenshot-2.png` |
| Homepage | https://delta-qa.com?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=homepage |
| Documentation | https://github.com/delta-qa-com/delta-qa-cms/tree/main/packages/drupal |
| Issues | Drupal.org issue queue of the project |

## Short description

Update Drupal, your modules and your theme without fear: Delta-QA checks your pages after each update and shows
you exactly what changed.

## Body (Full HTML)

```html
<p>A module update breaks the « Add to cart » button. You learn it three days later, from a customer. With Delta-QA, you know it within minutes of the update, before your visitors do.</p>

<p>After each update of Drupal, of a module or of the theme, Delta-QA checks the pages of your site and shows you exactly what changed. You decide: an evolution you wanted, or a regression to fix.</p>

<h3>Features</h3>
<ul>
  <li><strong>Connect in one window</strong>: you sign in to Delta-QA, or you create your account. No key to copy.</li>
  <li><strong>One page of each type</strong> is proposed at once: the home page, one page of each published content type, the most used term of each vocabulary and, with Commerce, a product page and the cart. You add and remove pages in Delta-QA.</li>
  <li><strong>Every way of updating counts</strong>: the admin, Automatic Updates, or Composer on the command line, seen at the next cron run.</li>
  <li><strong>You choose which updates launch a verification</strong>: Drupal core, modules, the theme. « Verify now » is always there.</li>
  <li><strong>The admin tells you</strong> when a page changed, until you judge it.</li>
  <li><strong>Nothing slows your admin</strong>: the calls to Delta-QA leave from the queue of Drupal, at cron. The module takes no photo.</li>
</ul>

<h3>For agencies</h3>
<p>All your sites on one screen in Delta-QA, the ones that changed first. Each site is checked after its own updates.</p>

<h3>Requirements</h3>
<ul>
  <li>Drupal 10.3 or later, or Drupal 11;</li>
  <li>PHP 8.1 or later, with sodium;</li>
  <li>cron running;</li>
  <li>a Delta-QA account (one is created in the connection window).</li>
</ul>

<h3>Installation</h3>
<pre>composer require drupal/delta_qa</pre>
<p>Install the module, then open <em>Configuration &gt; Web services &gt; Delta-QA</em> and choose « Connect to Delta-QA ». Everything the module shows and does needs the <em>Administer site configuration</em> permission.</p>

<h3>External service</h3>
<p>This module talks to Delta-QA (<a href="https://delta-qa.com?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=project-page">delta-qa.com</a>), at <code>https://app.delta-qa.com</code>. Nothing is sent before you choose « Connect to Delta-QA ».</p>
<ul>
  <li>The connection window of Delta-QA registers the site as an application and gives it an access token. The token is kept sealed in the state of the site, with a key derived from <code>hash_salt</code>; it never goes into the exported configuration.</li>
  <li>Once the site is linked, the module sends the address of the site, its name, the version of Drupal, its language and time zone, and the address of the proposed public pages with their type. Delta-QA then visits these public pages.</li>
  <li>After an update, the module tells Delta-QA what was updated.</li>
  <li>The settings page reads the state of the verifications and the latest photo of the home page through the server of the site: the token never reaches the browser. At cron, the module reads whether a verification waits for a judgement, at most every two minutes.</li>
  <li>Uninstalling the module withdraws its access at Delta-QA and forgets the connection.</li>
</ul>
<p>Terms of service: <a href="https://delta-qa.com/terms?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=terms">delta-qa.com/terms</a> — privacy policy: <a href="https://delta-qa.com/privacy?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=privacy">delta-qa.com/privacy</a>.</p>

<h3>On-Premise</h3>
<p>An On-Premise installation of Delta-QA sets its address in <code>settings.php</code>:</p>
<pre>$settings['delta_qa_app_url'] = 'https://delta-qa.example.com';</pre>

<h3>Support</h3>
<p>The issue queue of the project, or support@delta-qa.com — please quote the ticket an error carries.</p>
```
