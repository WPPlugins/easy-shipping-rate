<?php

namespace EasyShippingRate\Rules;

/**
 * The From–To window of a "Time of day" rule. Both sides are optional, and
 * both are included in the window.
 */
final class TimeRange {

	private const NO_LIMIT = '';

	/**
	 * @param string $now  Time of day at the store, as HH:MM.
	 * @param string $from Start of the window, or empty for no limit.
	 * @param string $to   End of the window, or empty for no limit.
	 * @return bool
	 */
	public static function contains( $now, $from, $to ) {
		$starts = self::NO_LIMIT !== $from;
		$ends   = self::NO_LIMIT !== $to;

		if ( ! $starts && ! $ends ) {
			return false;
		}

		if ( ! $starts ) {
			return $now <= $to;
		}

		if ( ! $ends ) {
			return $now >= $from;
		}

		if ( self::runs_past_midnight( $from, $to ) ) {
			return $now >= $from || $now <= $to;
		}

		return $now >= $from && $now <= $to;
	}

	/**
	 * A window such as 22:00–06:00 ends the day after it starts.
	 *
	 * @param string $from Start of the window, as HH:MM.
	 * @param string $to   End of the window, as HH:MM.
	 * @return bool
	 */
	private static function runs_past_midnight( $from, $to ) {
		return $from > $to;
	}
}
