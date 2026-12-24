<?php

declare(strict_types=1);

namespace Laraplate\CRM\Models;

use Laraplate\Core\Contracts\IDynamicEntityTypable;
use Laraplate\Core\Models\Taxonomy;
use Laraplate\CRM\Casts\EntityType;
use Laraplate\CRM\Models\Pivot\Presettable;
use Override;

/**
 * CRM pipeline stage node (M3.1); rows live in `taxonomies` with {@see EntityType::OpportunityStages}.
 */
final class OpportunityStage extends Taxonomy
{
    #[Override]
    public static function getEntityModelClass(): string
    {
        return Entity::class;
    }

    #[Override]
    public static function getPresettableClass(): string
    {
        return Presettable::class;
    }

    #[Override]
    protected static function getEntityType(): IDynamicEntityTypable
    {
        return EntityType::OpportunityStages;
    }
}
