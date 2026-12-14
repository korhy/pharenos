<?php

declare(strict_types=1);

namespace App\Payment\Exception;

/**
 * A business reason why the payment cannot be launched; the controller shows its translated message (422).
 */
abstract class CheckoutRefused extends \DomainException
{
    abstract public function getTranslationKey(): string;

    /**
     * @return array<string, string>
     */
    public function getTranslationParameters(): array
    {
        return [];
    }
}
