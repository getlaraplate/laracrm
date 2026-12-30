<?php

declare(strict_types=1);

namespace Laraplate\CRM\Providers;

use Laraplate\Core\Overrides\ModuleServiceProvider;
use Laraplate\Core\Privacy\PersonalDataMap;
use Laraplate\Core\Privacy\PersonalDataRegistry;
use Laraplate\Core\Privacy\PersonalDataStrategy;
use Laraplate\CRM\Models\Contact;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\CRM\Models\CounterpartyBankAccount;
use Laraplate\CRM\Models\Lead;
use Override;

final class CRMServiceProvider extends ModuleServiceProvider
{
    #[Override]
    protected string $name = 'CRM';

    #[Override]
    protected string $nameLower = 'crm';

    /**
     * Provider classes to register.
     *
     * @var array<int, class-string>
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    #[Override]
    public function boot(): void
    {
        parent::boot();

        $this->registerPersonalData();
    }

    /**
     * What is personal data in the CRM, for the export of a subject: a contact, the leads that name it and the
     * counterparties it belongs to. A counterparty holds personal data when it is a natural person, so its map is the
     * same for every kind: the columns are exported and erased only for the rows the subject reaches. The tax id and the
     * VAT number are kept by a legal duty: the accounting records that name them are kept for ten years.
     */
    private function registerPersonalData(): void
    {
        $registry = $this->app->make(PersonalDataRegistry::class);

        $registry->register('crm_contact', Contact::class, new PersonalDataMap(
            columns: [
                'name' => ['strategy' => PersonalDataStrategy::Replace],
                'email' => ['strategy' => PersonalDataStrategy::Clear],
                'phone' => ['strategy' => PersonalDataStrategy::Clear],
            ],
            paths: ['counterparties', 'leads'],
        ));
        $registry->registerModel(Lead::class, new PersonalDataMap(columns: ['notes' => ['strategy' => PersonalDataStrategy::Clear]]));
        $registry->registerModel(Counterparty::class, new PersonalDataMap(
            columns: [
                'name' => ['strategy' => PersonalDataStrategy::Replace],
                'first_name' => ['strategy' => PersonalDataStrategy::Clear],
                'last_name' => ['strategy' => PersonalDataStrategy::Clear],
                'tax_id' => ['strategy' => PersonalDataStrategy::Keep, 'reason' => 'Tax law: kept with the accounting records that name it.'],
                'vat_number' => ['strategy' => PersonalDataStrategy::Keep, 'reason' => 'Tax law: kept with the accounting records that name it.'],
                'address_line' => ['strategy' => PersonalDataStrategy::Clear],
                'postal_code' => ['strategy' => PersonalDataStrategy::Clear],
                'city' => ['strategy' => PersonalDataStrategy::Clear],
                'einvoice_pec_email' => ['strategy' => PersonalDataStrategy::Clear],
            ],
            paths: ['bank_accounts'],
        ));
        $registry->registerModel(CounterpartyBankAccount::class, new PersonalDataMap(
            columns: [
                'beneficiary_name' => ['strategy' => PersonalDataStrategy::Replace],
                'iban' => ['strategy' => PersonalDataStrategy::Keep, 'reason' => 'Payments already made are kept with the accounting records.'],
            ],
        ));
    }
}
