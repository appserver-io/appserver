<?php

/**
 * AppserverIo\Appserver\ServletEngine\Http\ChunkedStreamWrapperTest
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * PHP version 8
 *
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */

namespace AppserverIo\Appserver\ServletEngine\Http;

/**
 * Test for the stream that encodes the parts of a streamed response.
 *
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 */
class ChunkedStreamWrapperTest extends \PHPUnit\Framework\TestCase
{

    /**
     * Tests that a part can be read before the next one is there.
     *
     * @return void
     */
    public function testReadsPartsAsTheyCome()
    {
        $channel = new \Fhreads\Queue();
        $stream = ChunkedStreamWrapper::open($channel);

        $channel->put('hello');
        $this->assertSame("5\r\nhello\r\n", fread($stream, 4096));
        $this->assertFalse(feof($stream));
        $channel->put('0');
        $this->assertSame("1\r\n0\r\n", fread($stream, 4096));
        $channel->put(false);
        $this->assertSame("0\r\n\r\n", fread($stream, 4096));
        $this->assertSame('', fread($stream, 4096));
        $this->assertTrue(feof($stream));
    }

    /**
     * Tests that parts, which are longer than what is read at once, arrive completely.
     *
     * @return void
     */
    public function testReadsLongParts()
    {
        $part = random_bytes(100000);
        $channel = new \Fhreads\Queue();
        $channel->put($part);
        $channel->close();
        $this->assertSame(sprintf("%x\r\n%s\r\n0\r\n\r\n", 100000, $part), stream_get_contents(ChunkedStreamWrapper::open($channel)));
    }
}
