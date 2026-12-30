#!/bin/bash

###
# Prepare a Pantheon site environment for the end-to-end test suite, by installing
# and configuring the plugin for the environment. This script is architected
# such that it can be run a second time if a step fails.
###

if [ -z "$TERMINUS_SITE" ] || [ -z "$TERMINUS_ENV" ]; then
  echo "TERMINUS_SITE and TERMINUS_ENV environment variables must be set"
  exit 1
fi

if [ -z "$WORDPRESS_ADMIN_USERNAME" ] || [ -z "$WORDPRESS_ADMIN_PASSWORD" ]; then
  echo "WORDPRESS_ADMIN_USERNAME and WORDPRESS_ADMIN_PASSWORD environment variables must be set"
  exit 1
fi

# Derived rather than passed in, so the two checks above cover every terminus call below.
SITE_ENV="${TERMINUS_SITE}.${TERMINUS_ENV}"

set -ex

###
# Create a new environment for this particular test run.
###
terminus multidev:create "${TERMINUS_SITE}.dev" "$TERMINUS_ENV"
terminus env:wipe "$SITE_ENV" --yes

###
# Get all necessary environment details.
###
PANTHEON_GIT_URL=$(terminus connection:info "$SITE_ENV" --field=git_url)
PANTHEON_SITE_URL="$TERMINUS_ENV-$TERMINUS_SITE.pantheonsite.io"
if [ -n "${GITHUB_ENV:-}" ]; then
  echo "WP_URL=https://$PANTHEON_SITE_URL" >> "$GITHUB_ENV"
fi
PREPARE_DIR="/tmp/$TERMINUS_ENV-$TERMINUS_SITE"
BASH_DIR="$( cd -P "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"

PHP_VERSION="$(terminus env:info "$SITE_ENV" --field=php_version)"
echo "PHP Version: $PHP_VERSION"

###
# Switch to git mode for pushing the files up
###
terminus connection:set "$SITE_ENV" git
rm -rf "$PREPARE_DIR"
git clone -b "$TERMINUS_ENV" "$PANTHEON_GIT_URL" "$PREPARE_DIR"

###
# Add the copy of this plugin itself to the environment. It must already be
# built: vendor/ from `composer install --no-dev`, assets from `npm run build`.
###
rm -rf "$PREPARE_DIR"/wp-content/plugins/pantheon-content-publisher
cd "$BASH_DIR"/..
if [ ! -f vendor/autoload.php ] || [ ! -d assets/dist ]; then
  echo "Build the plugin first: composer install --no-dev && npm ci && npm run build"
  exit 1
fi
rsync -av --exclude='node_modules/' --exclude='tests/' ./* "$PREPARE_DIR"/wp-content/plugins/pantheon-content-publisher
rm -rf "$PREPARE_DIR"/wp-content/plugins/pantheon-content-publisher/.git

###
# Push files to the environment
###
cd "$PREPARE_DIR"
git add wp-content
git config user.email "pantheon-content-publisher@getpantheon.com"
git config user.name "Pantheon"
git commit -m "Include Pantheon Content Publisher"
git push

# Wait for Pantheon to process the git push and initialize the environment
terminus workflow:wait "$SITE_ENV" --max=300

###
# Set up WordPress, theme, and plugins for the test run
###
# Silence output so as not to show the password.
{
  terminus wp "$SITE_ENV" -- core install --title="$TERMINUS_ENV"-"$TERMINUS_SITE" --url="$PANTHEON_SITE_URL" --admin_user="$WORDPRESS_ADMIN_USERNAME" --admin_email=pantheon-content-publisher@getpantheon.com --admin_password="$WORDPRESS_ADMIN_PASSWORD"
} &> /dev/null
terminus wp "$SITE_ENV" -- plugin activate pantheon-content-publisher
terminus wp "$SITE_ENV" -- theme activate twentytwentythree
terminus wp "$SITE_ENV" -- rewrite structure '/%year%/%monthnum%/%day%/%postname%/'
