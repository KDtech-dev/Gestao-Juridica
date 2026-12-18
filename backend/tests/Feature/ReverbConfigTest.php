<?php

namespace Tests\Feature;

use Tests\TestCase;

class ReverbConfigTest extends TestCase
{
    private function loadWith(array $env): array
    {
        $keys = ['APP_ENV', 'REVERB_ALLOWED_ORIGINS', 'REVERB_APP_RATE_LIMITING_ENABLED', 'REVERB_APP_RATE_LIMIT_MAX_ATTEMPTS'];
        $previous = [];

        foreach ($keys as $key) {
            $previous[$key] = getenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);
        }

        foreach ($env as $key => $value) {
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv("{$key}={$value}");
        }

        try {
            return (require config_path('reverb.php'))['apps']['apps'][0];
        } finally {
            foreach ($keys as $key) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);

                if ($previous[$key] !== false) {
                    $_ENV[$key] = $_SERVER[$key] = $previous[$key];
                    putenv("{$key}={$previous[$key]}");
                }
            }
        }
    }

    public function test_origins_come_from_env_and_never_default_to_wildcard(): void
    {
        $this->assertSame([], $this->loadWith(['APP_ENV' => 'production'])['allowed_origins']);
        $this->assertSame(['localhost'], $this->loadWith(['APP_ENV' => 'local'])['allowed_origins']);

        $app = $this->loadWith([
            'APP_ENV' => 'production',
            'REVERB_ALLOWED_ORIGINS' => 'https://app.example.test/, *.example.test ,',
        ]);

        $this->assertSame(['app.example.test', '*.example.test'], $app['allowed_origins']);
        $this->assertNotContains('*', $app['allowed_origins']);
    }

    public function test_rate_limiting_is_on_by_default_and_configurable(): void
    {
        $default = $this->loadWith(['APP_ENV' => 'production'])['rate_limiting'];

        $this->assertTrue($default['enabled']);
        $this->assertSame(60, $default['max_attempts']);
        $this->assertSame(60, $default['decay_seconds']);

        $custom = $this->loadWith([
            'APP_ENV' => 'production',
            'REVERB_APP_RATE_LIMITING_ENABLED' => 'false',
            'REVERB_APP_RATE_LIMIT_MAX_ATTEMPTS' => '120',
        ])['rate_limiting'];

        $this->assertFalse($custom['enabled']);
        $this->assertSame(120, $custom['max_attempts']);
    }

    public function test_env_example_has_no_reverb_secret_and_keeps_log_broadcaster(): void
    {
        $example = file_get_contents(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^REVERB_APP_SECRET=$/m', $example);
        $this->assertMatchesRegularExpression('/^BROADCAST_CONNECTION=log$/m', $example);
    }
}
