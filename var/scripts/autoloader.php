<?php

/**
 * autoloader.php
 *
 * Has to be required by every thread, as registered autoloaders are not inherited.
 *
 * Composer remembers its class loader in a static member. A new thread receives a copy
 * of that member, what makes Composer believe that the loader is registered already.
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      http://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */

$loader = require dirname(__DIR__, 2) . '/vendor/autoload.php';
$loader->register(true);

return $loader;
