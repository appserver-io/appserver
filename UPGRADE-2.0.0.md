# Upgrade from 1.1.x to 2.0.0

Version 2.0.0 runs on PHP 8 (ZTS) with the extension `fhreads` instead of `pthreads`. The extension `appserver` is not needed
anymore. It has been tested with PHP 8.6.

## Run it from the sources

```sh
tools/build-php.sh      # builds PHP with everything the server needs and fhreads, in ../php-appserver
tools/setup.sh          # dependencies, directories, example application
tools/server.sh start   # http://127.0.0.1:9080/example/
tools/server.sh stop
```

OPcache and the JIT can be used, see `tools/php.ini`.

## Tests

```sh
../php-appserver/bin/php -c tools/php.ini vendor/bin/phpunit
tests/smoke/run.sh      # starts a copy of the server and checks it from outside
```

## What applications have to change

* `Object`, `String`, `Integer`, `Float` and `Boolean` are reserved names in PHP. The classes of `appserver-io/lang` are called
  `Objct`, `Strng` and so on, since version 5 of that package.
* The dependencies have been updated: Doctrine ORM 2.20 and DBAL 3, Symfony 6.4 or 7, Monolog 3, React, Laminas Diactoros
  instead of Zend Diactoros, `ramsey/uuid` instead of `rhumsaa/uuid`.
* Every thread has to register the autoloader of Composer itself: `(require 'vendor/autoload.php')->register();`. The one of the
  server and those of the applications are registered by the server.

## What does not work

* The commands `doctrine:migrations:*` of the console: the version of Doctrine Migrations they were written for does not exist for
  PHP 8. DBAL 3 has no `dbal:import` anymore.
* The console over SSH, because it needs `fpoirotte/pssht`. The one over Telnet works.
* The web application `api` has not been ported.
* `appserver-io/robo-tasks` and `appserver-io/routlt-project` have not been ported and are no longer required.
* Not tested: Redis, Memcached, APCu, authentication against LDAP and the `AnalyticsModule`.

`tools/build-php.sh` has been used on macOS only. It does not build the extension `ldap`, that the login against LDAP needs.
