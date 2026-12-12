<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * Marker for the entities whose creation and updates by an administrator are written to the
 * admin action log (ADR 0007). Implement it on any new admin-managed entity.
 */
interface AdminAuditable
{
}
