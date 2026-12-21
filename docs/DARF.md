<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# CBS DARF

The assisted assessment API generates the DARF of the company's own CBS
(PCONT, "pagamento como contribuinte"): `POST {base}/pcont/{cnpj8}` with
`{urlRetorno, pa: "MM/AAAA", opcaoPagamento: PAGAMENTO_TOTAL | PAGAMENTO_PARCIAL,
valorDarfParcial?}`. Like the queries it answers a ticket; the result file
(`cdRetorno` `DARF_GERADO`) carries `darf.chavePIX` (Pix code), `darf.codigoBarras`,
`darf.linkDarfPDF` and `informacoesPagamento` (`dataMaximaPagamento`, principal,
fine, interest, total). DARF requests are not counted in the 4 daily requests.
See https://docs.receitafederal.gov.br/apuracao-cbs/gerar-darf-contrib.html.

## In the module

- `POST /api/spaces/{spaceId}/companies/{companyId}/cbs/darfs` `{cnpj, period, amount?}`
  (workspace.configure): asks for the DARF of the period, the whole balance or
  `amount` cents of it, with the company's Receita Integra credential, in the
  environment of its fiscal profile. One open request per period.
  In production a period before the start of the collection (app setting
  `collection_start`, March 2027 by default, see [POSTINGS.md](POSTINGS.md))
  is refused with `before_collection_start`.
- `POST .../cbs/darfs/{darfId}/refresh` `{cnpj}` checks it now; the background
  job follows open requests every 10 minutes (it never sends a new one).
- `GET .../cbs/darfs`: the 50 newest, with the DARF once generated. A refusal
  (`DADOS_DE_ENTRADA_INVALIDOS`, for example without a balance due) is kept as
  `errorCode` with the Receita's message.

Paying the DARF is the finance team's step (Pix code or bar code); the payment
then comes back in the assessment's `pagamentos` file and in the balances.
The DARF of CBS withheld as acquirer (RAD) is not covered yet.
