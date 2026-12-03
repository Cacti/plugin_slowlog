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
*/

/*
 * Request values reach the plugin through Cacti's request helpers, which validate and cache them.
 * The direct superglobal reads left are deliberate. The isset() checks keep the save, upload and
 * delete branches to form posts, which Cacti's CSRF check covers; isset_request_var() would also
 * accept the same fields in a GET query string. The loop over $_POST collects the checked rows of
 * the list form, as Cacti's own bulk-action pages do.
 */

describe('request helper usage in slowlog', function () {
	$sources = [
		'slowlog.php'    => file_get_contents(realpath(__DIR__ . '/../../slowlog.php')),
		'setup.php'      => file_get_contents(realpath(__DIR__ . '/../../setup.php')),
		'import_log.php' => file_get_contents(realpath(__DIR__ . '/../../import_log.php')),
		'includes'       => slowlog_test_helper_source() . file_get_contents(realpath(__DIR__ . '/../../includes/database.php')),
	];

	it('reads request superglobals only where a form post is required', function () use ($sources) {
		$reads = [];

		foreach ($sources as $name => $source) {
			preg_match_all('/[^\n]*\$_(?:GET|POST|REQUEST)\b[^\n]*/', $source, $m);

			foreach ($m[0] as $line) {
				$reads[] = $name . ': ' . trim($line);
			}
		}

		expect($reads)->toBe([
			"slowlog.php: if (isset(\$_POST['save_component_slowlog'])) {",
			"slowlog.php: if (isset(\$_POST['save_component_import'])) {",
			"slowlog.php: if (isset(\$_POST['selected_items'])) {",
			'slowlog.php: foreach ($_POST as $var => $val) {',
		]);
	});

	it('validates the import id the save handler redirects to', function () use ($sources) {
		expect($sources['slowlog.php'])->toContain("api_slowlog_save(get_filter_request_var('logid'), get_nfilter_request_var('description'), get_nfilter_request_var('length'))");
		expect($sources['slowlog.php'])->toContain("(empty(\$logid) ? get_request_var('logid') : \$logid)");
	});

	it('labels the save button from the request through the core helper', function () use ($sources) {
		expect($sources['slowlog.php'])->toContain('} elseif (isempty_request_var($key_field)) {');
	});
});
