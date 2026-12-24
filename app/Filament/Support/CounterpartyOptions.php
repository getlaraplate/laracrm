<?php

declare(strict_types=1);

namespace Laraplate\CRM\Filament\Support;

use Illuminate\Database\Eloquent\Builder;
use Laraplate\CRM\Models\Counterparty;

/**
 * Server-searched, bounded options for counterparty selects: nothing is preloaded, the picker asks for a page
 * of matches and resolves labels only for the ids it holds.
 */
final class CounterpartyOptions
{
    private const int LIMIT = 50;

    /**
     * @return array<int, string> id => name, at most {@see self::LIMIT}, ordered by name
     */
    public static function search(string $search): array
    {
        return Counterparty::query()
            ->when(filled($search), static fn (Builder $query): Builder => $query->whereRaw(
                'LOWER(' . $query->getQuery()->getGrammar()->wrap('name') . ") LIKE LOWER(?) ESCAPE '!'",
                ['%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'],
            ))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->pluck('name', 'id')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all();
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, string>
     */
    public static function labels(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Counterparty::query()
            ->whereKey($ids)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all();
    }

    public static function label(int|string $id): ?string
    {
        return self::labels([$id])[(int) $id] ?? null;
    }
}
