<?php

/**
 * Checks a running application server with the example application from outside.
 *
 * usage: php tests/smoke/check.php [http://127.0.0.1:9080] [https://127.0.0.1:9443]
 */

$http = $argv[1] ?? 'http://127.0.0.1:9080';
$https = $argv[2] ?? 'https://127.0.0.1:9443';
require __DIR__ . '/lib.php';

$jar = tempnam(sys_get_temp_dir(), 'jar');
$app = "$http/example";

// the applications are connected after the server has started to listen
$start = microtime(true);
do {
    $r = request("$app/helloWorld.do");
} while ($r['status'] !== 200 && microtime(true) - $start < 60 && !usleep(200000));
check(sprintf('application is up (%.1f s)', microtime(true) - $start), $r['status'] === 200, short($r));

echo "== web server\n";
$r = request("$http/");
check('welcome page', str_contains($r['body'], 'up and running'), short($r));
$r = request("$https/example/static/img/favicon.png");
check('static file over https', $r['status'] === 200 && str_starts_with($r['body'], "\x89PNG"), short($r));
$r = request("$app/static/css/style.css");
check('static file with content type', $r['status'] === 200 && str_starts_with($r['headers']['content-type'][0] ?? '', 'text/css'), short($r));
$etag = $r['headers']['etag'][0] ?? '';
$modified = $r['headers']['last-modified'][0] ?? '';
$css = $r['body'];
check('validators of static files', $etag !== '' && $modified !== '', short($r));
$r = request("$app/static/css/style.css", [CURLOPT_HTTPHEADER => ["If-None-Match: $etag"]]);
check('304 by etag', $r['status'] === 304 && $r['body'] === '', short($r));
$r = request("$app/static/css/style.css", [CURLOPT_ENCODING => 'gzip, deflate']);
check('compression', $r['status'] === 200 && isset($r['headers']['content-encoding']) && $r['body'] === $css, short($r));
$r = request("$app/static/css/style.css", [CURLOPT_NOBODY => true]);
check('HEAD', $r['status'] === 200 && $r['body'] === '', short($r));
$r = request("$app/%2e%2e/%2e%2e/etc/appserver/appserver.xml");
check('no way out of the document root', !str_contains($r['body'], '<appserver'), short($r));
$r = request("$http/does/not/exist.html");
check('404', $r['status'] === 404, short($r));
$curl = curl_init();
$connects = 0;
for ($i = 0; $i < 5; $i++) {
    curl_setopt_array($curl, [CURLOPT_URL => "$app/static/img/favicon.png", CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Connection: Keep-Alive']]);
    curl_exec($curl);
    $connects += curl_getinfo($curl, CURLINFO_NUM_CONNECTS);
}
check('keep alive', $connects === 1, $connects);
unset($curl);

echo "== servlet engine and example application\n";
$r = request("$app/helloWorld.do");
check('servlet', $r['status'] === 200 && stripos($r['body'], 'hello') !== false, short($r));
$r = request("$app/annotated.do");
check('servlet found by annotation', $r['status'] === 200, short($r));
$r = request("$app/index.do/hello");
check('routlt action with raw result', $r['status'] === 200, short($r));
$r = request("$app/index.do", [], $jar);
check('routlt action with template', $r['status'] === 200 && str_contains($r['body'], '<html'), short($r));
$name = 'smoke-' . bin2hex(random_bytes(4));
$r = request("$app/index.do/index/persist", [CURLOPT_POSTFIELDS => ['sampleId' => '', 'name' => $name], CURLOPT_FOLLOWLOCATION => true], $jar);
check('store an entity and redirect', $r['status'] === 200 && str_contains($r['body'], $name), short($r));
$r = request("$app/index.do", [], $jar);
check('read it again', str_contains($r['body'], $name), short($r));
if (preg_match('#href="([^"]*delete[^"]*)"[^>]*>(?:(?!</tr>).)*#s', strstr($r['body'], $name) ?: '', $m)) {
    $r = request($http . '/example/' . html_entity_decode(preg_replace('#^/?(example/)?#', '', $m[1])), [CURLOPT_FOLLOWLOCATION => true], $jar);
    check('delete it', $r['status'] === 200 && !str_contains($r['body'], $name), short($r));
} else {
    check('delete it', false, 'no link');
}
$r = request("$app/index.do/product", [], $jar);
preg_match_all('#<h2>([^<]+)</h2>(?:(?!<h2>).)*addToCart/(\d+)#s', $r['body'], $m);
check('products of the provisioned database', count($m[2]) === 10, short($r));
[$product, $productId] = [$m[1][0] ?? 'no product', $m[2][0] ?? 1];
$r = request("$app/index.do/cart/addToCart/$productId", [CURLOPT_FOLLOWLOCATION => true], $jar);
check('add to cart (stateful session bean)', $r['status'] === 200 && str_contains($r['body'], $product), short($r));
$r = request("$app/index.do/cart", [], $jar);
check('cart in the next request', str_contains($r['body'], $product), short($r));
$r = request("$app/index.do/cart");
check('cart of another session is empty', $r['status'] === 200 && !str_contains($r['body'], $product), short($r));
$r = request("$app/index.do/user", [], $jar);
check('protected page asks for a login', !str_contains($r['body'], '@appserver.io') && ($r['status'] === 307 || str_contains($r['body'], 'p_password')), short($r));
$r = request("$app/p_security_check.do", [CURLOPT_POSTFIELDS => 'p_username=appserver&p_password=wrong', CURLOPT_FOLLOWLOCATION => true, CURLOPT_POSTREDIR => 0], $jar);
$r = request("$app/index.do/user", [], $jar);
check('wrong password', !str_contains($r['body'], 'appserver@appserver.io'), short($r));
$r = request("$app/p_security_check.do", [CURLOPT_POSTFIELDS => 'p_username=appserver&p_password=appserver.i0'], $jar);
check('login', in_array($r['status'], [302, 303, 307]), short($r));
$r = request("$app/index.do/user", [], $jar);
check('protected page after the login', str_contains($r['body'], 'appserver@appserver.io'), short($r));
$r = request("$app/index.do/user/save", [CURLOPT_POSTFIELDS => 'email=appserver%40appserver.io&userLocale=en_US&contractedHours=161&rate=1000', CURLOPT_FOLLOWLOCATION => true, CURLOPT_POSTREDIR => 0], $jar);
check('save the profile', str_contains($r['body'], 'value="161"'), short($r));
$r = request("$app/index.do/logout", [], $jar);
$r = request("$app/index.do/user", [], $jar);
check('protected page after the logout', !str_contains($r['body'], 'appserver@appserver.io'), short($r));

$r = request("$app/index.do/does-not-exist", [], $jar);
check('error page of the application', $r['status'] === 404 && str_contains($r['body'], 'data-relief="404"') && !str_contains($r['body'], 'Stack trace'), short($r));
$r = request("$app/threads.do", [CURLOPT_POSTFIELDS => ''], $jar);
$threads = json_decode($r['body'], true);
$waited = array_sum(array_map(fn ($thread) => $thread['to'] - $thread['from'], $threads['threads'] ?? []));
check(sprintf('64 threads within one request (%d ms for %d ms)', $threads['total'] ?? 0, $waited), count($threads['threads'] ?? []) === 64 && $waited > 5 * $threads['total'], short($r));

echo "== the application of the README\n";
$numbers = [];
for ($i = 0; $i < 3; $i++) {
    $r = request("$http/hello/hello.do");
    $numbers[] = sscanf($r['body'], 'Hello, visitor number %d')[0] ?? null;
}
check('singleton bean counts in memory', $numbers === [1, 2, 3], short($r));

echo "== configuration of the application\n";
$codes = [];
foreach (['META-INF/appserver-ds.xml', 'WEB-INF/web.xml', '%4dETA-INF/appserver-ds.xml', '/META-INF//appserver-ds.xml', 'static/../META-INF/appserver-ds.xml?a=b', 'meta-inf/appserver-ds.xml', 'WEB-INF/'] as $path) {
    $codes[$path] = request("$app/$path", [CURLOPT_PATH_AS_IS => true])['status'];
}
check('is not served', array_unique(array_values($codes)) === [403], $codes);
$r = request("$https/example/META-INF/appserver-ds.xml");
check('is not served over https', $r['status'] === 403, short($r));
$r = request("$app/helloWorld.do?a=/WEB-INF/web.xml");
check('may be mentioned in the query string', $r['status'] === 200, short($r));

echo "== uploads and message queue\n";
$file = tempnam(sys_get_temp_dir(), 'csv');
$name = 'import-' . bin2hex(random_bytes(4));
file_put_contents($file, "$name,first\n$name,second\n");
$upload = 'smoke-' . bin2hex(random_bytes(4)) . '.csv';
$r = request("$app/index.do/import/upload", [CURLOPT_POSTFIELDS => ['fileToUpload' => new CURLFile($file, 'text/csv', $upload)], CURLOPT_FOLLOWLOCATION => true], $jar);
check('upload', $r['status'] === 200, short($r));
preg_match_all('/filename=(example_upload_\w+\.csv)/', $r['body'], $m);
check('uploaded file is listed', count($m[1]) > 0, short($r));
$uploaded = array_unique($m[1]);
$r = request("$app/index.do/import/import?filename=" . urlencode(end($uploaded)), [], $jar);
check('send the import to the message queue', $r['status'] === 303, short($r));
$start = microtime(true);
do {
    usleep(200000);
    $r = request("$app/index.do", [], $jar);
} while (!str_contains($r['body'], $name) && microtime(true) - $start < 5);
check(sprintf('message bean has imported the file (%.1f s)', microtime(true) - $start), str_contains($r['body'], $name), short($r));
foreach ($uploaded as $filename) {
    $r = request("$app/index.do/import/delete?filename=" . urlencode($filename), [CURLOPT_FOLLOWLOCATION => true], $jar);
}
check('delete the uploaded files', $r['status'] === 200 && !str_contains($r['body'], 'example_upload_'), short($r));

echo "== concurrency\n";
$multi = curl_multi_init();
$handles = [];
for ($i = 0; $i < 200; $i++) {
    $h = curl_init($i % 4 ? "$app/helloWorld.do" : "$app/index.do/product");
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
    curl_multi_add_handle($multi, $h);
    $handles[] = $h;
}
curl_multi_setopt($multi, CURLMOPT_MAX_TOTAL_CONNECTIONS, 20);
$start = microtime(true);
do {
    curl_multi_exec($multi, $running);
    curl_multi_select($multi, 0.1);
} while ($running);
$codes = array_count_values(array_map(fn ($h) => curl_getinfo($h, CURLINFO_RESPONSE_CODE), $handles));
check(sprintf('200 requests, 20 at a time (%.1f s)', microtime(true) - $start), $codes === [200 => 200], $codes);

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
