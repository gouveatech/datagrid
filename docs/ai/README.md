# Guidance for AI coding agents

Use the public contracts in `src/` and preserve the current separation between query, state, rendering, formatting, export and action dispatch.

- Treat every query parameter and POST field as untrusted.
- Add database fields to the server-side definition; never accept raw SQL identifiers from a request.
- Keep a DataLayer query factory scoped to the current tenant and authorization boundary.
- Recompute current-page membership and authorize each freshly loaded record before an action.
- Keep CSRF verification in the request path and use POST for mutations.
- Do not turn custom HTML into `TrustedHtml` unless the application has safely constructed it.
- Do not export hidden, sensitive or unauthorized values.
- Keep behavior functional with scripts disabled.
- Use synthetic records in tests.
