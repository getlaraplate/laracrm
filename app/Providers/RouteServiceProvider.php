<?php

declare(strict_types=1);

namespace Laraplate\CRM\Providers;

use Laraplate\Core\Overrides\RouteServiceProvider as ServiceProvider;
use Override;

final class RouteServiceProvider extends ServiceProvider
{
    #[Override]
    protected string $name = 'CRM';
}
