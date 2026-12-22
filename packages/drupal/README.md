# Delta-QA Safe Updates

Update without fear: after each update of Drupal core, a module or your theme,
[Delta-QA](https://delta-qa.com?utm_source=github&utm_medium=readme&utm_campaign=drupal&utm_content=drupal-module)
takes screenshots of the main pages of your site and shows you what changed. You review each change: an enhancement,
or a regression.

## What the module does

- connects the site to Delta-QA in one window: sign in, or create a free account, no key to copy;
- proposes the pages Delta-QA checks: the home page, one page of each published content type, the most used term of
  each vocabulary, and, with Commerce, a product page and the cart — yours to change in Delta-QA;
- tells Delta-QA when an update of Drupal, of a module or of the theme has finished — from the admin, from
  Automatic Updates, or with Composer on the command line, seen at the next cron run — and Delta-QA checks the site;
- offers "Check now";
- shows, in the admin, when a check is waiting for your review, and names the update after which a page changed.

The module changes nothing on the site and adds nothing to the pages visitors see. The calls to Delta-QA leave from
the queue of Drupal, at cron: the admin never waits for them. It never undoes an update: Delta-QA shows the change,
you decide. Delta-QA visits only pages an anonymous visitor may see; the module sends no customer, order or user
data.

## Requirements

- Drupal 10.3 or later, or Drupal 11;
- PHP 8.1 or later, with sodium;
- an admin served in HTTPS (plain `http` only on `localhost`, for testing);
- cron running, as on any Drupal site;
- a Delta-QA account (one is created in the connection window).

## Installation

```sh
composer require drupal/delta_qa
```

Then install the module from *Extend*, as any other.

## Configuration

1. Open *Configuration > Web services > Delta-QA* (`/admin/config/services/delta-qa`).
2. Choose "Connect to Delta-QA", then sign in, or create a free account, in the window that opens.
3. Back in Drupal, the page says the site is connected. The pages Delta-QA checks are yours to change in Delta-QA.

The module has no other setting: the next update of Drupal, of a module or of the theme starts a check.

The connection is kept sealed in the state of the site, with a key derived from `hash_salt`: it never goes into
the exported configuration. Changing `hash_salt` asks to connect again.

An On-Premise installation of Delta-QA sets its address in `settings.php`:

```php
$settings['delta_qa_app_url'] = 'https://delta-qa.example.com';
```

Uninstalling the module revokes its access to Delta-QA and forgets the connection.

## Permissions

Everything the module shows and does needs the *Administer site configuration* permission: a person who has it,
your client included, sees the message in the admin when a page changed.

## Support

support@delta-qa.com — when an error message gives a reference, add it to your email.

## License

GPL-2.0-or-later.
