#!/bin/sh
# Inside the container of compose.yaml: installs Moodle, with the plugin and the store of the cases.
set -eu

host=/library/tests/Cases/Host
site=$APACHE_DOCUMENT_ROOT

if [ ! -f /library/vendor/autoload.php ]; then
    echo 'Run composer install first: tests/Cases/README.md says how.' >&2
    exit 1
fi

if [ ! -d /moodle/.git ]; then
    git clone -q --depth 1 --branch "$MOODLE_TAG" -c advice.detachedHead=false https://github.com/moodle/moodle.git /moodle
fi

# Moodle 5.1+ serves from public/ and manages its libraries with Composer.
if [ -d /moodle/public ] && [ ! -d /moodle/vendor ]; then
    env -u COMPOSER composer install -q --working-dir=/moodle --no-interaction --prefer-dist --no-dev
fi

rm -rf "$site/local/cases" "$site/cache/stores/cases"
cp -R "$host/plugin" "$site/local/cases"
cp -R "$host/cachestore" "$site/cache/stores/cases"
ln -s /library/vendor "$site/local/cases/vendor"
cp "$host/site/config.php" /moodle/config.php

# The second language of the cases. Its texts are the ones of the plugin.
mkdir -p /moodledata/lang/pt_br
printf '%s\n' '<?php' '$string["thislanguage"] = "Português - Brasil";' '$string["parentlanguage"] = "";' > /moodledata/lang/pt_br/langconfig.php
chown -R www-data:www-data /moodledata "$site/local/cases"

php "$host/site/database.php"

script=/moodle/admin/cli/install_database.php
[ -f "$script" ] || script="$site/admin/cli/install_database.php"
if ! runuser -u www-data -- php "$script" --agree-license --adminuser=admin --adminpass='Cases-Admin-1' \
    --adminemail=admin@example.com --fullname=Cases --shortname=cases > /tmp/install.log 2>&1; then
    cat /tmp/install.log >&2
    exit 1
fi
runuser -u www-data -- php "$site/local/cases/cli/cache.php"
