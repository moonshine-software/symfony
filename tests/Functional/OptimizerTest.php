<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Contracts\Core\DependencyInjection\OptimizerCollectionContract;

final class OptimizerTest extends FunctionalTestCase
{
    /** The cache file lives in the kernel cache dir, not in a system-wide directory such as /var/cache */
    public function testCachePathIsInsideKernelCacheDir(): void
    {
        $optimizer = static::getContainer()->get(OptimizerCollectionContract::class);

        self::assertStringStartsWith(static::getContainer()->getParameter('kernel.cache_dir'), $optimizer->getCachePath());
        self::assertFalse($optimizer->hasCache());
    }
}
