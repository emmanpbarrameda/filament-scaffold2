# Security Policy

## Supported versions

Only the latest minor version gets security fixes.

| Version | Supported |
|---|---|
| 1.3.x | Yes |
| < 1.3 | No |

## Reporting a vulnerability

Please **do not open a public issue** for a security problem.

Report it privately through GitHub instead:
[Report a vulnerability](https://github.com/emmanpbarrameda/filament-scaffold2/security/advisories/new)
(the **Security** tab of this repository, then **Report a vulnerability**).

Please include:

- the package version, and your Filament, Laravel and PHP versions
- what an attacker can do, and the steps to reproduce it
- a proof of concept, if you have one

You can expect a first reply within 7 days. Once the problem is confirmed, a fix is released as soon as possible, and you are credited in the release notes unless you prefer not to be.

## How the package is meant to be used

Filament Scaffold 2 is a development tool: it writes files to your project and runs Artisan commands (`migrate`, `db:seed`, `make:filament-resource`). Because of that:

- It is turned on only when `APP_ENV=local`, unless `FILAMENT_SCAFFOLD2_ENABLED` is set.
- Never set `FILAMENT_SCAFFOLD2_ENABLED=true` in production.
- Limit the Scaffold Manager to trusted users, for example with a `ScaffoldPolicy` (see **Permissions** in the README).

Reports about what it can do while it is turned on in a local environment on purpose (for example, that it writes files) are expected behavior, not vulnerabilities.
