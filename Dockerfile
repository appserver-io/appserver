# syntax=docker/dockerfile:1
# appserver.io with PHP 8.6, the extension fhreads and the example application
#   docker build -t appserver . && docker run --rm -it --init -p 127.0.0.1:9080:9080 -p 127.0.0.1:9443:9443 appserver

FROM scratch AS example
ARG EXAMPLE_VERSION=3.1.0
ADD https://github.com/appserver-io-apps/example.git#${EXAMPLE_VERSION} /

FROM scratch AS fhreads
ARG FHREADS_VERSION=c8084faaf5d444a5d211b4d3b581728790e74f50
ADD https://github.com/appserver-io-php/fhreads.git#${FHREADS_VERSION} /

FROM php:8.6-zts AS build
RUN apt-get update && apt-get install -y --no-install-recommends unzip rsync procps \
    libicu-dev libldap-dev libpng-dev libjpeg62-turbo-dev libfreetype-dev libpq-dev libxml2-dev libxslt1-dev libzip-dev libonig-dev
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd intl ldap mbstring mysqli pcntl pdo_mysql pdo_pgsql soap sockets \
        sysvmsg sysvsem sysvshm xsl zip

COPY --from=fhreads / /usr/src/fhreads
RUN cd /usr/src/fhreads && phpize && ./configure --enable-fhreads && make -j"$(nproc)" && make install

# the packages, that the libraries used by PHP belong to
RUN find /usr/local/bin /usr/local/lib/php/extensions -type f -perm -u+x -exec ldd {} + 2>/dev/null \
    | awk '/=> \// { print $3 }' | sort -u | xargs -r realpath | sort -u \
    | while read -r file; do dpkg-query -S "$file" 2>/dev/null || dpkg-query -S "${file#/usr}" 2>/dev/null || true; done \
    | cut -d: -f1 | sort -u > /usr/local/share/php-packages

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /opt/appserver
COPY . .
COPY --from=example / /usr/src/example
ARG APPSERVER_VERSION=2.0.2
RUN cp tools/php.ini /usr/local/etc/php/php.ini \
    && printf '%s' "$APPSERVER_VERSION" > etc/appserver/.release-version \
    && PHP=/usr/local/bin/php EXAMPLE=/usr/src/example COMPOSER_OPTIONS="--no-dev --optimize-autoloader --no-interaction" tools/setup.sh \
    # the logs belong to the output of the container
    && sed -i -e 's#>var/log/appserver-errors.log<#>php://stderr<#' -e 's#>var/log/appserver-access.log<#>php://stdout<#' \
        etc/appserver/appserver.xml etc/appserver/appserver-runner.xml

FROM debian:trixie-slim
COPY --from=build /usr/local/share/php-packages /tmp/php-packages
RUN apt-get update && xargs apt-get install -y --no-install-recommends ca-certificates < /tmp/php-packages \
    && rm -rf /var/lib/apt/lists/* /tmp/php-packages
COPY --from=build /usr/local /usr/local
COPY --from=build --chown=www-data:www-data --exclude=tests /opt/appserver /opt/appserver
RUN ldconfig && mv /opt/appserver/docker/systemctl /opt/appserver/docker/appserver /usr/local/bin/
WORKDIR /opt/appserver
USER www-data
EXPOSE 9080 9443
HEALTHCHECK --start-period=30s CMD ["php", "-n", "-r", "exit(@fsockopen('127.0.0.1', 9080, $e, $m, 2) ? 0 : 1);"]
ENTRYPOINT ["appserver"]
