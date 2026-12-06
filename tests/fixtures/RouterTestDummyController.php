<?php

namespace App\Controllers;

class RouterTestDummyController
{
    public static array $calls = [];

    public function hello(string $id = ''): void
    {
        self::$calls[] = ['hello', $id];
    }

    public function plain(): void
    {
        self::$calls[] = ['plain'];
    }
}
