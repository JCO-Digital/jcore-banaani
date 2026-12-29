<?php
/**
 * Plugin Name: Mock Gemini
 * Description: Answers the plugin's Gemini requests locally, so nothing is sent or billed. Development only.
 *
 * @package Jcore\Banaani
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- The API speaks base64.

add_filter(
	'pre_http_request',
	static function ( $response, array $args, string $url ) {
		if ( ! str_contains( $url, 'generativelanguage.googleapis.com' ) ) {
			return $response;
		}

		$GLOBALS['jcore_banaani_mock_requests'][] = array(
			'url'  => $url,
			'args' => $args,
			'body' => json_decode( $args['body'], true ),
		);
		if ( isset( $GLOBALS['jcore_banaani_mock_response'] ) ) {
			return $GLOBALS['jcore_banaani_mock_response'];
		}

		$body   = json_decode( $args['body'], true );
		$format = $body['response_format'];
		$side   = array(
			'1K' => 1024,
			'2K' => 2048,
			'4K' => 4096,
		)[ $format['image_size'] ];

		$ratio = 1;
		if ( isset( $format['aspect_ratio'] ) ) {
			list( $w, $h ) = explode( ':', $format['aspect_ratio'] );
			$ratio         = $w / $h;
		} elseif ( isset( $body['input'][1] ) ) {
			$size  = getimagesizefromstring( base64_decode( $body['input'][1]['data'] ) );
			$ratio = $size[0] / $size[1];
		}
		$width  = (int) round( $ratio >= 1 ? $side : $side * $ratio );
		$height = (int) round( $ratio >= 1 ? $side / $ratio : $side );

		$image = imagecreatetruecolor( $width, $height );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		$clear = 'transparent' === $format['background'];
		imagefill( $image, 0, 0, imagecolorallocatealpha( $image, 40, 90, 200, $clear ? 127 : 0 ) );
		imagefilledellipse( $image, intdiv( $width, 2 ), intdiv( $height, 2 ), intdiv( $width, 2 ), intdiv( $height, 2 ), imagecolorallocatealpha( $image, 250, 210, 40, 0 ) );
		ob_start();
		'image/png' === $format['mime_type'] ? imagepng( $image ) : imagejpeg( $image );
		$block = array(
			'type'      => 'image',
			'mime_type' => $format['mime_type'],
			'data'      => base64_encode( ob_get_clean() ),
		);

		return array(
			'headers'  => array(),
			'cookies'  => array(),
			'filename' => null,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'body'     => wp_json_encode(
				array(
					'status' => 'completed',
					'steps'  => array(
						array(
							'type'    => 'thought',
							'summary' => array(
								array(
									'type' => 'image',
									'data' => 'aW50ZXJpbQ==',
								),
							),
						),
						array(
							'type'    => 'model_output',
							'content' => array( $block ),
						),
					),
				)
			),
		);
	},
	10,
	3
);
