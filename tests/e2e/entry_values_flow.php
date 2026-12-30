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
 * Driver for EntryValuesTest. Imports a log with sub-second times, a query with a time limit and
 * MariaDB query plan header lines, then reads back what the database stored. Prints one JSON
 * object on the last line of output.
 */

/*
 * Test driver: inert unless a test process starts it from the command line with
 * SLOWLOG_E2E=1. tests/ ships inside the plugin directory, so a web server must never run
 * this. Every path comes from the file's own location or from environment variables set by
 * the test process, never from a request.
 */
if (PHP_SAPI !== 'cli' || getenv('SLOWLOG_E2E') !== '1' || !is_dir((string) getenv('SLOWLOG_E2E_TMP'))) { http_response_code(404); exit; }

require_once __DIR__ . '/e2e_boot.php';

$name  = $tag . ' entry values';
$lines = [];

foreach ([
	['0.450000', '0.200000', 1705280523, 'SELECT 1'],
	['0.490000', '0.000002', 1705280524, 'SELECT /*+ MAX_EXECUTION_TIME(5000) */ 2'],
	['1.500000', '0.000000', 1705280525, 'SELECT 3'],
] as $i => [$query_time, $lock_time, $epoch, $query]) {
	array_push(
		$lines,
		'# Time: 240115  1:02:0' . $i,
		'# User@Host: u[u] @ h [10.0.0.7]',
		"# Query_time: $query_time  Lock_time: $lock_time  Rows_sent: 1  Rows_examined: 2",
		'# Full_scan: Yes  Full_join: No  Tmp_table: No  Tmp_table_on_disk: No',
		'# Filesort: No  Filesort_on_disk: No  Merge_passes: 0',
		"SET timestamp=$epoch;",
		$query . ';'
	);
}

file_put_contents($tmp . '/values.log', implode("\n", $lines) . "\n");

$logid = 0;

try {
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($plugin . '/import_log.php') . ' --logfile=' . escapeshellarg($tmp . '/values.log')
		. ' --description=' . escapeshellarg($name) . ' --table-mode=all 2>&1', $ignore, $status);

	$logid = (int) db_fetch_cell_prepared('SELECT logid FROM plugin_slowlog WHERE description = ?', [$name]);

	$out = [
		'status' => $status,
		'rows'   => db_fetch_assoc_prepared('SELECT UNIX_TIMESTAMP(date) AS epoch, query_time, lock_time, timeout, query
			FROM plugin_slowlog_details WHERE logid = ? ORDER BY logentry', [$logid]),
		'stats'  => db_fetch_row_prepared("SELECT total_value, min_value, max_value FROM plugin_slowlog_stats
			WHERE logid = ? AND scope = 'method' AND scope_key = 'SELECTS' AND metric = 'query_time'", [$logid]),
	];

	// what the pages show for the same entries
	$admin = slowlog_e2e_user('e2e_values_admin', [slowlog_e2e_realm(), slowlog_e2e_manage_realm()]);
	$web   = slowlog_e2e_web_start($tmp);

	try {
		slowlog_e2e_login($web, $admin['name'], $admin['password']);

		$base  = 'plugins/slowlog/slowlog.php?action=';
		$first = (int) db_fetch_cell_prepared('SELECT MIN(logentry) FROM plugin_slowlog_details WHERE logid = ?', [$logid]);
		$cells = function (string $path) use ($web): array {
			preg_match_all('#<td[^>]*>\s*([0-9]+\.[0-9]+)\s*</td>#', slowlog_e2e_request($web, 'GET', $path)['body'], $m);

			return $m[1];
		};

		$out['list_cells']  = $cells($base . 'details&logid=' . $logid . '&reset=true&sort_column=date&sort_direction=ASC');
		$out['entry_cells'] = $cells($base . 'query&logid=' . $logid . '&logentry=' . $first);
		$out['chart_page']  = slowlog_e2e_request($web, 'GET', $base . 'methods&reset=true&logid=' . $logid)['body'];
		$out['chart_label'] = str_contains($out['chart_page'], 'value.toPrecision(3)');
		unset($out['chart_page']);
	} finally {
		slowlog_e2e_web_stop($web);
		slowlog_e2e_drop_users([$admin]);
	}
} finally {
	if ($logid > 0) {
		api_slowlog_remove($logid);
	}

	slowlog_e2e_restore_log_setting($saved_log);
}

print json_encode($out) . PHP_EOL;
