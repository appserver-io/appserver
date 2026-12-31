<?php

namespace Hello;

use AppserverIo\Psr\Servlet\Annotations as SRV;
use AppserverIo\Psr\Servlet\Http\HttpServlet;
use AppserverIo\Psr\Servlet\Http\HttpServletRequestInterface;
use AppserverIo\Psr\Servlet\Http\HttpServletResponseInterface;

/**
 * Sends three events, one every 300 milliseconds.
 *
 * @SRV\Route(name="stream", urlPattern={"/stream.do"})
 */
class StreamServlet extends HttpServlet
{
    public function doGet(HttpServletRequestInterface $request, HttpServletResponseInterface $response)
    {
        $response->addHeader('Content-Type', 'text/event-stream');
        for ($i = 1; $i <= 3; $i++) {
            if ($i > 1) {
                usleep(300000);
            }
            $response->appendBodyStream("data: $i\n\n");
            if ($response->flush() === false) {
                return;
            }
        }
        $response->appendBodyStream("data: end\n\n");
    }
}
