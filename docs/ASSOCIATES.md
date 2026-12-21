<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Associates and the cooperative specific regime

A cooperative may opt for the specific regime of IBS and CBS (LC 214/2025, arts. 271 and 272)
from 1 September to 31 October of the year before it applies. The option has two steps in the
government portal: the option itself and the list of associates, a `.txt` file that the
cooperative uploads and signs there. This app keeps the associates and makes that file; it never
submits anything. The obligations calendar shows the option deadline for cooperatives.

## Associates

Routes under `/index.php/apps/librefinance_br_accounting/api/spaces/{spaceId}/companies/{companyId}`,
for a company whose fiscal profile is marked as cooperative. They hold personal data (CPF), so
every route needs the `workspace.configure` permission and the company's `cnpj`.

- `GET /associates`, `POST /associates`, `PUT /associates/{id}`, `DELETE /associates/{id}`:
  tax id (CPF or CNPJ, numeric or alphanumeric, check digits verified, punctuation ignored),
  name, admission date and withdrawal date. The admission date may be left empty and completed
  later.
- `POST /associates/import` with `rows`: up to 1000 associates at once. Every row is checked first
  and nothing is saved when any row is refused; the answer lists the refused rows by position.
- `GET /associate-history`: every creation, change and removal with the values before and after,
  who made it and when (newest first, 200 entries).

## Associates file

`GET /associates-file?date=YYYY-MM-DD` lists the associates admitted and not withdrawn on the
date. When any of them has an invalid tax id, a repeated tax id, no admission date or an
admission after the date, the answer lists those problems and has no file. Otherwise it has the
file name and content:

```
REG001;11222333000181;15012020
REG001;52998224725;02032015
REG099;000002
```

One `REG001` record per associate (record type, CPF or CNPJ, admission date `DDMMAAAA`) and a
final `REG099` record with the number of `REG001` records in 6 digits, fields separated by `;`,
as in the Receita Federal guide of the option. The guide does not state padding, line endings or
encoding: the file writes tax ids without punctuation (CPF with 11 digits), CRLF line endings and
ASCII. Check the file in the portal's validation before signing.
