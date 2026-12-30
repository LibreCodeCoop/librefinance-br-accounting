<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Company details from a CNPJ

The screen "Register from a CNPJ" (Manage > Finance and tax) looks up one CNPJ, numeric or
alphanumeric, shows the answer and lets the person register the company, a customer or a supplier.

## Turning it on

It is off by default. The administrator chooses the service that will receive the CNPJ:

```sh
occ config:app:set librefinance_br_accounting cnpj_lookup_url --value=https://minhareceita.org/
occ config:app:delete librefinance_br_accounting cnpj_lookup_url   # off again
```

The address must be HTTPS, without credentials or query. The app adds the 14 characters of the
CNPJ to it, and reads `updated` under the same address to learn the date of the data. The screen
shows the host to every user before the lookup.

A service of your own on the local network also needs Nextcloud's `allow_local_remote_servers`.

## What happens in a lookup

- It runs only when a person who can manage contacts asks, at most 20 times a minute per user.
- The server sends the CNPJ and nothing else. A CPF is refused before anything is sent.
- The app keeps only the name, trade name, status, main activity and address. Partners, phones and
  e-mail are dropped on the server, and so is the CPF that ends the name of some individual
  entrepreneurs. The answer is not stored.
- Nothing is saved before the person chooses. In a registered company, empty fields start chosen
  and filled ones do not. The core checks the permission and the data again when saving.
- The status and the main activity are shown, but the core has no field to keep them.
- The service gets 8 seconds. When it is slow, limited or unavailable, the screens of companies
  and contacts work as always, because they never call it.

`GET /api/spaces/{spaceId}/cnpj-lookup` tells whether it is on. `POST` on the same path, with
`cnpj`, does the lookup. Errors: `cnpj_lookup_disabled`, `invalid_cnpj` (422), `cnpj_not_found`
(404), `cnpj_lookup_limited` (429), `cnpj_lookup_unavailable`, `cnpj_lookup_invalid` (502).

## Services compared (read on 29/12/2026)

| | Minha Receita | BrasilAPI | CNPJ.ws, public API | Serpro, Consulta CNPJ |
|---|---|---|---|---|
| Source of the data | open data of the Receita Federal | Minha Receita | Receita Federal, state registries, Suframa | official base |
| Cost | free, donations | free | free (paid plan apart) | paid by volume; current price not found |
| Limits | none stated for one CNPJ | asks for the volume of a real person, no crawling | 3 requests a minute per IP | by contract |
| Availability | no service level | not stated; gives up on its source after 5 seconds | not stated | by contract |
| Freshness | date at `/updated` (`2026-12` when read) | same as Minha Receita | up to 45 days, by its site | not checked |
| Alphanumeric CNPJ | not stated | accepted by its documentation | not checked | not checked |
| Own server | yes, MIT license, about 180 GB of disk | MIT license, but it depends on Minha Receita | no | no |
| Works with this app | yes | yes, with `https://brasilapi.com.br/api/cnpj/v1/`, without the date | no, other format | no, needs a contract and a token |

Sources: Minha Receita [site](https://docs.minhareceita.org/),
[license, format and disk](https://codeberg.org/cuducos/minha-receita) (commit `ac9f3c1`);
BrasilAPI [terms](https://github.com/BrasilAPI/BrasilAPI#termos-de-uso) and
[API description](https://github.com/BrasilAPI/BrasilAPI/blob/main/pages/docs/doc/cnpj.json);
CNPJ.ws [limits](https://docs.cnpj.ws/referencia-de-api/api-publica/limitacoes) and
[overview](https://docs.cnpj.ws/);
[Serpro service](https://www.gov.br/pt-br/servicos/obter-solucao-de-consulta-de-dados-do-cadastro-nacional-de-pessoas-juridicas-cnpj).

**Choice:** the format of Minha Receita, because one format covers a public service, BrasilAPI and
an own server, and it states the date of the data. The administrator should read the terms of the
chosen service. No request with a CNPJ was made to these services while building this feature: the
format comes from their documentation, and the tests use synthetic answers.

The alphanumeric CNPJ follows the
[manual of the Receita Federal](https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/documentos-tecnicos/cnpj/manual-dv-cnpj.pdf).
The other screens of this app and the core check of the company's CNPJ still take only the numeric
form.
