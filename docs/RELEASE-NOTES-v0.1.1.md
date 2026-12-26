# GouveaTech DataGrid 0.1.1

Compatible patch release that adds a per-grid interface language. English (`en-US`) remains the default, and a grid that does not select a locale renders exactly as in 0.1.0.

## Internationalization

- `GridBuilder::locale('pt-BR'|'en-US')` and the immutable `GridDefinition::$locale` select the language of each grid. Two grids can use different languages on the same page, and there is no global or request-wide locale state.
- Built-in `en-US` and `pt-BR` catalogs cover the controls DataGrid renders itself: search, page size, column visibility, filters and range endpoints, Apply and Clear, selection and action headings, singular and plural summaries, sorting, record selection, empty state, bulk actions, default destructive confirmation, default boolean cells, pagination and every accessible name.
- Application content is never translated: titles, column, filter, option and action labels, explicit confirmation labels, cell data, custom formatter output and CSV values.
- Optional catalogs: pass an I18n `CatalogLoaderInterface` as `new HtmlGridRenderer(catalogs: $loader)` to override labels in the `datagrid` domain for the grid's exact locale. `GridMessages::keys()` lists the 32 keys.
- `LocalizedCellFormatterInterface` lets a formatter that decorates `DefaultCellFormatter` keep localized boolean labels. `CellFormatterInterface` is unchanged.

## Fixes from the independent audit (GT-FRAMEWORK-085)

- **D1:** an application catalog for another locale, such as the default `en-US` fallback of an I18n translator, could replace the built-in pt-BR labels. Overrides are now read only for the grid's exact locale.
- **D2:** a blank message produced empty labels and accessible names. Blank, invalid UTF-8, oversized and plural-map messages are now rejected, and loader errors are surfaced instead of hidden by a fallback.
- **D3:** decorators of `DefaultCellFormatter` could not render localized booleans. They now can, through `LocalizedCellFormatterInterface`.

## Compatibility

- PHP `>=8.1 <8.6`; MIT license; namespace `GouveaTech\DataGrid`.
- Runtime dependencies are unchanged: `gouveatech/datalayer:^0.2.0` and `gouveatech/ui:^0.1.1`. Neither `gouveatech/i18n` nor `ext-intl` is required.
- 0.1.0 APIs, GET/POST field names, filters, pagination, CSV export, CSRF, authorization and DataLayer behavior are unchanged. The `en-US` output of a 0.1.0 grid was verified byte for byte against 0.1.0.
- New, additive APIs: `GridBuilder::locale()`, the optional `GridDefinition` `locale` argument, the optional `HtmlGridRenderer` `catalogs` argument, `GridMessages`, `LocalizedCellFormatterInterface`, and a nullable `GridAction` confirmation label (null means the localized default).
- Automated Chrome checks cover 128 layout combinations (eight widths including 320 px, two locales, themes, tenants and token modes) and 19 additional checks. They do not establish full WCAG conformance.

## Known limitations

- Only the exact `en-US` and `pt-BR` tags are accepted.
- An explicitly supplied confirmation label is application text and is not translated.
- Admin 0.1.0 does not forward the grid locale yet, so its grids stay in English until a later Admin release.
- The DataLayer 0.2.0 search limitation of 0.1.0 still applies: `%` and `_` act as wildcards in database-backed search.

Install from Packagist:

```sh
composer require gouveatech/datagrid:0.1.1
```
