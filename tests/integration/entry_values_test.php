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
 * What an import stores for each entry, in the real database. Needs SLOWLOG_E2E=1 and an
 * installed Cacti with the plugin enabled, and is skipped without them.
 */

require_once __DIR__ . '/../e2e/e2e_common.php';

describe('entry values in a real database', function () {
	beforeEach(function () {
		if (($reason = slowlog_e2e_skip_reason()) !== null) {
			$this->markTestSkipped($reason);
		}
	});

	it('runs the driver to completion', function () {
		expect(slowlog_e2e_observe('entry_values_flow.php')['driver_failed'] ?? '')->toBe('');
	});

	it('keeps the logged date of a query with a time limit', function () {
		$rows = slowlog_e2e_observe('entry_values_flow.php')['rows'];

		expect(array_map('intval', array_column($rows, 'epoch')))->toBe([1705280523, 1705280524, 1705280525])
			->and((float) $rows[1]['timeout'])->toBe(5.0);
	});

	it('stores fractions of a second and uses them in the statistics', function () {
		$o = slowlog_e2e_observe('entry_values_flow.php');

		expect(array_map('floatval', array_column($o['rows'], 'query_time')))->toBe([0.45, 0.49, 1.5])
			->and(array_map('floatval', array_column($o['rows'], 'lock_time')))->toBe([0.2, 0.000002, 0.0])
			->and(array_map('floatval', array_values($o['stats'])))->toBe([2.44, 0.45, 1.5]);
	});

	it('leaves the query plan header lines out of the query', function () {
		expect(array_column(slowlog_e2e_observe('entry_values_flow.php')['rows'], 'query')[0])->toBe('SELECT 1; ');
	});

	it('shows the fractions on the details list and on an entry', function () {
		$o = slowlog_e2e_observe('entry_values_flow.php');

		// an entry with several methods is listed once for each, and a zero has no decimals
		expect(array_values(array_unique(array_map('floatval', $o['list_cells']))))->toBe([0.45, 0.2, 0.49, 0.000002, 1.5])
			->and(array_map('floatval', $o['entry_cells']))->toBe([0.45, 0.2]);
	});

	it('keeps the decimals in the chart labels', function () {
		expect(slowlog_e2e_observe('entry_values_flow.php')['chart_label'])->toBeTrue();
	});
});
