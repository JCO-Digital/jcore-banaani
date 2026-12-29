<?php
/**
 * The settings screen and the React app it hosts.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the settings page and enqueues its assets.
 */
final class Menu {

	/**
	 * Page slug, also the script and style handle.
	 */
	public const SLUG = 'jcore-banaani';

	/**
	 * Hook suffix `add_options_page()` returns for this screen.
	 */
	private const HOOK = 'settings_page_' . self::SLUG;

	/**
	 * Hooks the page and its assets.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	/**
	 * Returns the admin URL of the settings screen.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	/**
	 * Registers the settings sub-page.
	 *
	 * @return void
	 */
	public static function add_page(): void {
		add_options_page(
			__( 'JCORE Banaani', 'jcore-banaani' ),
			__( 'JCORE Banaani', 'jcore-banaani' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render_page' )
		);
	}

	/**
	 * Outputs the mount point the React app renders into.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		require JCORE_BANAANI_PATH . 'views/admin/page.php';
	}

	/**
	 * Enqueues the React app, on this screen only.
	 *
	 * @param string $hook The current admin page hook.
	 *
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		if ( self::HOOK === $hook ) {
			Assets::enqueue( self::SLUG, 'admin' );
		}
	}
}
