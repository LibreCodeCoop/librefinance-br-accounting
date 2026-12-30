<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Obligations calendar

`GET /index.php/apps/librefinance_br_accounting/api/spaces/{spaceId}/companies/{companyId}/obligations?from=YYYY-MM&to=YYYY-MM`
lists the federal obligations of a company that fall due in the range (at most 24 months), from
its fiscal profile. Any workspace role with the module enabled can read it.

Each item has the obligation `id` and `name`, the `period` it refers to (`2026-10`, `2026-T3`
or `2026`), the `dueDate` and the `source`: the norm the deadline comes from.

## Business days

Deadlines use the national calendar: weekends, national holidays (including 20 November from
2024) and the bank closing days of Carnival (Monday and Tuesday), Good Friday and Corpus Christi
are not business days. State and municipal holidays are not considered.

## Rules (checked on 21/12/2026; MEI on 29/12/2026)

| Obligation | Who | Deadline | Source |
|---|---|---|---|
| DAS-MEI | MEI | day 20 of the following month, or the next business day | Resolução CGSN 140/2018, art. 40 ([Manual do PGMEI](https://www8.receita.fazenda.gov.br/SimplesNacional/Arquivos/manual/manual_pgmei_2018.pdf), 19/11/2025) |
| DASN-SIMEI | MEI | 31 May of the following year, business day or not | Resolução CGSN 140/2018, art. 109 ([Perguntas e Respostas MEI](https://www8.receita.fazenda.gov.br/SimplesNacional/Arquivos/manual/PerguntaoMEI.pdf), 3.9) |
| EFD-Reinf | all regimes but the MEI | day 15 of the following month, or the next business day | IN RFB 2.043/2021, art. 6º (IN RFB 2.163/2023) |
| DCTFWeb | all regimes but the MEI | last business day of the following month | IN RFB 2.237/2024 (IN RFB 2.248/2025) |
| EFD-Contribuições | lucro presumido and real | 10th business day of the second following month | IN RFB 1.252/2012 |
| IRPJ and CSLL, quarterly | lucro presumido | last business day of the month after the quarter | Lei 9.430/1996 |
| ECD | lucro presumido and real | last business day of May of the following year | IN RFB 2.003/2021 |
| ECF | lucro presumido and real | last business day of July of the following year | IN RFB 2.004/2021 |
| CBS, estimated amount (Jan to Oct 2027) | lucro presumido and real | last business day of the following month | Ato Conjunto RFB/CGIBS 15/2026 |
| CBS, balance (Jan to May 2027) | lucro presumido and real | last business day of the second following month | Ato Conjunto RFB/CGIBS 15/2026 |
| CBS, balance (Jun to Oct 2027) | lucro presumido and real | day 15 of the second following month, or the previous business day | Ato Conjunto RFB/CGIBS 15/2026 |
| IBS, estimated amount (Apr to Oct 2027) | lucro presumido and real | last business day of the following month | Ato Conjunto RFB/CGIBS 15/2026 |
| IBS, balance (Jan to Mar 2027) | lucro presumido and real | last business day of April 2027 | Ato Conjunto RFB/CGIBS 15/2026 |
| IBS, balance (Apr to May 2027) | lucro presumido and real | last business day of the second following month | Ato Conjunto RFB/CGIBS 15/2026 |
| IBS, balance (Jun to Oct 2027) | lucro presumido and real | day 15 of the second following month, or the previous business day | Ato Conjunto RFB/CGIBS 15/2026 |
| Option for the cooperative specific regime of CBS/IBS | cooperatives | 31 October, for the following year (window from 1 September) | LC 214/2025, arts. 271 and 272 |

For the option for 2027, a court decision extended the window to 15 December 2026; the calendar
keeps the regular rule (31 October).

CBS and IBS deadlines of periods before the start of the collection (app setting
`collection_start`, March 2027 by default after the STF decision of 21/12/2026) are left out.

An MEI sees only its own two obligations, from the month it opened. See [MEI.md](MEI.md).

Not covered yet: the obligations of an MEI with employees, Simples Nacional (PGDAS-D and DAS), CBS/IBS from November 2027, payment
deadlines of the other federal taxes, state and municipal obligations, and the obligations of
companies outside the fiscal profile (for example ECD for a lucro presumido company that keeps
only the cash book). The rules are one table in `lib/Domain/ObligationCalendar.php`, each with
its test: a change of deadline is a change of one row.
