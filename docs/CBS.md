<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# CBS assisted assessment

The Receita Federal publishes the CBS assessment of each taxpayer
("apuração assistida") through an asynchronous API
(<https://docs.receitafederal.gov.br/apuracao-cbs/>). This app asks for it,
follows each request and keeps the lines of the result files, so the
accountant sees the balances per assessment period without downloading files.

## Flow

1. A user with workspace configuration permission asks for one kind of data
   of a company: `debitos`, `creditos`, `pagamentos` (payments that settle
   debits) or `recolhimentos` (payments as acquirer):
   `POST /api/spaces/{spaceId}/companies/{companyId}/cbs/requests` with
   `{cnpj, kind}`.
2. The app gets an access token with the company's Receita Integra
   credential (OAuth2 client credentials, `https://api.receitafederal.gov.br/token`)
   and sends `POST …/apuracao-cbs/v2/{kind}/{cnpj base}` with no webhook. The
   Receita answers with a ticket.
3. The background job `FollowCbsRequests` (every 10 minutes) checks
   `GET …/situacao/{ticket}` for the open requests. When the request is
   `CONCLUIDA` it asks `GET …/download/{ticket}` for the signed link and
   downloads the file with a plain GET. `POST …/cbs/requests/{id}/refresh`
   does the same at once for one request.
4. Each line of the file is stored in `lfba_cbs_items` under a stable key
   (period, origin, document type and document key for debits and credits;
   DARF number and sequence for payments). The files are incremental (changes
   since the last completed request, at most the last 8 days), so a newer
   line replaces the stored one.
5. `GET …/cbs/summary` gives, per period (`YYYY-MM`), the assessed and
   outstanding debits, the assessed credits and the unused credit balance,
   and the principal and total paid (own payments and as acquirer), in cents.
   `GET …/cbs/items?kind=&period=` lists the lines behind a figure.

The rehearsal before the collection starts is planned in [CBS-REHEARSAL.md](CBS-REHEARSAL.md).

## Limits respected

| Rule of the Receita | What the app does |
|---|---|
| 4 requests a day per credential and kind, reset at 00:00 | Refuses the fifth of the Brasília day with `cbs_daily_limit` before calling. A request refused by the Receita (no ticket) does not count. |
| Tokens last 1 hour, at most 2 per hour | Caches the token in the instance's distributed memory cache until 2 minutes before it expires; a new secret never reuses the old token. |
| Processing up to 4 hours; file kept 48 hours | Keeps the request open while the status is `PENDENTE` or `EM_PROCESSAMENTO`; transient errors stay on the request and are retried by the job. |
| The signed link is a secret | Never stored, logged or returned. |

One open request per kind and company at a time (`cbs_request_open`).

## Environments

The request goes to the environment of the company's fiscal profile:
restricted production (`prr-apuracao-cbs`) by default, production only when
the administrator sets the system value `librefinance_br_accounting_production`
to `true` (see [PROFILE.md](PROFILE.md)). The job also stops following
production requests if that value is removed.

## Errors

| Code | HTTP | Meaning |
|---|---|---|
| `invalid_cbs_kind` | 422 | Kind not in the list above |
| `credential_not_configured` | 422 | No Receita Integra credential for the environment |
| `rfb_credential_rejected` | 422 | The token endpoint refused the client id or secret |
| `production_unavailable` | 422 | Production profile without the administrator opt-in |
| `cbs_request_open` | 409 | A request of this kind is still open |
| `cbs_daily_limit`, `rfb_rate_limited` | 429 | Daily limit used |
| `rfb_unauthorized`, `rfb_unavailable`, `rfb_invalid_request`, `rfb_invalid_response`, `rfb_file_unavailable` | 502 | The Receita refused or did not answer |
| `invalid_cbs_file` | 422 | The file does not follow the published layout |

## Assumptions

The token request uses HTTP Basic authentication with the client id and
secret and `grant_type=client_credentials`, the usual form of the OAuth2
client credentials flow; the Receita Integra manual names the flow but not the
form. The amounts of the files are read as decimals with two places.
