<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Page tests check the server's answer; they must not depend on a frontend build or a running dev server.
        $this->withoutVite();
        // Test processes run side by side, and some write real files (sitemaps): each gets a folder of its own.
        config(['filesystems.disks.local.root' => storage_path('framework/testing/local-'.($_SERVER['TEST_TOKEN'] ?? '0'))]);
    }
}
