# Drupal with the Delta-QA module as it ships, installed by Composer with the core of the CMS integrations, and Token
# in an older version, so that the test can update it. The build context is the root of this repository.

FROM drupal:11.5-php8.4-apache
COPY packages/core /src/packages/core
COPY packages/drupal /src/packages/drupal
WORKDIR /opt/drupal
RUN composer config repositories.delta-qa-core \
      '{"type": "path", "url": "/src/packages/core", "options": {"symlink": false, "versions": {"delta-qa/cms-core": "0.1.0"}}}' \
    && composer config repositories.delta-qa-drupal \
      '{"type": "path", "url": "/src/packages/drupal", "options": {"symlink": false, "versions": {"drupal/delta_qa": "1.0.0"}}}' \
    && composer require drupal/delta_qa:1.0.0 delta-qa/cms-core:0.1.0 drupal/token:1.17.0 \
      --no-interaction --no-progress \
    && chown -R www-data:www-data web/modules
COPY e2e/drupal/recipe /src/e2e-recipe
