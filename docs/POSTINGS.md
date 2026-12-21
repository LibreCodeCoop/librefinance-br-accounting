<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# CBS and IBS postings

The module posts the tax reform assessment in the LibreFinance ledger with a
mixed model, the one large ERPs use:

- per issued document: the CBS and IBS payable of each authorized NFS-e;
- per month, from the Receita Federal files of the assisted assessment:
  the credits appropriated and the credits used to settle the
  period's debits;
- payments by the DARF bill (later step).

Nothing before the start of the CBS and IBS collection is posted. By the STF
decision of 21/12/2026 (ADIs 8.053 and 8.071, still subject to the Plenary)
the collection starts on 1 March 2027, so the default first period is
2027-03. The administrator changes it if the date moves again:

```
occ config:app:set librefinance_br_accounting collection_start --value=2027-03
```

The same setting hides the CBS and IBS deadlines of earlier periods in the
obligations calendar and refuses a production DARF for them. Only data of the **production** environment is posted; files of the
restricted environment are shown but never reach the ledger.

## Accounts

Each company sets the ledger account of each role
(`PUT /api/spaces/{spaceId}/companies/{companyId}/posting-accounts`,
`{cnpj, accounts: {role: accountId}}`, workspace.configure). The listing
suggests the account with the code of the Brazilian chart
(see [CHART.md](CHART.md)). The journals use:

| Role | Suggested code |
|---|---|
| `cbs_credit_appropriated` | BR-1-1-3-02 CBS a recuperar (apropriado) |
| `purchase_credit_recovery` | BR-5-4-03 (-) Recuperação de CBS/IBS sobre compras |
| `cbs_payable` | BR-2-1-4-01 CBS a recolher |
| `ibs_payable` | BR-2-1-4-02 IBS a recolher |
| `sales_tax` | BR-5-1-05 CBS e IBS sobre serviços (revenue deduction) |

## Journals per issued NFS-e

`POST /api/spaces/{spaceId}/companies/{companyId}/nfse-postings/{period}`
(`{cnpj}`; workspace.configure, plus the core's reports.read, ledger.post and
ledger.reverse) reads the documents of the NFS-e app's fiscal document source
(`nfse.national`, only notes accepted in the production environment) through
`FinanceApi::fiscalDocuments`, with competence in the period, and for each
authorized note of the company with CBS or IBS posts, on its competence date:

| Debit | Credit | Amount |
|---|---|---|
| CBS e IBS sobre serviços | CBS a recolher | `CBS` |
| | IBS a recolher | `IBS_UF` + `IBS_MUN` |

The revenue keeps the gross amount of the invoice; the deduction shows the
tax in the income statement (gross revenue, deductions, net revenue). Taxes
withheld by the taker are left out. A note cancelled or replaced since, or no
longer in the period, has its journal reversed; a changed note is reversed
and posted again. Running it again changes nothing; the answer counts the
documents read, posted, reversed and unchanged. Needs LibreFinance 0.18.77
(`core_upgrade_required` before) and the NFS-e app (`fiscal_source_not_found`).

## Monthly journals

Dated on the last day of the period, from the credit lines of the period:

| Journal | Debit | Credit | Amount |
|---|---|---|---|
| Créditos apropriados | CBS credit appropriated | Recovery on purchases | sum of `apropriacao.apropriado` |
| Créditos utilizados na compensação | CBS payable | CBS credit appropriated | sum of `apropriacao.utilizacao.utilizado` |

`GET .../cbs/postings/{period}` shows the totals, the journals, the posting
in force and `blocker` when nothing can be posted (`postings_need_production`,
`period_not_posted`, `posting_accounts_missing`, `nothing_to_post`).
`POST .../cbs/postings/{period}` (`{cnpj}`; workspace.configure plus the core's
ledger.post and ledger.reverse) posts them through
`FinanceApi::postModuleJournals`, all or nothing. Posting the same data again
changes nothing. When a later file changed the period, posting again reverses
the previous journals (`voidModuleJournals`, native reversal) and posts the
new ones; `GET .../cbs/postings` lists both, the old one as `voided`.
The core refuses journals in a closed fiscal period.
