# Security policy

Report vulnerabilities privately through the [GitHub Security Advisories page](https://github.com/gouveatech/datagrid/security/advisories/new). Do not include customer data, secrets or production identifiers in reports.

Include the exact Composer version and a minimal reproduction in a report. The first stable release is `gouveatech/datagrid` 0.1.0; there are no earlier stable package releases.

DataGrid is a presentation and request-validation component. Applications must keep DataLayer query factories tenant-scoped, verify CSRF in POST routes, reauthorize every selected record and use the current authenticated principal. The component does not grant access merely because a row or action is visible.
