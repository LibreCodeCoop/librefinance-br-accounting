<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Brazilian starting chart of accounts

The app registers the template `br-reforma-tributaria` with the LibreFinance
core ("Plano de contas brasileiro (reforma tributária, cooperativas)"). It is
applied from the chart of accounts screen like the built-in templates:
preview, explicit confirmation, existing accounts never changed, a second
apply creates nothing.

## Contents

- Assets: cash and banks, receivables (customers, advances to members and
  suppliers), taxes to recover (CBS and IBS credits to appropriate and
  appropriated, withheld IRRF, CSLL, PIS and COFINS, CBS/IBS refund
  requested), fixed assets and accumulated depreciation.
- Liabilities: suppliers, production payable to the members, customer
  advances, taxes payable (CBS, IBS, ISS, PIS, COFINS, IRPJ, CSLL, IRRF, INSS,
  CBS/IBS withheld as acquirer), loans.
- Equity: subscribed and unpaid capital, reserve fund, FATES, surplus or loss
  for the general meeting, retained earnings.
- Revenue: services as cooperative and non-cooperative acts, financial and
  other revenue.
- Costs and expenses: deductions from revenue (ISS, PIS, COFINS until they are
  replaced), members' production, third-party services, administrative,
  tax (non-recoverable CBS/IBS), financial and income taxes.

CBS and IBS are charged on top of the price ("por fora"), so they are not
deductions from revenue: the tax on sales goes to the payable accounts and
the tax on purchases to the credit accounts.

Codes start with `BR-` so they never collide with an existing chart. The
referential codes of the Receita Federal (ECD/ECF) depend on the tax regime
and are mapped by the accountant on each account (`br.rfb.referencial`
scheme).

## Accounts used by the CBS/IBS postings

| Role | Default account |
|---|---|
| CBS payable | BR-2-1-4-01 CBS a recolher |
| IBS payable | BR-2-1-4-02 IBS a recolher |
| CBS credits to appropriate / appropriated | BR-1-1-3-01 / BR-1-1-3-02 |
| IBS credits to appropriate / appropriated | BR-1-1-3-03 / BR-1-1-3-04 |
| CBS/IBS withheld as acquirer | BR-2-1-4-10 |
| Refund requested | BR-1-1-3-09 |
| Non-recoverable CBS/IBS | BR-5-4-01 |
| Recovery of CBS/IBS on purchases | BR-5-4-03 |
| CBS and IBS on services (revenue deduction) | BR-5-1-05 |
