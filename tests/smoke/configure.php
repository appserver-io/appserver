<?php

/**
 * Adds what the smoke tests need to a copy of etc/appserver/appserver.xml: the upstream for the proxy module and a
 * server for remote access to the persistence container.
 *
 * usage: php tests/smoke/configure.php <file>
 */

$xml = file_get_contents($argv[1]);
$at = strpos($xml, "            <servers>\n", strpos($xml, '</upstreams>', strpos($xml, 'name="combined-appserver"')));
$xml = substr_replace($xml, file_get_contents(__DIR__ . '/upstreams.xml'), $at, 0);

if (!preg_match('#                <server\s+name="message-queue".*?</server>\n#s', $xml, $match, PREG_OFFSET_CAPTURE)) {
    exit("no server for the message queue in $argv[1]\n");
}
list ($server, $at) = $match[0];
$xml = substr_replace($xml, strtr($server, array(
    'name="message-queue"' => 'name="persistence-container"',
    '>8587<' => '>8585<',
    'index.mq' => 'index.pc',
    'extension=".mq"' => 'extension=".pc"',
    'MessageQueue\MessageQueueModule' => 'PersistenceContainer\PersistenceContainerModule',
)), $at + strlen($server), 0);
file_put_contents($argv[1], $xml);
