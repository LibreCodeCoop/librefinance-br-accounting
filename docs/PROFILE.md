<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Fiscal profile and government credentials

All routes are under `/index.php/apps/librefinance_br_accounting/api` and need the module
enabled in the workspace. Full schemas are in `openapi.json`.

## Fiscal profile

`GET /spaces/{spaceId}/profiles` lists the profiles of the workspace's companies and whether the
administrator allows the production environment (`productionAvailable`). Any workspace role with
the module enabled can read.

`PUT /spaces/{spaceId}/companies/{companyId}/profile` saves a profile. It needs the
`workspace.configure` permission (manager or owner) and the company's CNPJ, which must match the
active Brazilian company registered in the workspace.

| Field | Values |
|---|---|
| `taxRegime` | `mei`, `simples_nacional`, `lucro_presumido`, `lucro_real` |
| `cooperative` | whether the company is a cooperative |
| `cooperativeRegimeYear` | first year of the cooperative specific regime of CBS/IBS (LC 214/2025, arts. 271-272), only for cooperatives, 2026 or later; the option is made between 1 September and 31 October of the year before |
| `meiOpenedOn` | opening date in the CNPJ (`YYYY-MM-DD`), required for the `mei` regime and ignored in the others |
| `meiCargo` | whether the MEI is a cargo carrier (transportador autônomo de cargas), which has its own revenue limit |
| `environment` | `restricted` (government test environment, default) or `production` (only when the administrator allows it) |

## Credentials

The Receita Federal (CBS assisted assessment, Receita Integra) and the CGIBS (IBS) give each
company an OAuth2 client id and secret, generated in their portals with the gov.br account of the
company's representative or attorney. They are not the e-CNPJ certificate. The app keeps one
credential per kind (`rfb_integra`, `cgibs`) and environment.

- `GET /spaces/{spaceId}/companies/{companyId}/credentials` lists them with `secretSet`.
- `PUT /spaces/{spaceId}/companies/{companyId}/credentials/{kind}/{environment}` with `cnpj`,
  `clientId` and `clientSecret` saves one. Leaving `clientSecret` out keeps the stored secret
  while the client id stays the same; a new client id needs its own secret.
- `DELETE` on the same path (with `cnpj` as a query parameter) removes it and its secret.

Every credential route needs `workspace.configure`; writes also need the company's fiscal profile.
The secret is stored only in the Nextcloud credentials manager, encrypted with the instance
secret and bound to the client id it was saved with. It is never returned by the API or logged.
