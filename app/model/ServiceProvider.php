<?php

declare(strict_types=1);

namespace App\model;

use App\Models\ServiceProvider as EnterpriseServiceProvider;

/**
 * Legacy namespace alias for App\model\ServiceProvider.
 * Extends modern App\Models\ServiceProvider.
 */
class ServiceProvider extends EnterpriseServiceProvider
{
    // Inherits all logic, scopes, casts, and methods from Enterprise ServiceProvider
}
