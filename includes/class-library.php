<?php
/**
 * Saving results to the media library.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates attachments, replaces their files and brings the originals back.
 *
 * Files that content may link to are never removed before the attachment itself
 * is deleted. Those no longer in the attachment's metadata are listed in
 * FILES_META, because core only deletes what the metadata names.
 */
final class Library {

	/**
	 * Meta describing the original files, set by the first replacement.
	 */
	private const BACKUP_META = '_jcore_banaani_backup';

	/**
	 * Meta listing extra files to delete along with the attachment.
	 */
	private const FILES_META = '_jcore_banaani_files';

	/**
	 * Hooks the clean-up of extra files.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'delete_attachment', array( self::class, 'delete_extra_files' ) );
	}

	/**
	 * Returns the local file of an attachment the plugin can edit.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return array{path: string, width: int, height: int, mime: string}|WP_Error
	 */
	public static function file( int $id ): array|WP_Error {
		$path = 'attachment' === get_post_type( $id ) ? (string) get_attached_file( $id ) : '';
		if ( '' === $path || ! is_file( $path ) ) {
			return new WP_Error( 'jcore_banaani_no_file', __( 'The image file was not found on this server.', 'jcore-banaani' ), array( 'status' => 404 ) );
		}

		$info = Image::info( $path );
		if ( null === $info ) {
			return new WP_Error( 'jcore_banaani_bad_image', __( 'The image could not be read, or its format is not supported.', 'jcore-banaani' ), array( 'status' => 422 ) );
		}

		return array( 'path' => $path ) + $info;
	}

	/**
	 * Tells whether an attachment has an original to go back to.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return bool
	 */
	public static function can_restore( int $id ): bool {
		return is_array( get_post_meta( $id, self::BACKUP_META, true ) );
	}

	/**
	 * Works out what replacing an attachment with a step would do.
	 *
	 * @param array<string, mixed> $current Result of file().
	 * @param array<string, mixed> $step    The step.
	 *
	 * @return array{mime: string, url_changes: bool, size_changes: bool, upscaled: bool}
	 */
	public static function preview_replace( array $current, array $step ): array {
		$mime = $current['mime'];
		if ( ( $step['alpha'] && ! Image::supports_alpha( $mime ) ) || ! wp_image_editor_supports( array( 'mime_type' => $mime ) ) ) {
			$mime = $step['alpha'] ? 'image/png' : 'image/jpeg';
		}
		$same_ratio = Image::same_ratio( $current, $step );

		return array(
			'mime'         => $mime,
			'url_changes'  => $mime !== $current['mime'],
			'size_changes' => ! $same_ratio,
			'upscaled'     => $same_ratio && $current['width'] > $step['width'] * 1.05,
		);
	}

	/**
	 * Saves a step as a new attachment.
	 *
	 * @param array<string, mixed> $step   The step.
	 * @param string               $title  Title, also used for the file name.
	 * @param string               $alt    Alternative text.
	 * @param int                  $source Attachment the image was made from, or 0.
	 *
	 * @return int|WP_Error Attachment ID.
	 */
	public static function save_new( array $step, string $title, string $alt, int $source ): int|WP_Error {
		self::load_admin_functions();

		$name = sanitize_file_name( remove_accents( $title ) );
		if ( '' === $name && $source ) {
			$name = pathinfo( (string) get_attached_file( $source ), PATHINFO_FILENAME ) . '-edited';
		}
		$name = '' !== $name ? $name : 'banaani-' . wp_date( 'Ymd-His' );

		// Sideloading moves the file, so give it a copy.
		$temp = wp_tempnam( $step['file'] );
		if ( ! $temp || ! copy( $step['path'], $temp ) ) {
			return self::write_error();
		}

		$id = media_handle_sideload(
			array(
				'name'     => $name . '.' . Image::EXTENSIONS[ $step['mime'] ],
				'tmp_name' => $temp,
			),
			0,
			null,
			array( 'post_title' => wp_slash( '' !== $title ? $title : $name ) )
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $temp );

			return $id;
		}

		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}

		return $id;
	}

	/**
	 * Replaces an attachment's image with a step, keeping its ID and texts.
	 *
	 * @param int                  $id   Attachment ID.
	 * @param array<string, mixed> $step The step.
	 *
	 * @return true|WP_Error
	 */
	public static function replace( int $id, array $step ): bool|WP_Error {
		self::load_admin_functions();

		$current = self::file( $id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$plan     = self::preview_replace( $current, $step );
		$old_meta = wp_get_attachment_metadata( $id, true );
		$base     = self::base_file( $id, $current['path'] );
		$fit      = $plan['size_changes'] ? null : $current;

		// Prepare the result first: a failure here leaves the attachment untouched.
		$directory = dirname( $base );
		$ready     = $directory . '/' . wp_unique_filename( $directory, 'banaani-' . bin2hex( random_bytes( 8 ) ) . '.' . Image::EXTENSIONS[ $plan['mime'] ] );
		$converted = Image::convert( $step['path'], $ready, $plan['mime'], $fit );
		if ( is_wp_error( $converted ) ) {
			return $converted;
		}

		$backup = self::back_up( $id, $base, $current );
		if ( is_wp_error( $backup ) ) {
			wp_delete_file( $ready );

			return $backup;
		}
		self::remember_files( $id );

		$target = $base;
		$scaled = $base !== $current['path'];
		if ( $plan['url_changes'] ) {
			$target = $directory . '/' . wp_unique_filename( $directory, pathinfo( $base, PATHINFO_FILENAME ) . '.' . Image::EXTENSIONS[ $plan['mime'] ] );
			$scaled = false;
		}

		$written = copy( $ready, $target ) && ( ! $scaled || copy( $ready, $current['path'] ) );
		wp_delete_file( $ready );
		if ( ! $written ) {
			self::restore( $id );

			return self::write_error();
		}

		self::regenerate(
			$id,
			$target,
			$plan['mime'],
			$scaled ? $current['path'] : '',
			is_array( $old_meta ) ? ( $old_meta['image_meta'] ?? null ) : null,
			$plan['url_changes'] || $plan['size_changes'] || ! is_array( $old_meta ) ? array() : (array) ( $old_meta['sizes'] ?? array() )
		);

		return true;
	}

	/**
	 * Brings back the files an attachment had before its first replacement.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return true|WP_Error
	 */
	public static function restore( int $id ): bool|WP_Error {
		self::load_admin_functions();

		$backup = get_post_meta( $id, self::BACKUP_META, true );
		if ( ! is_array( $backup ) ) {
			return new WP_Error( 'jcore_banaani_no_backup', __( 'There is no original to restore.', 'jcore-banaani' ), array( 'status' => 404 ) );
		}

		$root = self::uploads();
		foreach ( $backup['copies'] as $copy ) {
			if ( ! is_file( $root . $copy ) ) {
				return new WP_Error( 'jcore_banaani_no_backup', __( 'The backup of the original is missing from the server.', 'jcore-banaani' ), array( 'status' => 404 ) );
			}
		}

		self::remember_files( $id );
		foreach ( $backup['copies'] as $file => $copy ) {
			if ( ! copy( $root . $copy, $root . $file ) ) {
				return self::write_error();
			}
		}

		// Core makes the scaled or rotated version from the base file again.
		self::regenerate( $id, $root . $backup['base'], $backup['mime'], '', null );

		foreach ( $backup['copies'] as $copy ) {
			wp_delete_file( $root . $copy );
		}
		delete_post_meta( $id, self::BACKUP_META );

		return true;
	}

	/**
	 * Deletes backups and replaced files together with their attachment.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return void
	 */
	public static function delete_extra_files( int $id ): void {
		$backup = get_post_meta( $id, self::BACKUP_META, true );
		$files  = (array) get_post_meta( $id, self::FILES_META, true );
		if ( is_array( $backup ) ) {
			$files = array_merge( $files, array_values( $backup['copies'] ) );
		}

		$root = self::uploads();
		foreach ( array_filter( $files ) as $file ) {
			wp_delete_file_from_directory( $root . $file, $root );
		}
	}

	/**
	 * Returns the file core names the thumbnails after.
	 *
	 * For large uploads that is `photo.jpg`, though the attached file is
	 * `photo-scaled.jpg`. Working from it keeps every thumbnail URL the same.
	 *
	 * @param int    $id       Attachment ID.
	 * @param string $attached Path of the attached file.
	 *
	 * @return string
	 */
	private static function base_file( int $id, string $attached ): string {
		$original = wp_get_original_image_path( $id, true );
		if ( ! $original || ! is_file( $original ) ) {
			return $attached;
		}

		$name = pathinfo( $original, PATHINFO_FILENAME );

		// The extension must match too: a HEIC original has a JPEG as its scaled version.
		return in_array( pathinfo( $attached, PATHINFO_FILENAME ), array( $name . '-scaled', $name . '-rotated' ), true )
			&& pathinfo( $original, PATHINFO_EXTENSION ) === pathinfo( $attached, PATHINFO_EXTENSION )
			? $original : $attached;
	}

	/**
	 * Copies the original files aside, unless that was done before.
	 *
	 * @param int                  $id      Attachment ID.
	 * @param string               $base    Result of base_file().
	 * @param array<string, mixed> $current Result of file().
	 *
	 * @return true|WP_Error
	 */
	private static function back_up( int $id, string $base, array $current ): bool|WP_Error {
		if ( self::can_restore( $id ) ) {
			return true;
		}

		$copies = array();
		foreach ( array_unique( array( $base, $current['path'] ) ) as $file ) {
			$copy = sprintf( '%s/%s-original-%s.%s', dirname( $file ), pathinfo( $file, PATHINFO_FILENAME ), bin2hex( random_bytes( 8 ) ), pathinfo( $file, PATHINFO_EXTENSION ) );
			if ( ! copy( $file, $copy ) ) {
				array_map( static fn( string $made ) => wp_delete_file( self::uploads() . $made ), $copies );

				return self::write_error();
			}
			$copies[ self::relative( $file ) ] = self::relative( $copy );
		}

		update_post_meta(
			$id,
			self::BACKUP_META,
			wp_slash(
				array(
					'base'   => self::relative( $base ),
					'mime'   => $current['mime'],
					'copies' => $copies,
				)
			)
		);

		return true;
	}

	/**
	 * Lists the attachment's present files for deletion with the attachment.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return void
	 */
	private static function remember_files( int $id ): void {
		$attached  = (string) get_attached_file( $id );
		$directory = dirname( $attached ) . '/';
		$meta      = wp_get_attachment_metadata( $id, true );
		$meta      = is_array( $meta ) ? $meta : array();

		$files = array( $attached );
		if ( ! empty( $meta['original_image'] ) ) {
			$files[] = $directory . $meta['original_image'];
		}
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$files[] = $directory . $size['file'];
			}
		}

		$known = array_filter( (array) get_post_meta( $id, self::FILES_META, true ) );
		$files = array_map( array( self::class, 'relative' ), $files );

		update_post_meta( $id, self::FILES_META, wp_slash( array_values( array_unique( array_merge( $known, $files ) ) ) ) );
	}

	/**
	 * Points an attachment at a file and regenerates metadata and thumbnails.
	 *
	 * @param int                       $id         Attachment ID.
	 * @param string                    $file       Path of the file the thumbnails are made from.
	 * @param string                    $mime       Its type.
	 * @param string                    $scaled     Path of an already written `-scaled` version, or empty.
	 * @param array<string, mixed>|null $image_meta Camera details to carry over.
	 * @param array<string, mixed>      $old_sizes  Thumbnails whose files must be renewed under the same names.
	 *
	 * @return void
	 */
	private static function regenerate( int $id, string $file, string $mime, string $scaled, ?array $image_meta, array $old_sizes = array() ): void {
		update_attached_file( $id, $file );
		if ( get_post_mime_type( $id ) !== $mime ) {
			wp_update_post(
				array(
					'ID'             => $id,
					'post_mime_type' => $mime,
				)
			);
		}

		$meta = wp_generate_attachment_metadata( $id, $file );

		$meta['sizes'] = self::keep_sizes( dirname( $file ) . '/', $file, (array) ( $meta['sizes'] ?? array() ), $old_sizes );

		if ( '' !== $scaled && empty( $meta['original_image'] ) ) {
			update_attached_file( $id, $scaled );
			$meta['file']           = self::relative( $scaled );
			$meta['original_image'] = basename( $file );
		}
		if ( null !== $image_meta ) {
			$meta['image_meta'] = $image_meta;
		}

		wp_update_attachment_metadata( $id, $meta );
		clean_post_cache( $id );
	}

	/**
	 * Renews thumbnails that core did not write under their old names.
	 *
	 * That happens when rounding makes one a pixel taller than before, or when
	 * its size is no longer registered. Content may still link to the old name.
	 *
	 * @param string               $directory Folder with a trailing slash.
	 * @param string               $source    Path of the new image.
	 * @param array<string, mixed> $sizes     Thumbnails core just made.
	 * @param array<string, mixed> $old_sizes Thumbnails from before.
	 *
	 * @return array<string, mixed> The thumbnails to store.
	 */
	private static function keep_sizes( string $directory, string $source, array $sizes, array $old_sizes ): array {
		foreach ( $old_sizes as $name => $old ) {
			if ( empty( $old['file'] ) || empty( $old['width'] ) || empty( $old['height'] ) || in_array( $old['file'], array_column( $sizes, 'file' ), true ) ) {
				continue;
			}

			$fit    = array(
				'width'  => (int) $old['width'],
				'height' => (int) $old['height'],
			);
			$result = Image::convert( $source, $directory . $old['file'], $old['mime-type'] ?? 'image/jpeg', $fit );
			if ( is_wp_error( $result ) ) {
				continue;
			}

			$unused          = $sizes[ $name ]['file'] ?? '';
			$old['filesize'] = wp_filesize( $directory . $old['file'] );
			$sizes[ $name ]  = $old;
			if ( '' !== $unused && ! in_array( $unused, array_column( $sizes, 'file' ), true ) ) {
				wp_delete_file( $directory . $unused );
			}
		}

		return $sizes;
	}

	/**
	 * Returns the uploads folder with a trailing slash.
	 *
	 * @return string
	 */
	private static function uploads(): string {
		return trailingslashit( wp_upload_dir( null, false )['basedir'] );
	}

	/**
	 * Makes a path relative to the uploads folder.
	 *
	 * @param string $file Path.
	 *
	 * @return string
	 */
	private static function relative( string $file ): string {
		return _wp_relative_upload_path( $file );
	}

	/**
	 * Loads the admin functions REST requests don't have.
	 *
	 * @return void
	 */
	private static function load_admin_functions(): void {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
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
