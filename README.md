<p>&nbsp;</p>
<p align="center">
	<a href="https://github.com/getlaraplate" target="_blank">
		<img src="https://raw.githubusercontent.com/getlaraplate/brand/main/logos/blueprint/crm.svg" width="160" alt="LaraCRM" />
    </a>
</p>
<p>&nbsp;</p>

# Laraplate CRM Module

> ⚠️ **Caution**: This package is a **work in progress**. **Don't use this in production or use at your own risk**—no guarantees are provided... or better yet, collaborate with me to create the definitive Laravel boilerplate; that's the right place to introduce your ideas. Let me know your ideas...

## Description

The CRM module owns the commercial relationship with a counterparty: who it is, who works there, and the sales pipeline. It is upstream of the ERP module: the ERP depends on the CRM, never the reverse, and the CRM imports no ERP class and reads no ERP table.

- **Counterparty**: a company or a natural person (a person may carry first and last name, from which `name` is derived), shared by every company of the installation. Holds the legal identity (name, VAT number, tax id, address, e-invoice routing), an optional parent for groups, the bank accounts, and the aggregate customer/supplier flags written by the ERP.
- **LeadConversionService**: turns a qualified lead into an open opportunity and marks the lead converted, in one transaction (the leads list has a "Convert" action).
- **Contact**: a person at one or more counterparties, optionally a Laraplate user. The link carries the contact's role at that counterparty (a `ContactRole` taxonomy node, configured without code) and whether it is the main contact (one per counterparty).
- **Lead** and **Opportunity**: the pipeline, with `OpportunityStage` as a Core taxonomy.
- **OpportunityLifecycleService**: closes an opportunity as won; the ERP calls it when a quotation is accepted.

The ERP `Party` is the relationship between a counterparty and one company of the group; it reads and writes its legal identity through the counterparty.

## Installation

The module is the Composer package `getlaraplate/laracrm`. It requires `getlaraplate/laracore`, which Composer installs with it. In a Laravel 13 application that requires Core, install it through Core's installer:

```bash
php artisan laraplate:install --modules=crm
```

The command runs `composer require getlaraplate/laracrm` after a yes (without interaction, naming the module is the consent), enables the module and the modules it requires in `modules_statuses.json` and, once it exists, in the `modules` table, and runs the migrations after a yes or under `--migrate`. When you require the package yourself, `php artisan laraplate:install` preselects it in its module prompt; without interaction, name it in `--modules`. The ERP requires this module, so installing the ERP installs it too. Its migrations run before the ERP ones (their file names are stamped earlier), and `php artisan permission:refresh` creates the CRUD permissions of its models.

Before the first `composer require`, read Core's installation guide, `docs/INSTALLING_LARAPLATE.md` in `getlaraplate/laracore`: the two Composer plugins to allow or deny, the global helper functions, and the configuration the command leaves to the application.

In the `laraplate` development host the module is a submodule under `Modules/`; that repository is not an install path.

## Current Status

Parity with the former ERP M3.1 CRM, plus counterparties and counterparty bank accounts. Quotations stay in the ERP (a CRM `Quote` with its product catalogue is a future step). Campaigns, interaction history and ticketing are not built yet; see `docs/superpowers/specs/2026-10-15-crm-module-design.md` in the `laraplate` repository.

## License

GNU AGPL v3.
