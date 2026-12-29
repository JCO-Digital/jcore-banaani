<?php
/**
 * Temporary storage for editing sessions.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Works on the plugin's own files, which need locking; WP_Filesystem has none and may ask for FTP credentials.

/**
 * Keeps every step of an editing session on disk until it is saved.
 *
 * A session is a folder with an unguessable name in uploads, holding the images
 * and a `session.json` that describes them. The images are only handed out
 * through REST, to the user who started the session.
 */
final class Drafts {

	/**
	 * Cron hook that removes abandoned sessions.
	 */
	public const CRON_HOOK = 'jcore_banaani_cleanup';

	/**
	 * How long a session may stay untouched.
	 */
	private const LIFETIME = 2 * DAY_IN_SECONDS;

	/**
	 * Schedules the cleanup.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::CRON_HOOK, array( self::class, 'cleanup' ) );
		add_action(
			'init',
			static function (): void {
				if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK );
				}
			}
		);
	}

	/**
	 * Stops the cleanup when the plugin is deactivated.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Starts a session.
	 *
	 * @param int $user_id       The owner.
	 * @param int $attachment_id Image being edited, or 0.
	 *
	 * @return array<string, mixed>|WP_Error The session.
	 */
	public static function create( int $user_id, int $attachment_id ): array|WP_Error {
		$id  = bin2hex( random_bytes( 16 ) );
		$dir = self::root() . '/' . $id;
		if ( ! wp_mkdir_p( $dir ) ) {
			return self::write_error();
		}
		self::protect();

		$session = array(
			'id'         => $id,
			'user'       => $user_id,
			'attachment' => $attachment_id,
			'steps'      => array(),
		);
		if ( false === file_put_contents( $dir . '/session.json', wp_json_encode( $session ), LOCK_EX ) ) {
			return self::write_error();
		}

		return $session;
	}

	/**
	 * Loads a session if it belongs to the user.
	 *
	 * @param string $id      Session ID.
	 * @param int    $user_id The user asking for it.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function load( string $id, int $user_id ): array|WP_Error {
		$session = self::change( $id );
		if ( null === $session || $user_id !== (int) $session['user'] ) {
			return new WP_Error( 'jcore_banaani_no_session', __( 'This editing session no longer exists.', 'jcore-banaani' ), array( 'status' => 404 ) );
		}

		return $session;
	}

	/**
	 * Adds an image to a session.
	 *
	 * @param string               $id    Session ID.
	 * @param string               $bytes Raw image.
	 * @param array<string, mixed> $step  Details: `parent`, `label` and `base`.
	 *
	 * @return array<string, mixed>|WP_Error The updated session.
	 */
	public static function add_step( string $id, string $bytes, array $step ): array|WP_Error {
		$dir  = self::root() . '/' . $id;
		$temp = $dir . '/' . bin2hex( random_bytes( 8 ) );
		if ( ! is_dir( $dir ) || strlen( $bytes ) !== file_put_contents( $temp, $bytes ) ) {
			return self::write_error();
		}

		$info = Image::info( $temp );
		if ( null === $info ) {
			wp_delete_file( $temp );

			return new WP_Error( 'jcore_banaani_bad_image', __( 'The image could not be read, or its format is not supported.', 'jcore-banaani' ), array( 'status' => 422 ) );
		}

		$file = $temp . '.' . Image::EXTENSIONS[ $info['mime'] ];
		rename( $temp, $file );
		$step += $info + array(
			'file'  => basename( $file ),
			'alpha' => Image::has_transparency( $file ),
		);

		$session = self::change(
			$id,
			static function ( array $session ) use ( $step ): array {
				$step['id']         = count( $session['steps'] ) + 1;
				$session['steps'][] = $step;

				return $session;
			}
		);

		return $session ?? self::write_error();
	}

	/**
	 * Finds a step in a session.
	 *
	 * @param array<string, mixed> $session The session.
	 * @param int                  $step_id Step number.
	 *
	 * @return array<string, mixed>|WP_Error The step, with its `path`.
	 */
	public static function step( array $session, int $step_id ): array|WP_Error {
		foreach ( $session['steps'] as $step ) {
			$path = self::root() . '/' . $session['id'] . '/' . $step['file'];
			if ( $step_id === $step['id'] && is_file( $path ) ) {
				return $step + array( 'path' => $path );
			}
		}

		return new WP_Error( 'jcore_banaani_no_step', __( 'That version of the image no longer exists.', 'jcore-banaani' ), array( 'status' => 404 ) );
	}

	/**
	 * Marks a session as in use, so cleanup leaves it alone.
	 *
	 * @param string $id Session ID.
	 *
	 * @return void
	 */
	public static function touch( string $id ): void {
		touch( self::root() . '/' . $id . '/session.json' );
	}

	/**
	 * Deletes a session and its images.
	 *
	 * @param string $id Session ID.
	 *
	 * @return void
	 */
	public static function delete( string $id ): void {
		$dir = self::root() . '/' . $id;
		if ( ! self::is_id( $id ) || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			wp_delete_file( $file );
		}
		rmdir( $dir );
	}

	/**
	 * Deletes sessions nobody has touched for a while.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		foreach ( (array) glob( self::root() . '/*', GLOB_ONLYDIR ) as $dir ) {
			$manifest = $dir . '/session.json';
			$touched  = filemtime( is_file( $manifest ) ? $manifest : $dir );
			if ( $touched < time() - self::LIFETIME ) {
				self::delete( basename( $dir ) );
			}
		}
	}

	/**
	 * Reads a session's description and optionally changes it, under a lock.
	 *
	 * @param string        $id     Session ID.
	 * @param callable|null $change Receives the session and returns the new one.
	 *
	 * @return array<string, mixed>|null Null when there is no such session.
	 */
	private static function change( string $id, ?callable $change = null ): ?array {
		$file = self::root() . '/' . $id . '/session.json';
		if ( ! self::is_id( $id ) || ! is_file( $file ) ) {
			return null;
		}

		$handle = fopen( $file, 'r+' );
		if ( false === $handle ) {
			return null;
		}
		flock( $handle, $change ? LOCK_EX : LOCK_SH );

		$session = json_decode( (string) stream_get_contents( $handle ), true );
		$session = is_array( $session ) ? $session : null;

		if ( null !== $session && $change ) {
			$session = $change( $session );
			rewind( $handle );
			ftruncate( $handle, 0 );
			fwrite( $handle, (string) wp_json_encode( $session ) );
		}
		fclose( $handle );

		return $session;
	}

	/**
	 * Tells whether a string looks like a session ID, and so is safe in a path.
	 *
	 * @param string $id Candidate.
	 *
	 * @return bool
	 */
	private static function is_id( string $id ): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}\z/', $id );
	}

	/**
	 * Returns the folder all sessions live in.
	 *
	 * @return string
	 */
	private static function root(): string {
		return wp_upload_dir( null, false )['basedir'] . '/jcore-banaani';
	}

	/**
	 * Blocks direct access and listings where the web server honours it. On
	 * servers that ignore .htaccess the unguessable names do the job.
	 *
	 * @return void
	 */
	private static function protect(): void {
		$root = self::root();
		if ( ! is_file( $root . '/index.php' ) ) {
			file_put_contents( $root . '/index.php', "<?php\n// Silence is golden.\n" );
			file_put_contents( $root . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		}
	}

	/**
	 * Error for a disk that can't be written.
	 *
	 * @return WP_Error
	 */
	private static function write_error(): WP_Error {
		return new WP_Error( 'jcore_banaani_write', __( 'The image could not be stored. Check that the uploads folder is writable.', 'jcore-banaani' ), array( 'status' => 500 ) );
	}
}
