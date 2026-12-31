#!/usr/bin/env bash
# Starts a copy of the server in a temporary directory, checks it from outside and stops it again.
# The ports of etc/appserver/appserver.xml have to be free, and 8585, 9010 and 9088.
# Needs the example application (https://github.com/appserver-io-apps/example) next to this repository or in $EXAMPLE.
# usage: tests/smoke/run.sh [ini settings...]     e.g. tests/smoke/run.sh -d opcache.jit=tracing
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd); root=$(cd "$here/../.." && pwd)
export PHP=${PHP:-$(cd "$root/../php-appserver/bin" && pwd)/php} INI="$*"
export EXAMPLE=$(cd "${EXAMPLE:-$root/../example}" && pwd) || exit 1
dir=$(mktemp -d); trap 'rm -rf "$dir"' EXIT
rsync -a --exclude /.git --exclude /webapps --exclude /deploy --exclude /tmp --exclude /var/log --exclude /var/run --exclude /var/tmp "$root/" "$dir/"
"$dir/tools/setup.sh" > /dev/null || exit 1
rsync -a "$here/webapp/" "$dir/webapps/modules/"
rsync -a "$here/hello/" "$dir/webapps/hello/"
"$PHP" -n "$here/configure.php" "$dir/etc/appserver/appserver.xml" || exit 1
"$dir/tools/server.sh" start || { tail -20 "$dir/var/log/server.out"; "$dir/tools/server.sh" stop || kill -9 "$(cat "$dir/var/run/server.pid")"; exit 1; }
failed=0
"$PHP" -n -d extension=fhreads "$here/memory.php" "$(cat "$dir/var/run/server.pid")" || failed=1
"$PHP" -n -d extension=fhreads "$here/check.php" || failed=1
"$PHP" -n -d extension=fhreads "$here/modules.php" || failed=1
"$PHP" -n -d extension=fhreads "$here/stream.php" || failed=1
"$PHP" -c "$dir/tools/php.ini" "$here/remote.php" "$dir" || failed=1
"$dir/tools/server.sh" stop || { kill -9 "$(cat "$dir/var/run/server.pid")"; failed=1; }
if [ $failed = 1 ]; then
	rm -rf "$root/var/log/smoke"; mkdir -p "$root/var/log/smoke"; cp "$dir"/var/log/* "$root/var/log/smoke/"; echo "logs in $root/var/log/smoke"
fi
exit $failed
