<!--
SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Screens

The screens of this app live here, in `src/`. The LibreFinance shell (core
0.18.80 or later) hosts them as described in core's `docs/MODULE_SCREENS.md`:

- `lib/Listener/ScreensListener.php` adds
  `js/librefinance_br_accounting-screens.js` and its style to the
  LibreFinance page (`LoadModuleScreensEvent`).
- `src/main.js` registers the screen `brAccounting` (Manage > Finance and tax)
  and mounts its own Vue app with the shell's context.
- `src/api.js` calls this app's API only through `context.request()`, and the
  ledger accounts through `context.coreRequest()`.

It also registers `brCnpj` (`src/BrCnpjView.vue`, see [CNPJ.md](CNPJ.md)).

The screen `brAccounting` covers:

- the fiscal profile and the government credentials;
- the next deadlines;
- the CBS assisted assessment;
- the account of each posting role, the monthly CBS posting and the NFS-e postings;
- the CBS DARF.

For an MEI it shows the profile, the deadlines and the revenue of the year instead of the
credentials and the CBS sections.

## Build

```
npm ci
npm test
npm run build   # js/ and css/, not versioned
```

`make appstore` builds the screens before packaging. Translations are in
`l10n/` under the app id `librefinance_br_accounting`.
