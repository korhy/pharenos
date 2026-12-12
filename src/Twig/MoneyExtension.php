<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Formats integer cents as euros for display: `{{ 1250|money }}` gives « 12,50 € ».
 */
final class MoneyExtension
{
    #[AsTwigFilter('money')]
    public function formatCents(int $cents, string $locale = 'fr_FR'): string
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);

        return $formatter->formatCurrency($cents / 100, 'EUR');
    }
}
