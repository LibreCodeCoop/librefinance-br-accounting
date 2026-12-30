<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup>
// Gross revenue of an MEI: one line per month (products and services apart),
// the two totals the annual declaration asks for and the limit of the year.
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import LfSelect from './BrSelect.vue'
import { brAccountingError, meiAmount, meiLevelText, meiYears, revenueCents } from '../api.js'

const props = defineProps({
  context: { type: Object, required: true },
  api: { type: Object, required: true },
  company: { type: Object, required: true },
  canConfigure: { type: Boolean, default: false },
  openedOn: { type: String, required: true },
  today: { type: String, required: true },
})
const years = meiYears(props.openedOn, props.today)
const year = ref(years[0]?.value || 0)
const data = ref(null)
const drafts = ref({})
const busy = ref(false)
const error = ref('')
const success = ref('')
let alive = true
let generation = 0
onBeforeUnmount(() => { alive = false })

const money = minor => props.context.formatMoney(minor, 'BRL')
const currentMonth = props.today.slice(0, 7)
const months = computed(() => (data.value?.months || []).filter(m => m.period <= currentMonth))
const comparable = computed(() => months.value.some(m => m.issuedServices !== null))
const percent = computed(() => data.value ? Math.floor(data.value.total * 100 / data.value.limit) : 0)

function show(result) {
  data.value = result
  drafts.value = Object.fromEntries(result.months.map(m => [m.period,
    { products: m.recorded ? meiAmount(m.products) : '', services: m.recorded ? meiAmount(m.services) : '' }]))
}
async function load() {
  const current = ++generation
  data.value = null
  error.value = ''
  if (!year.value) return
  busy.value = true
  try {
    const result = await props.api.meiRevenue(props.company, year.value)
    if (alive && current === generation) show(result)
  } catch (cause) {
    if (alive && current === generation) error.value = brAccountingError(cause)
  } finally {
    if (alive && current === generation) busy.value = false
  }
}
watch(year, () => { success.value = ''; load() }, { immediate: true })

async function save(period) {
  const current = ++generation
  busy.value = true
  error.value = ''
  success.value = ''
  try {
    const draft = drafts.value[period]
    const kept = { ...drafts.value }
    const result = await props.api.saveMeiRevenue(props.company, period, revenueCents(draft.products), revenueCents(draft.services))
    if (!alive || current !== generation) return
    show(result)
    // What was typed in the other months and not saved yet stays on the screen.
    for (const month of result.months) if (month.period !== period) drafts.value[month.period] = kept[month.period]
    success.value = t('librefinance_br_accounting', 'Revenue of {period} saved.', { period }, { escape: false })
  } catch (cause) {
    if (alive && current === generation) error.value = cause?.response ? brAccountingError(cause) : cause.message
  } finally {
    if (alive && current === generation) busy.value = false
  }
}
</script>
<template>
  <section class="lf-surface" data-testid="br-mei">
    <h2>{{ t('librefinance_br_accounting', 'MEI revenue and limit') }}</h2>
    <p v-if="!years.length" class="lf-muted">{{ t('librefinance_br_accounting', 'The company has not opened yet.') }}</p>
    <template v-else>
      <LfSelect id="lf-br-mei-year" v-model="year" :options="years" :label="t('librefinance_br_accounting', 'Year')" />
      <NcNoteCard v-if="error" type="error" role="alert">{{ error }}</NcNoteCard>
      <NcNoteCard v-if="success" type="success" role="status">{{ success }}</NcNoteCard>
      <template v-if="data">
        <NcNoteCard :type="data.level === 'ok' ? 'info' : data.level === 'near' ? 'warning' : 'error'" data-testid="br-mei-level">
          <p>{{ t('librefinance_br_accounting', '{total} of the {limit} limit ({percent}%).', { total: money(data.total), limit: money(data.limit), percent }, { escape: false }) }}</p>
          <p>{{ meiLevelText(data.level) }}</p>
        </NcNoteCard>
        <p v-if="data.limitMonths < 12">{{ t('librefinance_br_accounting', 'Opening year: the limit counts {months} months, from the opening to December.', { months: data.limitMonths }, { escape: false }) }}</p>
        <p class="lf-muted">{{ t('librefinance_br_accounting', 'Legal source') }}: {{ data.limitSource }}</p>
        <div class="lf-br-mei-scroll">
          <table class="lf-table" data-testid="br-mei-months">
            <caption class="hidden-visually">{{ t('librefinance_br_accounting', 'Gross revenue per month') }}</caption>
            <thead><tr>
              <th scope="col">{{ t('librefinance_br_accounting', 'Month') }}</th>
              <th scope="col">{{ t('librefinance_br_accounting', 'Products') }}</th>
              <th scope="col">{{ t('librefinance_br_accounting', 'Services') }}</th>
              <th v-if="comparable" scope="col">{{ t('librefinance_br_accounting', 'NFS-e issued') }}</th>
              <td v-if="canConfigure" />
            </tr></thead>
            <tbody>
              <tr v-for="month in months" :key="month.period">
                <th scope="row">{{ month.period }}</th>
                <template v-if="canConfigure">
                  <td><NcTextField v-model="drafts[month.period].products" inputmode="decimal" placeholder="0,00"
                    :label="t('librefinance_br_accounting', 'Products in {period}', { period: month.period }, { escape: false })" :label-outside="true"
                    :aria-label="t('librefinance_br_accounting', 'Products in {period}', { period: month.period }, { escape: false })" /></td>
                  <td><NcTextField v-model="drafts[month.period].services" inputmode="decimal" placeholder="0,00"
                    :label="t('librefinance_br_accounting', 'Services in {period}', { period: month.period }, { escape: false })" :label-outside="true"
                    :aria-label="t('librefinance_br_accounting', 'Services in {period}', { period: month.period }, { escape: false })" /></td>
                </template>
                <template v-else><td>{{ month.recorded ? money(month.products) : '–' }}</td><td>{{ month.recorded ? money(month.services) : '–' }}</td></template>
                <td v-if="comparable">
                  {{ month.issuedServices === null ? '–' : money(month.issuedServices) }}
                  <span v-if="month.issuedServices > month.services" class="lf-br-mei-gap">{{ t('librefinance_br_accounting', 'More than recorded') }}</span>
                </td>
                <td v-if="canConfigure">
                  <NcButton variant="secondary" :disabled="busy" :data-testid="'br-mei-save-' + month.period"
                    :aria-label="t('librefinance_br_accounting', 'Save {period}', { period: month.period }, { escape: false })" @click="save(month.period)">
                    {{ t('librefinance_br_accounting', 'Save') }}
                  </NcButton>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <h3>{{ t('librefinance_br_accounting', 'Summary for the annual declaration (DASN-SIMEI)') }}</h3>
        <dl class="lf-br-mei-summary" data-testid="br-mei-summary">
          <dt>{{ t('librefinance_br_accounting', 'Trade, industry, meals and transport between municipalities') }}</dt><dd>{{ money(data.products) }}</dd>
          <dt>{{ t('librefinance_br_accounting', 'Services') }}</dt><dd>{{ money(data.services) }}</dd>
          <dt>{{ t('librefinance_br_accounting', 'Total gross revenue') }}</dt><dd>{{ money(data.total) }}</dd>
        </dl>
        <p class="lf-muted">{{ t('librefinance_br_accounting', 'Include every sale, even without a fiscal document. LibreFinance does not send the declaration or generate the DAS, and an MEI with employees has other obligations: check with an accountant.') }}</p>
      </template>
      <p v-if="busy" class="lf-muted" role="status">{{ t('librefinance_br_accounting', 'Loading…') }}</p>
    </template>
  </section>
</template>
<style scoped>
.lf-br-mei-scroll { overflow-x: auto; }
.lf-br-mei-summary { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 16px; max-width: 560px; }
.lf-br-mei-summary dt { width: auto; padding: 0; text-align: start; white-space: normal; }
.lf-br-mei-summary dd { margin: 0; padding: 0; text-align: end; font-variant-numeric: tabular-nums; }
.lf-br-mei-gap { display: block; color: var(--color-text-error, var(--color-error-text)); }
</style>
