<?php

declare(strict_types=1);

namespace Laraplate\CRM\Models;

use Laraplate\Core\Models\Entity as CoreEntity;
use Laraplate\CRM\Casts\EntityType;
use Override;

final class Entity extends CoreEntity
{
    #[Override]
    protected static function getEntityTypeEnumClass(): string
    {
        return EntityType::class;
    }
}
