<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# MEI (microempreendedor individual)

Set the tax regime `mei` and the opening date in the fiscal profile ([PROFILE.md](PROFILE.md)).
The screen then shows only what an MEI has: the DAS and the annual declaration in the calendar
([OBLIGATIONS.md](OBLIGATIONS.md)), the gross revenue per month and the limit of the year.

## Revenue

`PUT /api/spaces/{spaceId}/companies/{companyId}/mei/revenue/{period}` records a month in BRL
cents: `products` (trade, industry, meals and transport between municipalities or states) and
`services` (everything else). They are the two fields of the DASN-SIMEI
([manual](https://www8.receita.fazenda.gov.br/SimplesNacional/Arquivos/manual/Manual_DASN-SIMEI.pdf)).
It needs `workspace.configure`; a new value replaces the old one of the month.

`GET …/mei/revenue?year=2026` returns the months from the opening, the totals, the limit and the
`level`. It needs `reports.read`.

The user types the revenue because an MEI may sell to a consumer without a fiscal document. When
the NFS-e module is enabled, the notes the company issued in the month appear beside the typed
services, only to compare: they are never added.

## Limits (read on 29/12/2026)

| Year | Annual limit | Per month in the opening year | Source |
|---|---|---|---|
| 2026 | R$ 81.000,00 | R$ 6.750,00 | LC 123/2006, art. 18-A, §§ 1º and 2º, before LC 238/2026; [Perguntas e Respostas MEI](https://www8.receita.fazenda.gov.br/SimplesNacional/Arquivos/manual/PerguntaoMEI.pdf) |
| 2027 | R$ 110.000,00 | R$ 9.166,67 | [LC 238/2026](https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp238.htm), art. 2º; [Resolução CGSN 198/2026](https://pesquisa.in.gov.br/imprensa/servlet/INPDFViewer?jornal=600&pagina=7&data=25/11/2026&captchafield=firstAccess) (DOU 25/11/2026, extra edition, page 7) |
| 2028 on | R$ 140.000,00 | R$ 11.666,67 | LC 238/2026, arts. 1º and 10. Art. 3º makes the increase depend on the yearly budget law: check again in January 2028 |
| Cargo carrier | R$ 251.600,00 | R$ 20.966,67 | [LC 123/2006](https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp123.htm), art. 18-F |

In the opening year the limit is the monthly value times the months from the opening to December,
and a fraction of a month counts as a month. Twelve times R$ 9.166,67 is four cents over
R$ 110.000,00, so the app never goes above the annual limit.

## Levels

| `level` | When | Effect in the law |
|---|---|---|
| `ok` | below 80% | none |
| `near` | 80% or more | none: 80% is a warning of this app, not a legal threshold |
| `exceeded` | over the limit by up to 20% | leaves the MEI regime from January of the next year |
| `exceeded_over_20` | over it by more than 20% | leaves it from January of the same year, or from the opening in the opening year |

Source of the effects: LC 123/2006, art. 18-A, § 7º, and Resolução CGSN 140/2018, art. 115
(Perguntas e Respostas MEI, 6.4). For the revenue of 2026 there is a transition rule (Resolução
CGSN 140/2018, art. 144-G): over by up to 20% stays an MEI in 2027, and over by more than 20% but
up to R$ 110.000,00 may ask for the regime again in January 2027.

## Not covered

Generating the DAS, sending the declaration, the obligations of an MEI with employees (eSocial and
DCTFWeb among them), the closing declaration and notifications of the deadlines. The rules and
texts still need the review of an accountant.
