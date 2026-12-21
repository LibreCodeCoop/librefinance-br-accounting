<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup>
// Ledger postings of the Brazilian accounting module: the account of each
// posting role, the CBS of each NFS-e issued and the monthly CBS credits from
// the files of the Receita. The module decides what is posted; this panel only
// previews and asks. Hidden when the module is older than these routes.
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import LfSelect from './BrSelect.vue'
import {
  brAccountingError, POSTING_ROLES, postableAccounts, postingBlockerLabel, postingKindLabel, postingRoleLabel, previousMonth,
} from '../api.js'

const props = defineProps({
  context: { type: Object, required: true },
  api: { type: Object, required: true },
  company: { type: Object, required: true },
  canConfigure: { type: Boolean, default: false },
  today: { type: String, required: true },
})

const available = ref(true)
const roles = ref([])
const ledger = ref([])
const choices = ref({})
const postings = ref([])
const period = ref(previousMonth(props.today))
const preview = ref(null)
const busy = ref(false)
const error = ref('')
const success = ref('')
let alive = true
let generation = 0
onBeforeUnmount(() => { alive = false })

const money = minor => props.context.formatMoney(minor, 'BRL')
const formatLedgerDate = value => props.context.formatDate(value)
const when = seconds => new Date(seconds * 1000).toLocaleString()
const accountOptions = computed(() => [
  { value: '', label: t('librefinance_br_accounting', 'Choose an account') },
  ...postableAccounts(ledger.value).map(a => ({ value: Number(a.id), label: a.code + ' · ' + a.name })),
])
const accountName = accountId => {
  const found = ledger.value.find(a => Number(a.id) === Number(accountId))
  return found ? found.code + ' · ' + found.name : '#' + accountId
}
const missing = computed(() => roles.value.some(r => !r.configured))
const unavailable = cause => [403, 404].includes(Number(cause?.response?.status))

async function load() {
  const current = ++generation
  error.value = ''
  preview.value = null
  busy.value = true
  try {
    const [accounts, list, chart] = await Promise.all([
      props.api.postingAccounts(props.company),
      props.api.cbsPostings(props.company),
      props.canConfigure ? props.api.ledgerAccounts().catch(() => ({ accounts: [] })) : { accounts: [] },
    ])
    if (!alive || current !== generation) return
    available.value = true
    ledger.value = chart.accounts || []
    roles.value = POSTING_ROLES.map(role => accounts.accounts.find(a => a.role === role)
      || { role, accountId: null, configured: false, suggestedCode: '' })
    choices.value = Object.fromEntries(roles.value.map(r => [r.role, r.accountId
      ?? ledger.value.find(a => a.code === r.suggestedCode && a.active && a.kind === 'leaf')?.id ?? '']))
    postings.value = list.postings.slice(0, 24)
  } catch (cause) {
    if (!alive || current !== generation) return
    if (unavailable(cause)) available.value = false
    else error.value = brAccountingError(cause)
  } finally {
    if (alive && current === generation) busy.value = false
  }
}
watch(() => [props.company.id, props.canConfigure], load, { immediate: true })

async function run(work, message) {
  busy.value = true
  error.value = ''
  success.value = ''
  try {
    const result = await work()
    if (!alive) return
    success.value = typeof message === 'function' ? message(result) : message
  } catch (cause) {
    if (alive) error.value = brAccountingError(cause)
  } finally {
    if (alive) busy.value = false
  }
}
function saveAccounts() {
  run(async () => {
    await props.api.savePostingAccounts(props.company, choices.value)
    await load()
  }, t('librefinance_br_accounting', 'Posting accounts saved.'))
}
function showPreview() {
  run(async () => {
    preview.value = await props.api.cbsPostingPreview(props.company, period.value)
  }, '')
}
function postMonth() {
  run(async () => {
    await props.api.cbsPost(props.company, period.value)
    await load()
    preview.value = await props.api.cbsPostingPreview(props.company, period.value)
  }, t('librefinance_br_accounting', 'CBS credits of the month posted in the ledger.'))
}
function postNotes() {
  run(async () => {
    const result = await props.api.nfsePostings(props.company, period.value)
    await load()
    return result
  }, result => t('librefinance_br_accounting', '{documents} NFS-e read: {posted} posted, {reversed} reversed, {unchanged} unchanged.', {
    documents: result.documents, posted: result.posted, reversed: result.reversed, unchanged: result.unchanged,
  }, { escape: false }))
}
</script>
<template>
  <section v-if="available" class="lf-surface" data-testid="br-postings">
    <h2>{{ t('librefinance_br_accounting', 'Ledger postings') }}</h2>
    <p class="lf-muted">{{ t('librefinance_br_accounting', 'From the start of the CBS and IBS collection (March 2027, unless the administrator sets another month), each NFS-e issued posts its CBS and IBS payable, and each month posts the CBS credits appropriated and used according to the Receita. Only data of the production environment is posted.') }}</p>
    <NcNoteCard v-if="error" type="error" role="alert">{{ error }}</NcNoteCard>
    <NcNoteCard v-if="success" type="success" role="status">{{ success }}</NcNoteCard>

    <h3>{{ t('librefinance_br_accounting', 'Account of each role') }}</h3>
    <NcNoteCard v-if="missing" type="info">{{ t('librefinance_br_accounting', 'Choose the ledger account of every posting role first.') }}</NcNoteCard>
    <form v-if="canConfigure" class="lf-form-grid" data-testid="br-posting-accounts" @submit.prevent="saveAccounts">
      <LfSelect v-for="item in roles" :id="'lf-br-role-' + item.role" :key="item.role" v-model="choices[item.role]"
        :options="accountOptions" :label="postingRoleLabel(item.role)" />
      <NcButton type="submit" variant="primary" :disabled="busy">{{ t('librefinance_br_accounting', 'Save posting accounts') }}</NcButton>
    </form>
    <ul v-else>
      <li v-for="item in roles" :key="item.role">
        {{ postingRoleLabel(item.role) }}: {{ item.configured ? t('librefinance_br_accounting', 'configured') : t('librefinance_br_accounting', 'missing') }}
      </li>
    </ul>

    <h3>{{ t('librefinance_br_accounting', 'Post a period') }}</h3>
    <div class="lf-br-period">
      <NcTextField v-model="period" :label="t('librefinance_br_accounting', 'Period (YYYY-MM)')" inputmode="numeric" data-testid="br-posting-period" />
      <NcButton variant="secondary" :disabled="busy" data-testid="br-posting-preview" @click="showPreview">{{ t('librefinance_br_accounting', 'Preview CBS month') }}</NcButton>
      <template v-if="canConfigure">
        <NcButton variant="secondary" :disabled="busy" data-testid="br-posting-notes" @click="postNotes">{{ t('librefinance_br_accounting', 'Post issued NFS-e') }}</NcButton>
      </template>
    </div>
    <div v-if="preview" class="lf-br-preview" data-testid="br-posting-result">
      <p>{{ t('librefinance_br_accounting', 'Credits appropriated: {appropriated}. Credits used in the offset: {used}.', { appropriated: money(preview.appropriated), used: money(preview.used) }, { escape: false }) }}</p>
      <NcNoteCard v-if="preview.blocker" type="info">{{ postingBlockerLabel(preview.blocker) }}</NcNoteCard>
      <p v-else-if="preview.upToDate" class="lf-muted">{{ t('librefinance_br_accounting', 'Already posted with these data.') }}</p>
      <table v-if="preview.journals.length" class="lf-table">
        <thead><tr>
          <th>{{ t('librefinance_br_accounting', 'Date') }}</th><th>{{ t('librefinance_br_accounting', 'Description') }}</th>
          <th>{{ t('librefinance_br_accounting', 'Account') }}</th><th>{{ t('librefinance_br_accounting', 'Debit') }}</th><th>{{ t('librefinance_br_accounting', 'Credit') }}</th>
        </tr></thead>
        <tbody>
          <template v-for="(journal, index) in preview.journals" :key="index">
            <tr v-for="(line, row) in journal.lines" :key="index + '-' + row">
              <td>{{ row === 0 ? formatLedgerDate(journal.date) : '' }}</td><td>{{ row === 0 ? journal.description : '' }}</td>
              <td>{{ accountName(line.accountId) }}</td>
              <td>{{ line.debitMinor ? money(line.debitMinor) : '' }}</td><td>{{ line.creditMinor ? money(line.creditMinor) : '' }}</td>
            </tr>
          </template>
        </tbody>
      </table>
      <NcButton v-if="canConfigure && !preview.blocker && !preview.upToDate" variant="primary" :disabled="busy"
        data-testid="br-posting-post" @click="postMonth">
        {{ t('librefinance_br_accounting', 'Post CBS month') }}
      </NcButton>
    </div>

    <h3>{{ t('librefinance_br_accounting', 'Postings') }}</h3>
    <p v-if="!postings.length" class="lf-muted">{{ t('librefinance_br_accounting', 'Nothing posted yet.') }}</p>
    <table v-else class="lf-table" data-testid="br-postings-list">
      <thead><tr>
        <th>{{ t('librefinance_br_accounting', 'Period') }}</th><th>{{ t('librefinance_br_accounting', 'Origin') }}</th>
        <th>{{ t('librefinance_br_accounting', 'Amount') }}</th><th>{{ t('librefinance_br_accounting', 'Status') }}</th><th>{{ t('librefinance_br_accounting', 'Posted at') }}</th>
      </tr></thead>
      <tbody>
        <tr v-for="item in postings" :key="item.id">
          <td>{{ item.period }}</td><td>{{ postingKindLabel(item.kind) }}</td><td>{{ money(item.amount) }}</td>
          <td>{{ item.status === 'voided' ? t('librefinance_br_accounting', 'Reversed') : t('librefinance_br_accounting', 'Posted') }}</td>
          <td>{{ when(item.postedAt) }}</td>
        </tr>
      </tbody>
    </table>
  </section>
</template>
<style scoped>
.lf-br-period { display: flex; flex-wrap: wrap; align-items: end; gap: 8px; }
.lf-br-preview { margin-top: 12px; }
</style>
