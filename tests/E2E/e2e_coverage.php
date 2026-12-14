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
 * auto_prepend_file for the web server that slowlog_e2e_web_start() runs. slowlog.php needs a signed in
 * request, so the test process cannot load it; this records the lines a request runs there and writes them
 * as one JSON file per request, which slowlog_e2e_merge_coverage() adds to the coverage of the test run.
 *
 * tests/ ships inside the plugin directory, so this does nothing unless the test process named an existing
 * directory in SLOWLOG_COV_DIR, and it never reads anything from a request.
 */
if (PHP_SAPI !== 'cli-server' || !is_dir((string) getenv('SLOWLOG_COV_DIR')) || realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
	if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
		http_response_code(404);
	}

	return;
}

if (!function_exists('xdebug_start_code_coverage')) {
	return;
}

xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [dirname(__DIR__, 2) . '/slowlog.php']);
xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE);

register_shutdown_function(function () {
	$lines = xdebug_get_code_coverage();

	xdebug_stop_code_coverage();

	if ($lines !== []) {
		file_put_contents(getenv('SLOWLOG_COV_DIR') . '/' . bin2hex(random_bytes(8)) . '.json', json_encode($lines));
	}
});
