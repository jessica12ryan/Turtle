<?php

namespace App\Controllers;

class RouterTestController
{
    public function ping(string $id = ''): void
    {
        echo "pong:$id";
    }
}
