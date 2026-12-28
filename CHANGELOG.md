# Changelog

## [0.2.1] - 2026-12-28

- Copyright notice corrected to the rights holder: Angelo Gouvêa Alves da Silva. License terms are unchanged.
- PHP code, APIs and behavior are unchanged.

## [0.2.0] - 2026-12-28

- The license is now source-available under MIT + Commons Clause 1.0 + GouveaTech Commercial Integration and
  Attribution Addendum 1.0. The published `v0.1.0` and `v0.1.1` releases remain under their original MIT terms.
- Composer requirements now accept the source-available releases of: `gouveatech/datalayer` ^0.2.0 || ^0.3.0, `gouveatech/ui` ^0.1.1 || ^0.2.0.
- PHP code, APIs and behavior are unchanged.

## [0.1.1] - 2026-12-26

Compatible patch release. The default `en-US` output of 0.1.0 grids is unchanged.

- Add per-grid `en-US` and `pt-BR` interface localization, with built-in catalogs and `en-US` as the compatibility default.
- Add optional `gouveatech/i18n` `CatalogLoaderInterface` integration for exact-locale overrides of the `datagrid` domain; it is not a runtime dependency and the labels do not require `ext-intl`.
- Add `LocalizedCellFormatterInterface`, so a formatter that decorates `DefaultCellFormatter` keeps the grid's localized boolean labels; `GridMessages` is public for that purpose.
- Localize renderer controls, result summaries, pagination, default destructive-action confirmations, default boolean-cell labels and accessible names while preserving consumer-defined labels and all form/state identifiers.
- Expand synthetic Chrome coverage to both locales, two simultaneous grids, the seven roadmap viewport widths plus 320 px, and localized no-JavaScript search/filter/pagination.
- Independent P2 audit (GT-FRAMEWORK-085) fixes before release: an application catalog for another locale (for example the en-US fallback of an I18n `Translator`) could replace the built-in pt-BR labels, so overrides are now read only for the grid's exact locale; blank catalog messages are rejected instead of producing empty labels and accessible names; and decorators of `DefaultCellFormatter` could not render localized booleans.

## [0.1.0] - 2026-12-24

- Independent P2 audit (GT-FRAMEWORK-049) changes before the first release:
  - Grid ids no longer accept `_`, and definitions reject filters that would share a query parameter, so state of one grid or filter can no longer be read by another.
  - Numeric select/multi option values (for example `"10"`) no longer raise a `TypeError`; boolean, numeric select and multi filters keep their selected state in the rendered form.
  - Row and bulk action forms carry the grid state and grid-scoped fields (`gtg_<id>_action`, `gtg_<id>_record_id`, `gtg_<id>_confirmed`); new `DataGrid::handleAction()` and `ActionDispatcher::dispatchPost()` rebuild the rendered page, so actions work beyond page 1 and stay bound to it.
  - `GridAction::visibleWhen` is enforced on the freshly loaded record before a handler runs.
  - Rendering actions without a resolvable record id fails instead of posting a placeholder id; grids with bulk actions cannot offer pages above `ActionDispatcher::MAX_SELECTION` (100).
  - Search and filter text rejects control characters (PostgreSQL refuses NUL bytes).
  - A page beyond the last one links back to real pages.
  - Confirmation checkbox ids are unique across grids on one page.
  - CSV neutralizes tab/CR-led and full-width formula cells and keeps plain decimals such as `-12.50`.
  - Dark theme: header cells, inputs, selects and buttons keep WCAG AA contrast with and without application tokens.
- Add PHP-first grid definitions, DataLayer pagination, bounded in-memory fixtures, validated per-grid URL state, accessible server-rendered tables, POST action dispatch, optional UI Live frames and bounded authorized CSV streaming.

### Documented limitation

- DataLayer 0.2.0 has no explicit `LIKE ... ESCAPE` support. In database-backed search, `%` and `_` in a submitted term retain SQL wildcard meaning; this can broaden literal searches. The bound parameter remains safe from SQL injection. Portable literal substring search requires a future DataLayer API and regression coverage for SQLite, MySQL and PostgreSQL.
