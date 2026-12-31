<?php

/**
 * \AppserverIo\Appserver\ServletEngine\ServletEngine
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

namespace AppserverIo\Appserver\ServletEngine;

use AppserverIo\Http\HttpResponseStates;
use AppserverIo\Psr\HttpMessage\RequestInterface;
use AppserverIo\Psr\HttpMessage\ResponseInterface;
use AppserverIo\Server\Dictionaries\ModuleHooks;
use AppserverIo\Server\Dictionaries\ServerVars;
use AppserverIo\Server\Interfaces\RequestContextInterface;
use AppserverIo\Server\Interfaces\ServerContextInterface;
use AppserverIo\Server\Exceptions\ModuleException;
use AppserverIo\Appserver\ServletEngine\Http\Request;
use AppserverIo\Appserver\ServletEngine\Http\ChunkedStreamWrapper;
use AppserverIo\Appserver\ServletEngine\Http\Response;
use AppserverIo\Psr\HttpMessage\Protocol;

/**
 * A servlet engine implementation.
 *
 * @author    Tim Wagner <tw@appserver.io>
 * @copyright 2015 TechDivision GmbH <info@appserver.io>
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 *
 * @property \AppserverIo\Server\Interfaces\ServerContextInterface $serverContext The servers context instance
 */
class ServletEngine extends AbstractServletEngine
{

    /**
     * The server context.
     *
     * @var mixed
     */
    protected $serverContext;

    /**
     * The unique module name in the web server context.
     *
     * @var string
     */
    const MODULE_NAME = 'servlet';

    /**
     * Timeout to wait for a free request handler: 1 s
     *
     * @var integer
     */
    const REQUEST_HANDLER_WAIT_TIMEOUT = 1000000;

    /**
     * Number of parts of a streamed response that wait for a slow client, before the servlet has to wait
     *
     * @var integer
     */
    const STREAM_CAPACITY = 16;

    /**
     * Time to wait for a servlet, before checking that its thread is still running: 1 s
     *
     * @var integer
     */
    const STREAM_WAIT_TIMEOUT = 1000000;

    /**
     * The request handler that is still streaming its response.
     *
     * @var \AppserverIo\Appserver\ServletEngine\RequestHandler|null
     */
    protected $streaming;

    /**
     * Returns the module name.
     *
     * @return string The module name
     */
    public function getModuleName()
    {
        return ServletEngine::MODULE_NAME;
    }

    /**
     * Initializes the module.
     *
     * @param \AppserverIo\Server\Interfaces\ServerContextInterface $serverContext The servers context instance
     *
     * @return void
     * @throws \AppserverIo\Server\Exceptions\ModuleException
     */
    public function init(ServerContextInterface $serverContext)
    {
        try {
            // set the servlet context
            $this->serverContext = $serverContext;

            // initialize the servlet engine
            $this->initValves();
            $this->initHandlers();
            $this->initApplications();

        } catch (\Throwable $e) {
            throw new ModuleException($e);
        }
    }

    /**
     * Process servlet request.
     *
     * @param \AppserverIo\Psr\HttpMessage\RequestInterface          $request        A request object
     * @param \AppserverIo\Psr\HttpMessage\ResponseInterface         $response       A response object
     * @param \AppserverIo\Server\Interfaces\RequestContextInterface $requestContext A requests context instance
     * @param integer                                                $hook           The current hook to process logic for
     *
     * @return boolean
     *
     * @throws \AppserverIo\Server\Exceptions\ModuleException
     */
    public function process(
        RequestInterface $request,
        ResponseInterface $response,
        RequestContextInterface $requestContext,
        $hook
    ) {

        // the response has been sent or the client is gone, so wait until the servlet has finished
        if (ModuleHooks::RESPONSE_POST === $hook && $this->streaming) {
            $this->streaming->channel->close();
            $this->streaming->join();
            $this->streaming = null;
            return;
        }

        // if false hook is coming do nothing
        if (ModuleHooks::REQUEST_POST !== $hook) {
            return;
        }

        // check if we are the handler that has to process this request
        if ($requestContext->getServerVar(ServerVars::SERVER_HANDLER) !== $this->getModuleName()) {
            return;
        }

        // load the application associated with this request
        $application = $this->findRequestedApplication($requestContext);

        // check if the application has already been connected
        if ($application->isConnected() === false) {
            throw new \Exception(sprintf('Application %s has not connected yet', $application->getName()), 503);
        }

        // create a copy of the valve instances
        $valves = $this->valves;
        $handlers = $this->handlers;

        // create a new request instance from the HTTP request
        $servletRequest = new Request();
        $servletRequest->injectHandlers($handlers);
        $servletRequest->injectHttpRequest($request);
        $servletRequest->injectServerVars($requestContext->getServerVars());
        $servletRequest->init();

        // initialize servlet response
        $servletResponse = new Response();
        $servletResponse->init();

        // HTTP/1.0 does not know the transfer coding, that is necessary to stream a response
        $channel = new \Fhreads\Queue(ServletEngine::STREAM_CAPACITY);
        if ($request->getVersion() === Protocol::VERSION_1_1) {
            $servletResponse->injectChannel($channel);
        }

        // initialize the request handler instance
        $requestHandler = new RequestHandler();
        $requestHandler->injectValves($valves);
        $requestHandler->injectApplication($application);
        $requestHandler->injectRequest($servletRequest);
        $requestHandler->injectResponse($servletResponse);
        $requestHandler->injectChannel($channel);
        $requestHandler->start(PTHREADS_INHERIT_NONE|PTHREADS_INHERIT_CONSTANTS);

        // wait until the servlet has finished or sends the first part of its response
        do {
            $running = $requestHandler->isRunning();
            $head = $channel->take(ServletEngine::STREAM_WAIT_TIMEOUT);
        } while ($head === null && $running);

        if (is_array($head)) {
            // the servlet is still running, the web server sends the parts of the body as they come
            list ($statusCode, $reasonPhrase, $version, $headers, $cookies) = $head;
            $response->setStatusCode($statusCode);
            $response->setStatusReasonPhrase($reasonPhrase);
            $response->setVersion($version);
            foreach ($headers as $headerName => $headerValue) {
                $response->addHeader($headerName, $headerValue);
            }
            $response->setCookies($cookies);
            $response->removeHeader(Protocol::HEADER_CONTENT_LENGTH);
            $response->addHeader('Transfer-Encoding', 'chunked');
            $response->setBodyStream(ChunkedStreamWrapper::open($channel));
            $this->streaming = $requestHandler;
        } else {
            $requestHandler->join();
            // copy values to the HTTP response
            $requestHandler->copyToHttpResponse($response);
        }

        // append the servlet engine's signature
        $response->addHeader(Protocol::HEADER_X_POWERED_BY, get_class($this), true);

        // set response state to be dispatched after this without calling other modules process
        $response->setState(HttpResponseStates::DISPATCH);
    }
}
