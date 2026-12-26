# Security policy

Report vulnerabilities privately through the [GitHub Security Advisories page](https://github.com/gouveatech/datagrid/security/advisories/new). Do not include customer data, secrets or production identifiers in reports.

Include the exact Composer version and a minimal reproduction in a report. Supported stable releases: `gouveatech/datagrid` 0.1.1 (current) and 0.1.0. Security fixes are made on the latest 0.1.x patch. A localization override is application content: DataGrid escapes it, rejects blank or invalid messages and never uses it to build names, URLs or identifiers.

DataGrid is a presentation and request-validation component. Applications must keep DataLayer query factories tenant-scoped, verify CSRF in POST routes, reauthorize every selected record and use the current authenticated principal. The component does not grant access merely because a row or action is visible.
