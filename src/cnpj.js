// SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
// Pure helpers of the CNPJ lookup screen: the number, and what a person may
// take from the answer to the company or the contact of the core.

import { t } from '@nextcloud/l10n'

/** Upper case without punctuation; null when it is not a valid CNPJ (numeric or alphanumeric). */
export function normalizeCnpj(value) {
  const cnpj = String(value ?? '').toUpperCase().replace(/[\s./-]/g, '')
  if (!/^[0-9A-Z]{12}[0-9]{2}$/.test(cnpj) || /^([0-9])\1{13}$/.test(cnpj)) return null
  for (const length of [12, 13]) {
    let sum = 0
    let weight = length - 7
    for (let i = 0; i < length; i++) {
      sum += (cnpj.charCodeAt(i) - 48) * weight
      weight = weight === 2 ? 9 : weight - 1
    }
    const rest = sum % 11
    if ((rest < 2 ? 0 : 11 - rest) !== Number(cnpj[length])) return null
  }
  return cnpj
}

export function formatCnpj(cnpj) {
  return String(cnpj).replace(/^(.{2})(.{3})(.{3})(.{4})(.{2})$/, '$1.$2.$3/$4-$5')
}

// key of the core API, column of the core company, value in the answer
const FIELDS = [
  ['legalName', 'legal_name', r => r.legalName, () => t('librefinance_br_accounting', 'Legal name')],
  ['tradeName', 'trade_name', r => r.tradeName, () => t('librefinance_br_accounting', 'Trade name')],
  ['addressLine1', 'address_line1', r => r.address.line1, () => t('librefinance_br_accounting', 'Address')],
  ['addressLine2', 'address_line2', r => r.address.line2, () => t('librefinance_br_accounting', 'Address (continued)')],
  ['city', 'city', r => r.address.city, () => t('librefinance_br_accounting', 'City')],
  ['region', 'region', r => r.address.region, () => t('librefinance_br_accounting', 'State')],
  ['postalCode', 'postal_code', r => r.address.postalCode, () => t('librefinance_br_accounting', 'Postal code')],
]

/**
 * What the answer would change in a registered company. An empty field starts
 * chosen; one that already has a value never does: the person must choose it.
 */
export function companyChanges(company, record) {
  return FIELDS.map(([key, column, read, label]) => {
    const current = String(company[column] ?? '').trim()
    const found = read(record) || ''
    return { key, label: label(), current, found, same: !found || found === current, chosen: Boolean(found) && !current }
  })
}

/** Body of the core update: the stored values plus the chosen ones. */
export function companyUpdate(company, changes) {
  const chosen = Object.fromEntries(changes.filter(c => c.chosen && !c.same).map(c => [c.key, c.found]))
  const { legalName = company.legal_name, tradeName = company.trade_name, ...profile } = chosen
  return {
    legalName, tradeName, country: company.country, taxId: company.tax_id,
    municipalRegistration: company.municipal_registration, stateRegistration: company.state_registration,
    active: company.active, profile,
  }
}

export function newCompany(record) {
  const { line1, line2, city, region, postalCode } = record.address
  return { legalName: record.legalName, tradeName: record.tradeName, country: 'BR', taxId: record.cnpj,
    profile: { addressLine1: line1, addressLine2: line2, city, region, postalCode } }
}

export function newContact(record, kind) {
  return { name: record.legalName, kind, taxId: formatCnpj(record.cnpj),
    profile: { billingAddress: { ...record.address, country: 'BR' } } }
}
