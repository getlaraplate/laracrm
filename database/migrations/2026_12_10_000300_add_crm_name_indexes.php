<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\CRM\Enums\CRMTables;

return new class extends Migration
{
    private const string LOWER_NAME_INDEX = 'crm_counterparties_lower_name_idx';

    public function up(): void
    {
        foreach ($this->indexes() as $name => $definition) {
            if (Schema::hasIndex($definition['table'], $name)) {
                continue;
            }

            Schema::table($definition['table'], static function (Blueprint $table) use ($definition, $name): void {
                $table->index($definition['columns'], $name);
            });
        }

        $this->createLowerNameIndex();
    }

    public function down(): void
    {
        foreach ($this->indexes() as $name => $definition) {
            if (! Schema::hasIndex($definition['table'], $name)) {
                continue;
            }

            Schema::table($definition['table'], static function (Blueprint $table) use ($name): void {
                $table->dropIndex($name);
            });
        }

        if (Schema::hasIndex(CRMTables::Counterparties->value, self::LOWER_NAME_INDEX)) {
            Schema::table(CRMTables::Counterparties->value, static function (Blueprint $table): void {
                $table->dropIndex(self::LOWER_NAME_INDEX);
            });
        }
    }

    /**
     * Case-insensitive name lookups: expression indexes exist on PostgreSQL and MySQL only, the plain `name` index is the portable fallback.
     */
    private function createLowerNameIndex(): void
    {
        $table = CRMTables::Counterparties->value;
        $connection = Schema::getConnection();
        $driver = $connection->getDriverName();

        if (! in_array($driver, ['pgsql', 'mysql'], true) || Schema::hasIndex($table, self::LOWER_NAME_INDEX)) {
            return;
        }

        $grammar = $connection->getQueryGrammar();
        $expression = sprintf('lower(%s)', $grammar->wrap('name'));

        $connection->statement(sprintf(
            'CREATE INDEX %s ON %s (%s)',
            $grammar->wrap(self::LOWER_NAME_INDEX),
            $grammar->wrapTable($table),
            $driver === 'mysql' ? '(' . $expression . ')' : $expression,
        ));
    }

    /**
     * @return array<string, array{table: string, columns: list<string>}> index name => definition
     */
    private function indexes(): array
    {
        return [
            'crm_counterparties_name_idx' => [
                'table' => CRMTables::Counterparties->value,
                'columns' => ['name'],
            ],
            'crm_contacts_name_idx' => [
                'table' => CRMTables::Contacts->value,
                'columns' => ['name'],
            ],
            'crm_leads_title_idx' => [
                'table' => CRMTables::Leads->value,
                'columns' => ['title'],
            ],
        ];
    }
};
