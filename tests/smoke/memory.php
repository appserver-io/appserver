<?php

/**
 * Checks that the memory of a running server does not grow with the number of its requests. Needs the example application
 * and Linux, on other systems nothing is checked. The server has to be a fresh one: free memory that earlier requests
 * have left behind would hide the growth.
 *
 * usage: php tests/smoke/memory.php <process id of the server> [http://127.0.0.1:9080]
 */

$status = "/proc/$argv[1]/smaps_rollup";
$app = ($argv[2] ?? 'http://127.0.0.1:9080') . '/example';
require __DIR__ . '/lib.php';

echo "== memory\n";
if (!is_readable($status)) {
    exit("skipped, there is no $status\n");
}

/** Returns the memory in MB that belongs to the server alone, as soon as it does not shrink any more. */
$memory = function () use ($status): float {
    $last = INF;
    for ($i = 0; $i < 10; $i++) {
        sleep(2);
        preg_match('/^Anonymous:\s+(\d+)/m', file_get_contents($status), $match);
        $now = $match[1] / 1024;
        if ($now > $last - 2) {
            break;
        }
        $last = $now;
    }
    return min($now, $last);
};
$errors = 0;
$carts = function (int $visitors) use ($app, &$errors) {
    // each has a session of its own with a stateful session bean, that stays in memory until it expires
    for ($i = 0; $i < $visitors; $i++) {
        $jar = tempnam(sys_get_temp_dir(), 'jar');
        foreach (['addToCart/1', ''] as $action) {
            $errors += in_array(request(rtrim("$app/index.do/cart/$action", '/'), [], $jar)['status'], [200, 303]) ? 0 : 1;
        }
        unlink($jar);
    }
};
$threads = function (int $times) use ($app, &$errors) {
    for ($i = 0; $i < $times; $i++) {
        $errors += request("$app/threads.do", [CURLOPT_POSTFIELDS => ''])['status'] === 200 ? 0 : 1;
    }
};

$threads(1);
$carts(20);
$before = $memory();
// 32 threads are kept with their memory, what the others have used has to go back to the system
$threads(40);
$after = $memory();
check(sprintf('2560 threads: %.0f MB, then %.0f MB', $before, $after), $after - $before < 120, $after - $before);
$carts(200);
$end = $memory();
check(sprintf('200 shopping carts: %.0f MB, then %.0f MB', $after, $end), $end - $after < 60, $end - $after);
check('no errors meanwhile', $errors === 0, $errors);

exit($failed ? 1 : 0);
