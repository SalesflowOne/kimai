<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests;

use App\Kernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Kernel::class)]
class KernelTest extends TestCase
{
    public function testBuild(): void
    {
        $sut = new Kernel('test', false);
        self::assertStringEndsWith('var/cache/test', $sut->getCacheDir());
        self::assertStringEndsWith('var/cache/test', $sut->getBuildDir());
        self::assertStringEndsWith('var/log', $sut->getLogDir());
    }

    public function testCacheAndLogDirCanBeRedirected(): void
    {
        $previousCache = $_SERVER['APP_CACHE_DIR'] ?? null;
        $previousLog = $_SERVER['APP_LOG_DIR'] ?? null;

        $_SERVER['APP_CACHE_DIR'] = '/tmp/kimai/cache/';
        $_SERVER['APP_LOG_DIR'] = '/tmp/kimai/log/';

        try {
            $sut = new Kernel('prod', false);
            // the writable runtime cache and the log directory are redirected ...
            self::assertSame('/tmp/kimai/cache/prod', $sut->getCacheDir());
            self::assertSame('/tmp/kimai/log', $sut->getLogDir());
            // ... but the read-only build artifacts stay inside the project
            self::assertStringEndsWith('var/cache/prod', $sut->getBuildDir());
            self::assertStringNotContainsString('/tmp/', $sut->getBuildDir());
        } finally {
            if ($previousCache === null) {
                unset($_SERVER['APP_CACHE_DIR']);
            } else {
                $_SERVER['APP_CACHE_DIR'] = $previousCache;
            }
            if ($previousLog === null) {
                unset($_SERVER['APP_LOG_DIR']);
            } else {
                $_SERVER['APP_LOG_DIR'] = $previousLog;
            }
        }
    }

    public function testEmptyRuntimeDirFallsBackToDefault(): void
    {
        $previousCache = $_SERVER['APP_CACHE_DIR'] ?? null;
        $_SERVER['APP_CACHE_DIR'] = '';

        try {
            $sut = new Kernel('test', false);
            self::assertStringEndsWith('var/cache/test', $sut->getCacheDir());
        } finally {
            if ($previousCache === null) {
                unset($_SERVER['APP_CACHE_DIR']);
            } else {
                $_SERVER['APP_CACHE_DIR'] = $previousCache;
            }
        }
    }
}
