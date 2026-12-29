#!/usr/bin/env bash
# Checks the Docker image: start, example application, deployment of an archive into the running server, stop.
# usage: tests/smoke/image.sh <image>
set -uo pipefail
cd "$(dirname "$0")"
name=appserver-test-$$; trap 'docker rm -f $name > /dev/null' EXIT
docker run -d --init --name $name -p 127.0.0.1::9080 "$1" > /dev/null || exit 1
url=http://$(docker port $name 9080/tcp)
fail() { echo "not ok - $1"; docker logs $name 2>&1 | tail -30; exit 1; }
answers() { for _ in $(seq 60); do [[ $(curl -s -m 3 "$url/$1") == *$2* ]] && { echo "ok - $3"; return; }; sleep 1; done; fail "$3"; }

answers example/index.do "appserver.io" "the example application answers"
for _ in $(seq 60); do docker logs $name 2>&1 | grep -q 'runlevel 2' && break; sleep 1; done
sleep 2
docker cp hello $name:/tmp/hello > /dev/null
docker exec $name php -n -d phar.readonly=0 -r '(new Phar("deploy/hello.phar"))->buildFromDirectory("/tmp/hello"); touch("deploy/hello.phar.dodeploy");'
answers hello/hello.do "Hello, visitor number" "an archive is deployed into the running server"
answers example/index.do "appserver.io" "the example application is still there"
[ "$(docker inspect -f '{{.State.Health.Status}}' $name)" != unhealthy ] && echo "ok - healthy" || fail healthy
docker stop -t 20 $name > /dev/null; code=$(docker inspect -f '{{.State.ExitCode}}' $name)
[ "$code" = 0 ] && echo "ok - stops" || fail "stops (exit code $code)"
