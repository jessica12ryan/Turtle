<?php

namespace Tests\Integration;

final class AuthRateLimitIntegrationTest extends IntegrationTestCase
{
    private array $envBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->envBackup['TURTLE_E2E_NO_RATE_LIMIT'] = getenv('TURTLE_E2E_NO_RATE_LIMIT');
        putenv('TURTLE_E2E_NO_RATE_LIMIT');
    }

    protected function tearDown(): void
    {
        $v = $this->envBackup['TURTLE_E2E_NO_RATE_LIMIT'];
        if ($v === false) {
            putenv('TURTLE_E2E_NO_RATE_LIMIT');
        } else {
            putenv('TURTLE_E2E_NO_RATE_LIMIT=' . $v);
        }
        parent::tearDown();
    }

    public function testAuthRateLimitAllowsThenBlocksThenClears(): void
    {
        $key = 'test:rate:' . bin2hex(random_bytes(4));
        self::assertTrue(auth_rate_limit($key, 2, 60));
        self::assertTrue(auth_rate_limit($key, 2, 60));
        self::assertFalse(auth_rate_limit($key, 2, 60));

        auth_rate_limit_clear($key);
        self::assertTrue(auth_rate_limit($key, 2, 60));
    }

    public function testAuthRateLimitBypassedWhenEnvSet(): void
    {
        putenv('TURTLE_E2E_NO_RATE_LIMIT=1');
        $key = 'test:rate:bypass';
        self::assertTrue(auth_rate_limit($key, 1, 60));
        self::assertTrue(auth_rate_limit($key, 1, 60));
    }
}
