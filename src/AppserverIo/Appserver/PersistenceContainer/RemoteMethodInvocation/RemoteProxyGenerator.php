<?php

/**
 * AppserverIo\Appserver\PersistenceContainer\RemoteMethodInvocation\ProxyGenerator
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * PHP version 5
 *
 * @author    Tim Wagner <tw@appserver.io>
 * @copyright 2017 TechDivision GmbH <info@appserver.io>
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */

namespace AppserverIo\Appserver\PersistenceContainer\RemoteMethodInvocation;

use AppserverIo\Appserver\Core\Utilities\FileSystem;
use AppserverIo\Psr\Deployment\DescriptorInterface;
use AppserverIo\Psr\Application\ApplicationInterface;

/**
 * A proxy generator implementation.
 *
 * @author    Tim Wagner <tw@appserver.io>
 * @copyright 2017 TechDivision GmbH <info@appserver.io>
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */
class RemoteProxyGenerator implements ProxyGeneratorInterface
{

    /**
     * The application instance.
     *
     * @var \AppserverIo\Psr\Application\ApplicationInterface
     */
    protected $application;

    /**
     * Inject's the application instance.
     *
     * @param \AppserverIo\Psr\Application\ApplicationInterface $application The application instance
     *
     * @return void
     */
    public function injectApplication(ApplicationInterface $application)
    {
        $this->application = $application;
    }

    /**
     * Return's the application instance.
     *
     * @return \AppserverIo\Psr\Application\ApplicationInterface The application instance
     */
    public function getApplication()
    {
        return $this->application;
    }

    /**
     * Generate's a RMI proxy based on the passe descriptor information and
     * registers it in the naming directory.
     *
     * @param \AppserverIo\Psr\Deployment\DescriptorInterface $descriptor The descriptor with the proxy data used for generation
     *
     * @return void
     * @link https://github.com/appserver-io/rmi
     */
    public function generate(DescriptorInterface $descriptor)
    {

        // start generating the proxy
        ob_start();
        require __DIR__ . DIRECTORY_SEPARATOR . 'Proxy' . DIRECTORY_SEPARATOR . 'RemoteProxy.dhtml';
        $content = ob_get_clean();

        // prepare the proxy's filename
        $filename = sprintf('%s/%s', $this->getApplication()->getCacheDir(), $this->generateRemoteProxyFilename($descriptor));

        // query whether or not proxy's directory has to be created
        if (!is_dir($directory = dirname($filename))) {
            FileSystem::createDirectory($directory, 0755, true);
        }

        // write the proxy to the filesystem
        file_put_contents($filename, $content);

        // load the application instance
        $application = $this->getApplication();

        // register the proxy in the naming directory
        $application->getNamingDirectory()
                    ->bind(
                        sprintf('php:global/%s/%s/proxy', $application->getUniqueName(), $descriptor->getName()),
                        sprintf('%sRemoteProxy', $descriptor->getClassName())
                    );
    }

    /**
     * Generates the method signature based on the passed reflection method.
     *
     * @param \ReflectionMethod $reflectionMethod The reflection method to generate the proxy for
     *
     * @return string The method signature as string
     */
    protected function generateMethodSignature(\ReflectionMethod $reflectionMethod)
    {

        // initialize the array for the method params
        $params = array();

        // iterate over the reflection method's parameters
        foreach ($reflectionMethod->getParameters() as $reflectionParameter) {
            // initialize the param with the type hint, if specified
            $param = '';
            if ($reflectionParameter->hasType()) {
                $param .= sprintf('%s ', $this->generateType($reflectionParameter->getType(), $reflectionMethod));
            }

            // add the by reference symbol, if necessary
            if ($reflectionParameter->isPassedByReference()) {
                $param .= '&';
            }

            // add the symbol for a variable number of arguments, if necessary
            if ($reflectionParameter->isVariadic()) {
                $param .= '...';
            }

            // prepare the parameter name
            $param .= sprintf('$%s', $reflectionParameter->getName());

            // query whether or not the parameter has a default value
            if ($reflectionParameter->isDefaultValueAvailable()) {
                $param .= sprintf(' = %s', $this->generateDefaultValue($reflectionParameter));
            } elseif ($reflectionParameter->isOptional() && !$reflectionParameter->isVariadic()) {
                $param .= ' = null';
            }

            // append the parameter to the array
            $params[] = $param;
        }

        // implode the paramters and return them as string
        return implode(', ', $params);
    }

    /**
     * Generates the source code of the passed parameter's default value.
     *
     * @param \ReflectionParameter $reflectionParameter The parameter to generate the default value for
     *
     * @return string The default value as string
     */
    protected function generateDefaultValue(\ReflectionParameter $reflectionParameter)
    {

        // the constants of the class itself can be used, as they've been resolved already
        $defaultValue = $reflectionParameter->getDefaultValue();

        // objects (new in initializers) can not be exported, enum cases can
        if (is_object($defaultValue) && !$defaultValue instanceof \UnitEnum) {
            return 'null';
        }

        // return the exported value
        return var_export($defaultValue, true);
    }

    /**
     * Generates the source code of the passed type, without loading the classes it consists of.
     *
     * @param \ReflectionType   $reflectionType   The type to generate the source code for
     * @param \ReflectionMethod $reflectionMethod The method the type belongs to
     *
     * @return string The type as string
     */
    protected function generateType(\ReflectionType $reflectionType, \ReflectionMethod $reflectionMethod)
    {

        // combined types consist of other types
        if ($reflectionType instanceof \ReflectionUnionType) {
            return implode('|', array_map(function ($type) use ($reflectionMethod) {
                $source = $this->generateType($type, $reflectionMethod);
                return $type instanceof \ReflectionIntersectionType ? sprintf('(%s)', $source) : $source;
            }, $reflectionType->getTypes()));
        }
        if ($reflectionType instanceof \ReflectionIntersectionType) {
            return implode('&', array_map(function ($type) use ($reflectionMethod) {
                return $this->generateType($type, $reflectionMethod);
            }, $reflectionType->getTypes()));
        }

        // load the name, self and parent have another meaning in the proxy
        $name = $reflectionType->getName();
        if ($name === 'self') {
            $name = sprintf('\\%s', $reflectionMethod->getDeclaringClass()->getName());
        } elseif ($name === 'parent') {
            $name = sprintf('\\%s', $reflectionMethod->getDeclaringClass()->getParentClass()->getName());
        } elseif ($reflectionType->isBuiltin() === false && $name !== 'static') {
            $name = sprintf('\\%s', $name);
        }

        // prepend the question mark for types, that allow NULL
        if ($reflectionType->allowsNull() && $name !== 'mixed' && $name !== 'null') {
            $name = sprintf('?%s', $name);
        }
        return $name;
    }

    /**
     * Generates the return type of the passed method, which has to be compatible with the interfaces of the proxy.
     *
     * @param \ReflectionMethod $reflectionMethod The method to generate the return type for
     *
     * @return string The return type as string
     */
    protected function generateReturnType(\ReflectionMethod $reflectionMethod)
    {

        // the methods of PHP's own interfaces have a tentative return type only
        $reflectionType = $reflectionMethod->getReturnType();
        if ($reflectionType === null) {
            return '';
        }

        // the proxy returns itself for methods with a fluent interface, which are no instance of the original class
        return sprintf(': %s', $this->generateType($reflectionType, $reflectionMethod));
    }

    /**
     * Generates the statement, that has to be executed after the remote method call.
     *
     * @param \ReflectionMethod $reflectionMethod The method to generate the statement for
     *
     * @return string Either return, or an empty string for methods without a return value
     */
    protected function generateReturn(\ReflectionMethod $reflectionMethod)
    {
        $reflectionType = $reflectionMethod->getReturnType();
        $noValue = $reflectionType instanceof \ReflectionNamedType && in_array($reflectionType->getName(), array('void', 'never'));
        return $noValue ? '' : 'return ';
    }

    /**
     * Generate the method parameters that'll be passed to the __call method.
     *
     * @param \ReflectionMethod $reflectionMethod The reflection method to generate the parameters for
     *
     * @return string The method parameters as string
     */
    protected function generateMethodParams(\ReflectionMethod $reflectionMethod)
    {

        // initialize the array for the params
        $params = array();

        // assembler the parameters
        foreach ($reflectionMethod->getParameters() as $reflectionParameter) {
            $params[] = sprintf('%s$%s', $reflectionParameter->isVariadic() ? '...' : '', $reflectionParameter->getName());
        }

        // implode and return them
        return implode(', ', $params);
    }

    /**
     * Generate the implements part of the class definition.
     *
     * @param \ReflectionClass $reflectionClass The reflection class to generate the implements part for
     *
     * @return string The implements part of the class definition
     */
    protected function generateImplements(\ReflectionClass $reflectionClass)
    {

        // load the class interfaces
        $interfaces = $reflectionClass->getInterfaces();

        // initialize the array for the
        $generateInterfaces = array();

        // iterate over the specified interfaces
        foreach ($interfaces as $interfaceName => $interface) {
            // clean them up to avoid doubles
            foreach ($generateInterfaces as $obj) {
                if ($obj->isSubclassOf($interface)) {
                    continue 2;
                }
            }

            // traversable interface can not be implemented directly, so ignore it
            if ($interface->getName() === 'Traversable') {
                continue;
            }

            // append the interface
            $generateInterfaces[sprintf('\\%s', $interfaceName)] = $interface;
        }

        // implode the interfaces and return them as string
        return implode(', ', array_keys($generateInterfaces));
    }

    /**
     * Return's the remote proxy's class name.
     *
     * @param \ReflectionClass $reflectionClass The reflection class to return the remote proxy's class name for
     *
     * @return string The remote proxy's class name
     */
    protected function generateRemoteProxyClassName(\ReflectionClass $reflectionClass)
    {
        return sprintf('%sRemoteProxy', $reflectionClass->getShortName());
    }

    /**
     * Return's the remote proxy's filename.
     *
     * @param \AppserverIo\Psr\Deployment\DescriptorInterface $descriptor The reflection class to return the remote proxy's filename for
     *
     * @return string The remote proxy's filename
     */
    protected function generateRemoteProxyFilename(DescriptorInterface $descriptor)
    {
        return sprintf('%sRemoteProxy.php', str_replace('\\', '/', $descriptor->getClassName()));
    }
}
