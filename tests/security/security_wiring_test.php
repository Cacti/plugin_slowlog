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

describe('slowlog security wiring', function () {
	$source = file_get_contents(realpath(__DIR__ . '/../../slowlog.php'));

	$expectations = array(
		'summary filter uses prepared placeholder' => "(description LIKE ?)",
		'summary filter binds wildcard value'      => "\$sql_params[] = '%' . get_request_var('filter') . '%';",
		'date1 request is escaped in UI'           => "html_escape_request_var('date1')",
		'date2 request is escaped in UI'           => "html_escape_request_var('date2')",
		'import status is escaped in the list'     => "html_escape(\$entry['import_text_status'])",
		'logid is integer cast for JS'             => "(int)get_request_var('logid')",
		'staged upload has a random name'          => "'/slowlog_upload_' . bin2hex(random_bytes(16)) . '.log'",
	);

	foreach ($expectations as $label => $needle) {
		it($label, function () use ($source, $needle) {
			expect($source)->toContain($needle);
		});
	}

	it('stages the upload readable only by its owner', function () use ($source) {
		expect($source)->toMatch('/\$umask\s*=\s*umask\(0077\);\s*\$staged\s*=\s*move_uploaded_file\([^;]+;\s*umask\(\$umask\);/');
	});
});
