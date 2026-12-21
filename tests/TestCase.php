<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Page tests check the server's answer; they must not depend on a frontend build or a running dev server.
        $this->withoutVite();
        // Test processes run side by side, and some write real files (sitemaps): each gets a folder of its own.
        config(['filesystems.disks.local.root' => storage_path('framework/testing/local-'.($_SERVER['TEST_TOKEN'] ?? '0'))]);
        // Image storage (SCREENSHOT_DISK in phpunit.xml): never the real bucket, whatever .env.testing contains.
        Storage::fake('s3');
    }
}
