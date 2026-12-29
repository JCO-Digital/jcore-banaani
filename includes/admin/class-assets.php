<?php
/**
 * Loading of the built React apps.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues a webpack entry with its style and translations.
 */
final class Assets {

	/**
	 * Enqueues one entry.
	 *
	 * @param string $handle Script and style handle.
	 * @param string $entry  Name of the build entry.
	 *
	 * @return bool False when the plugin has not been built.
	 */
	public static function enqueue( string $handle, string $entry ): bool {
		$asset_file = JCORE_BANAANI_PATH . 'build/' . $entry . '.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return false;
		}
		$asset = require $asset_file;

		wp_enqueue_script( $handle, JCORE_BANAANI_URL . 'build/' . $entry . '.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( $handle, 'jcore-banaani', JCORE_BANAANI_PATH . 'languages' );

		if ( is_readable( JCORE_BANAANI_PATH . 'build/style-' . $entry . '.css' ) ) {
			wp_enqueue_style( $handle, JCORE_BANAANI_URL . 'build/style-' . $entry . '.css', array( 'wp-components' ), $asset['version'] );
		}

		return true;
	}
}
