#!/usr/bin/env bash
# Prepares this directory to run the server in it.
# Installs the dependencies with Composer if they are missing, and deploys the example application
# (https://github.com/appserver-io-apps/example) if it lies next to this repository.
# environment: PHP (interpreter), COMPOSER_PHAR, EXAMPLE (directory of the example application)
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd); cd "$root"
php=("${PHP:-$root/../php-appserver/bin/php}" -c "$root/tools/php.ini")
composer=${COMPOSER_PHAR:-$(command -v composer || true)}
example=${EXAMPLE:-$root/../example}
mkdir -p deploy tmp webapps var/log var/run var/tmp etc/appserver/ssl

install() { # directory, vendor directory
	[ -f "$2/autoload.php" ] && return
	[ -n "$composer" ] || { echo "$2 is missing and Composer was not found, set COMPOSER_PHAR" >&2; exit 1; }
	# some dependencies do not allow PHP 8.6 yet, though they work with it; only the login against LDAP needs ext-ldap
	"${php[@]}" "$composer" --working-dir="$1" --ignore-platform-req=php --ignore-platform-req=ext-ldap install
}
install . vendor
# The version belongs to the distribution, that the build creates.
[ -f etc/appserver/.release-version ] || printf 'dev' > etc/appserver/.release-version

# The server changes to the configured user, which only root may do.
if [ "$(id -u)" != 0 ]; then
	for file in etc/appserver/appserver.xml etc/appserver/appserver-runner.xml; do
		sed -i.bak "s#\(<param name=\"user\" type=\"string\">\)[^<]*<#\1$(id -un)<#" $file && rm -f $file.bak
	done
fi
if [ -d "$example/src" ]; then
	install "$example" "$example/src/vendor"
	rsync -a --delete "$example/src/" webapps/example/
fi
echo "ready, start the server with tools/server.sh start"
