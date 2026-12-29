<?php

namespace Hello;

use AppserverIo\Psr\EnterpriseBeans\Annotations as EPB;
use AppserverIo\Psr\Servlet\Annotations as SRV;
use AppserverIo\Psr\Servlet\Http\HttpServlet;
use AppserverIo\Psr\Servlet\Http\HttpServletRequestInterface;
use AppserverIo\Psr\Servlet\Http\HttpServletResponseInterface;

/**
 * @SRV\Route(name="hello", urlPattern={"/hello.do"})
 */
class HelloServlet extends HttpServlet
{
    /**
     * @EPB\EnterpriseBean(name="Counter")
     */
    protected $counter;

    public function doGet(HttpServletRequestInterface $request, HttpServletResponseInterface $response)
    {
        $response->appendBodyStream(sprintf("Hello, visitor number %d\n", $this->counter->next()));
    }
}
