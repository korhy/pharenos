<?php

declare(strict_types=1);

namespace App\Collector\Exception;

/** Another account has already declared this SIRET. */
final class SiretAlreadyUsed extends \RuntimeException
{
}
