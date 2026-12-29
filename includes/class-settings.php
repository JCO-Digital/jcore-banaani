<?php
/**
 * Plugin settings.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the `jcore_banaani_settings` option.
 */
final class Settings {

	/**
	 * Option holding the settings array.
	 */
	public const OPTION = 'jcore_banaani_settings';

	/**
	 * Constant or environment variable that overrides the stored API key.
	 */
	private const KEY_NAME = 'JCORE_BANAANI_API_KEY';

	/**
	 * Image sizes offered to the user.
	 */
	public const SIZES = array( '1K', '2K', '4K' );

	/**
	 * Default value of every setting. Only these keys are stored.
	 */
	private const DEFAULTS = array(
		'api_key'      => '',
		'daily_limit'  => 100,
		'default_size' => '2K',
	);

	/**
	 * Returns the stored settings merged over the defaults.
	 *
	 * @return array{api_key: string, daily_limit: int, default_size: string}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );

		return array_merge( self::DEFAULTS, is_array( $stored ) ? array_intersect_key( $stored, self::DEFAULTS ) : array() );
	}

	/**
	 * Stores changed settings.
	 *
	 * @param array<string, mixed> $changes Settings to change.
	 *
	 * @return void
	 */
	public static function update( array $changes ): void {
		$settings = array_merge( self::get(), array_intersect_key( $changes, self::DEFAULTS ) );

		update_option( self::OPTION, $settings, false );
	}

	/**
	 * Tells where the API key comes from.
	 *
	 * @return string `constant`, `environment`, `database` or `none`.
	 */
	public static function key_source(): string {
		if ( defined( self::KEY_NAME ) && '' !== (string) constant( self::KEY_NAME ) ) {
			return 'constant';
		}
		if ( '' !== (string) getenv( self::KEY_NAME ) ) {
			return 'environment';
		}

		return '' !== self::get()['api_key'] ? 'database' : 'none';
	}

	/**
	 * Returns the Gemini API key, or an empty string.
	 *
	 * @return string
	 */
	public static function api_key(): string {
		return match ( self::key_source() ) {
			'constant'    => (string) constant( self::KEY_NAME ),
			'environment' => (string) getenv( self::KEY_NAME ),
			default       => self::get()['api_key'],
		};
	}
}
