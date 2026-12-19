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
 * Driver for RequestFlowTest. Starts PHP's built-in web server on the installed Cacti, signs in over
 * HTTP, and sends the request values that reach the tab links and the save handler: valid ids, ids
 * that are not numbers, and a delete request that arrives as a GET. Prints one JSON object on the
 * last line of output.
 */

/*
 * Test driver: inert unless a test process starts it from the command line with
 * SLOWLOG_E2E=1. tests/ ships inside the plugin directory, so a web server must never run
 * this. Every path comes from the file's own location or from environment variables set by
 * the test process, never from a request.
 */
if (PHP_SAPI !== 'cli' || getenv('SLOWLOG_E2E') !== '1' || !is_dir((string) getenv('SLOWLOG_E2E_TMP'))) { http_response_code(404); exit; }

require_once __DIR__ . '/e2e_boot.php';

$admin  = slowlog_e2e_user('e2e_req_admin', [slowlog_e2e_realm(), slowlog_e2e_manage_realm()]);
$viewer = slowlog_e2e_user('e2e_req_viewer', [slowlog_e2e_realm()]);
$web    = slowlog_e2e_web_start($tmp);
$ids    = [];

foreach ([1, 2] as $n) {
	db_execute_prepared('INSERT INTO plugin_slowlog (description, import_status, import_text_status) VALUES (?, 2, ?)', [$tag . '-' . $n, 'All Tables Processed']);
	$ids[$n] = (int) db_fetch_insert_id();
}

/**
 * @return bool Whether the log still exists.
 */
function e2e_exists(int $id): bool {
	return (bool) db_fetch_cell_prepared('SELECT COUNT(*) FROM plugin_slowlog WHERE logid = ?', [$id]);
}

/**
 * @return array<int, string> The href of every tab link on a page, decoded.
 */
function e2e_tab_links(string $html): array {
	preg_match_all("/<a class='(?:selected )?pic' href='([^']*plugins\/slowlog\/slowlog\.php\?action=[a-z]+[^']*)'>(?:Summary|By Method|By Table|Details|Query)<\/a>/", $html, $m);

	return array_map('html_entity_decode', $m[1]);
}

try {
	slowlog_e2e_login($web, $admin['name'], $admin['password']);

	$list  = slowlog_e2e_request($web, 'GET', 'plugins/slowlog/slowlog.php')['body'];
	$token = slowlog_e2e_token($list);
	$id    = $ids[1];

	// the tab bar carries the validated import and entry ids, and the summary drops the import
	$out['query_tabs']   = e2e_tab_links(slowlog_e2e_request($web, 'GET', 'plugins/slowlog/slowlog.php?action=query&logid=' . $id . '&logentry=1')['body']);
	$out['summary_tabs'] = e2e_tab_links(slowlog_e2e_request($web, 'GET', 'plugins/slowlog/slowlog.php?action=select&logid=' . $id)['body']);
	$out['expected_id']  = $id;

	// an entry id that is not a number stops the page instead of reaching the tab links
	$bad = slowlog_e2e_request($web, 'GET', 'plugins/slowlog/slowlog.php?action=details&logid=' . $id . '&logentry=' . rawurlencode('1&action=edit'));

	$out['bad_entry_code']      = $bad['code'];
	$out['bad_entry_rejected']  = strpos($bad['body'], 'Validation error for variable logentry') !== false;
	$out['bad_entry_tab_links'] = e2e_tab_links($bad['body']);

	// the legacy save handler validates the import id it puts in its redirect
	$saved = slowlog_e2e_request($web, 'POST', 'plugins/slowlog/slowlog.php', ['action' => 'save', 'save_component_slowlog' => '1', 'logid' => (string) $id, 'description' => 'd', 'length' => '-1', '__csrf_magic' => $token]);

	$out['save_valid_code']     = $saved['code'];
	$out['save_valid_rejected'] = strpos($saved['body'], 'Validation error') !== false;
	$out['save_valid_methods']  = strpos($saved['body'], 'action=methods') !== false;

	$saved = slowlog_e2e_request($web, 'POST', 'plugins/slowlog/slowlog.php', ['action' => 'save', 'save_component_slowlog' => '1', 'logid' => $id . 'x', 'description' => 'd', 'length' => '-1', '__csrf_magic' => $token]);

	$out['save_bad_rejected'] = strpos($saved['body'], 'Validation error for variable logid') !== false;

	// deleting is a form post: the same fields sent as a GET delete nothing
	slowlog_e2e_request($web, 'GET', 'plugins/slowlog/slowlog.php?action=actions&drp_action=1&selected_items=' . rawurlencode(serialize([$ids[2]])));

	$out['kept_after_get_delete'] = e2e_exists($ids[2]);

	// a user who may view but not manage is turned away before the save handler reads anything
	slowlog_e2e_request($web, 'GET', 'logout.php');
	slowlog_e2e_login($web, $viewer['name'], $viewer['password']);

	$list  = slowlog_e2e_request($web, 'GET', 'plugins/slowlog/slowlog.php')['body'];
	$saved = slowlog_e2e_request($web, 'POST', 'plugins/slowlog/slowlog.php', ['action' => 'save', 'save_component_slowlog' => '1', 'logid' => $id . 'x', '__csrf_magic' => slowlog_e2e_token($list)]);

	$out['viewer_denied']    = strpos($saved['body'], 'You do not have permission to import or delete Slowlog files.') !== false;
	$out['viewer_validated'] = strpos($saved['body'], 'Validation error') !== false;
} finally {
	slowlog_e2e_web_stop($web);

	foreach ($ids as $id) {
		api_slowlog_remove($id);
	}

	slowlog_e2e_drop_users([$admin, $viewer]);
	slowlog_e2e_restore_log_setting($saved_log);
}

print json_encode($out) . PHP_EOL;
