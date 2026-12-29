<?php
/**
 * Image file helpers.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects and converts image files through WordPress's own image editor.
 */
final class Image {

	/**
	 * File extension of each format the plugin writes.
	 */
	public const EXTENSIONS = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
		'image/gif'  => 'gif',
	);

	/**
	 * Formats that can hold smooth transparency.
	 */
	private const ALPHA_FORMATS = array( 'image/png', 'image/webp', 'image/avif' );

	/**
	 * Largest file sent to Gemini as is. Requests are capped at 20 MB as base64.
	 */
	private const MAX_BYTES = 10 * MB_IN_BYTES;

	/**
	 * Longest side sent to Gemini, in pixels.
	 */
	private const MAX_SIDE = 4096;

	/**
	 * How much two aspect ratios may differ and still count as the same.
	 */
	private const RATIO_TOLERANCE = 0.03;

	/**
	 * Reads dimensions and type.
	 *
	 * @param string $file Path.
	 *
	 * @return array{width: int, height: int, mime: string}|null Null when it is not a supported image.
	 */
	public static function info( string $file ): ?array {
		$size = is_file( $file ) ? wp_getimagesize( $file ) : false;
		if ( ! $size || empty( $size[0] ) || empty( $size[1] ) || ! isset( self::EXTENSIONS[ $size['mime'] ?? '' ] ) ) {
			return null;
		}

		return array(
			'width'  => (int) $size[0],
			'height' => (int) $size[1],
			'mime'   => $size['mime'],
		);
	}

	/**
	 * Tells whether a format can hold transparency.
	 *
	 * @param string $mime MIME type.
	 *
	 * @return bool
	 */
	public static function supports_alpha( string $mime ): bool {
		return in_array( $mime, self::ALPHA_FORMATS, true );
	}

	/**
	 * Tells whether an image really has see-through pixels.
	 *
	 * Many opaque PNGs carry an unused alpha channel, so the header isn't enough.
	 *
	 * @param string $file Path.
	 *
	 * @return bool
	 */
	public static function has_transparency( string $file ): bool {
		$info = self::info( $file );
		if ( null === $info || 'image/jpeg' === $info['mime'] ) {
			return false;
		}

		wp_raise_memory_limit( 'image' );
		$width  = min( 200, $info['width'] );
		$height = min( 200, $info['height'] );

		if ( function_exists( 'imagecreatefromstring' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- Local file; formats GD lacks fall through to Imagick.
			$source = @imagecreatefromstring( (string) file_get_contents( $file ) );
			if ( false !== $source ) {
				$small = imagecreatetruecolor( $width, $height );
				imagealphablending( $small, false );
				imagecopyresampled( $small, $source, 0, 0, 0, 0, $width, $height, $info['width'], $info['height'] );
				for ( $y = 0; $y < $height; $y++ ) {
					for ( $x = 0; $x < $width; $x++ ) {
						// GD's alpha runs from 0, opaque, to 127.
						if ( ( ( imagecolorat( $small, $x, $y ) >> 24 ) & 0x7F ) > 2 ) {
							return true;
						}
					}
				}

				return false;
			}
		}

		if ( class_exists( \Imagick::class ) ) {
			try {
				$source = new \Imagick( $file );
				$source->setIteratorIndex( 0 );
				if ( ! $source->getImageAlphaChannel() ) {
					return false;
				}
				$source->resizeImage( $width, $height, \Imagick::FILTER_BOX, 1 );

				return min( $source->exportImagePixels( 0, 0, $width, $height, 'A', \Imagick::PIXEL_CHAR ) ) < 250;
			} catch ( \ImagickException $e ) {
				return false;
			}
		}

		return false;
	}

	/**
	 * Compares two aspect ratios.
	 *
	 * @param array{width: int, height: int} $a One image.
	 * @param array{width: int, height: int} $b The other.
	 *
	 * @return bool
	 */
	public static function same_ratio( array $a, array $b ): bool {
		return abs( ( $a['width'] * $b['height'] ) / ( $a['height'] * $b['width'] ) - 1 ) <= self::RATIO_TOLERANCE;
	}

	/**
	 * Reads an image for sending to Gemini, shrinking or converting it if needed.
	 *
	 * @param string $file        Path.
	 * @param bool   $transparent Whether the image has transparency to keep.
	 *
	 * @return array{data: string, mime: string}|WP_Error
	 */
	public static function for_api( string $file, bool $transparent ): array|WP_Error {
		$info = self::info( $file );
		if ( null === $info ) {
			return self::unreadable();
		}

		$mime = $info['mime'];
		$temp = '';

		if (
			! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true )
			|| filesize( $file ) > self::MAX_BYTES
			|| max( $info['width'], $info['height'] ) > self::MAX_SIDE
		) {
			$mime = $transparent ? 'image/png' : 'image/jpeg';
			// A large transparent PNG only gets under the limit by shrinking.
			$side = $transparent ? self::MAX_SIDE / 2 : self::MAX_SIDE;
			$temp = get_temp_dir() . 'jcore-banaani-' . bin2hex( random_bytes( 8 ) ) . '.' . self::EXTENSIONS[ $mime ];

			$saved = self::convert( $file, $temp, $mime, null, (int) $side );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$file = $temp;
		}

		$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		if ( '' !== $temp ) {
			wp_delete_file( $temp );
		}

		return false === $data ? self::unreadable() : array(
			'data' => $data,
			'mime' => $mime,
		);
	}

	/**
	 * Writes an image to an exact path in the given format.
	 *
	 * @param string                              $source   Path to read.
	 * @param string                              $target   Path to write.
	 * @param string                              $mime     Format to write.
	 * @param array{width: int, height: int}|null $fit      Exact dimensions, filled by scaling and trimming the edges.
	 * @param int                                 $max_side Longest side allowed, or 0.
	 *
	 * @return true|WP_Error
	 */
	public static function convert( string $source, string $target, string $mime, ?array $fit = null, int $max_side = 0 ): bool|WP_Error {
		wp_raise_memory_limit( 'image' );

		$editor = wp_get_image_editor( $source, array( 'output_mime_type' => $mime ) );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		$size   = $editor->get_size();
		$result = true;

		if ( null !== $fit && ( $fit['width'] !== $size['width'] || $fit['height'] !== $size['height'] ) ) {
			$scale  = min( $size['width'] / $fit['width'], $size['height'] / $fit['height'] );
			$width  = min( $size['width'], (int) round( $fit['width'] * $scale ) );
			$height = min( $size['height'], (int) round( $fit['height'] * $scale ) );
			// crop() scales up as well; resize() refuses to.
			$result = $editor->crop(
				intdiv( $size['width'] - $width, 2 ),
				intdiv( $size['height'] - $height, 2 ),
				$width,
				$height,
				$fit['width'],
				$fit['height']
			);
		} elseif ( $max_side > 0 && max( $size['width'], $size['height'] ) > $max_side ) {
			$result = $editor->resize( $max_side, $max_side );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// A site may map formats, say JPEG to WebP, for thumbnails. This file must
		// keep the format its name promises.
		add_filter( 'image_editor_output_format', '__return_empty_array', PHP_INT_MAX );
		$saved = $editor->save( $target, $mime );
		remove_filter( 'image_editor_output_format', '__return_empty_array', PHP_INT_MAX );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return $saved['path'] === $target ? true : self::unreadable();
	}

	/**
	 * Error for files that can't be processed.
	 *
	 * @return WP_Error
	 */
	private static function unreadable(): WP_Error {
		return new WP_Error( 'jcore_banaani_bad_image', __( 'The image could not be read, or its format is not supported.', 'jcore-banaani' ), array( 'status' => 422 ) );
	}
}
