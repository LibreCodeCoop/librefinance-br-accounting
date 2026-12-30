// SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
// Client of this app's API. Every call goes through the shell's
// context.request() (core financeApi: this app's routes under
// /apps/librefinance_br_accounting/api/spaces/{id}, with the request token and
// the selected financial context). The PHP gate stays authoritative; secrets
// are sent once and never read back.

import { t } from '@nextcloud/l10n'

export const APP_ID = 'librefinance_br_accounting'
// Core's message for errors this app does not name (context.errorMessage).
let fallbackError = () => t('librefinance_br_accounting', 'The request failed. Try again.')
export function setFallbackError(handler) {
  if (typeof handler === 'function') fallbackError = handler
}
export const TAX_REGIMES = Object.freeze(['mei', 'simples_nacional', 'lucro_presumido', 'lucro_real'])
export const CREDENTIAL_KINDS = Object.freeze(['rfb_integra', 'cgibs'])
export const ENVIRONMENTS = Object.freeze(['restricted', 'production'])
export const CBS_KINDS = Object.freeze(['debitos', 'creditos', 'pagamentos', 'recolhimentos'])
export const CBS_OPEN = Object.freeze(['pending', 'processing'])
const monthPattern = /^[0-9]{4}-(0[1-9]|1[0-2])$/

function invalid() {
  return new Error(t('librefinance_br_accounting', 'Invalid financial request'))
}
function id(value) {
  const number = Number(value)
  if (!Number.isSafeInteger(number) || number < 1) throw invalid()
  return number
}
function cnpj(company) {
  const value = String(company?.tax_id ?? '')
  if (!/^[0-9]{14}$/.test(value)) throw invalid()
  return value
}
function oneOf(value, allowed) {
  if (!allowed.includes(value)) throw invalid()
  return value
}
function month(value) {
  if (typeof value !== 'string' || !monthPattern.test(value)) throw invalid()
  return value
}
function day(value) {
  const text = String(value ?? '')
  const date = new Date(text + 'T00:00:00Z')
  if (!/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(text) || Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== text) {
    throw new Error(messages.invalid_mei_opening())
  }
  return text
}
function cents(value) {
  if (!Number.isSafeInteger(value) || value < 0) throw invalid()
  return value
}

/** Active Brazilian companies with a CNPJ: the only ones the module accepts. */
export function brazilianCompanies(companies) {
  return (companies || []).filter(c => c.active && c.country === 'BR' && /^[0-9]{14}$/.test(String(c.tax_id)))
}

/** @param context the shell's frozen context (request, coreRequest) */
export function brAccountingApi(context) {
  const call = (route, method = 'GET', data) => context.request(route, method, data)
  const company = value => '/companies/' + id(value.id)
  const credential = (value, kind, environment) => company(value) + '/credentials/'
    + oneOf(kind, CREDENTIAL_KINDS) + '/' + oneOf(environment, ENVIRONMENTS)
  return {
    profiles: () => call('/profiles'),
    saveProfile: (value, profile) => call(company(value) + '/profile', 'PUT', {
      cnpj: cnpj(value),
      taxRegime: oneOf(profile.taxRegime, TAX_REGIMES),
      cooperative: profile.cooperative === true,
      cooperativeRegimeYear: profile.cooperative === true && profile.cooperativeRegimeYear
        ? id(profile.cooperativeRegimeYear) : null,
      environment: oneOf(profile.environment, ENVIRONMENTS),
      ...profile.taxRegime === 'mei' ? { meiOpenedOn: day(profile.meiOpenedOn), meiCargo: profile.meiCargo === true } : {},
    }),
    meiRevenue: (value, year) => call(company(value) + '/mei/revenue?year=' + id(year)),
    saveMeiRevenue: (value, period, products, services) => call(company(value) + '/mei/revenue/' + month(period), 'PUT', {
      cnpj: cnpj(value), products: cents(products), services: cents(services),
    }),
    credentials: value => call(company(value) + '/credentials'),
    // An empty secret keeps the stored one (the server refuses it when the client id changes).
    saveCredential: (value, kind, environment, clientId, clientSecret) => call(credential(value, kind, environment), 'PUT', {
      cnpj: cnpj(value),
      clientId: String(clientId ?? '').trim(),
      ...clientSecret ? { clientSecret: String(clientSecret) } : {},
    }),
    deleteCredential: (value, kind, environment) => call(credential(value, kind, environment)
      + '?cnpj=' + cnpj(value), 'DELETE'),
    cnpjService: () => call('/cnpj-lookup'),
    // Sends the CNPJ, and nothing else, to the service the administrator chose.
    cnpjLookup: value => call('/cnpj-lookup', 'POST', { cnpj: String(value) }),
    // Registration in the core, which checks the permission and the data again.
    coreCompanies: () => context.coreRequest('/companies'),
    createCompany: data => context.coreRequest('/companies', 'POST', data),
    updateCompany: (value, data) => context.coreRequest('/companies/' + id(value.id), 'PUT', data),
    createContact: data => context.coreRequest('/contacts', 'POST', data),
    obligations: (value, from, to) => call(company(value) + '/obligations?from=' + month(from) + '&to=' + month(to)),
    cbsSummary: value => call(company(value) + '/cbs/summary'),
    cbsRequests: value => call(company(value) + '/cbs/requests'),
    // Sends one request to the Receita Federal (at most 4 a day per kind, checked by the server).
    cbsRequest: (value, kind) => call(company(value) + '/cbs/requests', 'POST', { cnpj: cnpj(value), kind: oneOf(kind, CBS_KINDS) }),
    cbsRefresh: (value, requestId) => call(company(value) + '/cbs/requests/' + id(requestId) + '/refresh', 'POST', { cnpj: cnpj(value) }),
    cbsItems: (value, kind, period) => call(company(value) + '/cbs/items?kind=' + oneOf(kind, CBS_KINDS) + '&period=' + month(period)),
    postingAccounts: value => call(company(value) + '/posting-accounts'),
    // Only the roles with an account chosen are sent; the others keep what is stored.
    savePostingAccounts: (value, choices) => call(company(value) + '/posting-accounts', 'PUT', {
      cnpj: cnpj(value),
      accounts: postingChoices(choices),
    }),
    cbsPostings: value => call(company(value) + '/cbs/postings'),
    cbsPostingPreview: (value, period) => call(company(value) + '/cbs/postings/' + month(period)),
    // Posts the monthly CBS journals in the ledger; a repeat with the same data changes nothing.
    cbsPost: (value, period) => call(company(value) + '/cbs/postings/' + month(period), 'POST', { cnpj: cnpj(value) }),
    // Posts the CBS and IBS payable of each NFS-e issued in the period (reverses what changed).
    nfsePostings: (value, period) => call(company(value) + '/nfse-postings/' + month(period), 'POST', { cnpj: cnpj(value) }),
    darfs: value => call(company(value) + '/cbs/darfs'),
    // Asks the Receita for the CBS DARF of the period: the whole balance, or a partial amount in cents.
    darfRequest: (value, period, amount = null) => call(company(value) + '/cbs/darfs', 'POST', {
      cnpj: cnpj(value),
      period: month(period),
      ...amount === null ? {} : { amount: id(amount) },
    }),
    darfRefresh: (value, darfId) => call(company(value) + '/cbs/darfs/' + id(darfId) + '/refresh', 'POST', { cnpj: cnpj(value) }),
    // Accounts of the workspace ledger (core), to choose the account of each posting role.
    ledgerAccounts: () => context.coreRequest('/accounts'),
  }
}

/** Roles posted by the module, in the order the screen shows them. */
export const POSTING_ROLES = Object.freeze(['sales_tax', 'cbs_payable', 'ibs_payable', 'cbs_credit_appropriated', 'purchase_credit_recovery'])

function postingChoices(choices) {
  const accounts = {}
  for (const [role, value] of Object.entries(choices || {})) {
    if (!POSTING_ROLES.includes(role)) throw invalid()
    if (value === '' || value === null || value === undefined) continue
    accounts[role] = id(value)
  }
  if (!Object.keys(accounts).length) throw invalid()
  return accounts
}

/** Active leaf accounts of the ledger: the only ones a journal line may use. */
export function postableAccounts(accounts) {
  return (accounts || []).filter(a => a.active && a.kind === 'leaf')
}

/** The month (YYYY-MM) before the one of `today` (YYYY-MM-DD): the usual period to close. */
export function previousMonth(today) {
  const [year, number] = String(today).split('-').map(Number)
  if (!Number.isInteger(year) || !Number.isInteger(number) || number < 1 || number > 12) throw invalid()
  const index = year * 12 + number - 2
  return Math.floor(index / 12) + '-' + String(index % 12 + 1).padStart(2, '0')
}

/**
 * Cents of an amount typed in reais ("1.234,56", "1234.5" or "10"); null when
 * empty. Anything else is refused before it reaches the network.
 */
export function parseCents(text) {
  let value = String(text ?? '').replace(/\s/g, '')
  if (value === '') return null
  if (value.includes(',')) value = value.replace(/\./g, '').replace(',', '.')
  const match = /^([0-9]{1,13})(?:\.([0-9]{1,2}))?$/.exec(value)
  if (!match) throw invalid()
  const cents = Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0'))
  if (!Number.isSafeInteger(cents) || cents < 1) throw invalid()
  return cents
}

/** Cents of a month's revenue; empty and zero are both no revenue. */
export function revenueCents(text) {
  if (/^0*([.,]0{0,2})?$/.test(String(text ?? '').trim())) return 0
  try {
    return parseCents(text)
  } catch {
    throw new Error(messages.invalid_revenue())
  }
}

/** Cents as typed in Brazil ("1234,56"), for the revenue fields. */
export function meiAmount(minor) {
  return Math.floor(minor / 100) + ',' + String(minor % 100).padStart(2, '0')
}

/** Years an MEI can record, newest first: from its opening, 2026 at the earliest, to the current one. */
export function meiYears(openedOn, today) {
  const years = []
  for (let year = Number(today.slice(0, 4)); year >= Math.max(2026, Number(openedOn.slice(0, 4))); year--) {
    years.push({ value: year, label: String(year) })
  }
  return years
}

export function meiLevelText(level) {
  return {
    ok: t('librefinance_br_accounting', 'Within the limit.'),
    near: t('librefinance_br_accounting', 'Close to the limit: 80% or more is used. Plan the next months with an accountant.'),
    exceeded: t('librefinance_br_accounting', 'Over the limit by up to 20%. The company must report it and may leave the MEI regime. Talk to an accountant now.'),
    exceeded_over_20: t('librefinance_br_accounting', 'Over the limit by more than 20%. The change of regime can go back to January or to the opening. Talk to an accountant now.'),
  }[level] || level
}

export function darfOpen(darf) {
  return Boolean(darf && CBS_OPEN.includes(darf.status))
}

export function postingRoleLabel(role) {
  return {
    sales_tax: t('librefinance_br_accounting', 'CBS and IBS on sales (deduction from revenue)'),
    cbs_payable: t('librefinance_br_accounting', 'CBS payable'),
    ibs_payable: t('librefinance_br_accounting', 'IBS payable'),
    cbs_credit_appropriated: t('librefinance_br_accounting', 'Appropriated CBS credits'),
    purchase_credit_recovery: t('librefinance_br_accounting', 'Recovery of credits on purchases'),
  }[role] || role
}

export function postingKindLabel(kind) {
  return kind === 'nfse' ? t('librefinance_br_accounting', 'NFS-e issued') : t('librefinance_br_accounting', 'CBS month')
}

/** Why a period cannot be posted, in words; null when it can. */
export function postingBlockerLabel(code) {
  if (!code) return null
  return Object.hasOwn(messages, code) ? messages[code]() : code
}

/** First and last month (YYYY-MM) of a window of `months` months starting at `today` (YYYY-MM-DD). */
export function monthWindow(today, months = 3) {
  const [year, number] = String(today).split('-').map(Number)
  if (!Number.isInteger(year) || !Number.isInteger(number) || number < 1 || number > 12 || months < 1) throw invalid()
  const end = year * 12 + number - 1 + months - 1
  const pad = value => String(value).padStart(2, '0')
  return { from: year + '-' + pad(number), to: Math.floor(end / 12) + '-' + pad(end % 12 + 1) }
}

/**
 * The five setup steps of a company and whether each is done: the company,
 * its tax regime, the Receita Federal and the CGIBS credentials (in the
 * profile's environment) and the review of the obligations calendar. An MEI
 * needs no credential.
 */
export function setupSteps(company, profile, credentials) {
  const environment = profile?.environment || 'restricted'
  if (profile?.taxRegime === 'mei') {
    // An MEI has no CBS assessment here, so it needs no government credential.
    return [{ id: 'company', done: Boolean(company) }, { id: 'regime', done: true }, { id: 'review', done: true }]
  }
  const set = kind => (credentials || []).some(c => c.kind === kind && c.environment === environment && c.secretSet)
  return [
    { id: 'company', done: Boolean(company) },
    { id: 'regime', done: Boolean(profile) },
    { id: 'rfb_integra', done: set('rfb_integra') },
    { id: 'cgibs', done: set('cgibs') },
    { id: 'review', done: Boolean(profile) && set('rfb_integra') && set('cgibs') },
  ]
}

/** The newest request of each kind, and whether a new one can be sent (none open). */
export function cbsKindState(requests) {
  return CBS_KINDS.map(kind => {
    const last = (requests || []).find(r => r.kind === kind) || null
    return { kind, last, open: Boolean(last && CBS_OPEN.includes(last.status)) }
  })
}

export function cbsKindLabel(kind) {
  return {
    debitos: t('librefinance_br_accounting', 'Debits'),
    creditos: t('librefinance_br_accounting', 'Credits'),
    pagamentos: t('librefinance_br_accounting', 'Payments'),
    recolhimentos: t('librefinance_br_accounting', 'Payments as acquirer'),
  }[kind] || kind
}

export function cbsStatusLabel(status) {
  return {
    pending: t('librefinance_br_accounting', 'Waiting for the Receita'),
    processing: t('librefinance_br_accounting', 'Being processed by the Receita'),
    completed: t('librefinance_br_accounting', 'Received'),
    error: t('librefinance_br_accounting', 'Refused by the Receita'),
    expired: t('librefinance_br_accounting', 'Expired'),
    failed: t('librefinance_br_accounting', 'Not sent'),
  }[status] || status
}

export function taxRegimeLabel(value) {
  return {
    mei: t('librefinance_br_accounting', 'MEI (microempreendedor individual)'),
    simples_nacional: t('librefinance_br_accounting', 'Simples Nacional'),
    lucro_presumido: t('librefinance_br_accounting', 'Presumed profit (lucro presumido)'),
    lucro_real: t('librefinance_br_accounting', 'Actual profit (lucro real)'),
  }[value] || value
}

export function credentialLabel(kind) {
  return {
    rfb_integra: t('librefinance_br_accounting', 'Receita Federal (CBS assisted assessment)'),
    cgibs: t('librefinance_br_accounting', 'IBS Management Committee (CGIBS)'),
  }[kind] || kind
}

export function environmentLabel(value) {
  return value === 'production'
    ? t('librefinance_br_accounting', 'Production')
    : t('librefinance_br_accounting', 'Restricted production (government test environment)')
}

const messages = {
  invalid_tax_regime: () => t('librefinance_br_accounting', 'Choose a tax regime.'),
  cooperative_regime_requires_cooperative: () => t('librefinance_br_accounting', 'Only cooperatives can opt for the cooperative specific regime.'),
  invalid_cooperative_regime_year: () => t('librefinance_br_accounting', 'The cooperative specific regime starts in 2026 or later.'),
  mei_cooperative: () => t('librefinance_br_accounting', 'An MEI cannot be a cooperative.'),
  invalid_mei_opening: () => t('librefinance_br_accounting', 'Enter the opening date of the MEI.'),
  mei_profile_required: () => t('librefinance_br_accounting', 'Only a company with the MEI tax regime has this summary.'),
  mei_before_opening: () => t('librefinance_br_accounting', 'This month is before the opening of the company.'),
  mei_year_unsupported: () => t('librefinance_br_accounting', 'The MEI revenue can be recorded from 2026.'),
  mei_future_month: () => t('librefinance_br_accounting', 'This month has not started yet.'),
  invalid_revenue: () => t('librefinance_br_accounting', 'Enter the revenue as an amount in reais, zero or more.'),
  invalid_cnpj: () => t('librefinance_br_accounting', 'This CNPJ is not valid. Check the characters.'),
  cnpj_not_found: () => t('librefinance_br_accounting', 'The service does not know this CNPJ. It may be new: type the data instead.'),
  cnpj_lookup_disabled: () => t('librefinance_br_accounting', 'The administrator has not enabled the CNPJ lookup.'),
  cnpj_lookup_limited: () => t('librefinance_br_accounting', 'Too many lookups. Wait a minute, or type the data instead.'),
  cnpj_lookup_unavailable: () => t('librefinance_br_accounting', 'The service did not answer. Type the data instead, or try again later.'),
  cnpj_lookup_invalid: () => t('librefinance_br_accounting', 'The answer of the service could not be read. Type the data instead.'),
  invalid_environment: () => t('librefinance_br_accounting', 'Choose an environment.'),
  production_unavailable: () => t('librefinance_br_accounting', 'The administrator has not enabled the production environment of the government services.'),
  issuer_company_mismatch: () => t('librefinance_br_accounting', 'The profile CNPJ does not match the company.'),
  company_not_found: () => t('librefinance_br_accounting', 'The company was not found in this workspace.'),
  profile_not_found: () => t('librefinance_br_accounting', 'Save the fiscal profile of the company first.'),
  invalid_credential_kind: () => t('librefinance_br_accounting', 'Unknown credential.'),
  invalid_client_id: () => t('librefinance_br_accounting', 'Enter the client ID exactly as the government portal shows it.'),
  invalid_client_secret: () => t('librefinance_br_accounting', 'Enter the client secret exactly as the government portal shows it.'),
  client_secret_required: () => t('librefinance_br_accounting', 'Enter the client secret: it is required for a new client ID.'),
  range_too_long: () => t('librefinance_br_accounting', 'Choose at most 24 months.'),
  concurrent_change: () => t('librefinance_br_accounting', 'Someone else saved at the same time. Reload and try again.'),
  credential_not_configured: () => t('librefinance_br_accounting', 'Save the Receita Federal credential of the company first.'),
  cbs_request_open: () => t('librefinance_br_accounting', 'A request of this kind is still waiting for the Receita.'),
  cbs_daily_limit: () => t('librefinance_br_accounting', 'The Receita accepts 4 requests a day of each kind. Try again tomorrow.'),
  rfb_rate_limited: () => t('librefinance_br_accounting', 'The Receita accepts 4 requests a day of each kind. Try again tomorrow.'),
  rfb_credential_rejected: () => t('librefinance_br_accounting', 'The Receita refused the client ID or secret. Check the credential.'),
  rfb_unauthorized: () => t('librefinance_br_accounting', 'The Receita did not authorize this credential for the company.'),
  rfb_unavailable: () => t('librefinance_br_accounting', 'The Receita did not answer. Try again later.'),
  rfb_file_unavailable: () => t('librefinance_br_accounting', 'The file of the Receita is not available yet.'),
  invalid_cbs_file: () => t('librefinance_br_accounting', 'The file of the Receita could not be read.'),
  invalid_month: () => t('librefinance_br_accounting', 'Choose a month as YYYY-MM.'),
  invalid_posting_role: () => t('librefinance_br_accounting', 'Unknown posting role.'),
  invalid_account: () => t('librefinance_br_accounting', 'Choose an active leaf account of the ledger.'),
  posting_accounts_missing: () => t('librefinance_br_accounting', 'Choose the ledger account of every posting role first.'),
  postings_need_production: () => t('librefinance_br_accounting', 'Only data of the production environment is posted in the ledger.'),
  period_not_posted: () => t('librefinance_br_accounting', 'This period is before the start of the CBS and IBS collection: it is informational and is not posted.'),
  nothing_to_post: () => t('librefinance_br_accounting', 'The files of the Receita have no credit to post in this period.'),
  invalid_cbs_totals: () => t('librefinance_br_accounting', 'The credits of the Receita for this period are inconsistent. Ask for the credits again.'),
  idempotency_conflict: () => t('librefinance_br_accounting', 'This period was posted with other data. Reload and try again.'),
  fiscal_source_unavailable: () => t('librefinance_br_accounting', 'The NFS-e module did not answer. Try again later.'),
  fiscal_source_not_found: () => t('librefinance_br_accounting', 'Install and enable the NFS-e module to post issued notes.'),
  core_upgrade_required: () => t('librefinance_br_accounting', 'Update LibreFinance to post issued notes.'),
  too_many_documents: () => t('librefinance_br_accounting', 'Too many notes in this period to post at once.'),
  invalid_amount: () => t('librefinance_br_accounting', 'Enter a positive amount in reais, or leave it empty for the whole balance.'),
  darf_request_open: () => t('librefinance_br_accounting', 'A DARF of this period is still waiting for the Receita.'),
  darf_not_found: () => t('librefinance_br_accounting', 'The DARF was not found.'),
  before_collection_start: () => t('librefinance_br_accounting', 'There is no CBS to pay for a period before the start of the collection.'),
  invalid_darf_file: () => t('librefinance_br_accounting', 'The DARF of the Receita could not be read.'),
}

/** Closed mapping of module error codes; unknown codes fall back to the core messages. */
export function brAccountingError(error) {
  const code = error?.response?.data?.error
  if (typeof code === 'string' && Object.hasOwn(messages, code)) return messages[code]()
  return fallbackError(error)
}
