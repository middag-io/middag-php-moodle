ARG PHP
FROM ghcr.io/moodlehq/moodle-php-apache:${PHP}
# A case ends a process in the middle of its work, and starts others at the hour of the case.
RUN docker-php-ext-install pcntl > /dev/null && apt-get update -qq && apt-get install -y -qq faketime > /dev/null
COPY php.ini /usr/local/etc/php/conf.d/zz-cases.ini
ENV COMPOSER_HOME=/tmp/composer COMPOSER_ALLOW_SUPERUSER=1
RUN git config --system --add safe.directory '*'
