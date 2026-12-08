# AI Coding Agent Instructions

## Priority Guidelines

When generating code for this repository:

1. **Version Compatibility**: This is a Cacti plugin (`slowlog`, version 2.1) targeting Cacti 1.2.29+
2. **Context Files**: Prioritize patterns and standards defined in this file (`AGENTS.md`)
3. **Codebase Patterns**: When context files don't provide specific guidance, scan the codebase for established patterns
4. **Architectural Consistency**: Maintain plugin-based architecture extending Cacti core
5. **Code Quality**: Prioritize security, maintainability, and compatibility in all generated code

## Technology Stack

### Core Technologies
- **PHP**: Compatible with Cacti 1.2.x supported versions
- **Platform**: Cacti Plugin Architecture (MySQL/MariaDB Slow Query Log Viewer)
- **Database**: MySQL/MariaDB

### Key Dependencies
- Cacti core framework (`api_plugin_*`, `db_*`)
- `js/` chart rendering for slow-query analysis views
- `docs/keywords.txt` reserved-word reference used by the log parser

## Project Structure

```
slowlog/                      # Repository root (install to plugins/slowlog/ in Cacti)
├── images/                   # UI icons
├── includes/                 # Library/helper files, require_once'd from the entry points
│   ├── database.php          # Schema management: table defs + create/upgrade/drop helpers
│   └── functions.php         # Log parsing, import, and charting logic
├── js/                       # Chart rendering client-side code
├── locales/                  # Internationalization files
├── tests/                    # Test suite
├── docs/                     # keywords.txt (SQL reserved-word list used by the parser)
├── css/                      # CSS theme overlays
├── import_log.php            # CLI slow-query-log importer
├── slowlog.php               # Main viewer/administration UI
├── INFO                      # Plugin metadata (name, version, compat)
├── README.md
└── setup.php                 # Plugin install/uninstall/upgrade hooks
```

## Naming Conventions

### Function Names
- **Plugin lifecycle/hook-registration functions** MUST be prefixed `plugin_slowlog_`: `plugin_slowlog_install()`, `plugin_slowlog_upgrade()`, `plugin_slowlog_version()`.
- **All other functions** MUST be prefixed `slowlog_`: `slowlog_check_upgrade()`, `slowlog_setup_table_new()`, `slowlog_import()`.
- **Public save/remove APIs** use the `api_slowlog_` prefix: `api_slowlog_save()`, `api_slowlog_remove()`.
- Match the existing prefix used by the function you are editing; do not introduce a fourth naming scheme.

### Database Tables
All plugin tables are prefixed `plugin_slowlog` (see `plugin_slowlog_uninstall()`):

```
plugin_slowlog, plugin_slowlog_details, plugin_slowlog_details_methods,
plugin_slowlog_details_tables, plugin_slowlog_methods, plugin_slowlog_tables,
plugin_slowlog_table_names, plugin_slowlog_reserved_words
```

## Code Style

### Indentation and Formatting
- **Tabs**: Use tabs (not spaces) for indentation throughout all PHP files.
- **Braces**: Opening brace on the same line for functions and control structures.
- **Spacing**: Space after control structure keywords (`if`, `foreach`, `while`).

### File Headers
ALL PHP files MUST include the standard GPL v2 license header used throughout this repository (see `setup.php`), crediting "The Cacti Group".

### JavaScript

- **Scope:** These rules apply to new JavaScript and to the code you are editing. Existing Cacti JavaScript, such as core's shared card library and the plugin dashboard scripts, still uses native DOM APIs heavily. Do not rewrite existing code only to comply. Vendored and third-party libraries are exempt and must not be modified. This includes the libraries bundled with Cacti core (jQuery, jQuery UI, and the other third-party files under `include/js/`), and the bundled ApexCharts builds (`js/apexcharts*.js`).
- In new or edited code, use jQuery for DOM selection and manipulation, and always reference it through the `$` alias, for example `$('#id')`, `$('.class').addClass('active')`, and `$(document).on('click', '.selector', handler)`.
- In new or edited code, do not use native DOM APIs to select or manipulate elements (`document.getElementById()`, `document.querySelector()`/`querySelectorAll()`, `getElementsByClassName()`, `innerHTML`, `classList`, `element.style`, `addEventListener()`, and similar), and do not write the long-form `jQuery(...)` in place of `$`.
- **Untrusted data:** Insert untrusted or user-supplied plain text with `.text()`, and set form control values with `.val()`. Pass untrusted values to `.attr()` only for fixed, inert attributes such as `title`, `alt`, or `aria-label`, with one exception: an untrusted URL may be assigned to `href` on an `<a>` element or `src` on an `<img>` element, but only after it is validated against an allowed scheme (for example `https:` or `http:`, never `javascript:` or `data:`) and, where appropriate, an allowed origin. Never put untrusted values in event-handler attributes (`onclick`, `onerror`, and the other `on*` attributes), `style`, or `srcdoc`, because the browser interprets those values as code. Keep the URLs of scripts, stylesheets, iframes, objects, and form `action` targets under application control. Never build them from untrusted input, because an allowed `https:` scheme does not make the fetched content safe. Use `.html()` only with markup that was already escaped server-side by Cacti's helpers (for example `html_escape()`). `$(el).html(userData)` is the same XSS sink as `innerHTML`.
- **jQuery version:** Use the jQuery bundled with Cacti core. Do not add, vendor, or load from a CDN another copy of jQuery or jQuery UI. Cacti `develop` ships jQuery 4.x and Cacti 1.2.x ships jQuery 3.x, so write code that runs on both. Avoid the APIs removed in jQuery 4, such as `$.trim()`, `$.isArray()`, `$.isFunction()`, `$.isNumeric()`, `$.type()`, `$.parseJSON()`, and `$.now()`. Use native equivalents instead, such as `String.prototype.trim()`, `Array.isArray()`, `typeof`, `JSON.parse()`, and `Date.now()`.

## Security Standards

### SQL Query Security
Use prepared statements for anything involving variable input:

```php
// CORRECT
api_slowlog_remove($logid); // internally uses db_execute_prepared()

// WRONG - never do this with request-derived values
db_execute("DELETE FROM plugin_slowlog WHERE logid = $logid");
```

### Log Import Handling
`import_logfile()`/`slowlog_import()` parse arbitrary uploaded/imported slow-query-log text. Treat log contents as untrusted: never `eval()` or directly execute parsed queries, and use `docs/keywords.txt`-driven tokenizing (`is_reserved_word()`) rather than ad hoc regex that could mis-parse crafted input.

### Input Validation
Use `get_filter_request_var()` / `get_nfilter_request_var()` for request input; never read `$_GET`/`$_POST` directly.

`get_filter_request_var()` (and its `gfrv()` shorthand, where available) called with only the
`$name` argument (no regex/filter as the 2nd/3rd argument) already validates the value as numeric
and returns it as a **string** -- it does not return an int, and it halts execution if the request
value is not numeric. Because of this, do NOT cast its output to `(int)` when the result is only
used for string output (e.g. `print`/`echo`, string concatenation, embedding in HTML/JS); the cast
is redundant. Only cast when the value is genuinely used in an integer/numeric context (e.g.
arithmetic, strict `===` comparisons).

## Database Operations

### Table Creation
All schema management lives in `includes/database.php` (the thold model), not in `setup.php`. `setup.php`'s
install/uninstall/upgrade paths `require_once($config['base_path'] . '/plugins/slowlog/includes/database.php')`
and delegate to the helpers there (`slowlog_setup_table_new()`, `slowlog_upgrade_tables()`,
`slowlog_drop_tables()`). Use `slowlog_setup_table_new()` to build a Cacti table-definition array
(`$data['columns']`, `$data['primary']`, `$data['keys']`, `$data['unique_keys']`, `$data['type']`,
`$data['row_format']`, `$data['comment']`) and pass it to `api_plugin_db_table_create('slowlog', $table, $data)`.
Never write raw `CREATE TABLE` SQL - `api_plugin_db_table_create()` is a no-op when the table already exists,
so it is safe to call on every install/upgrade.

### Upgrade Handling
`slowlog_check_upgrade()` (`setup.php`) version-gates against the stored `plugin_config` row and, on a version
change, updates the FULL `plugin_config` row (`version`, `name`, `author`, `webpage`) - not just the version -
then delegates the schema refresh to `slowlog_upgrade_tables()` (`includes/database.php`). That helper re-calls
`slowlog_setup_table_new()` (a safe no-op for already-applied changes) and, for a table that already existed,
refreshes its schema in place via `db_update_table('plugin_slowlog_details', slowlog_details_table_data())` -
diffing the live schema against the same definition used to create it and issuing one combined `ALTER TABLE`.
Prefer this create-then-`db_update_table()` refresh for plugin tables over piecemeal
`api_plugin_db_add_column()`/raw `ALTER`; `db_update_table()`'s existing-primary-key diff path calls
`array_diff()` on `$data['primary']`, so a primary key must be declared as an array (e.g. `['logentry']`) even
for a single column.

## Internationalization

ALL user-facing strings MUST use `__()` with the `'slowlog'` text domain.

## Plugin Architecture

### Plugin Hooks
Register all plugin hooks in `plugin_slowlog_install()` (`setup.php`):

```php
api_plugin_register_hook('slowlog', 'config_arrays',         'slowlog_config_arrays',        'setup.php');
api_plugin_register_hook('slowlog', 'draw_navigation_text',  'slowlog_draw_navigation_text', 'setup.php');
api_plugin_register_hook('slowlog', 'config_settings',       'slowlog_config_settings',      'setup.php');
api_plugin_register_hook('slowlog', 'top_header_tabs',       'slowlog_show_tab',             'setup.php');
api_plugin_register_hook('slowlog', 'top_graph_header_tabs', 'slowlog_show_tab',             'setup.php');

api_plugin_register_realm('slowlog', 'slowlog.php', 'Plugin -> MySQL Slow Log Viewer', 1);
```

## Best Practices

1. Never execute or `eval()` any content parsed out of an imported slow query log.
2. Use the `api_slowlog_*` functions for save/remove rather than inlining SQL in UI pages.
3. Wrap all user-facing strings with `__('text', 'slowlog')`.

## Static Analysis Tooling (PHPStan / PHP-CS-Fixer)

This plugin has no per-repo `composer.json`, `phpstan.neon`, `phpstan-stubs.php`, or
`.php-cs-fixer.php`, and none should be added/committed. When asked to run a PHPStan/
PHP-CS-Fixer pass (level 8 typing, style fixes, etc.), set up composer + phpstan/
php-cs-fixer + a stub file for unresolvable Cacti core symbols as **scratch tooling only**
(e.g. outside the repo, or in files deleted before the final commit), adapted from Cacti
core's own `.phpstan.neon`/`.php-cs-fixer.php` baseline. Only commit the resulting source
changes (type annotations, genuine bug fixes, formatting) to the plugin's actual PHP
files - never the tooling config/stub/lockfiles themselves. This applies to every
`plugin_*` repo, not just this one.

## Common Pitfalls to Avoid

```php
// WRONG - concatenating a parsed query fragment into a live SQL statement
db_execute("EXPLAIN " . $parsed_query);

// CORRECT - store/display parsed text only; never re-execute untrusted log content
$stored_query = db_qstr($parsed_query);
```

## Version Control

Document all changes in `CHANGELOG.md`; use descriptive commit messages referencing issue/PR numbers when applicable.

## CI & Dependency Baselines

- Do not commit a `composer.json` or `composer.lock` in this plugin's own repo root — the shared CI workflow installs Pest/dev dependencies into Cacti's own Composer-managed vendor tree (checked out alongside the plugin). Use Cacti's `composer.json`, not a plugin-local one.
- For local PHPStan and PHP-CS-Fixer checks, use Cacti core's configuration and target this plugin's directory. Keep the configuration files in the core checkout.
- Prefer Cacti's `cacti_count()`/`cacti_sizeof()` wrappers over the raw `count()`/`sizeof()` builtins in new or edited code.

## Internationalization (i18n)

- Translatable strings are managed with GNU gettext via `locales/build_gettext.sh`. `locales/po/cacti.pot` is the source template; Weblate owns syncing the per-language `.po`/`.mo` files from it.
- **Never commit the per-language `.po` or compiled `.mo` files** (`locales/po/*.po`, `locales/LC_MESSAGES/*.mo`) in a plugin PR. Weblate is the sole owner of those catalogs, and regenerating them here produces spurious diffs and merge conflicts. `locales/po/cacti.pot` is the ONLY translation artifact a PR may add or modify.
- When a pull request adds or changes a string wrapped in `__()`/`__n()`/`__esc()`/`__x()`/`__xn()`/`__gettext()`, run `locales/build_gettext.sh` before pushing and stage `locales/po/cacti.pot` only. `build_gettext.sh` also rewrites the `.po`/`.mo` files as a side effect; revert those before committing (`git checkout -- locales/po/*.po locales/LC_MESSAGES`), or run only the `xgettext` step that targets `cacti.pot`.

## References

- [Cacti main repo](https://github.com/Cacti/cacti/tree/1.2.x)
- [Cacti Documentation](https://www.github.com/Cacti/documentation)
- `README.md` for feature descriptions

## Security & Quality Conventions

These conventions apply across the Cacti plugin fleet and should be followed whenever touching
existing code or adding new code, not just in dedicated cleanup passes:

- **No hardcoded third-party hosts.** Never hardcode a third-party IP address, hostname, or URL
  in plugin code (even for tooling/download helpers). Expose it as a plugin setting instead, with
  secure-by-default values (e.g. an SSL-verification setting that defaults to verify-on).
- **Prepared statements over `db_qstr()`.** Build dynamic `WHERE` clauses using the
  `$sql_where`/`$sql_params` prepared-statement pattern, not string concatenation via `db_qstr()`.
- **Use `html_escape_request_var()`.** Prefer it over the `html_escape(get_request_var(...))` call
  chain.
- **Harden `unserialize()`.** Always pass `['allow_classes' => false]` as the second argument.
- **i18n text domain.** Every `__()`/`__esc()` call must include this plugin's text domain as the
  final argument, except when deliberately comparing against a literal, untranslated Cacti-core
  label.
- **File inclusion uses `require`/`require_once`.** Always use `require`/`require_once` (never
  `include`/`include_once`) so a missing dependency fails fast and loudly. Keep library/helper files
  (e.g. `functions.php`, `includes/database.php`) under `includes/` and reference them from
  that path; entry points (`slowlog.php`, `import_log.php`, `setup.php`) stay in the plugin root.
- **Plugin schema management.** Keep every schema function (table definitions, create, upgrade,
  drop) in `includes/database.php` (the thold model), included from `setup.php`'s install/upgrade
  paths. New installs create tables with `api_plugin_db_table_create()`; upgrades refresh an existing
  plugin table in place with `db_update_table($table, $data)` from the SAME definition (falling back
  to `api_plugin_db_table_create()` only when the table doesn't exist yet). Prefer this over
  `api_plugin_db_add_column()`/`api_plugin_db_drop_*`/raw `ALTER` for plugin-owned tables. Both
  `api_plugin_db_table_create()` and `db_update_table()` are idempotent, so they can run
  unconditionally from both the install AND upgrade paths.
- **Plugin upgrade bookkeeping.** On a version change, update the FULL `plugin_config` row
  (`version`, `name`, `author`, `webpage`) from the INFO file, not just the version column.
- **PHPDoc shape.** Every function gets a PHPDoc block: a one-line description, a blank comment
  line, `@param` lines, a blank comment line, then `@return`. Infer parameter/return types from
  actual usage; don't change the function's real type-hints in the same pass (let static analysis
  flag mismatches separately). Skip vendored third-party library files.

## File manifest & upgrade pruning

The plugin ships a root `manifest.json` with three arrays: `tombstones` (files/directories older versions shipped that have since moved or been removed), `expected` (the top-level files and directories that ship today, directories written with a trailing `/`), and `whitelist` (paths holding user data that must never be touched). Keep `expected` current: CI runs `tests/bin/validate-manifest.php`, which fails on any drift between `expected` and the real top-level tree (it ignores `tests/`, `phpunit.xml`, `.git*`, `.md*`, and whitelisted paths). Custom customer CSS/theme files belong in `expected`, and stylesheets live in `css/` (not `themes/`). On upgrade, `slowlog_prune_files()` deletes the tombstoned paths, the dev-only `tests/` tree, and the `phpunit.xml` test config, leaves `whitelist`, `.git*`, and `.md*` alone, and logs (without removing) any top-level entry the manifest does not account for. As a safety measure it refuses any tombstone that resolves outside the plugin directory (a tampered manifest.json) and logs a warning for any file or directory it cannot remove. When you move or delete a shipped file, add its old path to `tombstones` and update `expected` in the same change.
