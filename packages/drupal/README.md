# Delta-QA Safe Updates

Update without fear: after each update of Drupal core, a module or your theme,
[Delta-QA](https://delta-qa.com?utm_source=github&utm_medium=readme&utm_campaign=drupal&utm_content=drupal-module)
takes screenshots of the main pages of your site and shows you what changed. You
review each change: an enhancement, or a regression.

For a full description of the module, visit the
[project page](https://www.drupal.org/project/delta_qa).

Submit bug reports and feature suggestions, or track changes in the
[issue queue](https://git.drupalcode.org/project/delta_qa/-/work_items).


## Table of contents

- Requirements
- Installation
- Configuration
- Cron
- What the module sends
- Troubleshooting & FAQ
- Uninstallation
- Maintainers


## Requirements

This module requires no module outside of Drupal core.

- Drupal 10.6 or later, or Drupal 11.
- The sodium extension of PHP.
- A site served in HTTPS, that Delta-QA can open from the Internet. A site only
  your computer or your private network can reach (`localhost`, an intranet)
  needs an On-Premise installation of Delta-QA.
- A home page visitors can open. The one of a new Drupal site may be a page of
  the admin: choose another in Administration > Configuration > System > Basic
  site settings.
- Cron, running at the address of the site: see "Cron" below.
- A Delta-QA account: a free one is created in the connection window.


## Installation

Install as you would normally install a contributed Drupal module. For further
information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).


## Configuration

1. Enable the module at Administration > Extend.
2. Open Administration > Configuration > Web services > Delta-QA
   (`/admin/config/services/delta-qa`).
3. Choose "Connect to Delta-QA", then sign in, or create your free account, in
   the window that opens. There is no key to copy.
4. Choose the updates that start a check: Drupal, modules, theme. The three
   boxes are ticked at first.

"Check now" starts a check without waiting for an update.

The module proposes the pages Delta-QA checks: the home page, the latest content
of each content type, the most used term of each vocabulary and, with Drupal
Commerce, the latest product of each product type and the cart. You add or
remove pages in Delta-QA.

Everything the module shows and does needs the "Administer site configuration"
permission: a person who has it, your client included, sees its messages.

An On-Premise installation of Delta-QA sets its address in `settings.php`:

```php
$settings['delta_qa_app_url'] = 'https://delta-qa.example.com';
```


## Cron

Updates are reported by cron, however they are made: in the admin, with
Composer, or by the Automatic Updates module. While the site is in maintenance
mode, or has database updates to run, the module waits.

Cron must run at the address of the site. With Drush, name it:

```sh
drush --uri=https://example.com cron
```

or write it once, in `drush/drush.yml`:

```yaml
options:
  uri: 'https://example.com'
```

Without its address, the site looks like a copy of itself: nothing is reported.
Nor is it when the PHP of the command line has no sodium extension, or reads
another `hash_salt` or `delta_qa_app_url` in `settings.php`, as when they come
from an environment variable that cron does not have. The admin and the status
report of Drupal say so.

A site may run its cron during visits, with the Automated Cron module. On some
servers, a visitor then waits for the tasks of cron, the calls to Delta-QA
included: a crontab keeps them apart.

An update is a version that changes: the `version` of the `.info.yml` file of
each module and theme. After you change one of your own that gives no version,
or keeps the same, choose "Check now". The page of the module names those that
give none.


## What the module sends

Nothing leaves the site before you choose "Connect to Delta-QA". The module
then calls Delta-QA at cron, once a page of the admin has been sent, and when an
administrator uses its own page. It adds nothing to the pages visitors see.

It sends the address and the name of the site, its version of Drupal, its
language and time zone, the addresses of the proposed pages with their type and,
after an update, the name and the versions of each piece of software updated,
and whether Automatic Updates installed it on its own. It sends no customer,
order or user data. Delta-QA opens the pages as a visitor who is not signed in.

The access of the site is kept sealed in its state, with a key derived from
`hash_salt`: it never goes into the exported configuration, nor into a page.


## Troubleshooting & FAQ

**How do I know that a check could not take place?**

A message in the admin says it, with the reason and what to do. "Hide this
message" hides it for you, until the reason changes. The status report says it
too.

**The check found no change, yet my site changed.**

Delta-QA sees what visitors see. While a cache in front of Drupal (Varnish, a
CDN) serves the pages from before the update, there is no change to find. Empty
it, then choose "Check now".

**My site answers at several addresses.**

Connect it at the one your visitors use, and run cron at that address. At the
others, the module says that nothing is checked there: there is nothing to do.

**The module asks for HTTPS, yet my browser shows `https://`.**

A proxy in front of the site receives HTTPS, and Drupal does not know it.
Declare it in `settings.php`, as `default.settings.php` explains at
`reverse_proxy`.

**I copied my site. Is the copy checked too?**

Not by itself. The copy, opened at its own address, reports nothing, and the
connection of the original does not change. To check the copy too, choose
"Connect to Delta-QA" there.

**I restored a backup, or changed `hash_salt`.**

The site may have to connect again: a message in the admin says it. Its pages
and past checks are kept in Delta-QA.


## Uninstallation

Uninstalling the module withdraws its access to Delta-QA, and deletes all it
kept in the site. With Drush, name the address of the site here too:

```sh
drush --uri=https://example.com pm:uninstall delta_qa
```

When the access could not be withdrawn, the log of the site says it: withdraw it
in Delta-QA.


## Maintainers

- Delta-QA - [deltaqa](https://www.drupal.org/u/deltaqa)

You can also write to support@delta-qa.com. When an error message gives a
reference, add it to your message.
