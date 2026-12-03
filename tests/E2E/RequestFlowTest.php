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
 * Request values that reach the tab links and the save handler, sent over HTTP to an installed Cacti.
 * The driver starts PHP's built-in web server on the Cacti tree. Needs SLOWLOG_E2E=1 and an installed
 * Cacti with the plugin enabled; the CI integration job provides both. Without them these tests are
 * skipped.
 */

require_once __DIR__ . '/e2e_common.php';

describe('request values against a real Cacti', function () {
	beforeEach(function () {
		if (($reason = slowlog_e2e_skip_reason()) !== null) {
			$this->markTestSkipped($reason);
		}
	});

	it('runs the driver to completion', function () {
		expect(slowlog_e2e_observe('request_flow.php')['driver_failed'] ?? '')->toBe('');
	});

	it('carries the import and entry ids in the tab links of a query page', function () {
		$o    = slowlog_e2e_observe('request_flow.php');
		$base = '/cacti/plugins/slowlog/slowlog.php?action=';
		$ids  = '&logid=' . $o['expected_id'] . '&logentry=1';

		expect($o['query_tabs'])->toBe([$base . 'select' . $ids, $base . 'methods' . $ids, $base . 'tables' . $ids, $base . 'details' . $ids, $base . 'query' . $ids]);
	});

	it('drops the import id from the summary tab', function () {
		expect(slowlog_e2e_observe('request_flow.php')['summary_tabs'])->toBe(['/cacti/plugins/slowlog/slowlog.php?action=select']);
	});

	it('rejects an entry id that is not a number before drawing the tabs', function () {
		$o = slowlog_e2e_observe('request_flow.php');

		expect($o['bad_entry_code'])->toBe(200);
		expect($o['bad_entry_rejected'])->toBeTrue();
		expect($o['bad_entry_tab_links'])->toBe([]);
	});

	it('accepts a numeric import id in the save handler and rejects one that is not a number', function () {
		$o = slowlog_e2e_observe('request_flow.php');

		expect($o['save_valid_code'])->toBe(200);
		expect($o['save_valid_rejected'])->toBeFalse();
		expect($o['save_valid_methods'])->toBeTrue();
		expect($o['save_bad_rejected'])->toBeTrue();
	});

	it('deletes nothing when the delete fields arrive as a GET', function () {
		expect(slowlog_e2e_observe('request_flow.php')['kept_after_get_delete'])->toBeTrue();
	});

	it('turns a user without the management realm away before reading the save fields', function () {
		$o = slowlog_e2e_observe('request_flow.php');

		expect($o['viewer_denied'])->toBeTrue();
		expect($o['viewer_validated'])->toBeFalse();
	});
});
