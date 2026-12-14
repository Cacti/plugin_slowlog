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
 * Driver for DeleteConfirmationFlowTest. Starts PHP's built-in web server on the installed Cacti, signs in
 * over HTTP as an administrator, and walks the delete confirmation: select logs, open the confirmation
 * page, confirm, and the requests that must not delete anything. Prints one JSON object on the last line
 * of output.
 */

/*
 * Driver for UploadFlowTest. Starts PHP's built-in web server on the installed Cacti, signs in over HTTP
 * as an administrator, and uploads a slow log through the import form: once while the file cannot be
 * staged, then twice with success. The PHP binary that Cacti starts the import worker with is replaced by
 * a script that notes what the worker was given, so the staged file can be inspected before the recorded
 * command is run. Prints one JSON object on the last line of output.
 */

/*
 * Test driver: inert unless a test process starts it from the command line with
 * SLOWLOG_E2E=1. tests/ ships inside the plugin directory, so a web server must never run
 * this. Every path comes from the file's own location or from environment variables set by
 * the test process, never from a request.
 */
if (PHP_SAPI !== 'cli' || getenv('SLOWLOG_E2E') !== '1' || !is_dir((string) getenv('SLOWLOG_E2E_TMP'))) { http_response_code(404); exit; }

require_once __DIR__ . '/e2e_boot.php';

$admin  = slowlog_e2e_user('e2e_upl_admin', [slowlog_e2e_realm(), slowlog_e2e_manage_realm()]);
$stage  = $tmp . '/stage';
$worker = $tmp . '/worker.sh';
$php    = db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', ['path_php_binary']);

mkdir($tmp . '/upload', 0700);
mkdir($tmp . '/session', 0700);

// the arguments go to a hidden name first, so a waiting reader only ever sees a complete file
file_put_contents($worker, '#!/bin/sh' . "\n"
	. 'note=' . escapeshellarg($tmp) . '/worker.$$' . "\n"
	. '{ umask; printf \'%s\n\' "$@"; } > "$note.part"' . "\n"
	. 'mv "$note.part" "$note.txt"' . "\n");
chmod($worker, 0700);

// a usual web server umask, which leaves new files readable by everyone
umask(0022);

$web = slowlog_e2e_web_start($tmp, ['sys_temp_dir' => $stage, 'upload_tmp_dir' => $tmp . '/upload', 'session.save_path' => $tmp . '/session']);

/**
 * Uploads the sample log through the import form.
 *
 * @param string $name The description of the import.
 *
 * @return string The page the upload ends on.
 */
function e2e_upload(string $name): string {
	global $web, $plugin;

	$form = slowlog_e2e_request($web, 'GET', 'plugins/slowlog/slowlog.php?action=edit')['body'];

	return slowlog_e2e_request($web, 'POST', 'plugins/slowlog/slowlog.php?action=import', [
		'import_file'           => new CURLFile($plugin . '/tests/E2E/fixtures/sample-slow.log', 'text/plain', 'sample-slow.log'),
		'description'           => $name,
		'length'                => '-1',
		'table_mode'            => 'all',
		'table_names'           => '',
		'save_component_import' => '1',
		'__csrf_magic'          => slowlog_e2e_token($form),
	])['body'];
}

/**
 * Waits for the import worker of an upload and describes the file it was given.
 *
 * @param string $name The description of the import.
 *
 * @return array<string, mixed> What was observed.
 */
function e2e_staged(string $name): array {
	global $tmp, $stage;

	for ($i = 0; $i < 100 && !($notes = glob($tmp . '/worker.*.txt')); $i++) {
		usleep(100000);
	}

	if (!$notes) {
		return ['worker_started' => false];
	}

	$arguments = file($notes[0], FILE_IGNORE_NEW_LINES);
	$umask     = array_shift($arguments);
	$files     = glob($stage . '/*');
	$path      = $files[0] ?? '';
	$seen      = [
		'worker_started' => true,
		'umask'          => octdec($umask),
		'files'          => count($files),
		'name'           => basename($path),
		'mode'           => $path === '' ? 0 : fileperms($path) & 0777,
		'content_same'   => $path !== '' && md5_file($path) === md5_file(__DIR__ . '/fixtures/sample-slow.log'),
		'worker_path'    => in_array('--logfile=' . $path, $arguments, true),
	];

	unlink($notes[0]);

	// now run what Cacti asked for
	exec(escapeshellarg(PHP_BINARY) . ' ' . implode(' ', array_map('escapeshellarg', $arguments)) . ' 2>&1', $ignore, $seen['import_exit']);

	$seen['import_status'] = (int) db_fetch_cell_prepared('SELECT import_status FROM plugin_slowlog WHERE description = ?', [$name]);
	$seen['entries']       = (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_slowlog_details AS d INNER JOIN plugin_slowlog AS s ON s.logid = d.logid WHERE s.description = ?', [$name]);
	$seen['left']          = count(glob($stage . '/*'));

	return $seen;
}

try {
	set_config_option('path_php_binary', $worker);
	slowlog_e2e_login($web, $admin['name'], $admin['password']);

	// the staging directory does not exist yet, so the upload cannot be moved
	$page = e2e_upload($tag . '-failed');

	$out['failed_message'] = strpos($page, 'Unable to stage the uploaded Slowlog file for import.') !== false;
	$out['failed_records'] = (int) db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_slowlog WHERE description = ?', [$tag . '-failed']);
	$out['failed_worker']  = count(glob($tmp . '/worker.*.txt'));

	mkdir($stage, 0777);

	foreach (['first', 'second'] as $name) {
		$page = e2e_upload($tag . '-' . $name);

		$out[$name] = ['queued_message' => strpos($page, 'The Slowlog has been queued') !== false] + e2e_staged($tag . '-' . $name);
	}
} finally {
	slowlog_e2e_web_stop($web);

	if ($php === false || $php === null) {
		db_execute_prepared('DELETE FROM settings WHERE name = ?', ['path_php_binary']);
	} else {
		set_config_option('path_php_binary', $php);
	}

	foreach (db_fetch_assoc_prepared('SELECT logid FROM plugin_slowlog WHERE description LIKE ?', [$tag . '-%']) as $row) {
		api_slowlog_remove($row['logid']);
	}

	slowlog_e2e_drop_users([$admin]);
	slowlog_e2e_restore_log_setting($saved_log);
}

print json_encode($out) . PHP_EOL;
