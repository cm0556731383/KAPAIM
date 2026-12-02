<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Two guards (2026-12-02), after a test run with cached config reached the real
 * database and sent ~92 contact changes to the owner's real Smove list:
 *
 * 1. Tests run only on the in-memory sqlite database. Cached config (artisan
 *    optimize / config:cache) ignores phpunit.xml's overrides, so it stops the run.
 * 2. No test reaches the internet (Smove, SUMIT, anything). A call not covered by
 *    Http::fake() throws. Only an explicit opt-in lifts it:
 *    TESTS_ALLOW_EXTERNAL_HTTP=yes — never set it without the owner's approval.
 */
abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        if ($app->configurationIsCached()) {
            throw new RuntimeException('Config is cached (bootstrap/cache/config.php): tests would use the real database and keys. Run `php artisan config:clear` first.');
        }

        $default = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$default}.database");
        if ($default !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException("Tests must run on in-memory sqlite, not [{$default}: {$database}]. Stopped before touching it.");
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('TESTS_ALLOW_EXTERNAL_HTTP') !== 'yes') {
            Http::preventStrayRequests();
        }
    }
}
