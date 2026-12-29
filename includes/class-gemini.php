<?php
/**
 * Gemini API client.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks Gemini for one image at a time.
 */
final class Gemini {

	/**
	 * The Interactions API endpoint.
	 */
	private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/interactions';

	/**
	 * API revision the requests are written against.
	 */
	private const REVISION = '2026-05-20';

	/**
	 * Default model, Nano Banana 3. It is the one that returns real transparency.
	 */
	private const MODEL = 'gemini-nano-banana-3';

	/**
	 * Aspect ratios offered to the user, all supported by the model.
	 */
	public const RATIOS = array( '1:1', '4:3', '3:2', '16:9', '21:9', '3:4', '2:3', '4:5', '9:16' );

	/**
	 * Seconds to wait for an image.
	 */
	public const TIMEOUT = 120;

	/**
	 * Generates an image, or edits the given one.
	 *
	 * @param string                                 $prompt       What to make or change.
	 * @param array{data: string, mime: string}|null $image        Raw bytes and type of the image to edit.
	 * @param string                                 $size         One of Settings::SIZES.
	 * @param string                                 $aspect_ratio One of self::RATIOS, or empty to follow the input.
	 * @param bool                                   $transparent  Whether the background should be transparent.
	 *
	 * @return array{data: string, mime: string}|WP_Error Raw image bytes and type.
	 */
	public static function generate( string $prompt, ?array $image, string $size, string $aspect_ratio, bool $transparent ): array|WP_Error {
		$key = Settings::api_key();
		if ( '' === $key ) {
			return self::error( 'no_key', __( 'No Gemini API key has been configured.', 'jcore-banaani' ) );
		}

		$input = array(
			array(
				'type' => 'text',
				'text' => $prompt,
			),
		);
		if ( null !== $image ) {
			$input[] = array(
				'type'      => 'image',
				'mime_type' => $image['mime'],
				'data'      => base64_encode( $image['data'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The API takes images as base64.
			);
		}

		$format = array(
			'type'       => 'image',
			'mime_type'  => $transparent ? 'image/png' : 'image/jpeg',
			'image_size' => $size,
			'background' => $transparent ? 'transparent' : 'opaque',
		);
		if ( '' !== $aspect_ratio ) {
			$format['aspect_ratio'] = $aspect_ratio;
		}

		$body = array(
			'model'           => self::MODEL,
			'input'           => $input,
			'response_format' => $format,
			// Every request carries its own image, so Google need not keep a copy.
			'store'           => false,
		);

		/**
		 * Filters the request body sent to the Gemini Interactions API.
		 *
		 * @param array<string, mixed> $body The request body.
		 */
		$body = (array) apply_filters( 'jcore_banaani_request', $body );

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $key,
					'Api-Revision'   => self::REVISION,
				),
				'body'        => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::error(
				'connection',
				sprintf(
					/* translators: %s: technical error message. */
					__( 'Could not get an answer from Gemini: %s', 'jcore-banaani' ),
					$response->get_error_message()
				)
			);
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = is_array( $data ) ? $data : array();

		return 200 === $code ? self::read_image( $data ) : self::read_error( $code, $data );
	}

	/**
	 * Finds the final image in a successful response.
	 *
	 * Thought steps can hold interim images, so only model output counts.
	 *
	 * @param array<string, mixed> $data Decoded response.
	 *
	 * @return array{data: string, mime: string}|WP_Error
	 */
	private static function read_image( array $data ): array|WP_Error {
		$image = null;
		$text  = '';

		foreach ( (array) ( $data['steps'] ?? array() ) as $step ) {
			if ( ! is_array( $step ) || 'model_output' !== ( $step['type'] ?? '' ) ) {
				continue;
			}
			foreach ( (array) ( $step['content'] ?? array() ) as $block ) {
				if ( ! is_array( $block ) ) {
					continue;
				}
				if ( 'image' === ( $block['type'] ?? '' ) && ! empty( $block['data'] ) ) {
					$image = $block;
				} elseif ( 'text' === ( $block['type'] ?? '' ) ) {
					$text .= (string) ( $block['text'] ?? '' );
				}
			}
		}

		if ( null !== $image ) {
			$bytes = base64_decode( (string) $image['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The API returns images as base64.
			if ( false !== $bytes && '' !== $bytes ) {
				return array(
					'data' => $bytes,
					'mime' => (string) ( $image['mime_type'] ?? '' ),
				);
			}
		}

		$reason = '' !== $text ? $text : (string) ( $data['errors'][0]['message'] ?? '' );
		if ( '' !== $reason ) {
			return self::error(
				'no_image',
				sprintf(
					/* translators: %s: explanation from Gemini. */
					__( 'Gemini returned no image. It said: %s', 'jcore-banaani' ),
					wp_html_excerpt( $reason, 400, '…' )
				)
			);
		}

		return self::error( 'no_image', __( 'Gemini returned no image. The request may have been blocked by its safety rules; try wording it differently.', 'jcore-banaani' ) );
	}

	/**
	 * Turns an HTTP error into a message the user can act on.
	 *
	 * @param int                  $code HTTP status.
	 * @param array<string, mixed> $data Decoded response.
	 *
	 * @return WP_Error
	 */
	private static function read_error( int $code, array $data ): WP_Error {
		$detail = $data['error']['message'] ?? '';
		$detail = is_string( $detail ) ? wp_html_excerpt( $detail, 400, '…' ) : '';

		$message = match ( true ) {
			401 === $code || 403 === $code => __( 'Gemini did not accept the API key.', 'jcore-banaani' ),
			429 === $code                  => __( 'The Gemini quota is used up for now. Try again later.', 'jcore-banaani' ),
			$code >= 500                   => __( 'Gemini is having problems right now. Try again in a moment.', 'jcore-banaani' ),
			/* translators: %d: HTTP status code. */
			default                        => sprintf( __( 'Gemini rejected the request (HTTP %d).', 'jcore-banaani' ), $code ),
		};

		return self::error( 'api_error', trim( $message . ' ' . $detail ) );
	}

	/**
	 * Builds an error. Status 422 rather than 502, as proxies such as Cloudflare
	 * replace the body of 5xx responses and the message would be lost.
	 *
	 * @param string $code    Error code, without prefix.
	 * @param string $message Message for the user.
	 *
	 * @return WP_Error
	 */
	private static function error( string $code, string $message ): WP_Error {
		return new WP_Error( 'jcore_banaani_' . $code, $message, array( 'status' => 422 ) );
	}
}
