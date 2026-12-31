<?php

/**
 * Checks that a servlet can send its response piece by piece. Needs the application in the directory "hello".
 *
 * usage: php tests/smoke/stream.php [http://127.0.0.1:9080]
 */

$url = ($argv[1] ?? 'http://127.0.0.1:9080') . '/hello/stream.do';
require __DIR__ . '/lib.php';

$expected = "data: 1\n\ndata: 2\n\ndata: 3\n\ndata: end\n\n";

/** Requests the events and returns the response and the time in seconds after which each part of the body has arrived. */
$stream = function (array $options = []) use ($url): array {
    $r = ['headers' => [], 'body' => '', 'times' => []];
    $start = microtime(true);
    $curl = curl_init($url);
    curl_setopt_array($curl, $options + [
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$r) {
            if (strpos($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $r['headers'][strtolower($name)][] = trim($value);
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => function ($curl, $data) use (&$r, $start) {
            $r['times'][] = round(microtime(true) - $start, 2);
            $r['body'] .= $data;
            return strlen($data);
        },
    ]);
    curl_exec($curl);
    return $r + ['status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'error' => curl_error($curl)];
};

echo "== streamed responses\n";
$r = $stream();
check('complete', $r['status'] === 200 && $r['body'] === $expected && $r['error'] === '', short($r));
check('headers', ($r['headers']['transfer-encoding'][0] ?? '') === 'chunked' && !isset($r['headers']['content-length'])
    && ($r['headers']['content-type'][0] ?? '') === 'text/event-stream', short($r));
check('events arrive when they are sent', count($r['times']) >= 3 && ($r['times'][0] ?? 1) < 0.25 && end($r['times']) > 0.5, $r['times']);
$r = $stream([CURLOPT_ENCODING => 'gzip, deflate']);
check('not held back by the compression', $r['body'] === $expected && ($r['times'][0] ?? 1) < 0.25, $r['times']);
$r = $stream([CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_0]);
check('complete for HTTP/1.0', $r['body'] === $expected && !isset($r['headers']['transfer-encoding']), short($r));

$curl = curl_init();
$connects = 0;
$bodies = [];
for ($i = 0; $i < 3; $i++) {
    curl_setopt_array($curl, [CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Connection: Keep-Alive']]);
    $bodies[] = curl_exec($curl);
    $connects += curl_getinfo($curl, CURLINFO_NUM_CONNECTS);
}
check('keep alive', $connects === 1 && array_unique($bodies) === [$expected], [$connects, $bodies]);

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
