# GouveaTech DataGrid

`gouveatech/datagrid` renders accessible, server-paginated data sets as semantic HTML tables. It uses the stable `Page` contract from `gouveatech/datalayer` and the HTML safety primitives from `gouveatech/ui`.

The current stable release is **0.2.0**, the source-available release of the code of 0.1.1, a compatible patch of 0.1.0. It adds per-grid `en-US`/`pt-BR` interface localization; English remains the default. Install it from Packagist with `composer require gouveatech/datagrid:^0.2`.

## Requirements

- PHP 8.1 through 8.5
- Composer
- PDO for DataLayer-backed queries

```sh
composer require gouveatech/datagrid:0.1.1
```

Neither `gouveatech/i18n` nor `ext-intl` is required. Version 0.1.0 remains available and immutable; it has the English-only interface.

## Quick start

```php
use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridBuilder;

$definition = (new GridBuilder('customers', 'Customers'))
    ->column('name', 'Name', 'name', sortable: true)
    ->column('email', 'Email', 'email', responsivePriority: 1)
    ->searchable('name', 'email')
    ->pageSizes([10, 25, 50], 25)
    ->build();

$grid = new DataGrid($definition, new ArrayDataSource($smallFixture, 'id', 500));
echo $grid->render($_GET, ['baseUrl' => '/customers']);
```

`ArrayDataSource` is capped and intended for small lists and tests. Use `DataLayerDataSource` for application data:

```php
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\DataLayerDataSource;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$connection = Connection::connect(ConnectionConfig::mysql('127.0.0.1', 'app', $user, $password));
$source = new DataLayerDataSource(
    // Include the current tenant and any row-level scope here.
    static fn () => $connection->table('customers')->where('tenant_id', '=', $tenantId),
    'id',
);
$definition = (new GridBuilder('customers', 'Customers'))
    ->column('name', 'Name', 'name', sortable: true)
    ->column('created', 'Created', 'created_at', type: 'datetime')
    ->filter('status', 'Status', 'status', 'select', ['active' => 'Active', 'paused' => 'Paused'])
    ->searchable('name', 'email')
    ->defaultSort([['name', 'ASC']])
    ->build();

echo (new DataGrid($definition, $source))->render($_GET, ['baseUrl' => '/customers']);
```

## Localization

Since 0.1.1, each grid selects its own interface language, `en-US` or `pt-BR`. English remains the default, so a 0.1.0 grid renders byte for byte the same in 0.1.1. Version 0.1.0 has the English-only interface.

```php
$definition = (new GridBuilder('customers', 'Clientes'))
    ->locale('pt-BR')
    ->column('name', 'Nome', 'name')
    ->build();
```

The locale is immutable on the built `GridDefinition`; separate grids can use different locales in the same request. Unsupported tags are rejected. Internal controls, summaries, pagination, default boolean-cell labels, action defaults and accessibility labels use the selected locale. Column, filter, option, action and title text remain application content. The full API and fallback contract are in [Internationalization](docs/INTERNATIONALIZATION.md).

`gouveatech/i18n` is optional. Applications that install it can pass a `CatalogLoaderInterface` as the second `HtmlGridRenderer` constructor argument (`catalogs:`) to override built-in labels for the grid's exact locale; another locale's catalog is never consulted, and missing entries use DataGrid's built-in catalog. A formatter that decorates `DefaultCellFormatter` can implement `LocalizedCellFormatterInterface` to keep localized boolean labels. The labels do not use ICU or require `ext-intl`.

Known limitations: only the exact `en-US` and `pt-BR` tags are accepted; CSV export stays data-oriented (`Yes`/`No`); an explicitly supplied confirmation label is application text and is not translated. Admin 0.1.0 reconstructs `GridDefinition` without the locale and passes its own English default confirmation, so its grids stay in English until a later Admin release; installing DataGrid 0.1.1 alone does not change the Admin UI.

The browser can submit only declared grid IDs. The DataLayer adapter maps search, filter and sort input through the server-side definition, binds values, appends the configured identity field as a deterministic tie-breaker and calls `QueryBuilder::paginate()`. It never accepts SQL from query parameters.

## State and filters

Each grid uses a separate flat query namespace, such as `gtg_customers_page` and `gtg_orders_page`. This lets several grids coexist without sharing state. Grid ids use lowercase letters, digits and hyphens only (no `_`), so one grid's `gtg_<id>_` prefix can never be the start of another grid's parameters. A definition whose filters would generate the same parameter name (for example a range filter `x` and a text filter `x_from`) is rejected when it is built. The state includes page, page size, search, up to three sort fields, validated filter values and visible column IDs. The first visible column stays on screen so a request cannot hide every data column. Malformed or out-of-range state throws `InvalidGridStateException`; route code should convert it to a normal client error. Search and filter text must be valid UTF-8 without control characters (NUL, ESC, DEL, line breaks), which some databases reject.

Filter kinds are `text`, `number`, `date`, `boolean`, `select`, `multi`, `range` and `nullable`. Choice values must be declared in `GridFilter`; a submitted value outside that set is rejected. Text search uses a bound `LIKE '%term%'` predicate. SQL syntax remains data because the DataLayer binds values. DataLayer 0.2.0 offers no `LIKE ... ESCAPE`, so `%` and `_` typed by a user act as wildcards and broaden the match. Case sensitivity follows the database: SQLite (ASCII) and MySQL's default collations ignore case, PostgreSQL `LIKE` does not; use a case-insensitive collation, `citext` or a normalized search column if you need the same behavior everywhere. `ArrayDataSource` matches a literal, ASCII case-insensitive substring. Databases also differ in where they sort `NULL` (first in SQLite and MySQL, last in PostgreSQL for ascending order); every page is still deterministic because the identity field breaks ties.

Column values are escaped by default. A formatter may return a string, which is escaped, or an explicit `GouveaTech\Ui\Html\TrustedHtml`. `TrustedHtml` is an application promise and does not sanitize untrusted markup. Link callbacks are checked with `UrlPolicy`; action endpoints must be relative same-origin URLs.

## Actions, authorization and tenant scope

Grid action forms use POST and require an application-issued CSRF value. Row and bulk forms also carry the grid's current state (page, page size, search, sort, filters, visible columns) and grid-scoped fields (`gtg_<id>_action`, `gtg_<id>_record_id`, `gtg_<id>_confirmed`, `gtg_<id>_select_<n>`). The handler only has to call:

```php
$result = $grid->handleAction($_POST, $_SERVER['REQUEST_METHOD'], $csrfVerifier, $recordAuthorizer);
```

`handleAction()` (backed by `ActionDispatcher::dispatchPost()`) verifies method and CSRF before touching data, resolves the action from the server-side definition, rebuilds the page the user saw from the posted state through the scoped source, binds the submitted ids to that page, requires confirmation for destructive actions, re-fetches every record, re-evaluates the action's `visibleWhen` on the fresh record and asks the authorizer about each record before invoking the handler. Anything that fails raises `InvalidGridStateException`, which the route should turn into HTTP 400. The lower-level `ActionDispatcher::dispatch()` and `bulkIdsFromPost()` stay available for custom forms. There is no “select every matching record” shortcut, and grids with bulk actions cannot offer pages larger than `ActionDispatcher::MAX_SELECTION` (100) records.

The handler runs after these checks, outside any transaction the package could open. Re-check domain invariants and lock rows inside the handler's own transaction when a concurrent change could matter, and make mutations idempotent if a repeated POST (double submit, replay with a session-wide CSRF token) must not apply twice. A bulk handler receives every record at once and owns partial-failure handling.

`RecordAuthorizerInterface` is a required dispatcher input. `CallbackRecordAuthorizer` is provided for application adapters. Optional `AuthorizationRecordAuthorizer` builds a fresh `AuthorizationRequest` for `gouveatech/authorization` from the action and re-fetched row; the application supplies the active principal and tenant context. Never treat hidden buttons or hidden columns as authorization.

`DataLayerDataSource` calls the supplied query factory for both paging and re-fetching IDs. The closure must apply tenant and access scopes before returning its `QueryBuilder`. This is also the boundary for `gouveatech/multitenant`. The package cannot infer the active tenant or database connection from an arbitrary application.

## CSV

`GridCsvExporter::stream()` yields one CRLF-terminated row at a time, repeats the grid filters and sort order, caps rows and page size, and requires a `GridExportAuthorizerInterface`. Hidden, sensitive, non-exportable and action columns are omitted. Values beginning with spreadsheet formula markers (`=`, `+`, `-`, `@` and their full-width forms), also behind whitespace, control or zero-width characters, and values beginning with tab or carriage return are prefixed with an apostrophe. A plain decimal such as `-12.50` is kept as is. Consume the iterable directly into the response body; do not concatenate it for large exports.

The exporter reads offset pages one after another. If rows are inserted or deleted while an export runs, a row can be repeated or skipped; run the export inside a read-only snapshot transaction (`REPEATABLE READ` in MySQL and PostgreSQL, one read transaction in SQLite) when the file must be consistent. A denial or failure after the first row cannot recall bytes already sent: authorize the export before sending headers and treat an interrupted download as incomplete.

## Responsive and UI Live rendering

The semantic table becomes stacked record cards at 768 CSS pixels and below. Column headers remain in the accessibility tree and every data cell carries a visible label in the card layout. `responsivePriority` orders cells within each card while retaining all visible columns. Pagination provides bounded first, nearby, last, previous and next links. The stylesheet uses external CSS only and includes reduced-motion and forced-colors rules. Load `resources/datagrid.css` through the application's asset pipeline; no inline style, script or Node build is required. The stylesheet reads `--gt-color-text`, `--gt-color-surface`, `--gt-color-surface-muted`, `--gt-color-border`, `--gt-color-link` and `--gt-color-focus` when the application defines them and otherwise uses its own light and `prefers-color-scheme: dark` values; header cells derive their muted background from the text and surface colors, so supplying only those two keeps WCAG AA contrast.

To use UI Live, pass `uiLiveFrameId` to `render()` after installing `gouveatech/ui-live`. The helper delegates frame replacement, stale-request cancellation, focus and history to UI Live. All search, filter, sort, pagination and action forms remain normal HTML without JavaScript.

## Development

```sh
composer install
composer check
php examples/quickstart.php
php scripts/performance-check.php
```

The CI also runs an isolated Composer consumer, browser checks in Chrome, an authoritative classmap, and PDO integration against SQLite, MySQL 8.4 and PostgreSQL 17. See [the architecture](docs/ARCHITECTURE.md) and [the threat model](docs/THREAT-MODEL.md).

## License

Starting with `v0.2.0`, this package is source-available under the MIT License, Commons Clause 1.0 and
GouveaTech Commercial Integration and Attribution Addendum 1.0. It permits free use, modification and
integration into commercial software and SaaS, and restricts selling or hosting the package itself or a
substantially equivalent derivative. The published `v0.1.0` and `v0.1.1` releases remain under their original MIT terms. This is not an
OSI-approved open source license. See [LICENSE](LICENSE).
