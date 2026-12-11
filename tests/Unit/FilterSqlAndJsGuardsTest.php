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

describe('filter SQL and JS guards in slowlog.php', function () {
	$source = file_get_contents(realpath(__DIR__ . '/../../slowlog.php'));

	it('uses a prepared LIKE placeholder in slowlog_view()', function () use ($source) {
		expect($source)->toContain("(description LIKE ?)");
	});

	it('does not use legacy raw SQL filter concatenation', function () use ($source) {
		expect($source)->not->toContain("description LIKE '%%");
	});

	it('keeps the time shift on the Details view instead of echoing a request tab', function () use ($source) {
		expect($source)->not->toContain('pageTab');
		expect(substr_count($source, "'slowlog.php?action=details&header=false&logid=' + logid"))->toBe(2);
	});

	it('escapes chart tooltip titles, which ApexCharts writes as HTML', function () use ($source) {
		expect(substr_count($source, 'formatter: slowlogTooltipTitle'))->toBe(2);
		expect($source)->toContain("return \$('<div>').text(");
	});

	it('integer-casts the logid assignment for JS', function () use ($source) {
		expect($source)->toContain("var logid     = <?php print (int)get_request_var('logid');?>;");
	});
});
