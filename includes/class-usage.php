<?php
/**
 * Daily image counter.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts generated images per day, so a site has a ceiling on its spending.
 */
final class Usage {

	/**
	 * Option holding the current day and its count.
	 */
	private const OPTION = 'jcore_banaani_usage';

	/**
	 * Returns the number of images generated today, in the site's timezone.
	 *
	 * @return int
	 */
	public static function today(): int {
		$usage = get_option( self::OPTION, array() );

		return is_array( $usage ) && wp_date( 'Y-m-d' ) === ( $usage['day'] ?? '' ) ? (int) $usage['count'] : 0;
	}

	/**
	 * Counts one image before it is requested.
	 *
	 * @return bool False when the daily limit is reached.
	 */
	public static function reserve(): bool {
		$count = self::today();
		if ( $count >= Settings::get()['daily_limit'] ) {
			return false;
		}
		self::store( $count + 1 );

		return true;
	}

	/**
	 * Gives back a reserved image that was never made.
	 *
	 * @return void
	 */
	public static function release(): void {
		self::store( max( 0, self::today() - 1 ) );
	}

	/**
	 * Stores today's count.
	 *
	 * @param int $count Number of images.
	 *
	 * @return void
	 */
	private static function store( int $count ): void {
		update_option(
			self::OPTION,
			array(
				'day'   => wp_date( 'Y-m-d' ),
				'count' => $count,
			),
			false
		);
	}
}
