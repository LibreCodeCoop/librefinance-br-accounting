<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup>
// Fills a company, customer or supplier from the public data of a CNPJ. The
// lookup runs only on request and stores nothing; the person sees the answer
// and chooses what the core saves.
import { computed, onBeforeUnmount, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { brAccountingApi, brAccountingError, setFallbackError } from './api.js'
import { companyChanges, companyUpdate, formatCnpj, newCompany, newContact, normalizeCnpj } from './cnpj.js'

const props = defineProps({ context: { type: Object, required: true } })
const api = brAccountingApi(props.context)
setFallbackError(props.context.errorMessage)

const service = ref(null)
const cnpj = ref('')
const record = ref(null)
const company = ref(null)
const changes = ref([])
const busy = ref(true)
const error = ref('')
const success = ref('')
let alive = true
onBeforeUnmount(() => { alive = false })

const invalid = computed(() => cnpj.value.trim() !== '' && normalizeCnpj(cnpj.value) === null)
const anyChosen = computed(() => changes.value.some(c => c.chosen && !c.same))
const details = computed(() => {
  const r = record.value
  if (!r) return []
  const place = [r.address.city, r.address.region].filter(Boolean).join(' - ')
  return [
    [t('librefinance_br_accounting', 'CNPJ'), formatCnpj(r.cnpj)],
    [t('librefinance_br_accounting', 'Legal name'), r.legalName],
    [t('librefinance_br_accounting', 'Trade name'), r.tradeName],
    [t('librefinance_br_accounting', 'Registration status'), r.status && r.statusDate
      ? r.status + ' (' + props.context.formatDate(r.statusDate) + ')' : r.status],
    [t('librefinance_br_accounting', 'Main activity'), [r.activityCode, r.activity].filter(Boolean).join(' - ')],
    [t('librefinance_br_accounting', 'Address'), [r.address.line1, r.address.line2, place, r.address.postalCode].filter(Boolean).join(', ')],
  ].map(([label, value]) => ({ label, value: value || '–' }))
})

async function run(work) {
  busy.value = true
  error.value = ''
  success.value = ''
  try {
    await work()
  } catch (cause) {
    if (alive) error.value = brAccountingError(cause)
  } finally {
    if (alive) busy.value = false
  }
}
run(async () => {
  const result = await api.cnpjService()
  if (alive) service.value = result
})
function lookup() {
  const number = normalizeCnpj(cnpj.value)
  if (!number) return
  record.value = null
  run(async () => {
    const [found, list] = await Promise.all([api.cnpjLookup(number), api.coreCompanies()])
    if (!alive) return
    company.value = (list.companies || []).find(c => c.country === 'BR' && c.tax_id === number) || null
    changes.value = company.value ? companyChanges(company.value, found) : []
    record.value = found
  })
}
function save(work, message) {
  run(async () => {
    await work()
    if (!alive) return
    record.value = null
    cnpj.value = ''
    success.value = message
  })
}
const update = () => save(() => api.updateCompany(company.value, companyUpdate(company.value, changes.value)),
  t('librefinance_br_accounting', 'Company updated.'))
const create = () => save(() => api.createCompany(newCompany(record.value)), t('librefinance_br_accounting', 'Company registered.'))
const contact = kind => save(() => api.createContact(newContact(record.value, kind)),
  kind === 'vendor' ? t('librefinance_br_accounting', 'Supplier registered.') : t('librefinance_br_accounting', 'Customer registered.'))
</script>
<template>
  <div class="lf-view" data-testid="br-cnpj">
    <header class="lf-page-header" role="region" :aria-label="t('librefinance_br_accounting', 'Register from a CNPJ')">
      <div>
        <h1>{{ t('librefinance_br_accounting', 'Register from a CNPJ') }}</h1>
        <p class="lf-page-description">{{ t('librefinance_br_accounting', 'Fill in a company, customer or supplier with the public data of the CNPJ. Nothing is saved before you choose.') }}</p>
      </div>
    </header>
    <NcNoteCard v-if="error" type="error" role="alert">{{ error }}</NcNoteCard>
    <NcNoteCard v-if="success" type="success" role="status">{{ success }}</NcNoteCard>
    <NcNoteCard v-if="service && !service.enabled" type="info" data-testid="br-cnpj-off">
      {{ t('librefinance_br_accounting', 'The administrator has not enabled the CNPJ lookup.') }}
      {{ t('librefinance_br_accounting', 'You can register companies and contacts by typing the data.') }}
    </NcNoteCard>
    <form v-if="service?.enabled" class="lf-form-grid" @submit.prevent="lookup">
      <NcTextField v-model="cnpj" label="CNPJ" placeholder="00.000.000/0000-00" autocomplete="off" required
        :error="invalid" :helper-text="invalid ? t('librefinance_br_accounting', 'This CNPJ is not valid. Check the characters.') : t('librefinance_br_accounting', 'Only the CNPJ is sent, to {service}.', { service: service.service }, { escape: false })" />
      <NcButton type="submit" variant="primary" :disabled="busy || !cnpj.trim() || invalid">{{ t('librefinance_br_accounting', 'Look up') }}</NcButton>
    </form>
    <p v-if="busy" class="lf-muted" role="status">{{ t('librefinance_br_accounting', 'Loading…') }}</p>

    <section v-if="record" class="lf-surface" data-testid="br-cnpj-result">
      <h2>{{ t('librefinance_br_accounting', 'Data found') }}</h2>
      <NcNoteCard v-if="record.status && record.status !== 'ATIVA'" type="warning">{{ t('librefinance_br_accounting', 'The registration of this company is not active.') }}</NcNoteCard>
      <dl class="lf-br-cnpj-data">
        <template v-for="item in details" :key="item.label"><dt>{{ item.label }}</dt><dd>{{ item.value }}</dd></template>
      </dl>
      <p class="lf-muted" data-testid="br-cnpj-source">
        {{ t('librefinance_br_accounting', 'Source: {service}, looked up on {date}.', { service: record.service, date: context.formatInstant(record.lookedUpAt) }, { escape: false }) }}
        {{ record.dataDate ? t('librefinance_br_accounting', 'Data of the Receita Federal from {date}.', { date: record.dataDate }, { escape: false }) : t('librefinance_br_accounting', 'The service does not say how old the data is.') }}
      </p>

      <template v-if="company">
        <h2>{{ t('librefinance_br_accounting', 'Company already registered') }}</h2>
        <p>{{ t('librefinance_br_accounting', 'Choose what to replace. Only the chosen fields change.') }}</p>
        <div class="lf-br-cnpj-scroll">
          <table class="lf-table">
            <caption class="hidden-visually">{{ t('librefinance_br_accounting', 'Stored and found values') }}</caption>
            <thead><tr>
              <th scope="col">{{ t('librefinance_br_accounting', 'Field') }}</th><th scope="col">{{ t('librefinance_br_accounting', 'Stored') }}</th>
              <th scope="col">{{ t('librefinance_br_accounting', 'Found') }}</th>
            </tr></thead>
            <tbody>
              <tr v-for="change in changes" :key="change.key">
                <th scope="row">
                  <NcCheckboxRadioSwitch v-if="!change.same" v-model="change.chosen">{{ change.label }}</NcCheckboxRadioSwitch>
                  <template v-else>{{ change.label }}</template>
                </th>
                <td>{{ change.current || '–' }}</td>
                <td>{{ change.found && change.same ? t('librefinance_br_accounting', 'Same') : change.found || '–' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <NcButton variant="primary" :disabled="busy || !anyChosen" @click="update">{{ t('librefinance_br_accounting', 'Save the chosen fields') }}</NcButton>
      </template>
      <div v-else class="lf-br-cnpj-actions">
        <NcButton variant="secondary" :disabled="busy" @click="create">{{ t('librefinance_br_accounting', 'Register as own company') }}</NcButton>
        <template v-if="!record.contacts.length">
          <NcButton variant="secondary" :disabled="busy" @click="contact('customer')">{{ t('librefinance_br_accounting', 'Register as customer') }}</NcButton>
          <NcButton variant="secondary" :disabled="busy" @click="contact('vendor')">{{ t('librefinance_br_accounting', 'Register as supplier') }}</NcButton>
        </template>
      </div>
      <p v-if="record.contacts.length">{{ t('librefinance_br_accounting', 'Already in customers and suppliers: {names}.', { names: record.contacts.map(c => c.name).join(', ') }, { escape: false }) }}</p>
    </section>
  </div>
</template>
<style scoped>
.lf-br-cnpj-data { display: grid; grid-template-columns: minmax(90px, 25%) minmax(0, 1fr); gap: 4px 16px; }
.lf-br-cnpj-data dt { width: auto; padding: 0; text-align: start; white-space: normal; color: var(--color-text-maxcontrast); }
.lf-br-cnpj-data dd { margin: 0; padding: 0; overflow-wrap: anywhere; }
.lf-br-cnpj-scroll td { padding-inline-end: 16px; }
.lf-br-cnpj-scroll { overflow-x: auto; margin-bottom: 12px; }
.lf-br-cnpj-actions { display: flex; flex-wrap: wrap; gap: 8px; }
</style>
