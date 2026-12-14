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
 * A slow log uploaded through the import form of an installed Cacti. The driver starts PHP's built-in web
 * server on the Cacti tree. Needs SLOWLOG_E2E=1 and an installed Cacti with the plugin enabled; the CI
 * integration job provides both. Without them these tests are skipped.
 */

require_once __DIR__ . '/e2e_common.php';

describe('slow log upload against a real Cacti', function () {
	beforeEach(function () {
		if (($reason = slowlog_e2e_skip_reason()) !== null) {
			$this->markTestSkipped($reason);
		}
	});

	it('runs the driver to completion', function () {
		expect(slowlog_e2e_observe('upload_flow.php')['driver_failed'] ?? '')->toBe('');
	});

	it('stages the upload readable only by its owner', function (string $upload) {
		$o = slowlog_e2e_observe('upload_flow.php')[$upload];

		expect($o['queued_message'])->toBeTrue();
		expect($o['worker_started'])->toBeTrue();
		expect($o['files'])->toBe(1);
		expect(decoct($o['mode']))->toBe('600');
	})->with(['first', 'second']);

	it('gives each staged upload its own random name', function () {
		$o = slowlog_e2e_observe('upload_flow.php');

		expect($o['first']['name'])->toMatch('/^slowlog_upload_[0-9a-f]{32}\.log$/');
		expect($o['second']['name'])->toMatch('/^slowlog_upload_[0-9a-f]{32}\.log$/');
		expect($o['second']['name'])->not->toBe($o['first']['name']);
	});

	it('restores the umask of the web server after a failed and a successful upload', function (string $upload) {
		expect(decoct(slowlog_e2e_observe('upload_flow.php')[$upload]['umask']))->toBe('22');
	})->with(['first', 'second']);

	it('hands the staged file to the worker, which imports and removes it', function () {
		$o = slowlog_e2e_observe('upload_flow.php')['first'];

		expect($o['worker_path'])->toBeTrue();
		expect($o['content_same'])->toBeTrue();
		expect($o['import_exit'])->toBe(0);
		expect($o['import_status'])->toBe(2);
		expect($o['entries'])->toBeGreaterThan(0);
		expect($o['left'])->toBe(0);
	});

	it('reports an upload that cannot be staged and starts no import', function () {
		$o = slowlog_e2e_observe('upload_flow.php');

		expect($o['failed_message'])->toBeTrue();
		expect($o['failed_records'])->toBe(0);
		expect($o['failed_worker'])->toBe(0);
	});
});
