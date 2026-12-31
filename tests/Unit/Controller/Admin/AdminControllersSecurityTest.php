<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller\Admin;

use App\Controller\Admin\CollectionPointController;
use App\Controller\Admin\CollectorController;
use App\Controller\Admin\DashboardController;
use App\Controller\Admin\DeviceCategoryController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Defence in depth: the access_control already blocks /admin, so this cannot be a functional test.
 */
final class AdminControllersSecurityTest extends TestCase
{
    /**
     * @param class-string $controller
     */
    #[DataProvider('controllerProvider')]
    #[TestDox('U14: the admin controller carries #[IsGranted(ROLE_ADMIN)] on the class')]
    public function testTheControllerIsGrantedToAdminsOnly(string $controller): void
    {
        $attributes = (new \ReflectionClass($controller))->getAttributes(IsGranted::class);

        self::assertCount(1, $attributes);
        self::assertSame('ROLE_ADMIN', $attributes[0]->newInstance()->attribute);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function controllerProvider(): iterable
    {
        yield 'dashboard' => [DashboardController::class];
        yield 'device categories' => [DeviceCategoryController::class];
        yield 'collection points' => [CollectionPointController::class];
        // 007 U4
        yield 'collectors' => [CollectorController::class];
    }
}
