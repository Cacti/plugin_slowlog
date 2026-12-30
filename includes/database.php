<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDTool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/**
 * Aria isn't available on plain MySQL (it's a MariaDB-only storage engine), so
 * default to Aria everywhere and only fall back to InnoDB when the connected
 * server is detected as real MySQL rather than MariaDB.
 *
 * Determines the appropriate storage engine to use for this plugin's
 * high-write detail/summary tables. Called from
 * slowlog_details_table_data() and slowlog_setup_table_new() when
 * defining those tables.
 *
 * @return string 'InnoDB' when connected to real MySQL, otherwise
 *                'Aria'.
 */
function slowlog_get_storage_engine(): string {
	$version = db_get_global_variable('version');

	if ($version !== false && stripos($version, 'MariaDB') === false) {
		return 'InnoDB';
	}

	return 'Aria';
}

/**
 * The plugin_slowlog_details schema, shared by the create path
 * (api_plugin_db_table_create() in slowlog_setup_table_new()) and the
 * upgrade path (db_update_table() in slowlog_upgrade_tables()), so both stay
 * in sync from a single definition.
 *
 * Builds the plugin_slowlog_details table definition (one row per
 * imported slow-query log entry, with per-metric composite indexes for
 * efficient sorted/filtered listing). Called from
 * slowlog_setup_table_new() to create the table, and from
 * slowlog_upgrade_tables() to migrate an existing table to the current
 * schema.
 *
 * @return array<string, mixed> The table definition array consumed by
 *                              api_plugin_db_table_create()/
 *                              db_update_table().
 */
function slowlog_details_table_data(): array {
	$data              = [];
	$data['columns'][] = ['name' => 'logentry', 'type' => 'bigint(20)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'logid', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false];
	$data['columns'][] = ['name' => 'date', 'type' => 'timestamp', 'NULL' => false, 'default' => 'CURRENT_TIMESTAMP'];
	$data['columns'][] = ['name' => 'user', 'type' => 'varchar(128)', 'NULL' => false];
	$data['columns'][] = ['name' => 'host', 'type' => 'varchar(255)', 'NULL' => false];
	$data['columns'][] = ['name' => 'ip_address', 'type' => 'varchar(45)', 'NULL' => false];
	// logged with microseconds; 16,6 also holds every value of the former int(10) columns
	$data['columns'][] = ['name' => 'query_time', 'type' => 'decimal(16,6)', 'NULL' => false];
	$data['columns'][] = ['name' => 'lock_time', 'type' => 'decimal(16,6)', 'NULL' => false];
	$data['columns'][] = ['name' => 'thread_id', 'type' => 'bigint(20)', 'unsigned' => true, 'NULL' => false, 'default' => 0];
	$data['columns'][] = ['name' => 'schema', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'qc_hit', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => 0];
	$data['columns'][] = ['name' => 'rows_sent', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false];
	$data['columns'][] = ['name' => 'rows_examined', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false];
	$data['columns'][] = ['name' => 'rows_affected', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => 0];
	$data['columns'][] = ['name' => 'bytes_sent', 'type' => 'bigint(20)', 'unsigned' => true, 'NULL' => false, 'default' => 0];
	$data['columns'][] = ['name' => 'oquery', 'type' => 'mediumtext', 'NULL' => false];
	$data['columns'][] = ['name' => 'query', 'type' => 'mediumtext', 'NULL' => false];
	$data['columns'][] = ['name' => 'timeout', 'type' => 'double', 'NULL' => false, 'default' => 0, 'comment' => 'The timeout value detected in the query, if any'];
	// db_update_table()'s existing-primary-key diff path (lib/database.php) calls
	// array_diff($data['primary'], ...) directly without normalizing a string to an array
	// first, unlike db_table_create() - so this must be an array even for a single column.
	$data['primary']    = ['logentry'];
	$data['keys'][]     = ['name' => 'logid', 'columns' => ['logid']];
	$data['keys'][]     = ['name' => 'user', 'columns' => ['user']];
	$data['keys'][]     = ['name' => 'host', 'columns' => ['host']];
	// Sorting the details list by one of these metrics always also filters on logid
	// (a specific imported log), so a standalone index on the metric alone wouldn't be
	// usable alongside that filter - prefix each with logid so the sort can be satisfied
	// by the index instead of a filesort.
	$data['keys'][]     = ['name' => 'logid_query_time', 'columns' => ['logid', 'query_time']];
	$data['keys'][]     = ['name' => 'logid_lock_time', 'columns' => ['logid', 'lock_time']];
	$data['keys'][]     = ['name' => 'logid_rows_sent', 'columns' => ['logid', 'rows_sent']];
	$data['keys'][]     = ['name' => 'logid_rows_examined', 'columns' => ['logid', 'rows_examined']];
	$data['keys'][]     = ['name' => 'logid_rows_affected', 'columns' => ['logid', 'rows_affected']];
	$data['keys'][]     = ['name' => 'logid_bytes_sent', 'columns' => ['logid', 'bytes_sent']];
	$engine             = slowlog_get_storage_engine();
	$data['type']       = $engine;
	$data['row_format'] = ($engine === 'Aria') ? 'Page' : 'Dynamic';
	$data['comment']    = 'Provides statistics on your slow query log';

	return $data;
}

/**
 * Returns a copy of a table definition with an array-valued 'primary'
 * flattened to the backtick-joined scalar form api_plugin_db_table_create()
 * expects. Down to this plugin's Cacti 1.2.29 compat floor that API
 * interpolates $data['primary'] straight into PRIMARY KEY (`...`), so an
 * array would render as PRIMARY KEY (`Array`) and fail the create. The array
 * form is kept in the definitions for db_update_table().
 *
 * @param array<string, mixed> $data The table definition (array primary).
 *
 * @return array<string, mixed> The definition with a scalar primary key.
 */
function slowlog_create_definition(array $data): array {
	if (isset($data['primary']) && is_array($data['primary'])) {
		$data['primary'] = implode('`,`', $data['primary']);
	}

	return $data;
}

/**
 * Creates all of this plugin's database tables (log imports, detail
 * rows and their per-method/per-table associations, the method/table-
 * name/reserved-word reference dictionaries, and cached summary
 * statistics), and seeds the method and reserved-word reference tables
 * with their built-in data. Called from plugin_slowlog_install() during
 * plugin installation, and re-run (safely, as a no-op for already-
 * applied changes) from slowlog_upgrade_tables() during upgrades.
 *
 * @return void
 */
function slowlog_setup_table_new(): void {
	$data               = [];
	$data['columns'][]  = ['name' => 'logid', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true, 'comment' => 'The unique id for this log entry'];
	$data['columns'][]  = ['name' => 'description', 'type' => 'varchar(128)', 'NULL' => false, 'default' => '', 'comment' => 'The description for the slow log'];
	$data['columns'][]  = ['name' => 'import_date', 'type' => 'timestamp', 'NULL' => false, 'default' => 'CURRENT_TIMESTAMP', 'comment' => 'The date the log was uploaded'];
	$data['columns'][]  = ['name' => 'import_lines', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => 0, 'comment' => 'The number of lines in the log'];
	$data['columns'][]  = ['name' => 'import_status', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => 0, 'comment' => 'The status of the import process'];
	$data['columns'][]  = ['name' => 'import_text_status', 'type' => 'varchar(128)', 'NULL' => false, 'default' => '', 'comment' => 'The text status of the import process'];
	$data['columns'][]  = ['name' => 'import_tables', 'type' => 'text', 'NULL' => false, 'default' => ''];
	$data['columns'][]  = ['name' => 'start_time', 'type' => 'timestamp', 'NULL' => false, 'default' => '0000-00-00 00:00:00', 'comment' => 'The start time for the log'];
	$data['columns'][]  = ['name' => 'end_time', 'type' => 'timestamp', 'NULL' => false, 'default' => '0000-00-00 00:00:00', 'comment' => 'The end time for the log'];
	$data['primary']    = 'logid';
	$data['type']       = 'InnoDB';
	$data['row_format'] = 'Dynamic';
	$data['comment']    = 'Each Slow Log Can be Tracked';

	api_plugin_db_table_create('slowlog', 'plugin_slowlog', slowlog_create_definition($data));

	api_plugin_db_table_create('slowlog', 'plugin_slowlog_details', slowlog_create_definition(slowlog_details_table_data()));

	// New column since 2.1 - re-issuing this on every upgrade is safe, it's a no-op once applied.
	api_plugin_db_add_column('slowlog', 'plugin_slowlog_details', ['name' => 'timeout', 'type' => 'double', 'NULL' => false, 'default' => 0, 'comment' => 'The timeout value detected in the query, if any', 'after' => 'query']);

	$data               = [];
	$data['columns'][]  = ['name' => 'id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true];
	$data['columns'][]  = ['name' => 'logid', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false];
	$data['columns'][]  = ['name' => 'logentry', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false];
	$data['columns'][]  = ['name' => 'method', 'type' => 'varchar(45)', 'NULL' => false];
	$data['primary']    = ['logid', 'logentry', 'method'];
	$data['keys'][]     = ['name' => 'id', 'columns' => ['id']];
	$engine             = slowlog_get_storage_engine();
	$data['type']       = $engine;
	$data['row_format'] = ($engine === 'Aria') ? 'Page' : 'Dynamic';

	api_plugin_db_table_create('slowlog', 'plugin_slowlog_details_methods', slowlog_create_definition($data));

	$data               = [];
	$data['columns'][]  = ['name' => 'tableid', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true];
	$data['columns'][]  = ['name' => 'logid', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false];
	$data['columns'][]  = ['name' => 'logentry', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false];
	$data['columns'][]  = ['name' => 'table_name', 'type' => 'varchar(64)', 'NULL' => false];
	$data['primary']    = ['logid', 'logentry', 'table_name'];
	$data['keys'][]     = ['name' => 'tableid', 'columns' => ['tableid']];
	$engine             = slowlog_get_storage_engine();
	$data['type']       = $engine;
	$data['row_format'] = ($engine === 'Aria') ? 'Page' : 'Dynamic';

	api_plugin_db_table_create('slowlog', 'plugin_slowlog_details_tables', slowlog_create_definition($data));

	$data              = [];
	$data['columns'][] = ['name' => 'method', 'type' => 'varchar(45)', 'NULL' => false];
	// wide enough for the longest comma-separated seed fragment list below (ANALYZES/OPTIMIZES)
	$data['columns'][]  = ['name' => 'query', 'type' => 'varchar(96)', 'NULL' => false];
	$data['columns'][]  = ['name' => 'methodid', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true];
	$data['primary']    = ['method', 'query'];
	$data['keys'][]     = ['name' => 'methodid', 'columns' => ['methodid']];
	$data['type']       = 'InnoDB';
	$data['row_format'] = 'Dynamic';

	api_plugin_db_table_create('slowlog', 'plugin_slowlog_methods', slowlog_create_definition($data));

	// Existing installs may still have the pre-2.4 varchar(45) width; widen it before
	// inserting the longer ANALYZES/OPTIMIZES/CREATES seed fragments.
	db_execute('ALTER TABLE plugin_slowlog_methods MODIFY COLUMN `query` varchar(96) NOT NULL');

	// Schema groundwork: dictionary of every distinct table name seen across imports, plus
	// whether it's a known Cacti table. Per-logentry table associations are written directly
	// to plugin_slowlog_details_tables by import_post_process(); this table only caches the
	// is_cacti_table lookup so OTHER TABLES classification doesn't re-derive it per logentry
	// (see slowlog_sync_table_dictionary()/slowlog_classify_other_tables()).
	$data                  = [];
	$data['columns'][]     = ['name' => 'tableid', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true];
	$data['columns'][]     = ['name' => 'table_name', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''];
	$data['columns'][]     = ['name' => 'is_cacti_table', 'type' => 'tinyint(1)', 'unsigned' => true, 'NULL' => false, 'default' => 0];
	$data['primary']       = 'tableid';
	$data['unique_keys'][] = ['name' => 'table_name', 'columns' => ['table_name']];
	$data['type']          = 'InnoDB';
	$data['row_format']    = 'Dynamic';
	$data['comment']       = 'Dictionary of table names seen in imported slow query logs';

	api_plugin_db_table_create('slowlog', 'plugin_slowlog_table_names', slowlog_create_definition($data));

	db_execute('INSERT IGNORE INTO `plugin_slowlog_methods` VALUES
		(\'INSERTS\',\'INSERT INTO,INSERT IGNORE INTO\',1),
		(\'REPLACES\',\'REPLACE INTO,REPLACE IGNORE INTO\',2),
		(\'DELETES\',\'DELETE \',3),
		(\'SELECTS\',\'SELECT \',4),
		(\'DISTINCTS\',\'SELECT DISTINCT\',5),
		(\'UNIONS\',\'UNION\',6),
		(\'JOINS\',\'JOIN \',7),
		(\'OTHERS\',\'OTHERS\',8),
		(\'UPDATES\',\'UPDATE \',9),
		(\'RENAMES\', \'RENAME TABLE\', 10),
		(\'FLUSHES\', \'FLUSH TABLE\', 11),
		(\'TRUNCATES\', \'TRUNCATE \', 12),
		(\'LOAD DATA\', \'LOAD DATA INFILE \', 13),
		(\'OUTFILES\', \'INTO OUTFILE \', 14),
		(\'INFILES\', \'INFILE \', 15),
		(\'GROUP BY\', \'GROUP BY \', 16),
		(\'COUNTS\', \'COUNT(\', 17),
		(\'SHOWS\', \'SHOW \', 18),
		(\'UNION ALLS\', \'UNION ALL\', 19),
		(\'MAX_EXECUTION_TIME\', \'MAX_EXECUTION_TIME(\', 20),
		(\'MAX_STATEMENT_TIME\', \'MAX_STATEMENT_TIME\', 21),
		(\'OTHER TABLES\', \'OTHER TABLES\', 22),
		(\'FORCE INDEX\', \'FORCE INDEX\', 23),
		(\'ALTERS\', \'ALTER TABLE\', 24),
		(\'DROPS\', \'DROP TABLE,DROP TEMPORARY TABLE\', 25),
		(\'ANALYZES\', \'ANALYZE TABLE,ANALYZE NO_WRITE_TO_BINLOG TABLE,ANALYZE LOCAL TABLE\', 26),
		(\'OPTIMIZES\', \'OPTIMIZE TABLE,OPTIMIZE NO_WRITE_TO_BINLOG TABLE,OPTIMIZE LOCAL TABLE\', 27),
		(\'CREATES\', \'create table\', 28),
		(\'CREATE TEMPS\', \'create temporary table\', 29)');

	$data               = [];
	$data['columns'][]  = ['name' => 'id', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true];
	$data['columns'][]  = ['name' => 'word', 'type' => 'varchar(30)', 'NULL' => false];
	$data['primary']    = ['id', 'word'];
	$data['type']       = 'InnoDB';
	$data['row_format'] = 'Dynamic';

	api_plugin_db_table_create('slowlog', 'plugin_slowlog_reserved_words', slowlog_create_definition($data));

	// The (id, word) primary key doesn't prevent duplicate words on a re-run, since id is
	// auto-incrementing - only load once, when the table is still empty.
	if (file_exists(__DIR__ . '/../docs/keywords.txt') && !db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_slowlog_reserved_words')) {
		$words = file(__DIR__ . '/../docs/keywords.txt') ?: [];

		if (cacti_sizeof($words)) {
			foreach ($words as $word) {
				db_execute_prepared('INSERT INTO plugin_slowlog_reserved_words
					(word)
					VALUES (?)',
					[trim($word)]);
			}
		}
	}

	$data               = [];
	$data['columns'][]  = ['name' => 'logid', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'comment' => 'The logid this cached summary belongs to'];
	$data['columns'][]  = ['name' => 'scope', 'type' => 'varchar(10)', 'NULL' => false, 'comment' => 'Whether scope_key is a method name (method) or a table name (table)'];
	$data['columns'][]  = ['name' => 'scope_key', 'type' => 'varchar(64)', 'NULL' => false, 'comment' => 'plugin_slowlog_methods.method value, or a table_name (or others)'];
	$data['columns'][]  = ['name' => 'metric', 'type' => 'varchar(20)', 'NULL' => false, 'comment' => 'query_time, rows_sent, rows_examined, rows_affected, or bytes_sent'];
	$data['columns'][]  = ['name' => 'sample_count', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => 0, 'comment' => 'Number of detail rows this summary was computed from'];
	$data['columns'][]  = ['name' => 'total_value', 'type' => 'double', 'NULL' => false, 'default' => 0, 'comment' => 'SUM across all matching rows'];
	$data['columns'][]  = ['name' => 'min_value', 'type' => 'double', 'NULL' => false, 'default' => 0];
	$data['columns'][]  = ['name' => 'p25_value', 'type' => 'double', 'NULL' => false, 'default' => 0];
	$data['columns'][]  = ['name' => 'median_value', 'type' => 'double', 'NULL' => false, 'default' => 0];
	$data['columns'][]  = ['name' => 'p75_value', 'type' => 'double', 'NULL' => false, 'default' => 0];
	$data['columns'][]  = ['name' => 'p95_value', 'type' => 'double', 'NULL' => false, 'default' => 0];
	$data['columns'][]  = ['name' => 'max_value', 'type' => 'double', 'NULL' => false, 'default' => 0];
	$data['primary']    = ['logid', 'scope', 'scope_key', 'metric'];
	$data['keys'][]     = ['name' => 'scope_metric', 'columns' => ['scope', 'metric']];
	$data['type']       = 'InnoDB';
	$data['row_format'] = 'Dynamic';
	$data['comment']    = 'Cached box-whisker (min/p25/median/p75/p95/max) + totals per method/table, per imported log';

	api_plugin_db_table_create('slowlog', 'plugin_slowlog_stats', slowlog_create_definition($data));
}

/**
 * Applies any pending schema changes to this plugin's already-installed
 * tables during an upgrade. Re-runs table creation (safe/no-op for
 * existing tables/columns) and, for a pre-existing plugin_slowlog_details
 * table, diffs and applies any new columns/indexes via db_update_table().
 * A fresh install already receives the current schema from the create
 * path, so the db_update_table() refresh only matters for existing tables.
 * Called from slowlog_check_upgrade().
 *
 * @return bool True when every schema step succeeded, false if one failed.
 */
function slowlog_upgrade_tables(): bool {
	// api_plugin_db_table_create() (used by slowlog_setup_table_new()) only creates a
	// table when it doesn't already exist - it never retrofits schema changes (like these
	// new composite indexes) onto one that does. Detect that case before re-running it.
	$details_table_existed = db_table_exists('plugin_slowlog_details');

	// Re-running the table/column API calls is safe - they're no-ops when already applied.
	slowlog_setup_table_new();

	$success = slowlog_widen_columns();

	if ($details_table_existed && !slowlog_keep_entry_dates()) {
		$success = false;
	}

	// For a pre-existing plugin_slowlog_details table, db_update_table() diffs the current
	// schema against this definition and issues the exact ALTER TABLE needed (columns and
	// keys alike) in one statement - a fresh install already got the current schema,
	// including these keys, from the create path above.
	if ($details_table_existed) {
		if (db_update_table('plugin_slowlog_details', slowlog_details_table_data()) === false) {
			$success = false;
		}
	}

	return $success;
}

/**
 * Widens columns that were too narrow for real slow log data (a user name over 20
 * characters, a table name over 45, or a failure status longer than 40) on installs that
 * created them with the old width. A value that does not fit is truncated, or makes the
 * INSERT fail when the session is in strict SQL mode. Only columns still narrower than the current
 * definition are altered, so it is a no-op once applied. The plugin_slowlog_details columns
 * are widened by db_update_table() with the rest of that table's definition.
 *
 * Called from slowlog_upgrade_tables().
 *
 * @return bool True when every column is at the current width, false if an ALTER failed.
 */
function slowlog_widen_columns(): bool {
	$columns = [
		['plugin_slowlog', 'import_text_status', 128, "varchar(128) NOT NULL DEFAULT '' COMMENT 'The text status of the import process'"],
		['plugin_slowlog_details_tables', 'table_name', 64, 'varchar(64) NOT NULL'],
		['plugin_slowlog_table_names', 'table_name', 64, "varchar(64) NOT NULL DEFAULT ''"],
		['plugin_slowlog_stats', 'scope_key', 64, "varchar(64) NOT NULL COMMENT 'plugin_slowlog_methods.method value, or a table_name (or others)'"],
	];

	$success = true;

	foreach ($columns as $column) {
		[$table, $name, $width, $definition] = $column;

		if (!db_table_exists($table)) {
			continue;
		}

		$current = (int) db_fetch_cell_prepared('SELECT CHARACTER_MAXIMUM_LENGTH
			FROM information_schema.COLUMNS
			WHERE TABLE_SCHEMA = DATABASE()
			AND TABLE_NAME = ?
			AND COLUMN_NAME = ?',
			[$table, $name]);

		if ($current >= $width) {
			continue;
		}

		if (db_execute("ALTER TABLE `$table` MODIFY COLUMN `$name` $definition") === false) {
			$success = false;
		}
	}

	return $success;
}

/**
 * Removes ON UPDATE CURRENT_TIMESTAMP from plugin_slowlog_details.date on
 * installs created with it: any later update of a row, such as storing the
 * query timeout, replaced the time of the log entry with the current time.
 * db_update_table() does not compare that attribute. A no-op once applied.
 *
 * Called from slowlog_upgrade_tables().
 *
 * @return bool False if the ALTER failed.
 */
function slowlog_keep_entry_dates(): bool {
	$extra = (string) db_fetch_cell_prepared('SELECT EXTRA
		FROM information_schema.COLUMNS
		WHERE TABLE_SCHEMA = DATABASE()
		AND TABLE_NAME = ?
		AND COLUMN_NAME = ?',
		['plugin_slowlog_details', 'date']);

	if (stripos($extra, 'on update') === false) {
		return true;
	}

	return db_execute('ALTER TABLE `plugin_slowlog_details`
		MODIFY COLUMN `date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP') !== false;
}

/**
 * Idempotently migrates an existing plugin_slowlog_details_methods table from the
 * pre-2.6 (logid, logentry, methodid) layout to the de-normalized (logid, logentry,
 * method varchar) layout: adds the method column, backfills the names from the
 * plugin_slowlog_methods dictionary, then swaps the primary key and drops methodid.
 * A no-op on fresh installs (which already receive the new schema from the create
 * path) and on installs that have already been migrated, so it is safe to call on
 * every page. Runs independently of the plugin version check in
 * slowlog_check_upgrade() because this schema change ships without a version bump,
 * and api_plugin_db_table_create() never retrofits an existing table. Called from
 * slowlog_check_upgrade().
 *
 * @return void
 */
function slowlog_migrate_details_methods_to_method(): void {
	// Only pre-2.6 installs still carry methodid; once it's gone the migration is complete.
	if (!db_table_exists('plugin_slowlog_details_methods') || !db_column_exists('plugin_slowlog_details_methods', 'methodid')) {
		return;
	}

	if (!db_column_exists('plugin_slowlog_details_methods', 'method')) {
		db_execute('ALTER TABLE plugin_slowlog_details_methods
			ADD COLUMN `method` varchar(45) NOT NULL DEFAULT \'\' AFTER `logentry`');
	}

	// Backfill the human-readable name from the dictionary for any row still missing it.
	db_execute('UPDATE plugin_slowlog_details_methods AS sldm
		INNER JOIN plugin_slowlog_methods AS sm ON sm.methodid = sldm.methodid
		SET sldm.method = sm.method
		WHERE sldm.method = \'\'');

	// Swap (logid, logentry, methodid) -> (logid, logentry, method) and retire methodid.
	db_execute('ALTER TABLE plugin_slowlog_details_methods
		DROP PRIMARY KEY,
		ADD PRIMARY KEY (`logid`, `logentry`, `method`),
		DROP COLUMN `methodid`');
}

/**
 * Drops every table this plugin owns. Called from
 * plugin_slowlog_uninstall() when the plugin is removed.
 *
 * @return void
 */
function slowlog_drop_tables(): void {
	api_plugin_drop_table('plugin_slowlog');
	api_plugin_drop_table('plugin_slowlog_details');
	api_plugin_drop_table('plugin_slowlog_details_methods');
	api_plugin_drop_table('plugin_slowlog_details_tables');
	api_plugin_drop_table('plugin_slowlog_methods');
	api_plugin_drop_table('plugin_slowlog_tables');
	api_plugin_drop_table('plugin_slowlog_table_names');
	api_plugin_drop_table('plugin_slowlog_reserved_words');
	api_plugin_drop_table('plugin_slowlog_stats');
}
