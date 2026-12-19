<?php

declare(strict_types=1);

namespace Laraplate\CRM\Models;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Overrides\Model;
use Laraplate\CRM\Casts\CounterpartyKind;
use Laraplate\CRM\Database\Factories\CounterpartyFactory;
use Laraplate\CRM\Enums\CRMTables;
use Laraplate\CRM\Models\Pivot\Contactable;
use Override;
use Throwable;

/**
 * The subject of every commercial relationship: a company or a natural person, shared by all the
 * companies of the installation. Legal identity lives here; the relationship with one company of
 * the group (flags, price lists, bank mandates) lives on the ERP `Party`.
 *
 * @property int $id
 * @property string $name Display name of the counterparty; for a person with name parts, derived as "last first"
 * @property string|null $first_name Given name, natural persons only
 * @property string|null $last_name Family name, natural persons only
 * @property CounterpartyKind $kind Company or natural person
 * @property string|null $tax_id
 * @property string|null $vat_number
 * @property string|null $fiscal_country
 * @property string|null $address_line
 * @property string|null $postal_code
 * @property string|null $city
 * @property string|null $province
 * @property string|null $country
 * @property string|null $einvoice_recipient_code
 * @property string|null $einvoice_pec_email
 * @property bool $is_customer Aggregate written by the ERP: at least one party is a customer
 * @property bool $is_supplier Aggregate written by the ERP: at least one party is a supplier
 * @property int|null $parent_counterparty_id
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class Counterparty extends Model
{
    /**
     * How long the identity lock is held at most: the upper bound for the transaction of a caller that
     * creates inside one. How long a caller waits for it.
     */
    private const int IDENTITY_LOCK_SECONDS = 30;

    private const int IDENTITY_LOCK_WAIT_SECONDS = 5;

    /**
     * @var string
     */
    #[Override]
    protected $table = CRMTables::Counterparties->value;

    /**
     * The aggregate flags `is_customer` and `is_supplier` are written by the ERP and are not mass assignable.
     */
    #[Override]
    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'kind',
        'tax_id',
        'vat_number',
        'fiscal_country',
        'address_line',
        'postal_code',
        'city',
        'province',
        'country',
        'einvoice_recipient_code',
        'einvoice_pec_email',
        'parent_counterparty_id',
    ];

    /**
     * Identity locks this process keeps until the transaction that took them ends, by lock name, with the
     * timestamp at which their TTL runs out.
     *
     * @var array<string, int>
     */
    private static array $retainedIdentityLocks = [];

    /**
     * Match an existing counterparty by fiscal identity: country plus VAT number first, then tax id.
     * Blank identifiers never match, so two subjects without any identifier stay distinct.
     */
    public static function findByFiscalIdentity(?string $fiscalCountry, ?string $vatNumber, ?string $taxId, bool $lockForUpdate = false): ?self
    {
        $vatNumber = self::normalizeIdentifier($vatNumber);
        $taxId = self::normalizeIdentifier($taxId);
        $fiscalCountry = self::normalizeIdentifier($fiscalCountry);

        if ($vatNumber !== null) {
            $match = self::query()
                ->withTrashed()
                ->where('vat_number', $vatNumber)
                ->when($fiscalCountry !== null, static fn (Builder $query): Builder => $query->where('fiscal_country', $fiscalCountry))
                ->when($lockForUpdate, static fn (Builder $query): Builder => $query->lockForUpdate())
                ->orderBy('id')
                ->first();

            if ($match instanceof self) {
                return $match;
            }
        }

        if ($taxId !== null) {
            return self::query()
                ->withTrashed()
                ->where('tax_id', $taxId)
                ->when($lockForUpdate, static fn (Builder $query): Builder => $query->lockForUpdate())
                ->orderBy('id')
                ->first();
        }

        return null;
    }

    /**
     * The counterparty a new commercial approach is about: the one with the same fiscal identity, else the one
     * with the same name, else a new one. A trashed match is restored. Stored attributes of a match are never
     * overwritten.
     *
     * @param  array<string, mixed>  $attributes  At least `name`, optionally `fiscal_country`, `vat_number`, `tax_id`.
     */
    public static function attachOrCreate(array $attributes): self
    {
        return self::withIdentityLock($attributes, static function () use ($attributes): self {
            $lockForUpdate = self::inTransaction();
            $match = self::findByFiscalIdentity(
                self::scalarToString($attributes['fiscal_country'] ?? null),
                self::scalarToString($attributes['vat_number'] ?? null),
                self::scalarToString($attributes['tax_id'] ?? null),
                $lockForUpdate,
            );

            $name = self::blankToNull(self::scalarToString($attributes['name'] ?? null));

            if (! $match instanceof self && $name !== null) {
                $match = self::query()
                    ->withTrashed()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->when($lockForUpdate, static fn (Builder $query): Builder => $query->lockForUpdate())
                    ->orderBy('id')
                    ->first();
            }

            if ($match instanceof self) {
                if ($match->trashed()) {
                    $match->restore();
                }

                return $match;
            }

            return self::query()->create($attributes);
        });
    }

    /**
     * The counterparty with the same fiscal identity, else a new one built from the attributes. A trashed
     * match is restored. Concurrent callers with one identity are serialized, so only one of them creates.
     *
     * @param  array<string, mixed>  $attributes  Optionally `fiscal_country`, `vat_number`, `tax_id`, plus the attributes of a new counterparty.
     */
    public static function findOrCreateByFiscalIdentity(array $attributes): self
    {
        return self::withIdentityLock($attributes, static function () use ($attributes): self {
            $counterparty = self::findByFiscalIdentity(
                self::scalarToString($attributes['fiscal_country'] ?? null),
                self::scalarToString($attributes['vat_number'] ?? null),
                self::scalarToString($attributes['tax_id'] ?? null),
                self::inTransaction(),
            ) ?? self::query()->create($attributes);

            if ($counterparty->trashed()) {
                $counterparty->restore();
            }

            return $counterparty;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function identityLockKey(array $attributes): string
    {
        $country = self::normalizeIdentifier(self::scalarToString($attributes['fiscal_country'] ?? null));
        $vatNumber = self::normalizeIdentifier(self::scalarToString($attributes['vat_number'] ?? null));
        $taxId = self::normalizeIdentifier(self::scalarToString($attributes['tax_id'] ?? null));

        $identity = match (true) {
            $vatNumber !== null => 'vat:' . ($country ?? '') . ':' . $vatNumber,
            $taxId !== null => 'tax:' . $taxId,
            default => 'name:' . mb_strtolower(mb_trim(self::scalarToString($attributes['name'] ?? null) ?? '')),
        };

        return hash('sha256', $identity);
    }

    /**
     * Fiscal identifiers are matched case-insensitively and without spaces, so `it 0123` and `IT0123` are one subject.
     */
    public static function normalizeIdentifier(?string $value): ?string
    {
        $value = $value === null ? null : mb_strtoupper((string) preg_replace('/\s+/u', '', $value));

        return $value === null || $value === '' ? null : $value;
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_counterparty_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_counterparty_id');
    }

    /**
     * @return HasMany<CounterpartyBankAccount, $this>
     */
    public function bank_accounts(): HasMany
    {
        return $this->hasMany(CounterpartyBankAccount::class);
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /**
     * @return HasMany<Opportunity, $this>
     */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    /**
     * @return BelongsToMany<Contact, $this>
     */
    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, CRMTables::Contactables->value, 'counterparty_id', 'contact_id')
            ->using(Contactable::class)
            ->withPivot(['role_taxonomy_id', 'is_primary'])
            ->withTimestamps();
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $identity = [
            'tax_id' => ['nullable', 'string', 'max:32'],
            'vat_number' => ['nullable', 'string', 'max:32'],
            'fiscal_country' => ['nullable', 'string', 'size:2'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:16'],
            'city' => ['nullable', 'string', 'max:128'],
            'province' => ['nullable', 'string', 'max:8'],
            'country' => ['nullable', 'string', 'size:2'],
            'einvoice_recipient_code' => ['nullable', 'string', 'max:7'],
            'einvoice_pec_email' => ['nullable', 'email', 'max:255'],
            'parent_counterparty_id' => ['nullable', 'integer', 'exists:' . CRMTables::Counterparties->value . ',id'],
        ];
        $identity['first_name'] = ['nullable', 'string', 'max:128'];
        $identity['last_name'] = ['nullable', 'string', 'max:128'];
        $rules['create'] = array_merge($rules['create'], $identity, [
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['sometimes', 'string', CounterpartyKind::validationRule()],
        ]);
        $rules['update'] = array_merge($rules['update'], $identity, [
            'name' => ['sometimes', 'string', 'max:255'],
            'kind' => ['sometimes', 'string', CounterpartyKind::validationRule()],
        ]);

        return $rules;
    }

    /**
     * @return Factory<self>
     */
    #[Override]
    protected static function newFactory(): Factory
    {
        return CounterpartyFactory::new();
    }

    #[Override]
    protected static function booted(): void
    {
        self::saving(static function (self $counterparty): void {
            $counterparty->syncPersonName();

            foreach (['vat_number', 'tax_id', 'fiscal_country'] as $attribute) {
                if ($counterparty->isDirty($attribute)) {
                    $counterparty->{$attribute} = self::normalizeIdentifier($counterparty->{$attribute});
                }
            }

            if ($counterparty->parent_counterparty_id === null || ! $counterparty->isDirty('parent_counterparty_id')) {
                return;
            }

            if ($counterparty->exists && $counterparty->wouldBecomeItsOwnAncestor()) {
                throw ValidationException::withMessages([
                    'parent_counterparty_id' => ['A counterparty cannot be its own ancestor.'],
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'kind' => CounterpartyKind::class,
            'is_customer' => 'boolean',
            'is_supplier' => 'boolean',
        ];
    }

    /**
     * Runs a find-or-create under a cache lock keyed on the normalized identity, so the lookup and the insert
     * of two concurrent callers cannot interleave. There is no unique key to lean on (identifiers match
     * normalized, trashed rows count, and an installation may already hold duplicates) and no parent row to
     * lock, hence a lock by identity: country plus VAT number, else tax id, else name. The lookup runs
     * inside the lock. The lock store must be shared by all the workers (Redis).
     *
     * A row inserted inside a transaction stays invisible to other callers until it commits, so the lock is
     * held until then: released right after the work when the counterparty connection has no open
     * transaction, else when the outermost transaction commits ({@see \Illuminate\Database\Connection::afterCommit()})
     * or the transaction that took it rolls back ({@see \Illuminate\Database\Connection::afterRollBack()}).
     * A transaction that neither commits nor rolls back through Laravel leaves it to expire after
     * {@see self::IDENTITY_LOCK_SECONDS}, which is therefore the upper bound for the caller's transaction.
     * An exception thrown by the work releases it at once. While the lock is kept for a transaction, a
     * second find-or-create of the same identity in this process runs without taking it again: it sees the
     * uncommitted row on the same connection, and waiting on itself would only time out.
     *
     * @param  array<string, mixed>  $attributes
     * @param  Closure(): self  $callback
     */
    private static function withIdentityLock(array $attributes, Closure $callback): self
    {
        $name = 'crm:counterparty:' . self::identityLockKey($attributes);

        if (self::inTransaction() && (self::$retainedIdentityLocks[$name] ?? 0) > now()->getTimestamp()) {
            return $callback();
        }

        unset(self::$retainedIdentityLocks[$name]);

        $lock = Cache::lock($name, self::IDENTITY_LOCK_SECONDS);
        $lock->block(self::IDENTITY_LOCK_WAIT_SECONDS);
        $expiresAt = now()->getTimestamp() + self::IDENTITY_LOCK_SECONDS;

        $release = static function () use ($lock, $name): void {
            unset(self::$retainedIdentityLocks[$name]);
            $lock->release();
        };

        try {
            $counterparty = $callback();
        } catch (Throwable $exception) {
            $release();

            throw $exception;
        }

        $connection = (new self)->getConnection();

        if ($connection->transactionLevel() === 0) {
            $release();

            return $counterparty;
        }

        self::$retainedIdentityLocks[$name] = $expiresAt;
        $connection->afterRollBack($release);
        $connection->afterCommit($release);

        return $counterparty;
    }

    private static function inTransaction(): bool
    {
        return (new self)->getConnection()->transactionLevel() > 0;
    }

    /**
     * A fiscal identifier or a name as a string, or null when it was not given or is neither a string nor an
     * integer: an identifier typed as a number (an import reading a VAT number as an integer) is the same
     * identifier, a float or a boolean is none.
     */
    private static function scalarToString(mixed $value): ?string
    {
        return is_string($value) || is_int($value) ? (string) $value : null;
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : mb_trim($value);

        return $value === null || $value === '' ? null : $value;
    }

    /**
     * Name parts belong to natural persons only. When a person has any, `name` is derived as "last first", so every
     * reader of `name` (search, ordering, documents) keeps working; a person with only `name` is left alone.
     */
    private function syncPersonName(): void
    {
        foreach (['first_name', 'last_name'] as $part) {
            if ($this->isDirty($part)) {
                $this->{$part} = self::blankToNull($this->{$part});
            }
        }

        if ($this->first_name === null && $this->last_name === null) {
            return;
        }

        if (($this->kind ?? CounterpartyKind::Company) !== CounterpartyKind::Person) {
            throw ValidationException::withMessages([
                $this->first_name !== null ? 'first_name' : 'last_name' => ['First and last name are only for natural persons.'],
            ]);
        }

        $this->name = mb_trim(($this->last_name ?? '') . ' ' . ($this->first_name ?? ''));
    }

    private function wouldBecomeItsOwnAncestor(): bool
    {
        $own_id = $this->getKey();
        $cursor = (int) $this->parent_counterparty_id;
        $visited = [];

        while ($cursor !== 0 && ! in_array($cursor, $visited, true)) {
            if ($cursor === $own_id) {
                return true;
            }

            $visited[] = $cursor;
            $parent = $this->newQuery()->withTrashed()->whereKey($cursor)->value('parent_counterparty_id');
            $cursor = is_numeric($parent) ? (int) $parent : 0;
        }

        return false;
    }
}
