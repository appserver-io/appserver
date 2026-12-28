<?php

/**
 * tests/bootstrap.php
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * PHP version 8
 *
 * Bootstrap of the unit tests.
 *
 * @author    Tim Wagner <tw@appserver.io>
 * @copyright 2015 TechDivision GmbH <info@appserver.io>
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */

use Doctrine\Common\Annotations\AnnotationRegistry;

// the paths in the tests of the core are relative to the root directory
chdir(dirname(__DIR__));

require 'vendor/autoload.php';

// load the annotation registries for the annotation reader
AnnotationRegistry::registerAutoloadNamespaces(
    array(
        'AppserverIo\Psr\Servlet\Annotations' => 'vendor/appserver-io-psr/servlet/src',
        'AppserverIo\Psr\EnterpriseBeans\Annotations' => 'vendor/appserver-io-psr/epb/src'
    )
);
