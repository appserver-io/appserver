<?php

namespace Hello;

use AppserverIo\Psr\EnterpriseBeans\Annotations as EPB;

/**
 * @EPB\Singleton
 */
class Counter extends \Stackable
{
    protected $visitors = 0;

    public function next()
    {
        return $this->synchronized(fn () => ++$this->visitors);
    }
}
