# Guidance for AI coding agents

Use the public contracts in `src/` and preserve the current separation between query, state, rendering, formatting, export and action dispatch.

- Treat every query parameter and POST field as untrusted.
- Add database fields to the server-side definition; never accept raw SQL identifiers from a request.
- Keep a DataLayer query factory scoped to the current tenant and authorization boundary.
- Handle grid POSTs with `DataGrid::handleAction()`; it rebuilds the posted page, re-fetches records, re-checks `visibleWhen` and authorizes each record.
- Grid ids use `[a-z][a-z0-9-]*` (no underscore); do not hand-write `gtg_*` field names in templates.
- Wrap mutating handlers in the application's transaction and make them idempotent; the package does not lock rows.
- Keep CSRF verification in the request path and use POST for mutations.
- Do not turn custom HTML into `TrustedHtml` unless the application has safely constructed it.
- Do not export hidden, sensitive or unauthorized values.
- Keep behavior functional with scripts disabled.
- Set a grid's language with `GridBuilder::locale('pt-BR'|'en-US')`; the built definition owns this setting. Do not add global locale state or translate consumer-owned business labels.
- Treat `gouveatech/i18n` as optional. Keep built-in messages usable without it or `ext-intl`, and let `GouveaTech\Ui\Html\Element` escape translated strings and interpolation values.
- Read application overrides only for the grid's exact locale through `CatalogLoaderInterface`; never resolve them through a translator fallback chain, which can put another language into a pt-BR grid. Reject blank messages and let loader errors surface.
- Use synthetic records in tests.
