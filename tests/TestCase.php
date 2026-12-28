<?php

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\ParallelTesting;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Separate fake disks, so suites running side by side do not empty each other's files.
        ParallelTesting::resolveTokenUsing(fn (): string => (string) getmypid());
        // A test that forgets to fake an API must fail, never spend money.
        Http::preventStrayRequests();
        $this->withoutVite();
        config(['services.ai' => ['openai' => 'sk-platform-openai-test', 'elevenlabs' => 'platform-eleven-test', 'replicate' => 'r8_platformtest']]);
    }

    public static function tearDownAfterClass(): void
    {
        (new Filesystem)->deleteDirectory(dirname(__DIR__).'/storage/framework/testing/disks/local_test_'.getmypid());
        parent::tearDownAfterClass();
    }
}
