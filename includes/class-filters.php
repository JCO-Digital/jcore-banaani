<?php
/**
 * Built-in one-click filters.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The filters shown as buttons in the editor.
 *
 * Prompts are written for the model and are not translated.
 */
final class Filters {

	/**
	 * Returns every filter, keyed by ID.
	 *
	 * @return array<string, array{label: string, prompt: string, transparent: bool, needs_ratio: bool}>
	 */
	public static function all(): array {
		$filters = array(
			'remove-background' => array(
				'label'       => __( 'Remove background', 'jcore-banaani' ),
				'prompt'      => 'Remove the background completely, leaving only the main subject on a transparent background. Keep the subject exactly as it is: same shape, position, scale, colours, texture and lighting. Keep clean, natural edges, including fine details such as hair. Do not add a shadow, outline or glow.',
				'transparent' => true,
			),
			'white-background'  => array(
				'label'       => __( 'White background', 'jcore-banaani' ),
				'prompt'      => 'Replace the background with a plain, pure white (#FFFFFF) studio background. Keep the main subject exactly as it is: same shape, position, scale and colours. A faint natural contact shadow is fine.',
				'transparent' => false,
			),
			'blur-background'   => array(
				'label'       => __( 'Blur background', 'jcore-banaani' ),
				'prompt'      => 'Blur the background softly, as if photographed with a wide aperture. Keep the main subject perfectly sharp and otherwise unchanged. Do not add, remove or move anything.',
				'transparent' => false,
			),
			'enhance'           => array(
				'label'  => __( 'Enhance', 'jcore-banaani' ),
				'prompt' => 'Improve the technical quality of this image: balance exposure, contrast and white balance, reduce noise and compression artefacts, and sharpen gently. Keep the result natural. Do not change the content, composition, faces or text.',
			),
			'extend'            => array(
				'label'       => __( 'Extend to ratio', 'jcore-banaani' ),
				'prompt'      => 'Extend this image to fill the new aspect ratio by continuing the existing scene outwards. Keep all of the original content visible and unchanged, and match its perspective, lighting and texture seamlessly. Do not crop or stretch.',
				'needs_ratio' => true,
			),
		);

		/**
		 * Filters the one-click filters in the editor.
		 *
		 * Each entry has `label` and `prompt`, and optionally `transparent` (true
		 * or false to force it, otherwise it follows the image) and `needs_ratio`.
		 *
		 * @param array<string, array<string, mixed>> $filters Filters keyed by ID.
		 */
		$filters = (array) apply_filters( 'jcore_banaani_filters', $filters );

		return array_filter(
			$filters,
			static function ( $filter ): bool {
				return is_array( $filter ) && ! empty( $filter['label'] ) && ! empty( $filter['prompt'] );
			}
		);
	}
}
