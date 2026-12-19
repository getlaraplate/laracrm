<?php

declare(strict_types=1);

namespace Laraplate\CRM\Casts;

enum CounterpartyKind: string
{
    case Company = 'company';
    case Person = 'person';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function validationRule(): string
    {
        return 'in:' . implode(',', self::values());
    }
}
