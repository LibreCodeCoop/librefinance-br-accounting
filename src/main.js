// SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
// SPDX-License-Identifier: AGPL-3.0-or-later
// Registers the screens of this app in the LibreFinance shell (core
// docs/MODULE_SCREENS.md). The shell lists them only where the module is
// enabled for the workspace; the PHP API stays authoritative.

import { createApp } from 'vue'
import { t } from '@nextcloud/l10n'
import BrAccountingView from './BrAccountingView.vue'
import BrCnpjView from './BrCnpjView.vue'
import { APP_ID } from './api.js'

const screens = [{
  // Same id as the entry core kept for this module: the screen takes its place.
  id: 'brAccounting',
  module: APP_ID,
  label: t(APP_ID, 'Brazilian accounting'),
  group: 'financeTax',
  icon: 'fiscal',
  keywords: t(APP_ID, 'Brazilian accounting tax reform CBS IBS SPED Reinf DCTFWeb obligations deadlines DARF postings'),
  mount(element, context) {
    const app = createApp(BrAccountingView, { context })
    app.mount(element)
    return () => app.unmount()
  },
}, {
  id: 'brCnpj',
  module: APP_ID,
  label: t(APP_ID, 'Register from a CNPJ'),
  group: 'financeTax',
  icon: 'companies',
  keywords: t(APP_ID, 'CNPJ lookup company customer supplier register'),
  mount(element, context) {
    const app = createApp(BrCnpjView, { context })
    app.mount(element)
    return () => app.unmount()
  },
}]

window.OCA = window.OCA || {}
window.OCA.LibreFinance = window.OCA.LibreFinance || {}
;(window.OCA.LibreFinance.moduleScreens ??= []).push(...screens)
