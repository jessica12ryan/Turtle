<?php

namespace Tests;

class RedirectException extends \RuntimeException
{
    public function __construct(public readonly string $url)
    {
        parent::__construct('Redirected to ' . $url);
    }
}
