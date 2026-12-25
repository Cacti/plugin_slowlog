<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/*
 * Test bootstrap.
 *
 * Slowlog's sources expect to be included by Cacti, which has already
 * defined the db_*, request-variable, and logging helpers as plain global
 * functions. Nothing here talks to a database or a network: each Cacti
 * function is declared as a stub that records the call in
 * $GLOBALS['__test_db_calls'] and hands back a safe default.
 *
 * The CI workflow checks out a pinned Cacti release next to this plugin so
 * Pest runs against Cacti's own Composer-managed vendor tree (Pest/PHPUnit)
 * instead of a vendor tree local to this plugin. The version check below
 * makes sure that checkout actually matches what tests/.cacti-version
 * expects before any plugin source is loaded.
 *
 * Guarding every declaration with function_exists() keeps this file usable
 * if a future integration suite loads real Cacti first.
 */

$cacti_root = dirname(__DIR__, 3);
$autoload   = $cacti_root . '/include/vendor/autoload.php';
$version    = $cacti_root . '/include/cacti_version';
$expected   = __DIR__ . '/.cacti-version';

if (!is_readable($autoload)) {
	throw new RuntimeException("Cacti Composer autoloader is not readable: $autoload");
}

if (!is_readable($version)) {
	throw new RuntimeException("Cacti version file is not readable: $version");
}

if (!is_readable($expected)) {
	throw new RuntimeException("Expected Cacti version file is not readable: $expected");
}

$cacti_version     = trim((string) file_get_contents($version));
$expected_version  = trim((string) file_get_contents($expected));

if ($cacti_version === '') {
	throw new RuntimeException("Cacti version file is empty: $version");
}

if ($expected_version === '') {
	throw new RuntimeException("Expected Cacti version file is empty: $expected");
}

// The CI workflow tracks a moving branch (1.2.x or develop) rather than a pinned release, so any actual version is accepted.
if (!in_array($expected_version, array('1.2.x', 'develop'), true) && $cacti_version !== $expected_version) {
	throw new RuntimeException("Expected Cacti $expected_version, found $cacti_version in $version");
}

require_once $autoload;
require_once __DIR__ . '/TestCase.php';

/*
 * base_path has to point at the Cacti root two levels above this plugin:
 * evidence's source files build include paths from it at runtime.
 */
$GLOBALS['config'] = array(
	'base_path'       => $cacti_root,
	'library_path'    => __DIR__ . '/fixtures/lib',
	'url_path'        => '/cacti/',
	'cacti_version'   => $cacti_version,
	'cacti_server_os' => 'unix',
);

$GLOBALS['__test_db_calls']    = array();
$GLOBALS['__test_db_fixtures'] = array();

/**
 * Queues a canned result for the next matching stubbed db_* call(s).
 *
 * This is the "mock database" for functional tests: instead of connecting to
 * a real MySQL/MariaDB server, a test seeds the exact rows/values a given
 * db_fetch_ or db_execute stub should hand back when it sees a matching SQL
 * statement, then calls the real plugin function and asserts on behavior.
 *
 * @param string          $fn     Stubbed function name, e.g. 'db_fetch_assoc_prepared'.
 * @param string|callable $match  Substring the SQL must contain, or a callable(string $sql, array $params): bool.
 * @param mixed           $result Value to hand back when matched.
 *
 * @return void
 */
function slowlog_test_mock_db($fn, $match, $result) {
	$GLOBALS['__test_db_fixtures'][$fn][] = array('match' => $match, 'result' => $result);
}

/**
 * Clears queued db_* fixtures and the call log. Safe to call between tests.
 *
 * @return void
 */
function slowlog_test_reset_db_mocks() {
	$GLOBALS['__test_db_fixtures'] = array();
	$GLOBALS['__test_db_calls']    = array();
}

/**
 * Records a stubbed db_* call and resolves it against any queued fixtures.
 *
 * @param string $fn      Stubbed function name.
 * @param string $sql     SQL text passed to the stub.
 * @param array  $params  Bind parameters passed to the stub (empty for non-prepared calls).
 * @param mixed  $default Value to return when no fixture matches.
 *
 * @return mixed
 */
function slowlog_test_db_result($fn, $sql, $params, $default) {
	$GLOBALS['__test_db_calls'][] = array('fn' => $fn, 'sql' => $sql, 'params' => $params);

	if (!empty($GLOBALS['__test_db_fixtures'][$fn])) {
		// Most-recently-registered fixture wins, so a test can override a
		// beforeEach() default without it winning by being checked first.
		foreach (array_reverse($GLOBALS['__test_db_fixtures'][$fn]) as $fixture) {
			$matched = is_callable($fixture['match'])
				? $fixture['match']($sql, $params)
				: (strpos($sql, $fixture['match']) !== false);

			if ($matched) {
				if ($fixture['result'] instanceof Throwable) {
					throw $fixture['result'];
				}
				return is_callable($fixture['result']) ? $fixture['result']($sql, $params) : $fixture['result'];
			}
		}
	}

	return $default;
}

if (!function_exists('db_execute')) {
	function db_execute($sql) {
		return slowlog_test_db_result('db_execute', $sql, array(), true);
	}
}

if (!function_exists('db_execute_prepared')) {
	function db_execute_prepared($sql, $params = array()) {
		return slowlog_test_db_result('db_execute_prepared', $sql, $params, true);
	}
}

if (!function_exists('db_fetch_assoc')) {
	function db_fetch_assoc($sql) {
		return slowlog_test_db_result('db_fetch_assoc', $sql, array(), array());
	}
}

if (!function_exists('db_fetch_assoc_prepared')) {
	function db_fetch_assoc_prepared($sql, $params = array()) {
		return slowlog_test_db_result('db_fetch_assoc_prepared', $sql, $params, array());
	}
}

if (!function_exists('db_fetch_row')) {
	function db_fetch_row($sql) {
		return slowlog_test_db_result('db_fetch_row', $sql, array(), array());
	}
}

if (!function_exists('db_fetch_row_prepared')) {
	function db_fetch_row_prepared($sql, $params = array()) {
		return slowlog_test_db_result('db_fetch_row_prepared', $sql, $params, array());
	}
}

if (!function_exists('db_fetch_cell')) {
	function db_fetch_cell($sql) {
		return slowlog_test_db_result('db_fetch_cell', $sql, array(), '');
	}
}

if (!function_exists('db_fetch_cell_prepared')) {
	function db_fetch_cell_prepared($sql, $params = array()) {
		return slowlog_test_db_result('db_fetch_cell_prepared', $sql, $params, '');
	}
}

if (!function_exists('db_qstr')) {
	function db_qstr($string) {
		if ($string === null) {
			return 'NULL';
		}

		return "'" . addslashes($string) . "'";
	}
}

if (!function_exists('db_index_exists')) {
	function db_index_exists($table, $index) {
		return false;
	}
}

if (!function_exists('db_column_exists')) {
	function db_column_exists($table, $column) {
		return slowlog_test_db_result('db_column_exists', $table, array($table, $column), false);
	}
}

if (!function_exists('db_get_global_variable')) {
	function db_get_global_variable($variable, $db_conn = false) {
		// No fixture means an unknown server version, which slowlog_get_storage_engine()
		// treats the same as MariaDB (defaults to Aria).
		return slowlog_test_db_result('db_get_global_variable', $variable, array(), false);
	}
}

if (!function_exists('api_plugin_db_add_column')) {
	function api_plugin_db_add_column($plugin, $table, $data) {
		return slowlog_test_db_result('api_plugin_db_add_column', $table, array($plugin, $table, $data), true);
	}
}

if (!function_exists('api_plugin_db_table_create')) {
	function api_plugin_db_table_create($plugin, $table, $data) {
		return slowlog_test_db_result('api_plugin_db_table_create', $table, array($plugin, $table, $data), true);
	}
}

if (!function_exists('api_plugin_drop_table')) {
	function api_plugin_drop_table($table) {
		return slowlog_test_db_result('api_plugin_drop_table', $table, array($table), true);
	}
}

if (!function_exists('db_table_exists')) {
	function db_table_exists($table) {
		return slowlog_test_db_result('db_table_exists', $table, array($table), false);
	}
}

if (!function_exists('db_update_table')) {
	function db_update_table($table, $data) {
		return slowlog_test_db_result('db_update_table', $table, array($table, $data), true);
	}
}

$GLOBALS['__test_registered_hooks']  = array();
$GLOBALS['__test_registered_realms'] = array();

if (!function_exists('api_plugin_register_hook')) {
	function api_plugin_register_hook($plugin, $hook, $function, $file, $enabled = 1) {
		$GLOBALS['__test_registered_hooks'][] = array(
			'plugin'   => $plugin,
			'hook'     => $hook,
			'function' => $function,
			'file'     => $file,
			'enabled'  => $enabled,
		);

		return true;
	}
}

if (!function_exists('api_plugin_register_realm')) {
	function api_plugin_register_realm($plugin, $file, $description, $enabled = 1) {
		$GLOBALS['__test_registered_realms'][] = array(
			'plugin'      => $plugin,
			'file'        => $file,
			'description' => $description,
			'enabled'     => $enabled,
		);

		return true;
	}
}

if (!function_exists('read_config_option')) {
	function read_config_option($name, $force = false) {
		return '';
	}
}

if (!function_exists('set_config_option')) {
	function set_config_option($name, $value) {
	}
}

if (!function_exists('html_escape')) {
	function html_escape($string) {
		return htmlspecialchars($string, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
}

if (!function_exists('__')) {
	// Widened to variadic (real Cacti signature, include/global_languages.php) purely so
	// PHPStan accepts the printf-style extra-args/domain calls used throughout this plugin
	// (e.g. __('%d Chars', 1024, 'slowlog')) - behavior is unchanged from before (still just
	// returns $text verbatim) so no existing test's expected output changes.
	function __($text, ...$args) {
		return $text;
	}
}

if (!function_exists('__esc')) {
	function __esc($text, ...$args) {
		return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}
}

if (!function_exists('cacti_log')) {
	function cacti_log($message, $also_print = false, $log_type = '', $level = 0) {
		$args = func_get_args();
		$GLOBALS["__test_cacti_log"][] = isset($args[0]) ? (string) $args[0] : "";
	}
}

if (!function_exists('cacti_sizeof')) {
	function cacti_sizeof($array) {
		return is_array($array) ? count($array) : 0;
	}
}

if (!function_exists('array_rekey')) {
	function array_rekey($array, $index, $columns = null) {
		$result = array();

		foreach ((array) $array as $row) {
			$key = is_array($index) ? implode(':', array_intersect_key($row, array_flip($index))) : $row[$index];

			if ($columns === null) {
				$result[$key] = $row;
			} elseif (is_array($columns)) {
				$result[$key] = array_intersect_key($row, array_flip($columns));
			} else {
				$result[$key] = $row[$columns];
			}
		}

		return $result;
	}
}

if (!function_exists('is_realm_allowed')) {
	function is_realm_allowed($realm) {
		$GLOBALS['__test_realm_checks'][] = $realm;

		return isset($GLOBALS['__test_realm_allowed']) ? (bool) $GLOBALS['__test_realm_allowed'] : true;
	}
}

if (!function_exists('get_selected_theme')) {
	function get_selected_theme() {
		return isset($GLOBALS['__test_selected_theme']) ? $GLOBALS['__test_selected_theme'] : 'modern';
	}
}

if (!function_exists('raise_message')) {
	function raise_message($id, $text = '', $level = 0) {
	}
}

/*
 * The request helpers read $_REQUEST as Cacti's lib/html_utility.php does, so a test that sets
 * $_REQUEST sees the value Cacti would hand the plugin. A test that sets nothing gets the default.
 */
if (!function_exists('isset_request_var')) {
	function isset_request_var($variable) {
		return isset($_REQUEST[$variable]);
	}
}

if (!function_exists('isempty_request_var')) {
	function isempty_request_var($variable) {
		return empty($_REQUEST[$variable]);
	}
}

if (!function_exists('unset_request_var')) {
	function unset_request_var($variable) {
		unset($GLOBALS['_CACTI_REQUEST'][$variable], $_REQUEST[$variable]);
	}
}

if (!function_exists('get_request_var')) {
	function get_request_var($name, $default = '') {
		return $GLOBALS['_CACTI_REQUEST'][$name] ?? $_REQUEST[$name] ?? $default;
	}
}

if (!function_exists('get_nfilter_request_var')) {
	function get_nfilter_request_var($name, $default = '') {
		return $GLOBALS['_CACTI_REQUEST'][$name] ?? $_REQUEST[$name] ?? $default;
	}
}

if (!function_exists('die_html_input_error')) {
	// Cacti prints an error page and exits; an exception lets a test observe that the request stops here.
	function die_html_input_error($variable = '', $value = '', $message = '') {
		throw new RuntimeException('Validation error for variable ' . $variable);
	}
}

if (!function_exists('get_filter_request_var')) {
	function get_filter_request_var($name, $filter = FILTER_VALIDATE_INT, $options = array()) {
		if (!isset($_REQUEST[$name])) {
			return isset($options['default']) ? $options['default'] : null;
		}

		$value = $_REQUEST[$name];

		if (empty($value) || $value === '0') {
			return $value;
		}

		$filtered = filter_var($value, $filter, $options);

		if ($filtered === false) {
			die_html_input_error($name, $value);
		}

		return $filtered;
	}
}

if (!function_exists('form_input_validate')) {
	function form_input_validate($value, $name, $regex, $optional, $error) {
		return $value;
	}
}

if (!function_exists('is_error_message')) {
	function is_error_message() {
		return false;
	}
}

if (!function_exists('sql_save')) {
	function sql_save($array, $table, $key = 'id') {
		return $GLOBALS['__test_sql_save_result'] ?? (isset($array['id']) ? $array['id'] : 1);
	}
}

if (!function_exists('cacti_escapeshellcmd')) {
	function cacti_escapeshellcmd($command) {
		return escapeshellcmd($command);
	}
}

if (!function_exists('cacti_escapeshellarg')) {
	function cacti_escapeshellarg($arg) {
		return escapeshellarg($arg);
	}
}

if (!function_exists('exec_background')) {
	function exec_background($command, $args = '') {
		$GLOBALS['__test_db_calls'][] = array('fn' => 'exec_background', 'sql' => trim($command . ' ' . $args), 'params' => array());

		return true;
	}
}

if (!defined('CACTI_PATH_BASE')) {
	define('CACTI_PATH_BASE', $GLOBALS['config']['base_path']);
}

if (!defined('POLLER_VERBOSITY_LOW')) {
	define('POLLER_VERBOSITY_LOW', 2);
}

if (!defined('POLLER_VERBOSITY_MEDIUM')) {
	define('POLLER_VERBOSITY_MEDIUM', 3);
}

if (!defined('POLLER_VERBOSITY_DEBUG')) {
	define('POLLER_VERBOSITY_DEBUG', 5);
}

if (!defined('POLLER_VERBOSITY_NONE')) {
	define('POLLER_VERBOSITY_NONE', 6);
}

if (!defined('MESSAGE_LEVEL_ERROR')) {
	define('MESSAGE_LEVEL_ERROR', 1);
}

if (!defined('MESSAGE_LEVEL_INFO')) {
	define('MESSAGE_LEVEL_INFO', 4);
}

/**
 * Load a plugin source file at global scope.
 *
 * Some plugin files define data as file-scope variables that the rest of
 * the plugin reads as globals, and they read $config while doing so.
 * Requiring them from inside a method would make both halves of that
 * method-local, so the require happens here and any variable the file
 * introduced is published to $GLOBALS.
 *
 * @param string $path Absolute path to the file.
 *
 * @return void
 */
/**
 * The last bulk INSERT into plugin_slowlog_details that import_logfile() issued, from the call log.
 *
 * @return string The SQL text, or '' when none was issued.
 */
function slowlog_test_last_details_insert() {
	$sql = '';

	foreach ($GLOBALS['__test_db_calls'] as $call) {
		if ($call['fn'] === 'db_execute' && strpos($call['sql'], 'INSERT INTO plugin_slowlog_details (') !== false) {
			$sql = $call['sql'];
		}
	}

	return $sql;
}

/**
 * Writes the given lines to a temporary slow log, imports it with import_logfile() (no background
 * worker) and returns the bulk INSERT it issued. Needs includes/functions.php to be loaded.
 *
 * @param array<int, string> $lines  The log, one element per line.
 * @param int                $length The maximum query length option.
 * @param int|null           $logid  A pre-created parent logid, or null.
 *
 * @return string The INSERT SQL, or '' when none was issued.
 */
function slowlog_test_import(array $lines, $length = -1, $logid = null) {
	slowlog_test_mock_db('db_fetch_cell_prepared', 'COUNT(*)', 1);

	$file = tempnam(sys_get_temp_dir(), 'slowlog_test_');

	file_put_contents($file, implode("\n", $lines) . "\n");
	import_logfile($file, 'test', $length, 'accounts users', false, false, null, $logid);
	@unlink($file);

	return slowlog_test_last_details_insert();
}

function slowlog_test_load($path) {
	global $config;

	$__before = get_defined_vars();

	require_once $path;

	foreach (get_defined_vars() as $__name => $__value) {
		if (!array_key_exists($__name, $__before) && strncmp($__name, '__', 2) !== 0) {
			$GLOBALS[$__name] = $__value;
		}
	}
}

/**
 * Read the plugin helper modules for source-contract security assertions.
 *
 * @return string Combined helper source.
 */
function slowlog_test_helper_source(): string {
	$source = '';
	foreach (['functions.php', 'log_parser.php', 'sql_tables.php', 'statistics.php', 'queries.php'] as $file) {
		$source .= file_get_contents(__DIR__ . '/../includes/' . $file) . PHP_EOL;
	}
	return $source;
}
