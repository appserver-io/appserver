<?php

/**
 * AppserverIo\Appserver\ServletEngine\Utils\ErrorUtil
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
 * @copyright 2015 TechDivision GmbH <info@appserver.io>
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */

namespace AppserverIo\Appserver\ServletEngine\Utils;

use AppserverIo\Lang\Strng;
use AppserverIo\Lang\Boolean;
use AppserverIo\Psr\Servlet\ServletException;
use AppserverIo\Psr\Servlet\ServletContextInterface;
use AppserverIo\Psr\Servlet\Utils\RequestHandlerKeys;
use AppserverIo\Psr\Servlet\Http\HttpServletRequestInterface;
use AppserverIo\Psr\Servlet\Http\HttpServletResponseInterface;
use AppserverIo\Appserver\ServletEngine\RequestHandler;
use AppserverIo\Appserver\Core\Utilities\LoggerUtils;

/**
 * Utility class that providing functionality to handle PHP errors.
 *
 * @author    Tim Wagner <tw@appserver.io>
 * @copyright 2015 TechDivision GmbH <info@appserver.io>
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */
class ErrorUtil extends \AppserverIo\Appserver\Core\Utilities\ErrorUtil
{

    /**
     * Create's a new error instance from the passed exception.
     *
     * @param \Throwable $e The exception to create the error instance from
     *
     * @return \AppserverIo\Appserver\Core\Utilities\ErrorInterface The error instance
     */
    public function fromException(\Throwable $e)
    {
        $this->flattenExceptionBacktrace($e);
        // other codes, e. g. those of a database, are no HTTP status codes
        $statusCode = in_array($e->getCode(), range(100, 599), true) ? $e->getCode() : 500;
        return new Error(E_EXCEPTION, $e->__toString(), $e->getFile(), $e->getLine(), $statusCode, $e);
    }

    /**
     * Create's a new error instance with the values from the passed array.
     *
     * @param array $error The array containing the error information
     *
     * @return \AppserverIo\Appserver\Core\Utilities\ErrorInterface The error instance
     */
    public function fromArray(array $error)
    {

        // extract the array with the error information
        list ($type, $message, $file, $line) = array_values($error);

        // initialize and return the error instance
        return new Error($type, $message, $file, $line, ErrorUtil::singleton()->isFatal($type) ? 500 : 0);
    }

    /**
     * This method finally handles all PHP and user errors as well as the exceptions that
     * have been thrown through the servlet processing.
     *
     * @param \AppserverIo\Appserver\ServletEngine\RequestHandler        $requestHandler  The request handler instance
     * @param \AppserverIo\Psr\Servlet\Http\HttpServletRequestInterface  $servletRequest  The actual request instance
     * @param \AppserverIo\Psr\Servlet\Http\HttpServletResponseInterface $servletResponse The actual request instance
     *
     * @return void
     */
    public function handleErrors(
        RequestHandler $requestHandler,
        HttpServletRequestInterface $servletRequest,
        HttpServletResponseInterface $servletResponse
    ) {

        // return immediately if we don't have any errors
        if (sizeof($errors = $requestHandler->getErrors()) === 0) {
            return;
        }

        // iterate over the errors to process each of them
        foreach ($errors as $error) {
            // prepare the error message
            $message = $this->prepareMessage($error);

            // query whether or not we have to log the error
            if (Boolean::valueOf(new Strng(ini_get('log_errors')))->booleanValue()) {
                LoggerUtils::log(ErrorUtil::mapLogLevel($error), $message);
            }

            // we prepend the errors to the body stream if display_errors is on
            if (Boolean::valueOf(new Strng(ini_get('display_errors')))->booleanValue()) {
                $bodyContent = $servletResponse->getBodyContent();
                $servletResponse->resetBodyStream();
                $servletResponse->appendBodyStream(sprintf('%s<br/>%s', $message, $bodyContent));
            }

            // query whether or not, the error has an status code
            if ($statusCode = $error->getStatusCode()) {
                $servletResponse->setStatusCode($statusCode);
            }
        }

        // query whether or not we've a client or an server error
        if ($servletResponse->getStatusCode() > 399) {
            try {
                // create a local copy of the application
                $application = $servletRequest->getContext();

                // inject the application and servlet response
                $servletRequest->injectResponse($servletResponse);
                $servletRequest->injectContext($application);

                // load the servlet context instance
                $servletManager = $application->search(ServletContextInterface::IDENTIFIER);

                // initialize the request URI for the error page to be rendered
                $requestUri = null;

                // iterate over the configured error pages to find a matching one
                foreach ($servletManager->getErrorPages() as $errorCodePattern => $errorPage) {
                    // query whether or not we found an error page configured for the actual status code
                    if (fnmatch($errorCodePattern, $servletResponse->getStatusCode())) {
                        $requestUri = $errorPage;
                        break;
                    }
                }

                // query whether or not we've an found a configured error page
                if ($requestUri == null) {
                    throw new ServletException(
                        sprintf(
                            'Please configure an error page for status code %s',
                            $servletResponse->getStatusCode()
                        )
                    );
                }

                // initialize the request URI
                $servletRequest->setRequestUri($requestUri);
                // prepare the request with the new data
                $servletRequest->prepare();
                // reset the body stream to remove content, that has already been appended
                $servletResponse->resetBodyStream();
                // we add the filtered errors (status code > 399) to the servlet request
                $servletRequest->setAttribute(
                    RequestHandlerKeys::ERROR_MESSAGES,
                    array_filter($errors, function ($message) {
                        return $message->getStatusCode() > 399;
                    })
                );
                // load the servlet path
                $servletPath = $servletRequest->getServletPath();
                // load and process the servlet
                $servlet = $servletManager->lookup($servletPath);
                $servlet->service($servletRequest, $servletResponse);

            } catch (\Throwable $e) {
                // finally log the exception
                $application->getInitialContext()->getSystemLogger()->critical($e->__toString());
                // append the exception message to the body stream
                $servletResponse->appendBodyStream($e->__toString());
            }
        }
    }

    /**
     * Flattens an exception in order to enable serialization.
     *
     * @param \Throwable $exception The exception to flatten
     *
     * @return void
     * @throws \ReflectionException
     */
    public function flattenExceptionBacktrace(\Throwable $exception)
    {
        do {
            // errors and exceptions have a private member each
            $traceProperty = new \ReflectionProperty($exception instanceof \Error ? \Error::class : \Exception::class, 'trace');
            $trace = $traceProperty->getValue($exception);
            foreach ($trace as $i => $call) {
                if (isset($call['args'])) {
                    array_walk_recursive($call['args'], array($this, 'flatten'));
                    $trace[$i]['args'] = $call['args'];
                }
            }
            $traceProperty->setValue($exception, $trace);
        } while ($exception = $exception->getPrevious());
    }

    /**
     * Flattens a value reference.
     *
     * @param mixed $value The reference of the value to flatten
     * @param mixed $key   The key parameter
     *
     * @return void
     * @throws \ReflectionException
     */
    public function flatten(&$value, $key)
    {
        if ($value instanceof \Closure) {
            $closureReflection = new \ReflectionFunction($value);
            $value = sprintf(
                '(Closure at %s:%s)',
                $closureReflection->getFileName(),
                $closureReflection->getStartLine()
            );
        } elseif (is_object($value)) {
            $value = sprintf('object(%s)', get_class($value));
        } elseif (is_resource($value)) {
            $value = sprintf('resource(%s)', get_resource_type($value));
        }
    }
}
