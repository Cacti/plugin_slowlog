## ChangeLog

--- 3.0.2 ---

* issue#97: Keep the logged date of queries with a time limit. Storing the timeout replaced the date with the import time, so those queries were missing from the Details view. Logs imported earlier need a new import
* issue#97: Store query and lock times with microseconds instead of whole seconds, and show them that way. Existing rows are kept; logs imported earlier need a new import to get the fractions
* issue#97: Leave the MariaDB query plan header lines out of the stored query text

--- 3.0.1 ---

* security#88: Create the staged upload with a random name and readable only by the web server user

* issue#94: Include PHP files under includes/ in Pest coverage and isolate the upgrade fixtures for parallel test runs

--- 3.0 ---

* security: Escape the category shown as the By Method/By Table chart tooltip title. ApexCharts writes that title as HTML, and table names come from imported queries, so a backtick-quoted name containing markup ran script for any viewer who hovered over its bar
* security: Stop echoing the unvalidated `tab` request value into the Details view script
* security: HTML-escape the import status and the import, start and end times in the log list
* security: Add a management realm, "Plugin -> MySQL Slow Log Management". Importing, uploading and deleting logs now need it in addition to the viewing realm; a user who holds only the viewing realm can read the list, details, query and chart pages. The import form, an upload and a delete are refused for such a user and the list no longer shows the Import link, the checkboxes or the actions menu
* security: Cast the numeric fields parsed from a slow log header (`Query_time`, `Lock_time`, `Rows_*`, `Bytes_sent`, `Thread_id`) to plain numbers before they are placed in the bulk `plugin_slowlog_details` INSERT; a non-numeric value is stored as 0
* security: Escape the table name used as the option value in the Details view's table filter; names are parsed from imported queries and can contain markup characters
* security: Move the slow-query views' inline event handlers to CSP-safe bindings so the pages no longer trip Cacti's Content-Security-Policy script-src-attr directive: the charts/summary/details filter selects, Go/Clear buttons, time-shift icons and per-field clear glyph are bound in each view's ready block, and the confirmation Cancel button uses the `cactiReturnTo` class
* security: Add a version-safe CSP nonce (`plugin_slowlog_csp_nonce()`) to every inline `<script>` tag so pages stay compatible with Cacti's Content-Security-Policy nonce enforcement, while falling back cleanly on older Cacti releases that lack the `CactiSecureHeaders` class
* security: Chart titles (built from the user-supplied import description) are now emitted via json_encode() with JSON_HEX_* flags instead of raw string concatenation into the inline chart-rendering <script> block, preventing a crafted description from breaking out of the JS string/script context
* security: Parameterize the bulk `plugin_slowlog_details_methods`/OTHER TABLES inserts instead of interpolating logid/logentry/methodid into raw SQL
* security: Fix reflected XSS and unvalidated bulk-action risk in the Slowlog list's bulk-actions form (form_actions()) - the confirmation dialog indexed its actions menu and echoed the drp_action value back into a hidden field directly from raw, unescaped $_POST data with no validation against the known action set; now uses get_nfilter_request_var(), validates against the known action ids before use, and html-escapes the echoed value
* issue: Make the Details view time shift arrows work. They called the graph page handlers, which this page does not set up, so a click did nothing; they now move the From and To dates by the selected shift interval and stay on the Details view
* issue: Read the import and entry ids in the tab links, and the fields of the legacy save handler, through Cacti's request helpers instead of `$_REQUEST`, `$_POST` and `$_GET`. An id that is not a number now stops the request with a validation error instead of being copied into the tab links or the redirect
* issue: The upgrade to 3.0 registers the management realm and grants it to every user and every group that holds the viewing realm, once, so nobody loses import or delete when upgrading. A later narrowing by an administrator is not undone, because the grant runs only on the way up from an older version
* issue: Raise the PHP execution time and memory limits only for the import form, an upload and a delete, instead of for every request to the page. Viewing a log now runs with the limits the web server is configured with; the page size is already bounded
* issue: Return import and reprocessing outcomes to CLI callers, preserve failed source files, and stop post-processing after database failures
* issue: Store the time of each slow log entry through `FROM_UNIXTIME()` instead of formatting it with PHP's `date()`. The epoch from a `SET timestamp=` line is an absolute instant, and PHP's time zone can differ from the database session's, which shifted every stored time by the difference. A MySQL 8 ISO `# Time:` (with `Z` or an offset) is now read with its zone, and a MariaDB `# Time:` with a one digit hour no longer loses its time of day
* issue: Make the No and Return controls on the delete confirmation page plain buttons. They were submit buttons that posted the same selected_items field as Yes, so clicking No deleted the selected logs
* issue: Match the slow log header lines (`# Time:`, `# User@Host:`, `SET timestamp=` and the other `#` lines) only at the start of a line. A query containing `SET timestamp=` was read as a header and dropped from the import
* issue: Parse the `# User@Host:` header with a pattern instead of splitting on every colon. The MySQL `Id:` suffix was stored as part of the client address (and IPv6 addresses were lost), which could also overflow the address column
* issue: Detect tables from the original query text rather than the whitespace-collapsed copy. A trailing `--` or `#` comment on one line masked the rest of the collapsed statement, so tables after it were missing from the By Table views
* issue: Truncate imported queries on a character boundary and ignore a Max Query Length of zero or less. Cutting a multibyte character in half made the batch INSERT fail, and a length of 0 stored every query as empty
* issue: Stop an import and mark it failed (status 3, "Import Failed - Row Insert Error") when a batch of detail rows cannot be inserted. The failed INSERT result was ignored, so the import finished as complete with those rows missing
* issue: Split the Tables of Interest list on any whitespace (spaces, tabs, line breaks). A list pasted with one table per line never matched, and repeated spaces produced empty table names
* issue: Quote database names in the `SHOW TABLES FROM` used to build the Cacti table list; a database such as `my-db` was a syntax error and its tables were dropped from the list
* issue: Widen columns that were too narrow for real slow log data - `user` (128), `schema` (64) and `ip_address` (45) on `plugin_slowlog_details`, table names (64) on the table association, dictionary and stats tables, and `import_text_status` (128). A value that did not fit was silently truncated (merging distinct users or tables), or failed the INSERT where the session is in strict SQL mode. Existing installs are altered once when upgrading to 3.0
* issue: Record the new plugin version in `plugin_config` only after the schema upgrade succeeds. The version was written first, so a failed ALTER was never retried
* issue: Show the Slowlog tab using `is_realm_allowed()` instead of reading `user_auth_realm`, so users who get the realm through a group see it, and stop caching the answer in the session so a changed grant applies without a new login
* issue: Bound the rows per page (1 to 1000) and the page number in the Details view before building its LIMIT. A request with a very large page size loaded every matching row, including the query text, into memory, and a negative value produced a SQL error
* issue: Report the exact minimum and maximum in the cached box-whisker stats. Once a method or table had more than 20000 entries the values were sampled, and Include Max showed the largest sampled value rather than the real maximum
* issue: URL-encode the search, method, table, user, host, date and chart scope values the filter forms add to the request. A value containing `&`, `#` or `+` truncated or changed the filter
* issue: Distinguish a read error from end-of-file when streaming the import - `fgets()` returns `false` for both, so a mid-file I/O error was being treated as a clean EOF and the partial import was finalized (and post-processed) as successful. `import_logfile()` now checks `feof()` before closing the handle and fails the import (status 3, "Read Error - Import Aborted, Log May Be Truncated") instead of ingesting a truncated log
* issue: Migrate an existing `plugin_slowlog_details_methods` table in place during upgrade - `api_plugin_db_table_create()` never retrofits a table that already exists, so on an existing install the de-normalization above would otherwise leave the old `methodid` column (and no `method` column), breaking every import/detail/stat/chart query with an unknown-column error. `slowlog_check_upgrade()` now runs an idempotent `slowlog_migrate_details_methods_to_method()` that adds the `method` column, backfills the names from the `plugin_slowlog_methods` dictionary, then swaps the primary key to `(logid, logentry, method)` and drops `methodid`. It runs on every page (self-gating on the `methodid` column) because this schema change ships without a version bump, so the version-drift upgrade branch would never fire for it
* issue: Fix the By Method/By Table charts and the import upload donut still rendering a white plot surface under dark themes (e.g. deepness) - `slowlog_apex_theme()` skinned the text (`foreColor`), gridlines, and donut track from the active theme's rrdtheme but never set the ApexCharts `chart.background`, so ApexCharts painted its default white background over the dark theme regardless of `theme.mode`. The helper now also resolves the theme's own panel background (rrdtheme `back`, falling back to the plotting `canvas`, then white) and it is applied as `chart.background` on the bar, box, and donut charts
* issue: Fix the By Method/By Table chart scope filter rendering two overlapping widgets (a select2 multi-select and the jQuery multiselect) with an overlapping search box - `slowlog_charts_filter()` unconditionally applied `.multiselect()` to `#chart_scope` while Cacti core independently turned the same plain `<select>` into a select2. The control now carries the `select2-multi-count` class and prefers select2 when it is loaded (binding `select2:close` to re-apply the filter), only falling back to the jquery-multiselect widget when select2 is unavailable; its empty-selection state preserves the original `Select Method`/`Select Table` prompt rather than an inaccurate `All Selected`
* issue: Fix a fatal error ("array_diff(): Argument #1 ($array) must be of type array, string given") thrown by db_update_table() on every page load once plugin_slowlog_details already exists - its primary key was declared as a bare string ('logentry'), but db_update_table()'s existing-primary-key diff path passes it straight to array_diff() without normalizing it to an array first. Declaring it as array('logentry') fixes the crash and matches how every other multi-column primary key in this plugin is already declared.
* issue: The Select Method/Select Table dropdowns listed every method in the global dictionary (or unconditionally appended the OTHER TABLES bucket), regardless of whether this specific log had any matching data - now scoped to plugin_slowlog_stats for this logid, so only methods/tables the log actually has cached results for are selectable
* issue: A raw-totals or box-whisker chart with zero matched rows for a given method/table rendered an empty, misleading chart shell - now skipped entirely when there's nothing to chart
* issue: A rejected file upload (exceeds upload_max_filesize/post_max_size, an interrupted transfer, a server-side write failure, etc.) silently redirected back to the import form with no indication anything went wrong - now raises a specific error-level message for every non-empty-selection upload failure
* issue: The By Method/By Table chart scope multiselect's selection wasn't taking effect - chart_scope's FILTER_CALLBACK/sanitize_search_string validation stripped the commas out of the submitted comma-delimited list, collapsing any multi-selection into one unsplittable value. Switched to FILTER_DEFAULT with its own post-validation against the actual method/table allow-list for that log
* issue: api_slowlog_remove() (deleting an imported log) now also clears its plugin_slowlog_stats rows, so removing a log no longer leaves orphaned stats-cache entries behind; also moved into slowlog_functions.php alongside the other per-logid cleanup logic so it's covered by tests/Unit/SlowlogRemoveTest.php
* issue: The stats-cache collectors now page on a unique surrogate key (plugin_slowlog_details_methods.id / plugin_slowlog_details_tables.tableid) instead of the non-unique logentry column - a batch boundary landing inside a group of same-logentry method/table matches previously caused the remaining rows in that group to be silently skipped
* issue: Store the CREATES/CREATE TEMPS method-dictionary fragments lowercase (matching is case-insensitive) so the literal string "CREATE TABLE" doesn't appear in setup.php next to actual DDL usage
* issue: `form_actions()`'s "you must select at least one record" check tested `isset($slowlog_array)` instead of whether it was empty - since `$slowlog_array` is always initialized to `array()` earlier in the function, that check could never actually trigger; now correctly checks for an empty selection
* issue: `slowlog_save_button()` left `$sname`/`$salt` undefined when called with a `$force_type` other than `'save'`/`'create'`/`'import'`, instead of falling back to a sane default like the rest of the function does
* issue: `import_post_process()`'s per-line MariaDB/MySQL slow-log field parser (`$data[2]`/`$data[4]`/etc. after `preg_split()`) and `$entries = file($logfile)` no longer risk operating on a `false` result if the (practically never seen) parse/read failure case is ever hit
* issue: `slowlog_version()`/`plugin_slowlog_version()` no longer fatal if the plugin's `INFO` file is unreadable/malformed - `parse_ini_file()` failure now degrades to an empty info array instead of accessing an offset on `false`
* issue: `setup.php`'s reserved-word seeding no longer risks iterating a `false` result if `file(keywords.txt)` ever fails to read
* issue: `form_actions()`'s bulk-delete handler no longer risks calling `count()`/array-offset access on a `false` result if `sanitize_unserialize_selected_items()` is given a tampered/non-array `selected_items` value
* issue: Recognize CREATE TABLE (including its LIKE source table), DROP TABLE, ALTER TABLE, and ANALYZE/OPTIMIZE/CHECK/REPAIR TABLE in the tokenizer - these administrative statements previously produced no table association at all
* issue: Rewrite the query tokenizer (get_table_associations()) as a regex/scanner-based parser - fixes dropped JOIN targets, dropped comma-separated FROM list members, and subqueries in WHERE/SET clauses not being followed
* issue: "Use this Cacti Database" table detection now runs the tokenizer so tables outside the local Cacti schema are actually discovered and can be grouped as OTHER TABLES, instead of only ever scanning for tables already known to be in the Cacti schema
* issue: Bump the plugin version so `slowlog_check_upgrade()` actually re-runs schema sync for existing 2.1 installs instead of silently skipping it forever
* issue: Classify method associations in bounded chunks instead of loading an entire log's query text into memory at once
* issue: `get_table_associations()`'s FROM/JOIN scanner and the MAX_EXECUTION_TIME/MAX_STATEMENT_TIME timeout regexes now ignore string literals and comments, instead of mistaking SQL-looking text inside either one for a real table reference or timeout hint
* issue: 'reference' mode table classification no longer overwrites the shared `plugin_slowlog_table_names.is_cacti_table` flag with a per-import reference list - it's compared per-log instead, so one reference import can no longer corrupt OTHER TABLES classification for another log that shares a table name
* issue: Add a `--table-names` CLI option and forward the table list to the background post-processing worker, so `--table-mode=reference`/list-mode imports no longer silently lose their reference list via `--logfile` or batch/background processing
* feature: Add the missing language catalogs so the plugin ships a catalog for each of the 42 locales Cacti supports
* feature: Add composite (logid, metric) indexes on plugin_slowlog_details for query_time, lock_time, rows_sent, rows_examined, rows_affected, and bytes_sent, so sorting the details list by any of these columns can use an index instead of a filesort - a standalone index on the metric alone wouldn't help, since every details query also filters on logid
* feature: Move the chart filter bar's 'Top' selectmenu to immediately follow the Select Method/Select Table multiselect, ahead of the Include Max checkbox
* feature: Rename the box-whisker chart's 'Hide Max (use p95 instead)' checkbox to 'Include Max', and default it unchecked - the box's top value now shows p95 (not the true, often outlier-skewed max) unless explicitly requested
* feature: Add a persisted 'Top' selectmenu (2/10/15/20/25/30) to the By Method/By Table chart filter bar controlling how many categories are charted when no explicit scope is selected; previously hardcoded to 10 for tables only, now applies to both charts
* feature: The Table Name, Method, User, and Host columns on the details list are now clickable, setting that value as a filter; each active filter shows a trash-can icon next to its label in the filter bar to clear just that one filter
* feature: Clicking a bar on the By Method/By Table raw-totals charts now opens the details page filtered to that method/table (and resets any other active detail filters)
* feature: The By Method/By Table chart scope select is now a searchable jQuery multiselect (matching the widget used elsewhere in Cacti core) instead of a plain multi-select list box
* feature: Add `plugin_slowlog_stats` cache table storing per-method/per-table box-whisker statistics (min/p25/median/p75/p95/max) and totals for query_time, rows_sent, rows_examined, rows_affected, and bytes_sent, computed once during import/reprocess instead of aggregated live on each chart view
* feature: Add box-whisker (rate distribution) charts alongside the existing raw-totals charts on the By Method/By Table pages
* feature: The By Method/By Table raw-totals charts now read from the `plugin_slowlog_stats` cache instead of live-aggregating `plugin_slowlog_details` on every view, matching the box-whisker chart; falls back to the old live aggregation for logs imported before the cache existed, so upgrading doesn't blank their charts
* feature: The Import Logfile page now shows the current max_execution_time/memory_limit alongside the existing upload_max_filesize/post_max_size, and a WARNING banner listing anything in the current server configuration likely to cause a large import to fail (non-unlimited execution time/memory, post_max_size smaller than upload_max_filesize, or a very small upload_max_filesize)
* feature: The import form now shows a live upload progress indicator (an ApexCharts donut with the percentage in its center, alongside Pace.js's existing top-of-page bar), driven by the browser's native xhr.upload.progress event - no php.ini session.upload_progress setting or web server buffering configuration required
* feature: Add FORCE INDEX to the method dictionary so queries using an index hint can be filtered/found in the Methods view
* feature: Add ALTERS, DROPS, ANALYZES, and OPTIMIZES to the method dictionary
* feature: Add CREATES and CREATE TEMPS to the method dictionary, distinguishing permanent from temporary CREATE TABLE statements
* feature: Add `timeout` column to `plugin_slowlog_details` and new `plugin_slowlog_table_names` dictionary table tracking whether each table seen in an import is a known Cacti table
* feature: Add MAX_EXECUTION_TIME, MAX_STATEMENT_TIME, UNION ALLS, INFILES, GROUP BY, COUNTS, SHOWS, and OTHER TABLES to the method dictionary
* feature: Replace the "Use this Cacti Database" import checkbox with a 3-option table-detection dropdown (detect all tables [default], use this Cacti Database, or compare against a reference list), grouping non-matching tables under the new OTHER TABLES method
* perf: Bound retained statistics samples across groups and process one scope at a time; retain exact counts, totals, minima and maxima
* perf: Read the detail rows in 2000-row chunks (only logentry, query and oquery) when associating tables with queries, instead of loading every column of every row of the log at once
* perf: Stream the slow query log a line at a time during import (`fgets()`) instead of slurping the whole file into memory with `file()`, so importing a multi-gigabyte slow query log no longer costs many times its own size in PHP array overhead - the detail rows were already flushed to the database in `SLOWLOG_IMPORT_BATCH_SIZE` batches as parsing proceeds
* perf: Drop the `SELECT DISTINCT sld.*` from the details list query - the association tables' composite primary keys already make every `plugin_slowlog_details` x method x table join row unique, so the DISTINCT never removed a row and only forced a filesort/hash over the `mediumtext` query columns on every page of the Details view
* refactor: Require PHP 8.2 or later and use PHP 8.2 idioms (match, str_starts_with()/str_contains(), short array syntax, typed parameters and returns)
* refactor: Separate streaming log parsing, bounded detail writes, SQL table extraction, statistics, and page queries while preserving the existing public helper functions
* refactor: Remove the write-only `plugin_slowlog_tables` table - it was inserted into during import and deleted on remove/reprocess but never read (the details list, charts, and filters all use `plugin_slowlog_details_tables`); it is no longer created, and the uninstall drop is kept so existing installs clean it up
* refactor: De-normalize the per-query method classification - `plugin_slowlog_details_methods` now stores the method name directly in a `method` varchar column instead of a `methodid` foreign key into `plugin_slowlog_methods`, and the classifier fragment dictionary moved into a PHP constant (`SLOWLOG_METHOD_FRAGMENTS`). The stats, By Method chart, details list, method filter dropdown, and chart-scope queries no longer join `plugin_slowlog_methods`, removing a join from every one of those read paths. The now-unused `plugin_slowlog_methods` dictionary table is left in place (a clean install drops it)
* refactor: Move the slowlog_functions.php library file into includes/ and switch every file inclusion from include/include_once to require/require_once for fail-fast consistency (references updated across setup.php, slowlog.php, import_log.php, and the test suite)
* refactor: Rename includes/slowlog_functions.php to includes/functions.php to match the Cacti plugin naming convention; every require/loadPluginSource reference and the Pest coverage source list were updated, and a manifest.json tombstone (includes/slowlog_functions.php) prunes the old filename from existing installs on upgrade
* refactor: Move all schema management (table definitions, create, upgrade, and drop helpers) into includes/database.php (the thold model) with the Cacti copyright header; setup.php's install/uninstall/upgrade paths now require that file and delegate to it, keeping the api_plugin_db_table_create() create path and the db_update_table() upgrade refresh unchanged
* refactor: Move the chart-data functions (slowlog_chart_measures/slowlog_get_chart_object/slowlog_get_stats_chart_object) from slowlog.php into slowlog_functions.php - slowlog.php's top-level request dispatch code makes it unsafe to load in isolation, so those functions previously had zero executable test coverage; they're now covered by tests/Unit/ChartDataTest.php
* refactor: Add PHPDoc/native return and parameter type declarations to every function in the plugin, verified against a PHPStan level 8 analysis run (0 errors, no baseline/ignores) using Cacti core's own PHPStan/PHP-CS-Fixer baseline config - analysis tooling was run locally only and is not part of this repo
* refactor: Replace raw `CREATE TABLE` statements in `setup.php` with `api_plugin_db_table_create()`/`api_plugin_db_add_column()`, and re-run schema sync during upgrade instead of only on install
* dev: Batch permission changes in plugin CI and fail the log check when the Cacti log is missing or unreadable. Remove unsupported Composer quality steps from the Cacti 1.2.x fixture
* dev: Add PHP 8.5 to the CI matrix and run PHP 8.6 from stable setup-php as a required job
* dev: Refresh the README for release/source compatibility, installation guidance and source-checked behavior, and move the contributor guidance to AGENTS.md
* dev: Replace constructs deprecated in PHP 8.5 in the end-to-end test client (`curl_close()`); the replacements also run on PHP 8.2
* dev: Run the CI poller with the shared runner group so RRD files and structured directories pass permission verification
* dev: Cover the realm checks, the grant on upgrade (once, and not undone) with unit and end-to-end tests
* dev: Cover the request helper use with unit tests, end-to-end requests over HTTP as an administrator and as a user without the management realm, and an import into the real database of a log whose text carries quotes and statement separators
* dev: Add regression coverage for import failures, parser boundaries, page queries and statistics budgets, plus a repeatable isolated profiling driver
* dev: Add end-to-end tests that import a sample slow log through `import_log.php` into an installed Cacti, upgrade an old schema, and walk the delete confirmation over HTTP. They run in the CI integration job (`SLOWLOG_E2E=1`) and are skipped otherwise
* dev: Run the upgrade end-to-end test against a scratch copy of the plugin directory. The upgrade prunes the dev-only files (including tests/) from the plugin directory it runs in, so running it on the real checkout deleted the test tree in CI
* dev: Share the end-to-end test helpers and the bulk INSERT lookup between tests instead of repeating them
* dev: Extend the end-to-end tests to cover the changes against an installed Cacti and a real database: imports of MySQL 8, MariaDB, IPv6, multi-line, boundary-width, multibyte, empty, truncated and 2,100-entry logs, a failing insert, every table mode, the upload page, the details list with every sort, filter, page size and page number, the charts, the delete confirmation, access by user, group and no realm, and the upgrade of an older schema
* dev: Enforce patch coverage of changed lines in CI and remove the inert COMPOSER_ROOT_VERSION env from the Pest step
* dev: Pin the CI database image and shared test dependencies, disable persisted checkout credentials, and limit workflow permissions and runtime
* dev: Harmonize CI workflow, issue/PR templates, and PHP-compatibility test structure with the shared Cacti plugin baseline

--- 2.1 ---

* security: Migrate remaining slowlog SQL helpers (setup, upgrade, and post-processing queries) to prepared statements
* feature: Adopt a Pest-based test suite and Cacti CI workflow, replacing the standalone test scripts
* security: Fix potential security exposure with unserialize() function
* issue#2: Warnings issue when attempting to import a Slowlog from the CLI
* issue: Add index to the main table to improve performance
* feature: Allow summarizing the Details page by method and by table
* feature: Add Time-span selector to details page
* feature: Switch from Billboard.js to ApexCharts due to lack of feature support in Billboard.js
* feature: Upgrade ApexCharts to v3.50.0
* feature: Switch to the Aria engine for performance
* feature: Update the keywords.txt file for latest MySQL keywords

--- 2.0 ---

* feature: Compatibility with Cacti 1.2.x
* feature: Faster slowlog post-processing
* feature: Move from flash charts to Billboard.js

--- 1.3 ---

* feature: Allow the use of the local Cacti Database as Prototype

--- 1.2 ---

* bug: Pagination and 'clear' filters not working as expected when filter dropdowns change
* bug: Pasting lists from Linux does not show tables on the table side

--- 1.0 ---

* Initial release

-----------------------------------------------
Copyright (c) 2004-2026 - The Cacti Group, Inc.
