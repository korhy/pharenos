<?php

declare(strict_types=1);

namespace App\Tests\Functional\Routing;

use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

final class AdminRoutesTest extends KernelTestCase
{
    #[TestDox('F6: no admin route deletes, and every admin route lives under /admin')]
    public function testAdminRoutesNeverDeleteAndLiveUnderAdmin(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get(RouterInterface::class);
        $adminRoutes = array_filter(
            iterator_to_array($router->getRouteCollection()),
            static fn (string $name): bool => str_starts_with($name, 'app_admin'),
            \ARRAY_FILTER_USE_KEY,
        );

        self::assertNotEmpty($adminRoutes);
        foreach ($adminRoutes as $name => $route) {
            self::assertStringEndsNotWith('_delete', $name);
            self::assertNotContains('DELETE', $route->getMethods(), $name);
            self::assertStringStartsWith('/admin', $route->getPath(), $name);
        }
    }
}
