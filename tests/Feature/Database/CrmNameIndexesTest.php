<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Laraplate\CRM\Enums\CRMTables;

dataset('crm_name_indexes', [
    'counterparties by name' => [CRMTables::Counterparties->value, 'crm_counterparties_name_idx', ['name']],
    'contacts by name' => [CRMTables::Contacts->value, 'crm_contacts_name_idx', ['name']],
    'leads by title' => [CRMTables::Leads->value, 'crm_leads_title_idx', ['title']],
]);

it('creates the name index', function (string $table, string $index, array $columns): void {
    expect(Schema::hasIndex($table, $index))->toBeTrue();

    $indexed_columns = array_map(
        static fn (array $definition): array => $definition['columns'],
        Schema::getIndexes($table),
    );

    expect($indexed_columns)->toContain($columns);
})->with('crm_name_indexes');

it('creates the lower(name) expression index on PostgreSQL and MySQL only', function (): void {
    $supported = in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'mysql'], true);

    expect(Schema::hasIndex(CRMTables::Counterparties->value, 'crm_counterparties_lower_name_idx'))->toBe($supported);
});
