<?php

declare(strict_types=1);

namespace Laraplate\CRM\Models\Pivot;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\Core\Overrides\Pivot;
use Laraplate\CRM\Enums\CRMTables;
use Laraplate\CRM\Models\ContactRole;
use Laraplate\CRM\Models\Counterparty;
use Override;

/**
 * Pivot linking CRM counterparties and contacts, with the role the contact holds there and whether
 * it is the main contact. A counterparty has at most one main contact: making another one primary
 * demotes the previous.
 *
 * @property int $counterparty_id
 * @property int $contact_id
 * @property int|null $role_taxonomy_id
 * @property bool $is_primary The main contact of the counterparty; at most one, kept by the pivot model
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 */
final class Contactable extends Pivot
{
    #[Override]
    public $incrementing = false;

    #[Override]
    public $timestamps = true;

    /**
     * @var string
     */
    #[Override]
    protected $table = CRMTables::Contactables->value;

    #[Override]
    protected $fillable = [
        'counterparty_id',
        'contact_id',
        'role_taxonomy_id',
        'is_primary',
    ];

    /**
     * @return BelongsTo<ContactRole, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(ContactRole::class, 'role_taxonomy_id');
    }

    /**
     * Making a link primary demotes the previous main contact in the same transaction, with the
     * counterparty row locked: two contacts made primary at once serialize on it, so the counterparty is
     * left with exactly one.
     *
     * @param  array<string, mixed>  $options
     */
    #[Override]
    public function save(array $options = []): bool
    {
        if (! $this->is_primary || ! $this->isDirty('is_primary') && $this->exists) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(function () use ($options): bool {
            Counterparty::query()->withTrashed()->whereKey($this->counterparty_id)->lockForUpdate()->value('id');

            $this->newQuery()
                ->where('counterparty_id', $this->counterparty_id)
                ->where('contact_id', '!=', $this->contact_id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);

            return parent::save($options);
        });
    }

    protected function casts(): array
    {
        return [
            'counterparty_id' => 'integer',
            'contact_id' => 'integer',
            'role_taxonomy_id' => 'integer',
            'is_primary' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'datetime',
        ];
    }
}
