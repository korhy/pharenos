<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The login, sign-up and reset forms are rate-limited by client IP, and the limiter state lives in
 * the cache (not in the rolled-back transaction). Each test gets its own IP so tests stay independent.
 */
trait FreshClientTrait
{
    private static function createClientWithFreshIp(): KernelBrowser
    {
        return static::createClient([], [
            'REMOTE_ADDR' => \sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254)),
        ]);
    }
}
