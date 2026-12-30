// SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import assert from 'node:assert/strict'
import { register } from 'node:module'
import test from 'node:test'

register('data:text/javascript,' + encodeURIComponent(`
  export function resolve(specifier, context, nextResolve) {
    return specifier === '@nextcloud/l10n'
      ? { url: 'data:text/javascript,export const t = (_, message) => message', shortCircuit: true }
      : nextResolve(specifier, context)
  }
`))
const { companyChanges, companyUpdate, formatCnpj, newCompany, newContact, normalizeCnpj } = await import('../../src/cnpj.js')

const record = {
  cnpj: '11222333000181', legalName: 'NOME NOVO LTDA', tradeName: null,
  address: { line1: 'RUA A, 10', line2: null, city: 'RIO DE JANEIRO', region: 'RJ', postalCode: '20000-100' },
}
const company = {
  id: 3, legal_name: 'Nome antigo', trade_name: 'Loja', country: 'BR', tax_id: '11222333000181', active: true,
  municipal_registration: '123', state_registration: null, address_line1: null, address_line2: 'Sala 1',
  city: 'RIO DE JANEIRO', region: '', postal_code: null,
}

test('numeric and alphanumeric CNPJ', () => {
  assert.equal(normalizeCnpj('11.222.333/0001-81'), '11222333000181')
  // Example of the Receita Federal manual.
  assert.equal(normalizeCnpj('12.abc.345/01de-35'), '12ABC34501DE35')
  assert.equal(formatCnpj('12ABC34501DE35'), '12.ABC.345/01DE-35')
  for (const bad of ['', '11222333000182', '12ABC34501DE34', '00000000000000', '52998224725', null]) assert.equal(normalizeCnpj(bad), null)
})

test('a stored value is never replaced unless the person chooses it', () => {
  const changes = companyChanges(company, record)
  assert.deepEqual(changes.filter(c => c.chosen).map(c => c.key), ['addressLine1', 'region', 'postalCode'])
  assert.deepEqual(changes.filter(c => c.same).map(c => c.key), ['tradeName', 'addressLine2', 'city'])
  assert.deepEqual(companyUpdate(company, changes), {
    legalName: 'Nome antigo', tradeName: 'Loja', country: 'BR', taxId: '11222333000181', municipalRegistration: '123',
    stateRegistration: null, active: true, profile: { addressLine1: 'RUA A, 10', region: 'RJ', postalCode: '20000-100' },
  })
  changes[0].chosen = true
  assert.equal(companyUpdate(company, changes).legalName, 'NOME NOVO LTDA')
})

test('new company and contact', () => {
  assert.deepEqual(newCompany(record), { legalName: 'NOME NOVO LTDA', tradeName: null, country: 'BR', taxId: '11222333000181',
    profile: { addressLine1: 'RUA A, 10', addressLine2: null, city: 'RIO DE JANEIRO', region: 'RJ', postalCode: '20000-100' } })
  assert.deepEqual(newContact(record, 'vendor'), { name: 'NOME NOVO LTDA', kind: 'vendor', taxId: '11.222.333/0001-81',
    profile: { billingAddress: { ...record.address, country: 'BR' } } })
})
