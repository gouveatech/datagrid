# Architecture

## Request path

`GridDefinition::stateFromQuery()` converts flat namespaced URL values into a bounded `GridState`. The definition is the only map from user-visible IDs to database fields and filter options. `DataGrid` creates a `GridQuery`; a `DataSourceInterface` returns a `GridResult`; the renderer uses `GouveaTech\Ui\Html` primitives to escape values and attributes.

`DataLayerDataSource` receives an explicit factory for a base `QueryBuilder`. The host application scopes that builder by tenant and policy. The adapter adds declared search and filter predicates, declared sort fields, an identity tie-breaker and delegates count/page work to `QueryBuilder::paginate()`, which returns DataLayer `Page`.

`ArrayDataSource` accepts at most 10,000 records by default (up to 50,000 by explicit configuration). It is for small fixtures and bounded datasets, never a fallback that loads production tables into PHP.

## Public contracts

- `GridBuilder`, `GridDefinition`, `GridColumn`, `GridFilter`, `GridAction`
- `GridState`, `GridQuery`, `GridResult`, `GridSelection`
- `DataSourceInterface`, `RecordLookupInterface`, `CellFormatterInterface`, `GridRendererInterface`
- `DataLayerDataSource`, `ArrayDataSource`, `HtmlGridRenderer`
- `ActionDispatcher` (`dispatchPost()`, `dispatch()`, `bulkIdsFromPost()`, `MAX_SELECTION`), `DataGrid::handleAction()`, CSRF and authorization interfaces
- `GridCsvExporter` and a required export authorization interface

Definitions and result objects are readonly. The builder is a local construction helper; it is not a request-time service registry. There is no static mutable grid state.

## State and navigation

Every grid has its own `gtg_<id>_` namespace (`GridDefinition::parameterPrefix()`). Grid ids exclude `_`, and the definition rejects filters that would generate the same parameter name. State supports page, allowed request page size, bounded search, three allowlisted sort keys, typed filters and visible columns. `GridQuery` validates directly constructed state against the definition too. At least the first visible column remains present. Link generation keeps other scalar query namespaces so grids on one page do not erase one another. Invalid state is rejected; routes should map the exception to HTTP 400.

Search and filter values are parameters. Search uses SQL `LIKE` with `%term%`; wildcard characters affect match semantics but cannot escape the bound parameter. DataLayer owns identifier quoting and database pagination. A unique identity field is appended to sorting for stable boundaries when the database contents are unchanged. Updates/deletes between requests can still move records across pages; the grid does not claim snapshot isolation.

## Rendering and enhancement

The renderer emits a captioned `<table>`, `<th scope="col">`, `aria-sort`, labels, a polite result summary, GET controls and bounded first/nearby/last plus previous/next pagination. It does not use `role="grid"`. `resources/datagrid.css` stacks the same table rows as cards on narrow viewports, orders cells by responsive priority and exposes cell labels visually while retaining table headers for assistive technology.

Renderer messages are resolved from the immutable locale on each `GridDefinition`. `GridMessages` contains bounded built-in `en-US` and `pt-BR` catalogs and uses `GouveaTech\Ui\Html\Element` for final text/attribute escaping. There is no global locale state. An optional `gouveatech/i18n` `CatalogLoaderInterface` can override the `datagrid` domain for the grid's exact locale only, so an application fallback chain cannot put another language into the grid; a missing catalog or key uses the built-in message, while loader and catalog errors surface. DataGrid uses ordinary interpolation, not ICU plural formatting, so `ext-intl` is not needed. Application-owned titles, column/filter/option/action labels and explicit action confirmation labels remain unchanged.

Forms and links work without JavaScript. Optional `UiLiveFrame` wraps the region in UI Live's frame contract. UI Live owns cancellation, replacement, focus and history; DataGrid adds no browser listeners.

## Optional integrations

- **Authorization:** `AuthorizationRecordAuthorizer` builds a fresh Authorization request from the action and re-fetched row; the application supplies the current principal and tenant context. Export uses a separate `GridExportAuthorizerInterface` check for each visible cell.
- **Multitenant:** query factory and `RecordLookupInterface` remain tenant-scoped on every request.
- **Security:** `SecurityCsrfVerifier` delegates to `CsrfProtector` when the optional package is installed.
- **Money:** a custom formatter uses exact `Money` values; DataGrid does not cast money to float.
- **UI Live:** optional frame wrapper.
- **I18n:** an optional `CatalogLoaderInterface` passed to `HtmlGridRenderer`; it can override built-in renderer messages without changing DataGrid's required dependencies. `LocalizedCellFormatterInterface` gives formatter decorators the grid's `GridMessages`.

These packages are not mandatory runtime dependencies, avoiding cycles and keeping a minimal installation small.

`php scripts/performance-check.php` seeds a synthetic in-memory SQLite table with 20,000 rows, applies tenant, search, boolean and numeric-range predicates, then verifies that one DataSource fetch renders only the 25-row page.

## Export and action boundaries

Actions are callbacks registered by the application. Row and bulk forms carry the grid state and grid-scoped action fields; `DataGrid::handleAction()` verifies POST and CSRF, resolves the action from the definition and rebuilds the rendered page from the posted state. Dispatch then requires explicit destructive confirmation, a current-page selection, a new scoped lookup, a true `visibleWhen` on the fresh record and an allow decision for every row. The application still owns transaction boundaries, domain validation, response handling and audit logging.

CSV is an iterable of row-sized strings, capped at 10,000 rows and 200 rows per source page by default. The caller streams each yield. Formula-leading cells (also full-width, tab- and CR-led) are neutralized; plain decimals are kept. Offset pages are read sequentially, so a consistent file needs a snapshot transaction around the export. Sensitive and hidden columns are absent and authorization is checked for each exported cell.
