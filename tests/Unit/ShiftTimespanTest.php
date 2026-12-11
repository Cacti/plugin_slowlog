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
 * The Details view's shift arrows move the date range by one Cacti time shift interval.
 */

uses(TestCase::class);

beforeEach(function () {
	TestCase::loadPluginSource('includes/functions.php');
});

it('moves both ends of the range by the interval', function ($direction, $interval, $expected) {
	expect(slowlog_shift_timespan('2024-06-10 12:00', '2024-06-11 12:00', $interval, $direction))->toBe($expected);
})->with([
	'left 1 Day'    => ['left', '1 Day', ['2024-06-09 12:00', '2024-06-10 12:00']],
	'right 30 Min'  => ['right', '30 Min', ['2024-06-10 12:30', '2024-06-11 12:30']],
	'left 2 Weeks'  => ['left', '2 Weeks', ['2024-05-27 12:00', '2024-05-28 12:00']],
]);

it('keeps seconds when the range has them', function () {
	expect(slowlog_shift_timespan('2024-06-10 12:00:05', '2024-06-11 12:00:05', '1 Hour', 'right'))
		->toBe(['2024-06-10 13:00:05', '2024-06-11 13:00:05']);
});

it('keeps the precision of each end on its own', function () {
	expect(slowlog_shift_timespan('2024-06-10 12:00', '2024-06-11 12:00:05', '1 Hour', 'right'))
		->toBe(['2024-06-10 13:00', '2024-06-11 13:00:05']);
});

it('keeps the length of the range across a month end', function () {
	expect(slowlog_shift_timespan('2024-01-31 00:00', '2024-02-01 00:00', '1 Month', 'right'))
		->toBe(['2024-03-02 00:00', '2024-03-03 00:00']);
});

it('refuses a date or an interval it cannot read', function ($date1, $interval) {
	expect(slowlog_shift_timespan($date1, '2024-06-11 12:00', $interval, 'left'))->toBeNull();
})->with([
	'bad date'     => ['not a date', '1 Day'],
	'bad interval' => ['2024-06-10 12:00', 'next monday'],
	'unknown unit' => ['2024-06-10 12:00', '1 qqqqqqqq'],
	'empty'        => ['2024-06-10 12:00', ''],
]);
