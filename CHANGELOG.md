# Changelog

All notable changes to `pipe/router`.

## v0.2.1 — 2026-12-02

### Fixed
- `resolve()` finds nothing when a decoded segment is `.` or `..`, or contains `/` (`%2F`), `\` or a control character (NUL included). Before, `%2F` reached handlers inside parameter values.

## v0.2.0 — 2026-12-02

### Breaking
- `routes()` now returns `method => [pattern => handler]` instead of internal regex data.
- `resolve()` returns `handler: null` (was the string `"404"`) when nothing matches, and adds a `pattern` property.
- Matching no longer depends on registration order: the most specific route wins (see README, "Precedence").
- Parameter names may no longer contain `-` (they could never compile to valid regex groups).
- Malformed patterns now throw `InvalidArgumentException` (empty segments, unbalanced braces, adjacent or duplicate parameters, ...).
- The public `RE` constant was removed.

### Added
- Catch-all parameters `{...name}` and `any()` for method-independent routes; `match()` accepts an array of methods.
- `HEAD` falls back to `GET` routes.
- Captured values are percent-decoded exactly once, per segment.

### Fixed
- Literal text in patterns is escaped: `/feed.xml` no longer matches `/feedXxml`, and `~` no longer breaks the regex.
- A parameter no longer matches across `/` (`/users/{id}` matched `/users/1/2/3`).
- No more "Undefined array key" warnings when nothing matches.
- `resolve()` accepts lower-case methods; a single trailing slash is ignored (the previously failing test).

### Maintenance
- Requires PHP 8.2 or newer (`require.php` is now declared). Tested on PHP 8.2, 8.3, 8.4 and 8.5.
- Tests run on Pest 3 / PHPUnit 11 and fail on warnings, notices and deprecations; GitHub Actions CI added.
- README documents the full public API.
