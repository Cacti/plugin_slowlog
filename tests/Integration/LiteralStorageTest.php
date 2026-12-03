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
 * import_logfile() writes plugin_slowlog_details in one multi-row INSERT built from db_qstr()
 * literals rather than bound parameters. This imports a log whose user, host and query carry
 * quotes and a statement separator into the real database, and checks they are stored as written
 * and that nothing else ran. Needs SLOWLOG_E2E=1 and an installed Cacti with the plugin enabled;
 * the CI integration job provides both. Without them these tests are skipped.
 */

require_once __DIR__ . '/../E2E/e2e_common.php';

describe('literal storage in a real database', function () {
	beforeEach(function () {
		if (($reason = slowlog_e2e_skip_reason()) !== null) {
			$this->markTestSkipped($reason);
		}
	});

	it('runs the driver to completion', function () {
		expect(slowlog_e2e_observe('storage_flow.php')['driver_failed'] ?? '')->toBe('');
	});

	it('imports the log', function () {
		$o = slowlog_e2e_observe('storage_flow.php');

		expect([$o['status'], $o['imported'], $o['import_status'], $o['rows']])->toBe([0, true, 2, 1]);
	});

	it('stores quoted user, host and query text exactly as logged', function () {
		$o = slowlog_e2e_observe('storage_flow.php');

		expect($o['user'])->toBe("o'u");
		expect($o['host'])->toBe("h'x");
		expect($o['oquery'])->toBe($o['expected_query']);
		expect([$o['query_time'], $o['rows_examined']])->toBe([3, 2]);
	});

	it('runs no statement from the logged query', function () {
		expect(slowlog_e2e_observe('storage_flow.php')['sentinel_exists'])->toBeTrue();
	});
});
