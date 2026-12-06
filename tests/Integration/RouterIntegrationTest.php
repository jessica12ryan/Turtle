<?php

namespace App\Controllers;

class __RouterTestController
{
    public function ping(string $id = ''): void
    {
        echo "pong:$id";
    }
}

namespace Tests\Integration;

use App\Core\Router;

final class RouterIntegrationTest extends IntegrationTestCase
{
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = $this->insertUser('router-admin@example.com', 'admin');
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    public function testDispatchesRouteWithParams(): void
    {
        $router = new Router();
        $router->get('/__test/{id}', '__RouterTestController@ping');
        ob_start();
        try {
            $router->dispatch('GET', '/__test/123?x=1');
        } finally {
            $out = (string) ob_get_clean();
        }
        self::assertSame('pong:123', $out);
    }

    public function testDispatch404RendersErrorPage(): void
    {
        $router = new Router();
        ob_start();
        try {
            $router->dispatch('GET', '/no-such-route');
        } finally {
            $out = (string) ob_get_clean();
        }
        self::assertSame(404, http_response_code());
        self::assertNotSame('', $out);
    }

    public function testGuestMiddlewareRedirectsWhenLoggedIn(): void
    {
        $router = new Router();
        $router->get('/guest-only', '__RouterTestController@ping', ['guest']);
        $_SESSION['user_id'] = $this->adminId;
        try {
            $router->dispatch('GET', '/guest-only');
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            self::assertStringContainsString('/home', $e->url);
        }
    }

    public function testAuthMiddlewareRedirectsWhenNotLoggedIn(): void
    {
        $router = new Router();
        $router->get('/private', '__RouterTestController@ping', ['auth']);
        unset($_SESSION['user_id']);
        try {
            $router->dispatch('GET', '/private');
            self::fail('expected redirect');
        } catch (\Tests\RedirectException $e) {
            self::assertStringContainsString('/login', $e->url);
        }
    }

    public function testAuthMiddlewareAllowsLoggedInUser(): void
    {
        $router = new Router();
        $router->get('/private', '__RouterTestController@ping', ['auth']);
        $_SESSION['user_id'] = $this->adminId;
        ob_start();
        try {
            $router->dispatch('GET', '/private');
        } finally {
            $out = (string) ob_get_clean();
        }
        self::assertSame('pong:', $out);
    }

    public function testBadHandlerFormatThrows(): void
    {
        $router = new Router();
        $router->get('/bad', 'HomeController');
        $this->expectException(\InvalidArgumentException::class);
        $router->dispatch('GET', '/bad');
    }

    public function testMissingControllerThrows(): void
    {
        $router = new Router();
        $router->get('/missing', 'NopeController@index');
        $this->expectException(\Exception::class);
        $router->dispatch('GET', '/missing');
    }

    public function testPostPutDeleteRoutesRegister(): void
    {
        $router = new Router();
        $router->post('/p', '__RouterTestController@ping');
        $router->put('/u', '__RouterTestController@ping');
        $router->delete('/d', '__RouterTestController@ping');
        ob_start();
        try {
            $router->dispatch('POST', '/p');
        } finally {
            $out = (string) ob_get_clean();
        }
        self::assertSame('pong:', $out);
    }
}
