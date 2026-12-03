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
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+

/*
 * Driver for LiteralStorageTest. Imports, through the real import_log.php CLI, a slow log whose user,
 * host and query carry quotes and statement separators, then reads back what the database stored.
 * Prints one JSON object on the last line of output.
 */

/*
 * Test driver: inert unless a test process starts it from the command line with
 * SLOWLOG_E2E=1. tests/ ships inside the plugin directory, so a web server must never run
 * this. Every path comes from the file's own location or from environment variables set by
 * the test process, never from a request.
 */
if (PHP_SAPI !== 'cli' || getenv('SLOWLOG_E2E') !== '1' || !is_dir((string) getenv('SLOWLOG_E2E_TMP'))) { http_response_code(404); exit; }

require_once __DIR__ . '/e2e_boot.php';

$made  = [];
$query = "SELECT * FROM host WHERE description = 'a\\'b' OR hostname = \"x\"); DELETE FROM plugin_slowlog; -- '";
$name  = $tag . " O'Brien \"quoted\" \\ name";

db_execute_prepared('INSERT INTO plugin_slowlog (description, import_status, import_text_status) VALUES (?, 2, ?)', [$tag . '-sentinel', 'All Tables Processed']);

$made[]   = (int) db_fetch_insert_id();
$sentinel = end($made);

file_put_contents($tmp . '/literal.log', implode("\n", [
	'# Time: 240115  1:02:03',
	"# User@Host: o'u[o'u] @ h'x [10.0.0.7]",
	'# Query_time: 3  Lock_time: 0  Rows_sent: 1  Rows_examined: 2',
	'SET timestamp=1705280523;',
	$query . ';',
	'# Time: 240115  1:02:09',
	'',
]));

try {
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($plugin . '/import_log.php') . ' --logfile=' . escapeshellarg($tmp . '/literal.log')
		. ' --description=' . escapeshellarg($name) . ' --table-mode=all 2>&1', $ignore, $status);

	$logid  = (int) db_fetch_cell_prepared('SELECT logid FROM plugin_slowlog WHERE description = ?', [$name]);
	$made[] = $logid;
	$row    = db_fetch_row_prepared('SELECT user, host, oquery, query_time, rows_examined FROM plugin_slowlog_details WHERE logid = ?', [$logid]);

	$out = [
		'status'          => $status,
		'imported'        => $logid > 0,
		'import_status'   => (int) db_fetch_cell_prepared('SELECT import_status FROM plugin_slowlog WHERE logid = ?', [$logid]),
		'rows'            => (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_slowlog_details WHERE logid = ?', [$logid]),
		'user'            => $row['user'] ?? null,
		'host'            => $row['host'] ?? null,
		// the stored original keeps the statement terminator and line break as logged
		'oquery'          => isset($row['oquery']) ? rtrim($row['oquery']) : null,
		'query_time'      => (int) ($row['query_time'] ?? 0),
		'rows_examined'   => (int) ($row['rows_examined'] ?? 0),
		'expected_query'  => $query . ';',
		'sentinel_exists' => (bool) db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_slowlog WHERE logid = ?', [$sentinel]),
	];
} finally {
	foreach ($made as $id) {
		if ($id > 0) {
			api_slowlog_remove($id);
		}
	}

	slowlog_e2e_restore_log_setting($saved_log);
}

print json_encode($out) . PHP_EOL;
