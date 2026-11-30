# Changelog

## 1.0.0 - 2026-11-30

### Added
- TYPO3 v14.3 compatibility (TYPO3 13.4 stays supported).
- Module: backend layouts and containers are listed in separate, collapsible groups.
- Module (TYPO3 v14): content types a backend layout column does not allow (`allowedContentTypes`,
  `disallowedContentTypes`, content_defender syntax `allowed.CType`) are shown as locked.
- README, LICENSE, CHANGELOG; PHP constraint `^8.2`; declared `symfony/console` and `symfony/yaml`;
  standalone test setup.

### Changed
- Renamed from "Access Gate" to "Gatekeeper":

  | | Before | Now |
  |---|---|---|
  | Extension key | `access_gate` | `t3_gatekeeper` |
  | Composer package | `anubit/access-gate` | `anubit/gatekeeper` |
  | PHP namespace | `AnuBit\AccessGate` | `AnuBit\Gatekeeper` |
  | Table | `tx_accessgate_policy` | `tx_t3gatekeeper_policy` |
  | Backend module | `web_accessgate` | `web_gatekeeper` |
  | CLI commands | `access-gate:export` / `access-gate:import` | `gatekeeper:export` / `gatekeeper:import` |

  Upgrade from `access_gate`, so existing policies are kept:
  1. `composer remove anubit/access-gate && composer require anubit/gatekeeper`
  2. Rename the table before the schema update: `RENAME TABLE tx_accessgate_policy TO tx_t3gatekeeper_policy;`
  3. `vendor/bin/typo3 extension:setup -e t3_gatekeeper` and flush caches.
  4. Extension settings move from `EXTENSIONS.access_gate` to `EXTENSIONS.t3_gatekeeper` in `config/system/settings.php`.
- Policy configuration is stored as JSON text in a `mediumtext` column (was TCA/DB type `json`). Saving no longer
  depends on the database reporting a JSON column type, which failed with "Array to string conversion" on
  MariaDB < 10.4.3 and on tables created from dumps of such servers. Run the database schema update
  (`vendor/bin/typo3 extension:setup -e t3_gatekeeper`) after updating; existing policies are kept. The field is
  read only in the List module.

### Fixed
- Content elements created together with a new page in one DataHandler run (pid `NEW...`) are checked against
  the policies the new page inherits.
- Disabled (hidden) policies no longer lead to a second policy for the same page when saving in the module or
  importing; export and import keep the disabled state (`hidden: true`).
- YAML import drops unknown backend layouts and columns with a message, like the module.
- Module: placeholder cells of backend layouts (without colPos) render as empty cells.
- TYPO3 v14: `DataProviderCollection::add()` was removed, backend layout providers are injected by DI.
- TYPO3 v14: `BackendLayoutView::getSelectedCombinedIdentifier()` is protected; the selected layout is
  resolved via `PageLayoutResolver`.

## 0.1.0

- Initial version.
