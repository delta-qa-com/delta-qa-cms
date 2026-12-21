# Delta-QA Safe Updates — WordPress and Drupal

Update without fear: after each update of WordPress or Drupal, of a plugin or module, or of your theme,
[Delta-QA](https://delta-qa.com?utm_source=github&utm_medium=readme&utm_campaign=safe-updates&utm_content=repository)
takes screenshots of the main pages of your site and shows you what changed. You review each change: an enhancement,
or a regression.

This repository holds the code of the Delta-QA extensions for WordPress and Drupal. It is meant for site
owners and agencies who keep sites up to date, and for developers who want to read, audit or contribute to
the extensions.

## What the extension does

- connects your site to Delta-QA in one window: sign in, or create a free account, no key to copy;
- picks the main pages Delta-QA checks — one of each type of content by default, yours to change in Delta-QA;
- tells Delta-QA when an update of the CMS, of a plugin or module, or of the theme has finished — including
  the automatic updates the CMS installs on its own — and Delta-QA checks the site;
- offers "Check now";
- shows, in the admin, when a check is waiting for your review, and names the update after which a page changed.

The extension changes nothing on the site and adds nothing to the pages visitors see: its calls to Delta-QA run in
the background, from a task of the CMS. It never undoes an update: Delta-QA shows the change, the person decides.
Delta-QA visits only the public pages, as a visitor who is not signed in; the extension sends no customer, order or
user data.

## Layout

| Path | What it is |
|---|---|
| `packages/core` | `delta-qa/cms-core`, the PHP core both extensions share: the client of the Delta-QA CMS API and the one-window connection (OAuth 2.1, PKCE) |
| `packages/wordpress` | the WordPress plugin, a thin adapter of the core: it carries its own copy of the core under the `DeltaQa\WordPress\Vendor\` namespace, so another plugin cannot load a different version |
| `packages/drupal` | the Drupal module `delta_qa`, a thin adapter of the core: it carries its own copy of the core under `src/CmsCore` and the `Drupal\delta_qa\CmsCore\` namespace, built by `scripts/build.sh`, so it needs no package from outside Drupal |
| `contract/openapi/v1.yaml` | the Delta-QA CMS API v1, the contract the core is tested against |

## The core

The core needs PHP 8.1 or later and no library. It sends no request by itself: each CMS gives it a transport,
an implementation of `DeltaQa\Cms\Core\Http\HttpTransport` (WordPress through `wp_remote_request`, Drupal
through its Guzzle client). A transport sends the headers it receives as they are — `Content-Length`
included —, follows no redirect, answers every status, and raises `TransportException` only when no answer
arrives.

```php
use DeltaQa\Cms\Core\CmsApiClient;
use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\Cms\Core\OAuth\OAuthTokenSource;
use DeltaQa\Cms\Core\SystemClock;

$endpoint = Endpoint::saas();
$oauth = new OAuthClient($endpoint, $transport, new SystemClock());
$api = new CmsApiClient($endpoint, new OAuthTokenSource($store, $oauth, new SystemClock()), $transport);

$site = $api->readSite($siteId);
```

Every failure is an exception: one class per error code of the API (`SiteVerificationBusyException`,
`PlanLimitReachedException`…), `UnexpectedResponseException` for an answer the contract does not describe.
No method answers a default value in place of a failure. Tokens, keys and PKCE verifiers never appear in an
exception message nor in a dump.

## Develop

```sh
cd packages/core
composer update
composer test       # unit tests
composer analyse    # PHPStan, level max
```

The contract tests run the client against a mock of the contract that validates every request
([Prism](https://github.com/stoplightio/prism), Node.js required):

```sh
npx @stoplight/prism-cli@5.16.0 mock --errors --port 4010 contract/openapi/v1.yaml &
cd packages/core
DELTAQA_CMS_MOCK_URL=http://127.0.0.1:4010 composer test:contract
```

The WordPress plugin needs PHP 8.1 or later with sodium, and WordPress 6.5 or later. `composer update` copies the
core into `vendor-prefixed/` under the plugin's namespace ([Strauss](https://github.com/BrianHenryIE/strauss)):

```sh
cd packages/wordpress
composer update
composer test       # unit tests (Brain Monkey, no WordPress needed)
composer analyse    # PHPStan with the WordPress stubs, level max
composer lint       # the WordPress Coding Standards (phpcs.xml.dist), the layout in PSR-12
composer e2e        # the end-to-end test, Docker required
```

The end-to-end test (`e2e/run.sh wordpress`) starts WordPress in Docker with the plugin as it ships, and a stand-in for
Delta-QA: its authorization server, and the CMS API served by a mock of the contract that refuses any call the
contract does not describe. The admin connects the site in one window; the plugin creates the site, lists its
pages and has it verified; an extension is then updated, and the plugin says the update. `KEEP=1` leaves the
containers running.

The plugin as it ships is the folder without the files `.distignore` lists. It connects to the Delta-QA
service; an On-Premise installation sets its address in `wp-config.php`:

```php
define( 'DELTA_QA_APP_URL', 'https://delta-qa.example.com' );
```

The Drupal module needs Drupal 10.3 or later, or Drupal 11, and PHP 8.1 or later with sodium. Its checks run in a
Drupal project built for them in `build/` — PHPUnit (unit and kernel tests, on SQLite), PHPStan with
phpstan-drupal and its deprecation rules, the Drupal Coding Standards (Coder):

```sh
cd packages/drupal
composer check                          # PHP and Composer on the computer
DOCKER=1 bash scripts/check.sh          # or in the official Drupal image
DRUPAL=^10.3 DOCKER=1 bash scripts/check.sh phpunit   # the oldest Drupal supported, one check
composer e2e                            # the end-to-end test with Drupal, Docker required
```

`e2e/run.sh drupal` runs the same end-to-end test with Drupal: the official `drupal` image, installed on SQLite
without Drush, the module required with Composer; an older Token is then updated with Composer on the command
line, the cron of Drupal runs from its address, and the module says the update. An On-Premise installation sets
the address of Delta-QA in `settings.php`:

```php
$settings['delta_qa_app_url'] = 'https://delta-qa.example.com';
```

The CI (`.github/workflows/ci.yml`) runs the unit tests on every supported PHP version, PHPStan and the
contract tests of the core; the unit tests, PHPStan, the translation template check, the WordPress Coding
Standards, [Plugin Check](https://github.com/WordPress/plugin-check-action) and the end-to-end test of the
WordPress plugin; the checks of the Drupal module on Drupal 10.3 and 11, and its end-to-end test. The project of
the module on drupal.org holds `packages/drupal` alone: its `.gitlab-ci.yml` runs the tests of drupal.org
([GitLab templates](https://git.drupalcode.org/project/gitlab_templates)) there.

## Support

support@delta-qa.com — when an error message gives a reference, add it to your email.

## License

GPL-2.0-or-later — see [LICENSE](LICENSE).
