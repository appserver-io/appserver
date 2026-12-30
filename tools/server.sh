#!/usr/bin/env bash
# usage: tools/server.sh start|stop|restart|status
# environment: PHP (interpreter), INI (more settings, e.g. INI="-d opcache.enable_cli=1")
root=$(cd "$(dirname "$0")/.." && pwd); cd "$root" || exit 1
php=${PHP:-$root/../php-appserver/bin/php}; pid=var/run/server.pid; out=var/log/server.out
# glibc gives threads heaps of their own, up to eight for each CPU. Sessions that expire leave gaps in all of them, with four
# heaps they are used again. The throughput is the same.
export MALLOC_ARENA_MAX=${MALLOC_ARENA_MAX:-4}
running() { [ -f $pid ] && kill -0 "$(cat $pid)" 2>/dev/null; }
case $1 in
	start)
		running && { echo "runs already"; exit 0; }
		nohup "$php" -c tools/php.ini ${INI:-} server.php > $out 2>&1 &
		echo $! > $pid
		# the applications are ready a little later than the web server
		url=http://127.0.0.1:9080/; [ -d webapps/example ] && url=${url}example/index.do
		for i in $(seq 1 100); do
			running || { echo "the server is gone, see $out"; exit 1; }
			curl -sf -o /dev/null -m 2 $url && { echo "http://127.0.0.1:9080/example/ (process $(cat $pid))"; exit 0; }
			sleep .2
		done
		echo "no answer yet, see $out"; exit 1 ;;
	stop)
		running || { echo "does not run"; exit 0; }
		kill "$(cat $pid)"
		for i in $(seq 1 100); do running || { rm -f $pid; echo stopped; exit 0; }; sleep .1; done
		echo "process $(cat $pid) still runs"; exit 1 ;;
	restart) "$0" stop && "$0" start ;;
	status) running && echo "runs as process $(cat $pid)" || { echo "does not run"; exit 1; } ;;
	*) sed -n 2,3p "$0" >&2; exit 2 ;;
esac
