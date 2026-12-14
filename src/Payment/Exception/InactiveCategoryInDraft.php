<?php

declare(strict_types=1);

namespace App\Payment\Exception;

final class InactiveCategoryInDraft extends CheckoutRefused
{
    /**
     * @param list<string> $labels designations of the devices whose category is no longer active
     */
    public function __construct(private readonly array $labels)
    {
        parent::__construct('A device of the draft belongs to a deactivated category.');
    }

    /**
     * @return list<string>
     */
    public function getLabels(): array
    {
        return $this->labels;
    }

    public function getTranslationKey(): string
    {
        return 'checkout.refused.inactive_category';
    }

    public function getTranslationParameters(): array
    {
        return ['%devices%' => implode(', ', $this->labels)];
    }
}
