<?php

/**
 * AppserverIo\Appserver\ServletEngine\Http\ChunkedStreamWrapper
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
 * A stream wrapper to read the parts of a body from, that a servlet sends with flush(). Each part becomes a chunk of the
 * transfer coding "chunked". Reading waits for the next part, so the web server can send the stream like every other body.
 *
 * Use open() to get a stream. PHP itself creates the instance when the stream is opened, and calls the stream_*() methods
 * by their names, for example stream_read() for fread(). The names are therefore given by PHP, which has neither an
 * interface nor a base class for stream wrappers.
 *
 * @license   http://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://github.com/appserver-io/appserver
 * @link      http://www.appserver.io
 * @see       https://www.php.net/manual/en/class.streamwrapper.php
 */
class ChunkedStreamWrapper
{

    /**
     * The name of the stream wrapper.
     *
     * @var string
     */
    const SCHEME = 'appserver-chunked';

    /**
     * The stream context, set by PHP.
     *
     * @var resource
     */
    public $context;

    /**
     * The channel the servlet writes the parts of the body to.
     *
     * @var \Fhreads\Queue
     */
    protected $channel;

    /**
     * What has been taken from the channel, but not been read yet.
     *
     * @var string
     */
    protected $buffer = '';

    /**
     * TRUE as soon as the last part has been taken from the channel.
     *
     * @var boolean
     */
    protected $finished = false;

    /**
     * Opens a stream that reads from the passed channel.
     *
     * @param \Fhreads\Queue $channel The channel
     *
     * @return resource The stream
     */
    public static function open(\Fhreads\Queue $channel)
    {
        // every thread has stream wrappers of its own
        if (in_array(ChunkedStreamWrapper::SCHEME, stream_get_wrappers()) === false) {
            stream_wrapper_register(ChunkedStreamWrapper::SCHEME, ChunkedStreamWrapper::class);
        }

        $context = stream_context_create(array(ChunkedStreamWrapper::SCHEME => array('channel' => $channel)));
        return fopen(ChunkedStreamWrapper::SCHEME . '://', 'r', false, $context);
    }

    // phpcs:disable PSR1.Methods.CamelCapsMethodName -- PHP defines the names of these methods

    /**
     * Opens the stream.
     *
     * @param string  $path       The path, not used
     * @param string  $mode       The mode, not used
     * @param integer $options    The options, not used
     * @param string  $openedPath The opened path, not used
     *
     * @return boolean Always TRUE
     */
    public function stream_open($path, $mode, $options, &$openedPath)
    {
        $this->channel = stream_context_get_options($this->context)[ChunkedStreamWrapper::SCHEME]['channel'];
        return true;
    }

    /**
     * Returns the next bytes and waits for them if necessary.
     *
     * @param integer $count The maximum number of bytes
     *
     * @return string The bytes
     */
    public function stream_read($count)
    {
        if ($this->buffer === '' && $this->finished === false) {
            // everything but a string marks the end of the body
            $part = $this->channel->take();
            $this->finished = is_string($part) === false;
            $this->buffer = $this->finished ? "0\r\n\r\n" : sprintf("%x\r\n%s\r\n", strlen($part), $part);
        }

        $bytes = substr($this->buffer, 0, $count);
        $this->buffer = substr($this->buffer, strlen($bytes));
        return $bytes;
    }

    /**
     * Queries whether everything has been read.
     *
     * @return boolean TRUE if there is nothing left, else FALSE
     */
    public function stream_eof()
    {
        return $this->finished && $this->buffer === '';
    }

    /**
     * Returns information about the stream, there is none because its length is unknown.
     *
     * @return array Always an empty array
     */
    public function stream_stat()
    {
        return array();
    }

    // phpcs:enable
}
