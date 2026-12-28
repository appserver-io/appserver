#!/usr/bin/env bash
# Builds PHP with what the application server needs, and fhreads for it.
# usage: tools/build-php.sh [target directory]
# environment: PHP_SRC (PHP sources with an existing configure), FHREADS_SRC (sources of the extension);
# without them the directories php-src and fhreads next to this repository are used
# The library paths are those of Homebrew on macOS; elsewhere pkg-config finds them.
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
target=${1:-$root/../php-appserver}
src=$(cd "${PHP_SRC:-$root/../php-src}" && pwd)
ext=$(cd "${FHREADS_SRC:-$root/../fhreads}" && pwd)
mkdir -p "$target"; target=$(cd "$target" && pwd)
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
jobs=$(getconf _NPROCESSORS_ONLN)

iconv=
if [ "$(uname)" = Darwin ]; then
	brew=$(brew --prefix)
	sdk=$(xcrun --show-sdk-path)/usr
	for p in openssl@3 curl sqlite icu4c@78; do
		PKG_CONFIG_PATH=$brew/opt/$p/lib/pkgconfig:${PKG_CONFIG_PATH:-}
	done
	export PKG_CONFIG_PATH PATH=$brew/opt/bison/bin:$brew/opt/re2c/bin:$PATH
	export LIBXML_CFLAGS="-I$sdk/include/libxml2" LIBXML_LIBS=-lxml2 ZLIB_CFLAGS=" " ZLIB_LIBS=-lz
	export XSL_CFLAGS="-I$sdk/include" XSL_LIBS="-lxslt -lexslt"
	iconv==$sdk
fi
mkdir "$tmp/php"; cd "$tmp/php"
"$src/configure" --prefix="$target" --enable-zts --enable-cli --enable-cgi --disable-phpdbg \
	--enable-sockets --enable-pcntl --enable-posix --enable-mbstring --disable-mbregex --with-openssl --with-curl --with-zlib \
	--with-pdo-sqlite --with-sqlite3 --with-pdo-mysql=mysqlnd --with-mysqli=mysqlnd --enable-bcmath --enable-soap --enable-intl \
	--enable-sysvsem --enable-sysvshm --enable-sysvmsg --with-xsl "--with-iconv$iconv" > "$target/configure.log" 2>&1 \
	|| { tail -5 "$target/configure.log" >&2; exit 1; }
make -j"$jobs" > "$target/make.log" 2>&1 || { grep -iE 'error' "$target/make.log" | head >&2; exit 1; }
make install >> "$target/make.log" 2>&1

mkdir "$tmp/ext"; cp -R "$ext"/{src,fhreads.c,php_fhreads.h,config.m4} "$tmp/ext/"; cd "$tmp/ext"
find . -name '*.lo' -delete -o -name '*.o' -delete
{ "$target/bin/phpize" && ./configure --with-php-config="$target/bin/php-config" CFLAGS="-g -O2" && make -j"$jobs" && make install; } \
	> "$target/fhreads.log" 2>&1 || { grep -iE 'error' "$target/fhreads.log" | head >&2; exit 1; }
"$target/bin/php" -n -d extension=fhreads -r 'echo "PHP ", PHP_VERSION, " with fhreads in ", PHP_BINARY, "\n";'
