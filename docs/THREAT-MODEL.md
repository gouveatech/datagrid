# Threat model

## Assets and trust boundaries

The grid may display personal or tenant-owned records. Query parameters, posted IDs, action selections, filter values, custom database content and CSV consumers are untrusted. Application query factories, authorization adapters and `TrustedHtml` values are trusted only when built by the host application.

## Defenses

- SQL identifiers/operators come only from the server-side definition; DataLayer parameterizes values.
- Search/filter input has type, count and length bounds. Sort state references only sortable columns. Page size and page number are capped. Both URL-parsed and directly constructed `GridQuery` state is checked against the definition.
- Per-grid flat namespaces avoid state collisions: grid ids cannot contain `_`, so no grid prefix is the start of another, and definitions whose filters would share a parameter name are rejected. Generated links preserve other scalar namespaces. DOM ids and action field names are grid-scoped.
- Search and filter text rejects invalid UTF-8 and control characters before any query is built.
- UI element and attribute helpers escape plain text, reject event/style-bearing attributes and validate URLs. Custom markup requires explicit `TrustedHtml`.
- Row and bulk actions require POST and a CSRF verifier (checked once, before data access), resolve the action from the definition, rebuild the rendered page from the posted grid state through the scoped source, bind ids to that page, re-fetch through the source, fail if records disappeared, re-evaluate `visibleWhen` on the fresh record and then authorize each record. A hidden action is therefore not executable by a forged POST.
- Action endpoints must be same-origin relative URLs, preventing token forwarding to external origins.
- CSV requires per-cell authorization, omits hidden/sensitive/action columns, streams with fixed bounds and prefixes formula-leading values, including full-width and tab/CR-led forms.
- The DataLayer query factory is used for both normal reads and action re-fetches, preserving the same tenant predicate.

## Host responsibilities and limits

The package cannot discover the current tenant, authenticated user, policy, CSRF token, database transaction policy or row-lock requirements. The host must supply correct scopes and implement authorization. A caller that passes an unscoped global lookup defeats tenant isolation. Hidden columns are a display preference, not access control. A page selection is intentionally not a durable or cross-page “select all” token.

Search uses the database's `LIKE` behavior; DataLayer 0.2.0 has no `ESCAPE` clause, so `%` and `_` broaden matching but stay bound parameters (a 200-byte wildcard pattern over 20,000 synthetic SQLite rows took about 6 ms). PostgreSQL `LIKE` is case-sensitive. Action handlers run after revalidation but outside a package-owned transaction: time-of-check/time-of-use races, replays and partial bulk failures are handled by the application's transaction, locking and idempotency rules. An export that reads offset pages from a changing table can repeat or skip rows unless it runs in a snapshot transaction. Stable tie-break sorting does not freeze a changing database snapshot. Authorization during a long streamed CSV can stop future rows, but bytes already sent cannot be recalled. The route should authorize the export before headers and handle a mid-stream denial without exposing an error body as CSV.

The component does not sanitize `TrustedHtml`; only application-created escaped fragments belong there. It does not implement rate limits, audit storage, CSP headers, session management or business-rule transactions.
