# GouveaTech DataGrid

`gouveatech/datagrid` renders accessible, server-paginated data sets as semantic HTML tables. It uses the stable `Page` contract from `gouveatech/datalayer` and the HTML safety primitives from `gouveatech/ui`.

## Requirements

- PHP 8.1 through 8.5
- Composer
- PDO for DataLayer-backed queries

```sh
composer require gouveatech/datagrid:^0.1
```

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

The browser can submit only declared grid IDs. The DataLayer adapter maps search, filter and sort input through the server-side definition, binds values, appends the configured identity field as a deterministic tie-breaker and calls `QueryBuilder::paginate()`. It never accepts SQL from query parameters.

## State and filters

Each grid uses a separate flat query namespace, such as `gtg_customers_page` and `gtg_orders_page`. This lets several grids coexist without sharing state. The state includes page, page size, search, up to three sort fields, validated filter values and visible column IDs. The first visible column stays on screen so a request cannot hide every data column. Malformed or out-of-range state throws `InvalidGridStateException`; route code should convert it to a normal client error.

Filter kinds are `text`, `number`, `date`, `boolean`, `select`, `multi`, `range` and `nullable`. Choice values must be declared in `GridFilter`; a submitted value outside that set is rejected. Text search uses a bound `LIKE '%term%'` predicate. SQL wildcard characters retain their database meaning, while SQL syntax remains data because the DataLayer binds values.

Column values are escaped by default. A formatter may return a string, which is escaped, or an explicit `GouveaTech\Ui\Html\TrustedHtml`. `TrustedHtml` is an application promise and does not sanitize untrusted markup. Link callbacks are checked with `UrlPolicy`; action endpoints must be relative same-origin URLs.

## Actions, authorization and tenant scope

Grid action forms use POST and require an application-issued CSRF value. At the request handler, re-read the current page, construct `GridSelection::fromResult()`, obtain the action from the server-side definition and call `ActionDispatcher`. It verifies method, CSRF, confirmation, page membership, fresh scoped existence and authorization for every record before invoking the handler. `bulkIdsFromPost()` extracts only the checkboxes associated with the rendered current page. There is no “select every matching record” shortcut.

`RecordAuthorizerInterface` is a required dispatcher input. `CallbackRecordAuthorizer` is provided for application adapters. Optional `AuthorizationRecordAuthorizer` builds a fresh `AuthorizationRequest` for `gouveatech/authorization` from the action and re-fetched row; the application supplies the active principal and tenant context. Never treat hidden buttons or hidden columns as authorization.

`DataLayerDataSource` calls the supplied query factory for both paging and re-fetching IDs. The closure must apply tenant and access scopes before returning its `QueryBuilder`. This is also the boundary for `gouveatech/multitenant`. The package cannot infer the active tenant or database connection from an arbitrary application.

## CSV

`GridCsvExporter::stream()` yields one CRLF-terminated row at a time, repeats the grid filters and sort order, caps rows and page size, and requires a `GridExportAuthorizerInterface`. Hidden, sensitive, non-exportable and action columns are omitted. Values beginning with spreadsheet formula markers after whitespace or control characters are prefixed with an apostrophe. Consume the iterable directly into the response body; do not concatenate it for large exports.

## Responsive and UI Live rendering

The semantic table becomes stacked record cards at 768 CSS pixels and below. Column headers remain in the accessibility tree and every data cell carries a visible label in the card layout. `responsivePriority` orders cells within each card while retaining all visible columns. Pagination provides bounded first, nearby, last, previous and next links. The stylesheet uses external CSS only and includes reduced-motion and forced-colors rules. Load `resources/datagrid.css` through the application's asset pipeline; no inline style, script or Node build is required.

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

MIT. See [LICENSE](LICENSE).
