# GouveaTech DataGrid 0.1.0

First stable release of the PHP-first, server-rendered DataGrid package.

## Included

- Accessible HTML tables with validated, independent state for multiple grids, bounded search, filters, sort and pagination.
- DataLayer-backed pagination with a tenant-scoped query factory and an explicitly bounded in-memory data source for small lists.
- Row and bulk POST actions that verify CSRF before data access, rebuild the submitted page, re-fetch records, re-check `visibleWhen` and authorize each selected record.
- Bounded CSV streaming with per-cell authorization and spreadsheet formula defenses.
- Optional integrations with UI Live, Authorization, Multitenant and Money. Core interactions remain HTML forms and links and work without JavaScript.
- Responsive card layout, light/dark themes, reduced-motion and forced-colors handling, visible keyboard focus and tested application/default color tokens.

## Security and compatibility

- PHP `>=8.1 <8.6`; MIT license.
- Runtime dependencies: `gouveatech/datalayer:^0.2.0` and `gouveatech/ui:^0.1.1`.
- Browser state is untrusted. Column, sort and filter inputs are allowlisted by the grid definition; action access still depends on the host application's tenant-scoped query, CSRF verifier and record authorizer.
- Search terms are bound values. DataLayer 0.2.0 does not support an explicit `LIKE ... ESCAPE` clause, so `%` and `_` in database-backed search act as wildcards and can broaden matches. This release does not add SQL fragments to work around that limitation. Literal wildcard search requires a future, portable DataLayer API.
- Automated browser checks cover 56 layout combinations and 17 additional checks in Chrome. They do not establish full WCAG conformance or replace manual screen-reader testing.

Install from Packagist:

```sh
composer require gouveatech/datagrid:0.1.0
```
