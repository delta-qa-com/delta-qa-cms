# WordPress with the Delta-QA plugin as it ships: the core copied under the plugin's namespace (Strauss), then only
# the files .distignore keeps. The build context is the root of this repository.

FROM composer:2 AS plugin
RUN apk add --no-cache rsync
COPY packages/core /src/packages/core
COPY packages/wordpress /src/packages/wordpress
WORKDIR /src/packages/wordpress
RUN composer update --no-interaction --no-progress \
    && mkdir /plugin \
    && rsync -a --exclude-from=.distignore --exclude=.distignore ./ /plugin/

FROM wordpress:cli AS cli

FROM wordpress:php8.3-apache
COPY --from=cli /usr/local/bin/wp /usr/local/bin/wp
# The image copies /usr/src/wordpress into its volume at the first start: the plugin goes with it.
COPY --from=plugin --chown=www-data:www-data /plugin /usr/src/wordpress/wp-content/plugins/delta-qa
