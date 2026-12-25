<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
*/

/*
 * Unit coverage for slowlog_check_upgrade() in setup.php: the page-guard,
 * the malformed-INFO bail-out, the no-drift branch, and the version-drift
 * branch (both plugin_config UPDATEs, the stale-hook cleanup DELETE, and
 * re-running the table/column setup - including db_update_table() for a
 * pre-existing plugin_slowlog_details table).
 *
 * Each test gets a private Cacti directory. The framework includes are
 * empty because bootstrap-unit.php already supplies the database stubs.
 */

beforeAll(function () {
	require_once __DIR__ . '/../../setup.php';
	require_once __DIR__ . '/../../includes/database.php';
});

beforeEach(function () {
	slowlog_test_reset_db_mocks();
	slowlog_test_mock_db('db_fetch_cell_prepared', 'plugin_realms', 2);
	$this->originalConfig = $GLOBALS['config'];
	$this->originalPage   = $_SERVER['PHP_SELF'] ?? null;
	$this->root           = sys_get_temp_dir() . '/slowlog-' . bin2hex(random_bytes(8));

	mkdir($this->root . '/plugins/slowlog/includes', 0700, true);
	copy(__DIR__ . '/../../INFO', $this->root . '/plugins/slowlog/INFO');
	touch($this->root . '/plugins/slowlog/includes/database.php');
	$GLOBALS['config']['base_path'] = $this->root;
});

afterEach(function () {
	$GLOBALS['config'] = $this->originalConfig;

	if ($this->originalPage === null) {
		unset($_SERVER['PHP_SELF']);
	} else {
		$_SERVER['PHP_SELF'] = $this->originalPage;
	}

	slowlog_rmtree($this->root);
});

it('does nothing on a page that does not need the version check', function () {
	$_SERVER['PHP_SELF'] = '/cacti/graphs.php';

	slowlog_check_upgrade();

	expect($GLOBALS['__test_db_calls'])->toBeEmpty();
});

it('bails out without touching the database when the INFO file is malformed', function () {
	file_put_contents($this->root . '/plugins/slowlog/INFO', "[info]\nversion = 1.0\n");
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';

	slowlog_check_upgrade();

	expect($GLOBALS['__test_db_calls'])->toBeEmpty();
});

it('does nothing further when the stored version already matches', function () {
	$info = slowlog_version();

	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';
	slowlog_test_mock_db('db_fetch_cell_prepared', 'plugin_config', $info['version']);

	slowlog_check_upgrade();

	$writes = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return in_array($call['fn'], array('db_execute', 'db_execute_prepared'), true);
	});

	expect($writes)->toBeEmpty();
});

it('updates plugin_config twice, cleans up the stale hook, and re-runs table setup on drift', function () {
	$info = slowlog_version();

	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';
	slowlog_test_mock_db('db_fetch_cell_prepared', 'plugin_config', '0.0.0');
	slowlog_test_mock_db('db_table_exists', 'plugin_slowlog_details', false);

	slowlog_check_upgrade();

	$updates = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_execute_prepared' && stripos($call['sql'], 'UPDATE plugin_config') !== false;
	});

	expect($updates)->toHaveCount(2);

	$hookCleanup = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_execute' && stripos($call['sql'], 'DELETE FROM plugin_hooks') !== false;
	});

	expect($hookCleanup)->toHaveCount(1);

	$tableCreates = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'api_plugin_db_table_create';
	});

	expect($tableCreates)->not->toBeEmpty();

	// plugin_slowlog_details did NOT already exist, so the ALTER-diff path
	// (db_update_table()) must not run - the CREATE path already applied
	// the current schema.
	$alters = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_update_table';
	});

	expect($alters)->toBeEmpty();
});

it('re-applies the schema diff via db_update_table() when plugin_slowlog_details already existed', function () {
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';
	slowlog_test_mock_db('db_fetch_cell_prepared', 'plugin_config', '0.0.0');
	slowlog_test_mock_db('db_table_exists', 'plugin_slowlog_details', true);

	slowlog_check_upgrade();

	$alters = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_update_table' && $call['sql'] === 'plugin_slowlog_details';
	});

	expect($alters)->toHaveCount(1);
});

it('leaves the installed version unchanged and logs a warning when the schema upgrade fails', function () {
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';
	slowlog_test_mock_db('db_fetch_cell_prepared', 'plugin_config', '0.0.0');
	slowlog_test_mock_db('db_table_exists', 'plugin_slowlog_details', true);
	slowlog_test_mock_db('db_update_table', 'plugin_slowlog_details', false);
	$GLOBALS['__test_cacti_log'] = array();

	slowlog_check_upgrade();

	$updates = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_execute_prepared' && stripos($call['sql'], 'UPDATE plugin_config') !== false;
	});

	expect($updates)->toBeEmpty();
	expect($GLOBALS['__test_cacti_log'])->toHaveCount(1);
	expect($GLOBALS['__test_cacti_log'][0])->toContain('schema upgrade did not complete');
});

it('records the new version only after the schema upgrade has run', function () {
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';
	slowlog_test_mock_db('db_fetch_cell_prepared', 'plugin_config', '0.0.0');
	slowlog_test_mock_db('db_table_exists', 'plugin_slowlog_details', true);

	slowlog_check_upgrade();

	$order = array();

	foreach ($GLOBALS['__test_db_calls'] as $call) {
		if ($call['fn'] === 'db_update_table') {
			$order[] = 'schema';
		} elseif ($call['fn'] === 'db_execute_prepared' && stripos($call['sql'], 'UPDATE plugin_config') !== false) {
			$order[] = 'version';
		}
	}

	expect($order)->toBe(array('schema', 'version', 'version'));
});

it('grants the management realm before it records the version when upgrading from 2.7', function () {
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';
	slowlog_test_mock_db('db_fetch_cell_prepared', 'plugin_config', '2.7');
	slowlog_test_mock_db('db_table_exists', 'plugin_slowlog_details', true);

	slowlog_check_upgrade();

	$order = array();

	foreach ($GLOBALS['__test_db_calls'] as $call) {
		if ($call['fn'] === 'db_execute_prepared' && strpos($call['sql'], 'INSERT IGNORE INTO') === 0) {
			$order[] = 'grant';
		} elseif ($call['fn'] === 'db_execute_prepared' && stripos($call['sql'], 'UPDATE plugin_config') !== false) {
			$order[] = 'version';
		}
	}

	expect($order)->toBe(array('grant', 'grant', 'version', 'version'));
});

it('does not grant the management realm again once the install is at 2.8 or later', function ($stored) {
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';
	slowlog_test_mock_db('db_fetch_cell_prepared', 'plugin_config', $stored);
	slowlog_test_mock_db('db_table_exists', 'plugin_slowlog_details', true);

	slowlog_check_upgrade();

	$grants = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_execute_prepared' && strpos($call['sql'], 'INSERT IGNORE INTO') === 0;
	});

	expect($grants)->toBeEmpty();
})->with(array('2.8', '2.9', '3.0'));

it('leaves the version unchanged and logs a warning when the realm upgrade fails', function () {
	$_SERVER['PHP_SELF'] = '/cacti/plugins.php';
	slowlog_test_mock_db('db_fetch_cell_prepared', 'plugin_config', '2.7');
	slowlog_test_mock_db('db_execute_prepared', 'INSERT IGNORE INTO user_auth_realm', false);
	$GLOBALS['__test_cacti_log'] = array();

	slowlog_check_upgrade();

	$updates = array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return $call['fn'] === 'db_execute_prepared' && stripos($call['sql'], 'UPDATE plugin_config') !== false;
	});

	expect($updates)->toBeEmpty();
	expect($GLOBALS['__test_cacti_log'][0])->toContain('realm upgrade did not complete');
});
