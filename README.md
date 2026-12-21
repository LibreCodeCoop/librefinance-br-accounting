<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# LibreFinance Brazilian Accounting

Nextcloud app (`librefinance_br_accounting`) that adds Brazilian accounting obligations to
[LibreFinance](https://github.com/LibreCodeCoop/librefinance) workspaces: the tax reform
(CBS/IBS assisted assessment), SPED files and EFD-Reinf. The goal is that the accountant
configures the company once and follows the reports, while LibreFinance prepares and
delivers the obligations.

Development preview: this release only stores configuration. Nothing is sent to any
government service.

## What this release does

- Registers the module with the LibreFinance core (enable it per workspace in the module list). Its
  screens are in the LibreFinance interface (Manage, Brazilian accounting).
- Fiscal profile per company: tax regime, cooperative, first year of the cooperative specific
  regime of CBS/IBS, and environment. See [docs/PROFILE.md](docs/PROFILE.md).
- Government API credentials per company, kind and environment (Receita Federal client for the
  CBS assisted assessment, CGIBS client for IBS). The secret is kept encrypted in the Nextcloud
  credentials manager and is never returned or logged.
- The Receita Federal referential chart of accounts (`br.rfb.referencial`) as a core account
  mapping scheme, so ledger accounts can be mapped to referential codes.
- Obligations calendar: the federal obligations of a company and their legal deadlines on
  national business days, each with its source norm. See [docs/OBLIGATIONS.md](docs/OBLIGATIONS.md).

- Associates of a cooperative, with the history of every change, and the associates file
  (REG001/REG099) of the option for the specific regime of IBS and CBS. See
  [docs/ASSOCIATES.md](docs/ASSOCIATES.md).

- Brazilian starting chart of accounts (template `br-reforma-tributaria`) with the CBS and IBS
  accounts. See [docs/CHART.md](docs/CHART.md).

- CBS assisted assessment: requests to the Receita Federal API for debits, credits and
  payments, followed by a background job, and the balances per assessment period. See
  [docs/CBS.md](docs/CBS.md).

- CBS and IBS postings in the ledger: the payable of each issued NFS-e and, per month, the
  credits appropriated and used (production data, from 2027), with the ledger account of each
  role set per company. See [docs/POSTINGS.md](docs/POSTINGS.md).

The setup wizard and the deadlines screen are in the LibreFinance core. The IBS assessment,
the DARF, SPED and EFD-Reinf come next (see the issues of this repository).

## Production environment

The government production environment is off by default. The administrator enables it with
the system value `librefinance_br_accounting_production` set to boolean `true`
(`occ config:system:set librefinance_br_accounting_production --type=boolean --value=true`).
No request can enable it.

## Development

```sh
composer install
composer run lint
composer run test:unit
composer run openapi        # regenerate openapi.json
```

`tests/integration.php` runs in an installed Nextcloud with LibreFinance and this app enabled,
with the synthetic users of the LibreFinance integration harness, from the `custom_apps`
directory: `php custom_apps/librefinance_br_accounting/tests/integration.php`.

## License

AGPL-3.0-or-later.
