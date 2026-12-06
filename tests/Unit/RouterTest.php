<?php

namespace Tests\Unit;

use App\Core\Router;
use Tests\TestCase;

final class RouterTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/fixtures/RouterTestDummyController.php';
    }
    protected function setUp(): void
    {
        parent::setUp();
        \App\Controllers\RouterTestDummyController::$calls = [];
    }

    public function testDispatchCallsMatchingGetRoute(): void
    {
        $router = new Router();
        $router->get('/dummy/hello/{id}', 'RouterTestDummyController@hello');

        $router->dispatch('GET', '/dummy/hello/42');

        self::assertSame([['hello', '42']], \App\Controllers\RouterTestDummyController::$calls);
    }

    public function testDispatchCallsMatchingPostRoute(): void
    {
        $router = new Router();
        $router->post('/dummy/plain', 'RouterTestDummyController@plain');

        $router->dispatch('POST', '/dummy/plain?x=1');

        self::assertSame([['plain']], \App\Controllers\RouterTestDummyController::$calls);
    }

    public function testDispatchIgnoresMethodMismatchAndFallsThroughTo404(): void
    {
        $router = new Router();
        $router->get('/dummy/plain', 'RouterTestDummyController@plain');

        ob_start();
        $router->dispatch('POST', '/dummy/plain');
        $out = (string) ob_get_clean();

        self::assertSame([], \App\Controllers\RouterTestDummyController::$calls);
        self::assertSame(404, http_response_code());
        self::assertStringContainsString('Not Found', $out);
    }

    public function testDispatch404ForUnknownRoute(): void
    {
        $router = new Router();

        ob_start();
        $router->dispatch('GET', '/no-such-route');
        $out = (string) ob_get_clean();

        self::assertSame(404, http_response_code());
        self::assertNotSame('', $out);
    }

    public function testDispatchThrowsForInvalidHandlerFormat(): void
    {
        $router = new Router();
        $router->get('/bad', 'NoAtSign');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("must be in 'Controller@method' format");
        $router->dispatch('GET', '/bad');
    }

    public function testDispatchThrowsForMissingController(): void
    {
        $router = new Router();
        $router->get('/missing', 'DoesNotExistController@index');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('not found');
        $router->dispatch('GET', '/missing');
    }

    public function testDispatchNormalizesTrailingSlash(): void
    {
        $router = new Router();
        $router->get('/dummy/plain', 'RouterTestDummyController@plain');

        $router->dispatch('GET', '/dummy/plain/');

        self::assertSame([['plain']], \App\Controllers\RouterTestDummyController::$calls);
    }
}
