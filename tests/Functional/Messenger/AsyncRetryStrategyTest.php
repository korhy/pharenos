<?php

declare(strict_types=1);

namespace App\Tests\Functional\Messenger;

use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

final class AsyncRetryStrategyTest extends KernelTestCase
{
    #[TestDox('F23: async retries 7 times, from 10 s multiplied by 4, within the 10 % jitter')]
    public function testAFailedMessageIsRetriedSevenTimes(): void
    {
        self::bootKernel();
        /** @var \Psr\Container\ContainerInterface $locator */
        $locator = static::getContainer()->get('messenger.retry_strategy_locator');
        $strategy = $locator->get('async');
        self::assertInstanceOf(RetryStrategyInterface::class, $strategy);

        foreach ([10, 40, 160, 640, 2560, 10240, 40960] as $retry => $seconds) {
            $envelope = new Envelope(new \stdClass(), [new RedeliveryStamp($retry)]);
            self::assertTrue($strategy->isRetryable($envelope), 'retry '.($retry + 1));
            self::assertEqualsWithDelta($seconds * 1000, $strategy->getWaitingTime($envelope), $seconds * 100);
        }
        self::assertFalse($strategy->isRetryable(new Envelope(new \stdClass(), [new RedeliveryStamp(7)])));
    }
}
