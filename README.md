# appserver.io, a PHP application server

[![tests](https://github.com/appserver-io/appserver/actions/workflows/tests.yml/badge.svg)](https://github.com/appserver-io/appserver/actions/workflows/tests.yml)
![PHP 8.6 ZTS](https://img.shields.io/badge/PHP-8.6_ZTS-777BB4?logo=php&logoColor=white)
![Linux amd64 and arm64](https://img.shields.io/badge/Linux-amd64_and_arm64-444)
[![OSL 3.0](https://img.shields.io/badge/license-OSL_3.0-257de0)](LICENSE.txt)

A multithreaded application server for PHP, written in PHP. Yes, pure PHP!

PHP usually forgets everything after each request. Here one process keeps running: it brings its own web server, loads your application once
and answers requests in threads. Objects can stay in memory between requests, work can go to a queue or run on a timer, and none of that
needs another service.

**Version 2 runs on PHP 8.** The threads come from the extension [fhreads](https://github.com/appserver-io-php/fhreads), that needs no patch
of the PHP engine.

## Try it

```sh
docker build -t appserver https://github.com/appserver-io/appserver.git#2.0.2
docker run --rm -it --init -p 127.0.0.1:9080:9080 -p 127.0.0.1:9443:9443 appserver
```

Open <http://127.0.0.1:9080/example/> and log in under "Account" as `appserver` with the password `appserver.i0`. The
[example application](https://github.com/appserver-io-apps/example) shows most of what the server can do. Ctrl+C stops the server. To keep it in
the background, replace `--rm -it` by `-d --name appserver`.

The first command builds the image, on amd64 and arm64. Members of this organisation can take the finished `ghcr.io/appserver-io/appserver:2.0.2`
instead, after `docker login ghcr.io`. The passwords and the TLS certificate in the image are known to everybody, so change them before you open
the ports to others.

## What is in it

```mermaid
flowchart LR
    B([Browser]) -->|"HTTP 9080, HTTPS 9443"| W
    subgraph P["one PHP process, many threads"]
        W[Web server] --> S["Servlet engine<br>sessions, security"]
        S --> C["Persistence container<br>stateless, stateful and singleton beans"]
        S --> Q[Message queue]
        T[Timer service] --> C
        Q --> C
    end
    C --> D[(Database)]
    W -->|other PHP scripts| F[FastCGI]
```

* **Web server** with virtual hosts, rewrites, authentication, TLS and FastCGI for ordinary PHP scripts
* **Servlet engine** with sessions, form, basic, digest and bearer authentication
* **Persistence container** for beans, that live as long as a request, a session or the server, with Doctrine ORM and transactions
* **Message queue** for work that should not keep the user waiting
* **Timer service** and cron for work that has to be done regularly
* **Dependency injection**, **aspect-oriented programming** and **design by contract**, controlled by annotations

## Your first application

Two classes in the directory `hello`. A servlet answers the request, `hello/WEB-INF/classes/Hello/HelloServlet.php`:

```php
<?php

namespace Hello;

use AppserverIo\Psr\EnterpriseBeans\Annotations as EPB;
use AppserverIo\Psr\Servlet\Annotations as SRV;
use AppserverIo\Psr\Servlet\Http\HttpServlet;
use AppserverIo\Psr\Servlet\Http\HttpServletRequestInterface;
use AppserverIo\Psr\Servlet\Http\HttpServletResponseInterface;

/**
 * @SRV\Route(name="hello", urlPattern={"/hello.do"})
 */
class HelloServlet extends HttpServlet
{
    /**
     * @EPB\EnterpriseBean(name="Counter")
     */
    protected $counter;

    public function doGet(HttpServletRequestInterface $request, HttpServletResponseInterface $response)
    {
        $response->appendBodyStream(sprintf("Hello, visitor number %d\n", $this->counter->next()));
    }
}
```

And a bean counts the visitors, `hello/META-INF/classes/Hello/Counter.php`. There is only one instance of a singleton, for all requests.
`synchronized()` lets one thread after the other count:

```php
<?php

namespace Hello;

use AppserverIo\Psr\EnterpriseBeans\Annotations as EPB;

/**
 * @EPB\Singleton
 */
class Counter extends \Stackable
{
    protected $visitors = 0;

    public function next()
    {
        return $this->synchronized(fn () => ++$this->visitors);
    }
}
```

Start the server with it:

```sh
docker run --rm -it --init -p 127.0.0.1:9080:9080 -v "$PWD/hello:/opt/appserver/webapps/hello" appserver
```

```console
$ curl http://127.0.0.1:9080/hello/hello.do
Hello, visitor number 1
$ curl http://127.0.0.1:9080/hello/hello.do
Hello, visitor number 2
```

No database, no cache, no file: the number is a property of an object. It is gone when the server stops.

A servlet that takes longer can send its response piece by piece, for example as server-sent events. `flush()` sends the headers and
what has been appended so far, and returns `false` when the client is gone:

```php
$response->addHeader('Content-Type', 'text/event-stream');
foreach ($steps as $step) {
    $response->appendBodyStream(sprintf("data: %s\n\n", $step->run()));
    if ($response->flush() === false) {
        return;
    }
}
```

Such a request occupies one of the threads of the web server until it ends, see `workerNumber` in `appserver.xml`.

The server reads the classes when it starts, so restart it after a change. A running server takes new applications as PHAR archive: copy
`hello.phar` into the directory `deploy`, create an empty file `hello.phar.dodeploy` next to it, and the server deploys the archive and
restarts itself. [More about that](deploy/README.md).

Applications with dependencies bring them in their directory `vendor`.

## Configuration

| In the container | |
|---|---|
| `/opt/appserver/webapps` | the applications, one directory for each |
| `/opt/appserver/deploy` | archives to deploy |
| `/opt/appserver/etc/appserver/appserver.xml` | the server: ports, threads, users, loggers, data sources |
| `/opt/appserver/etc/appserver/conf.d` | virtual hosts, cron jobs and the defaults for applications |
| `/opt/appserver/var/log` | logs of applications like the example, the logs of the server are the output of the container |

The [documentation](https://github.com/appserver-io/docs/tree/master/pages/02.documentation) describes version 1.1. It still applies, except
for the installation and what the [upgrade notes](UPGRADE-2.0.0.md) mention.

## Run it from the sources

```sh
git clone https://github.com/appserver-io/appserver.git && git clone https://github.com/appserver-io-apps/example.git
cd appserver
tools/build-php.sh      # macOS: builds PHP with fhreads in ../php-appserver
tools/setup.sh          # dependencies, directories, example application
tools/server.sh start   # http://127.0.0.1:9080/example/
```

On Linux, or if you do not want to build PHP, build the image from your copy: `docker build -t appserver .`

The tests are described in the [upgrade notes](UPGRADE-2.0.0.md#tests). GitHub runs them for each change on amd64 and arm64: unit tests, and
smoke tests that check a running server from outside, with and without the JIT.

## Coming from version 1.1

Read [UPGRADE-2.0.0.md](UPGRADE-2.0.0.md), above all the part about virtual hosts: up to 1.1.32 the web server delivered configuration files
of applications to everybody.

## License

[Open Software License 3.0](LICENSE.txt)
