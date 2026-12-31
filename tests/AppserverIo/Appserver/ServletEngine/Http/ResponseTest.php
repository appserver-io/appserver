<?php

/**
 * AppserverIo\Appserver\ServletEngine\Http\ResponseTest
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * PHP version 5
 *
 * @author    Tim Wagner <tw@techdivision.com>
 * @copyright 2015 TechDivision GmbH <info@appserver.io>
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */

namespace AppserverIo\Appserver\ServletEngine\Http;

use AppserverIo\Http\HttpProtocol;

/**
 * Test for the response implementation.
 *
 * @author    Tim Wagner <tw@techdivision.com>
 * @copyright 2015 TechDivision GmbH <info@appserver.io>
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */
class ResponseTest extends \PHPUnit\Framework\TestCase
{

    /**
     * The response instance to test.
     *
     * @var \AppserverIo\Appserver\ServletEngine\Http\Response
     */
    protected $response;

    /**
     * Initializes the response instance to test.
     *
     * @return void
     */
    public function setUp(): void
    {
        $this->response = new Response();
    }

    /**
     * Tests the redirect method with default status code.
     *
     * @return void
     */
    public function testRedirectWithDefaultStatusCode()
    {
        $this->response->redirect($url = 'http://test.local');
        $this->assertSame($url, $this->response->getHeader(HttpProtocol::HEADER_LOCATION));
        $this->assertSame(301, $this->response->getStatusCode());
    }

    /**
     * Tests the redirect method with custom status code.
     *
     * @return void
     */
    public function testRedirectWithCustomStatusCode()
    {
        $this->response->redirect($url = 'http://test.local', $code = 302);
        $this->assertSame($url, $this->response->getHeader(HttpProtocol::HEADER_LOCATION));
        $this->assertSame($code, $this->response->getStatusCode());
    }

    /**
     * Tests that the headers are sent with the first part of the body only.
     *
     * @return void
     */
    public function testFlush()
    {
        $this->response->init();
        $this->response->injectChannel($channel = new \Fhreads\Queue());
        $this->response->setStatusCode(201);
        $this->response->addHeader('Content-Type', 'text/event-stream');
        $this->assertFalse($this->response->isCommitted());

        $this->response->appendBodyStream('one');
        $this->assertTrue($this->response->flush());
        $this->assertTrue($this->response->isCommitted());
        $this->response->appendBodyStream('two');
        $this->assertTrue($this->response->flush());

        list ($statusCode, , , $headers) = $channel->take(0);
        $this->assertSame(201, $statusCode);
        $this->assertSame('text/event-stream', $headers['Content-Type']);
        $this->assertSame('one', $channel->take(0));
        $this->assertSame('two', $channel->take(0));
        $this->assertNull($channel->take(0));
        $this->assertSame('', $this->response->getBodyContent());
    }

    /**
     * Tests that the servlet gets to know that the client is gone.
     *
     * @return void
     */
    public function testFlushWithoutClient()
    {
        $this->response->init();
        $this->response->injectChannel($channel = new \Fhreads\Queue());
        $channel->close();
        $this->response->appendBodyStream('one');
        $this->assertFalse($this->response->flush());
    }

    /**
     * Tests that the body is kept if the response can not be streamed.
     *
     * @return void
     */
    public function testFlushWithoutChannel()
    {
        $this->response->init();
        $this->response->appendBodyStream('one');
        $this->assertTrue($this->response->flush());
        $this->assertFalse($this->response->isCommitted());
        $this->assertSame('one', $this->response->getBodyContent());
    }
}
