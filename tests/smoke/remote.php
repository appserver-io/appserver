<?php

/**
 * Smoke test for the remote access to session beans of the example application.
 *
 * Needs a server with the PersistenceContainerModule, see the README file.
 * Usage: php tests/smoke/remote.php <installation directory> [port]
 */

use AppserverIo\RemoteMethodInvocation\RemoteConnectionFactory;

error_reporting(E_ALL & ~E_DEPRECATED);
$dir = rtrim($argv[1] ?? getcwd(), '/');
require __DIR__ . '/lib.php';
$loader = require $dir . '/vendor/autoload.php';
foreach (array('META-INF/classes', 'WEB-INF/classes', 'common/classes') as $classes) {
    $loader->add('AppserverIo\\Apps\\Example', $dir . '/webapps/example/' . $classes);
}

$connection = RemoteConnectionFactory::createContextConnection();
$connection->injectAppName('example');
$connection->injectPort($argv[2] ?? 8585);
$session = $connection->createContextSession();
$session->setSessionId(bin2hex(random_bytes(16)));
$context = $session->createInitialContext();

echo "== session beans of a remote client\n";
$processor = $context->lookup('SampleProcessor');
$before = $processor->findAll();
check('list entities', is_iterable($before), get_debug_type($before));

$name = 'remote ' . uniqid();
$entity = new AppserverIo\Apps\Example\Entities\Impl\Sample();
$entity->setName($name);
$processor->persist($entity);
$found = null;
foreach ($processor->findAll() as $sample) {
    if ($sample->getName() === $name) {
        $found = $sample;
    }
}
check('store an entity', $found !== null);
check('load it', $found && $processor->load($found->getSampleId())->getName() === $name);
if ($found) {
    $processor->delete($found->getSampleId());
}
$names = array();
foreach ($processor->findAll() as $sample) {
    $names[] = $sample->getName();
}
check('delete it', !in_array($name, $names, true));

try {
    $context->lookup('DoesNotExist')->load(1);
    check('exceptions of the container arrive', false, 'none');
} catch (Throwable $e) {
    check('exceptions of the container arrive', str_contains($e->getMessage(), 'DoesNotExist'), get_class($e) . ': ' . $e->getMessage());
}

echo $failed ? "$failed check(s) failed\n" : "all checks passed\n";
exit($failed ? 1 : 0);
