<?php

/**
 * Checks the modules of the web server with the application in the directory "webapp", that has to be deployed as
 * "modules". The proxy module additionally needs the upstream of the file "upstreams.xml" in the container
 * "combined-appserver" of the file etc/appserver/appserver.xml. Starts what the proxy and the FastCGI module
 * talk to on its own.
 *
 * usage: php tests/smoke/modules.php [http://127.0.0.1:9080] [https://127.0.0.1:9443]
 */

$http = $argv[1] ?? 'http://127.0.0.1:9080';
$https = $argv[2] ?? 'https://127.0.0.1:9443';
require __DIR__ . '/lib.php';

$null = [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']];
$processes = [
    proc_open([PHP_BINARY, '-n', '-S', '127.0.0.1:9088', __DIR__ . '/backend.php'], $null, $pipes, null, ['PHP_CLI_SERVER_WORKERS' => 4]),
    proc_open([dirname(PHP_BINARY) . '/php-cgi', '-n', '-b', '127.0.0.1:9010'], $null, $pipes, null, ['PHP_FCGI_CHILDREN' => 4]),
];
register_shutdown_function(function () use ($processes) {
    foreach ($processes as $process) {
        // the workers of PHP's own web server survive their parent
        $pid = proc_get_status($process)['pid'];
        $children = preg_split('/\s+/', (string) shell_exec("pgrep -P $pid"), -1, PREG_SPLIT_NO_EMPTY);
        proc_terminate($process);
        if ($children) {
            exec('kill ' . implode(' ', $children) . ' 2>/dev/null');
        }
    }
});
foreach ([9088, 9010] as $port) {
    for ($i = 0; $i < 50 && !($s = @fsockopen('127.0.0.1', $port)); $i++) {
        usleep(100000);
    }
}
$vhost = fn (string $uri, array $options = []) => request($http . $uri, $options + [CURLOPT_HTTPHEADER => ['Host: modules.test']]);

echo "== virtual hosts, access, rewrites, headers\n";
$r = $vhost('/');
check('virtual host with directory index', $r['status'] === 200 && trim($r['body']) === '<h1>vhost</h1>', short($r));
check('header of the virtual host', ($r['headers']['x-virtual-host'][0] ?? '') === 'modules.test', short($r));
$r = request("$http/target.txt");
check('not reachable through another host', $r['status'] === 404, short($r));
$r = $vhost('/alias/target');
check('internal rewrite', $r['status'] === 200 && trim($r['body']) === 'target', short($r));
$r = $vhost('/old/target.txt');
check('redirect', in_array($r['status'], [301, 302]) && str_ends_with($r['headers']['location'][0] ?? '', '/target.txt'), short($r));
$r = $vhost('/denied.txt');
check('denied access', $r['status'] === 403, short($r));

echo "== authentication\n";
$url = '/basic/index.html';
$r = $vhost($url);
check('basic: 401', $r['status'] === 401 && str_starts_with($r['headers']['www-authenticate'][0] ?? '', 'Basic'), short($r));
$r = $vhost($url, [CURLOPT_USERPWD => 'smoke:wrong']);
check('basic: wrong password', $r['status'] === 401, short($r));
$r = $vhost($url, [CURLOPT_USERPWD => 'smoke:secret']);
check('basic: right password', $r['status'] === 200 && trim($r['body']) === 'basic', short($r));
$url = '/digest/index.html';
$r = $vhost($url);
check('digest: 401', $r['status'] === 401 && str_starts_with($r['headers']['www-authenticate'][0] ?? '', 'Digest'), short($r));
$r = $vhost($url, [CURLOPT_USERPWD => 'smoke:wrong', CURLOPT_HTTPAUTH => CURLAUTH_DIGEST]);
check('digest: wrong password', $r['status'] === 401, short($r));
$r = $vhost($url, [CURLOPT_USERPWD => 'smoke:secret', CURLOPT_HTTPAUTH => CURLAUTH_DIGEST]);
check('digest: right password', $r['status'] === 200 && trim($r['body']) === 'digest', short($r));

echo "== locations and auto index\n";
$r = request("$http/modules/docs/list/");
check('auto index', $r['status'] === 200 && str_contains($r['body'], 'listed.txt'), short($r));
check('header of a location', ($r['headers']['x-location'][0] ?? '') === 'list', short($r));
$r = request("$http/modules/docs/");
check('no auto index elsewhere', !str_contains($r['body'], 'list/'), short($r));

echo "== FastCGI\n";
$r = $vhost('/env.php?a=1&b[]=2');
$data = json_decode($r['body'], true);
check('script', $r['status'] === 200 && ($data['sapi'] ?? '') === 'cgi-fcgi' && $data['get'] === ['a' => '1', 'b' => ['2']], short($r));
check('environment variable', ($data['env'] ?? '') === 'from-vhost', short($r));
$r = $vhost('/env.php', [CURLOPT_POSTFIELDS => 'x=1&y=2']);
$data = json_decode($r['body'], true);
check('POST', ($data['post'] ?? '') === ['x' => '1', 'y' => '2'] && $data['method'] === 'POST', short($r));
$file = tempnam(sys_get_temp_dir(), 'up');
file_put_contents($file, random_bytes(300000));
$r = $vhost('/env.php', [CURLOPT_POSTFIELDS => ['f' => new CURLFile($file, 'application/octet-stream', 'a.bin'), 'x' => 'y']]);
$data = json_decode($r['body'], true);
check('upload', ($data['files']['f'] ?? '') === ['a.bin', 300000] && $data['post'] === ['x' => 'y'], short($r));
$r = $vhost('/missing.php');
check('missing script', $r['status'] === 404, short($r));

echo "== proxy\n";
$r = request("$http/proxied/some/path?q=1");
$data = json_decode($r['body'], true);
check('GET', $r['status'] === 200 && ($data['uri'] ?? '') === '/proxied/some/path?q=1' && strlen($data['padding']) === 100000, short($r));
check('headers of the backend', ($r['headers']['x-backend'][0] ?? '') === 'smoke' && ($data['for'] ?? '') === '127.0.0.1', short($r));
$body = str_repeat('0123456789', 20000);
$r = request("$http/proxied/post", [CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: text/plain']]);
$data = json_decode($r['body'], true);
check('POST', ($data['method'] ?? '') === 'POST' && $data['body'] === $body, short($r));
$r = request("$https/proxied/https");
check('over https', (json_decode($r['body'], true)['uri'] ?? '') === '/proxied/https', short($r));

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
