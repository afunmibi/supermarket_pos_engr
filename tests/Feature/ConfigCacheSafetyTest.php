<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfigCacheSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_test_suite_never_touches_the_production_database(): void
    {
        $connection = config('database.default');
        $database = config('database.connections.'.$connection.'.database');

        fwrite(STDERR, "\nDB CONNECTION: {$connection} / {$database}\n");
        fwrite(STDERR, 'CONFIG CACHED: '.(app()->configurationIsCached() ? 'yes' : 'no')."\n");

        $this->assertSame('sqlite', $connection, 'Tests must never run against MySQL.');
        $this->assertSame(':memory:', $database, 'Tests must never run against a real database file.');
        $this->assertFalse(
            app()->configurationIsCached(),
            'The production config cache must not be used during tests.'
        );
    }
}
