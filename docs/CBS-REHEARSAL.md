<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# CBS rehearsal: from an issued NFS-e to the payment

Plan to prove, before 1 March 2027, that a company can go from an issued NFS-e to a CBS DARF with
correct books. **Nothing in this plan has been run yet.** It needs a certificate, government
credentials and an accountant. Issue #18 has the full acceptance list.

## What the official sources say (read on 30/12/2026)

| Fact | Source |
|---|---|
| Collection of CBS, of the new IBS rates and of the Imposto Seletivo starts on 01/03/2027 | [Joint notice RFB/CGIBS](https://www.gov.br/receitafederal/pt-br/assuntos/noticias/2026/dezembro/comunicado-conjunto-receita-federal-do-brasil-2013-rfb-e-comite-gestor-do-ibs-2013-cgibs), 24/12/2026, item 1 |
| The agreement has immediate effect, but the full Supreme Court had not finished judging it | [Senado Notícias](https://www12.senado.leg.br/noticias/materias/2026/12/29/como-a-cbs-vai-impactar-o-cidadao-em-2027), 29/12/2026 |
| PIS/Cofins, IPI and IOF-Seguros stay unchanged until 28/02/2027, with the same obligations | Joint notice, item 2 and section A |
| From 01/01/2027 the documents show the real rates, CBS 10.4% and IBS 0.1%, as a test and with no payment until 28/02/2027 | Joint notice, item 3.2 and section A |
| Companies in the Simples Nacional that did not choose the regular regime need not show CBS and IBS until 28/02/2027 | Joint notice, section A |
| The reference rate of the CBS for 2027 is 10.5%, less 0.1 point in 2027 and 2028; the IBS is 0.05% for the state and 0.05% for the municipality | [Resolução do Senado 61/2026](https://www2.camara.leg.br/legin/fed/ressen/2026/resolucao-61-10-dezembro-2026-800467-publicacaooriginal-182479-pl.html) and [CBS booklet of the Receita Federal](https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/cartilhas-e-folhetos/cartilhas-da-reforma-tributaria-do-consumo/cartilha_receita_federal_cbs.pdf/@@download/file) |
| CBS, IBS, ISS, PIS and Cofins are not part of the base of CBS and IBS until 2032 | [LC 214/2025](https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp214.htm), art. 12, § 2º |
| The credit exists when the debit of the supplier is settled, and equals the amount shown in the document | LC 214/2025, art. 47 |
| The PILOTO environment takes simulated documents, simulates the payment by the taxpayer (PCONT) and by the acquirer (RAD), and has APIs | Joint notice, section C |
| The BETA environment, with real documents, reopens on 04/01/2027 and closes again in mid-February | Joint notice, section C |
| Four requests a day per API and credential; answer in up to 4 hours; file kept for 48 hours | [CBS assessment API guide](https://docs.receitafederal.gov.br/apuracao-cbs/guiaapiassincrona.html), section 7 |
| A new file has at most the changes of the last 8 days | [API questions](https://docs.receitafederal.gov.br/apuracao-cbs/faq.html), question 13 |

## Questions for the accountant

Record each answer with its official source and date. An answer without a source stays open.

1. Which tax regime does the test company have, and does it follow the regular CBS/IBS regime?
2. Is the base of the note the service value less the ISS, as in the calculation below? Do PIS and Cofins leave the base too, in January and February?
3. Are CBS, state IBS and municipal IBS each rounded per note, or as one total?
4. Which `CST`, tax classification and operation codes does the test service use?
5. Which note does a replacement leave in the assessment, and in which month, when the replacement comes in the next month?
6. Does a cancellation after the assessment change the same month or the next one?
7. Do the deadlines of Ato Conjunto RFB/CGIBS 15/2026 stay the same after the agreement, and how are January and February treated?
8. Is the posting model of [POSTINGS.md](POSTINGS.md) correct for this company?

## Before starting

- [ ] A test company allowed to issue in the restricted environment, and its certificate, kept outside the repository.
- [ ] Receita Integra credentials for the restricted environment.
- [ ] A disposable Nextcloud with LibreFinance, the NFS-e app and this app, with only synthetic customers.
- [ ] `librefinance_br_accounting_production` unset, checked with `occ config:system:get`.
- [ ] Confirmed which address serves the PILOTO APIs. The app calls `prr-apuracao-cbs` for the restricted environment, and the notice does not say whether they are the same.
- [ ] One person who runs each step and another who checks it.

## Reference calculation (synthetic)

One month from 01/03/2027. ISS of 5% is only an example. The base is the service value less the
ISS, and each tax is rounded per note to the nearest cent, half up (questions 2 and 3).

| Note | Value | ISS 5% | Base | CBS 10.4% | IBS state 0.05% | IBS municipality 0.05% | State at the end |
|---|---:|---:|---:|---:|---:|---:|---|
| 1 | 10,000.00 | 500.00 | 9,500.00 | 988.00 | 4.75 | 4.75 | authorized |
| 2 | 1,234.56 | 61.73 | 1,172.83 | 121.97 | 0.59 | 0.59 | authorized |
| 3 | 2,000.00 | 100.00 | 1,900.00 | 197.60 | 0.95 | 0.95 | replaced by note 4 |
| 4 | 2,500.00 | 125.00 | 2,375.00 | 247.00 | 1.19 | 1.19 | authorized |
| 5 | 800.00 | 40.00 | 760.00 | 79.04 | 0.38 | 0.38 | cancelled |
| **Counted** (1, 2, 4) | **13,734.56** | | | **1,356.97** | **6.53** | **6.53** | |

Note 2 shows why question 3 matters: 0.1% of the base at once gives 1.17, and the two halves give 1.18.

One purchase with base 3,000.00 gives a CBS credit of 312.00, once the debit of the supplier is
settled.

| CBS of the month | Amount |
|---|---:|
| Debits | 1,356.97 |
| Credit appropriated and used | 312.00 |
| **To pay (DARF)** | **1,044.97** |

Expected ledger, with the accounts of [POSTINGS.md](POSTINGS.md):

| Account | Debit | Credit | Balance |
|---|---:|---:|---:|
| CBS e IBS sobre serviços | 1,370.03 | | 1,370.03 debit |
| CBS a recolher, before the payment | 312.00 | 1,356.97 | 1,044.97 credit |
| IBS a recolher | | 13.06 | 13.06 credit |
| CBS a recuperar | 312.00 | 312.00 | zero |
| Recuperação de CBS/IBS sobre compras | | 312.00 | 312.00 credit |

`testReferenceMonthOfTheRehearsal` checks these totals with the posting rules of the app. It proves
the postings, not the tax rules: the rates and the base come from the table above.

## Steps

For each step record the date, the environment, the redacted answer, the expected and found
amounts, and any problem.

| # | Step | Expected | Repeat it: expected |
|---|---|---|---|
| 1 | Issue notes 1, 2, 3 and 5 | CBS and IBS as in the table | no second note |
| 2 | Replace note 3 with note 4 | 3 replaced, 4 authorized | no second replacement |
| 3 | Cancel note 5 | cancelled | still one cancellation |
| 4 | Ask for the debits | same totals as the notes counted | `cbs_request_open` while one is open |
| 5 | Ask for the credits | the test purchase, once settled | same |
| 6 | Post the notes and the month, on the isolated copy | ledger above | nothing new is posted |
| 7 | Generate the test DARF, or simulate the payment in PILOTO | 1,044.97 | `darf_request_open` while one is open |
| 8 | Record the payment and ask for the payments | CBS a recolher is zero | no second payment |
| 9 | Compare notes, assessment, ledger and DARF | equal to the cent, or each difference explained | |

The app does not post data of the restricted environment, so step 6 uses synthetic documents on an
isolated copy, as the integration suite does with a fake source. Never point the copy at production.

## Failures to provoke

| Failure | Expected |
|---|---|
| Wrong or expired secret | `rfb_credential_rejected`; the secret is not in the log |
| Request refused by the Receita | the reason stays on the request, and a new one is possible |
| Fifth request of the day | `cbs_daily_limit`, without calling the Receita |
| Service unavailable | `rfb_unavailable`; the background job tries the open requests again |
| Issuing with a lost answer | the note is looked up before any new attempt |
| No request for more than 8 days | find out whether older changes are missing from the file, and how to recover them |

## Last week of February

- [ ] Check again the start date, the rates and the result of the Supreme Court judgment.
- [ ] Change `collection_start` on the test instance, then check the calendar, the postings and the DARF, and change it back ([POSTINGS.md](POSTINGS.md)).
- [ ] Remove the credentials and the certificate from the test instance.
- [ ] Review the saved evidence for names, documents and secrets.

## Decision for March

| | Go | No go |
|---|---|---|
| Rule | all steps match, every accountant question has a source, and no blocking problem is open | anything else |
| Then | enable production for one company first and compare the first month by hand | use the manual alternative |

**Manual alternative:** the accountant reads the assessment and generates the DARF in the portal of
the Receita Federal, and records the payable and the payment in LibreFinance by hand. The app then
only shows the deadlines.

Record here: date, decision, who decided, blocking problems and their issues.

## Known gaps before the rehearsal

- The IBS assessment is not covered by the app, so the IBS column is checked only in the notes and the ledger.
- The app does not warn when more than 8 days pass without a request.
- The DARF of CBS withheld as acquirer (RAD) is not covered ([DARF.md](DARF.md)).
