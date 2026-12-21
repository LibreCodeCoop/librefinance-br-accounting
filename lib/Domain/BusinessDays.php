<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Business days of the Brazilian national calendar: weekdays that are not
 * national holidays or bank closing days (Carnival Monday and Tuesday,
 * Good Friday, Corpus Christi). Dates are calendar dates (Y-m-d) without a
 * time zone; state and municipal holidays are not considered.
 */
final class BusinessDays {
	/** Fixed national holidays (month-day); 20 November since Lei 14.759/2023 (from 2024). */
	private const FIXED = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '12-25'];

	public static function date(string $ymd): DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone('UTC'));
		if ($date === false || $date->format('Y-m-d') !== $ymd) {
			throw new \InvalidArgumentException('invalid_date');
		}
		return $date;
	}

	public static function isHoliday(DateTimeImmutable $day): bool {
		$md = $day->format('m-d');
		$year = (int)$day->format('Y');
		if (in_array($md, self::FIXED, true) || ($md === '11-20' && $year >= 2024)) {
			return true;
		}
		$easter = self::easter($year);
		foreach (['-48 days', '-47 days', '-2 days', '+60 days'] as $offset) {
			if ($easter->modify($offset)->format('m-d') === $md) {
				return true;
			}
		}
		return false;
	}

	public static function isBusinessDay(DateTimeImmutable $day): bool {
		return (int)$day->format('N') < 6 && !self::isHoliday($day);
	}

	/** The day itself when it is a business day, else the next one. */
	public static function onOrAfter(DateTimeImmutable $day): DateTimeImmutable {
		while (!self::isBusinessDay($day)) {
			$day = $day->modify('+1 day');
		}
		return $day;
	}

	/** The day itself when it is a business day, else the previous one. */
	public static function onOrBefore(DateTimeImmutable $day): DateTimeImmutable {
		while (!self::isBusinessDay($day)) {
			$day = $day->modify('-1 day');
		}
		return $day;
	}

	public static function last(int $year, int $month): DateTimeImmutable {
		return self::onOrBefore(self::first($year, $month)->modify('last day of this month'));
	}

	/** The n-th business day of a month (n >= 1). */
	public static function nth(int $year, int $month, int $n): DateTimeImmutable {
		$day = self::onOrAfter(self::first($year, $month));
		for ($i = 1; $i < $n; $i++) {
			$day = self::onOrAfter($day->modify('+1 day'));
		}
		return $day;
	}

	public static function first(int $year, int $month): DateTimeImmutable {
		return self::date(sprintf('%04d-%02d-01', $year, $month));
	}

	/** Easter Sunday (Gregorian, anonymous algorithm). */
	private static function easter(int $year): DateTimeImmutable {
		$a = $year % 19;
		$b = intdiv($year, 100);
		$c = $year % 100;
		$d = intdiv($b, 4);
		$e = $b % 4;
		$f = intdiv($b + 8, 25);
		$g = intdiv($b - $f + 1, 3);
		$h = (19 * $a + $b - $d - $g + 15) % 30;
		$i = intdiv($c, 4);
		$k = $c % 4;
		$l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
		$m = intdiv($a + 11 * $h + 22 * $l, 451);
		$month = intdiv($h + $l - 7 * $m + 114, 31);
		$day = (($h + $l - 7 * $m + 114) % 31) + 1;
		return self::date(sprintf('%04d-%02d-%02d', $year, $month, $day));
	}
}
