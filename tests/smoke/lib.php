<?php

/**
 * Functions of the smoke tests.
 */

$failed = 0;

/** Sends a request and returns status, headers (lower case) and body. */
function request(string $url, array $options = [], string $jar = ''): array
{
    $curl = curl_init($url);
    $headers = [];
    curl_setopt_array($curl, $options + [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$headers) {
            if (strpos($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower($name)][] = trim($value);
            }
            return strlen($line);
        },
    ]);
    if ($jar) {
        curl_setopt_array($curl, [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]);
    }
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    unset($curl);
    return ['status' => $status, 'headers' => $headers, 'body' => (string) $body, 'error' => $error];
}

/** Prints the result of a check. */
function check(string $name, bool $ok, $got = null): void
{
    global $failed;
    printf("%-6s %s%s\n", $ok ? 'ok' : 'FAILED', $name, $ok ? '' : ' - got: ' . substr(preg_replace('/\s+/', ' ', is_string($got) ? $got : json_encode($got)), 0, 700));
    $failed += $ok ? 0 : 1;
}

/** Returns what a failed check shows of a response. */
function short(array $r): string
{
    return trim($r['status'] . ' ' . $r['error'] . ' ' . strip_tags(preg_replace('#<(style|script|head)\b.*?</\1>#s', '', $r['body'])) . ' ' . json_encode(array_diff_key($r['headers'], ['date' => 1])));
}
