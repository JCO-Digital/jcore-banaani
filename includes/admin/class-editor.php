<?php
/**
 * The image editor screen and the links that lead to it.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani\Admin;

use Jcore\Banaani\Filters;
use Jcore\Banaani\Gemini;
use Jcore\Banaani\Image;
use Jcore\Banaani\Settings;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers Media → Banaani and adds "Edit with Banaani" to images.
 */
final class Editor {

	/**
	 * Page slug, also the script and style handle.
	 */
	public const SLUG = 'jcore-banaani-editor';

	/**
	 * Hook suffix `add_media_page()` returns for this screen.
	 */
	private const HOOK = 'media_page_' . self::SLUG;

	/**
	 * Hooks the page, its assets and the links.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_filter( 'media_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( self::class, 'attachment_field' ), 10, 2 );
	}

	/**
	 * Registers the page under Media.
	 *
	 * @return void
	 */
	public static function add_page(): void {
		add_media_page(
			__( 'Banaani image editor', 'jcore-banaani' ),
			__( 'Banaani', 'jcore-banaani' ),
			'upload_files',
			self::SLUG,
			static function (): void {
				require JCORE_BANAANI_PATH . 'views/admin/editor.php';
			}
		);
	}

	/**
	 * Enqueues the React app, on this screen only.
	 *
	 * @param string $hook The current admin page hook.
	 *
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		if ( self::HOOK !== $hook || ! Assets::enqueue( self::SLUG, 'editor' ) ) {
			return;
		}

		$filters = array();
		foreach ( Filters::all() as $id => $filter ) {
			$filters[] = array(
				'id'         => (string) $id,
				'label'      => (string) $filter['label'],
				'needsRatio' => ! empty( $filter['needs_ratio'] ),
			);
		}

		$data = array(
			'editorUrl'   => self::url(),
			'libraryUrl'  => admin_url( 'upload.php' ),
			'settingsUrl' => current_user_can( 'manage_options' ) ? Menu::url() : '',
			'hasKey'      => 'none' !== Settings::key_source(),
			'filters'     => $filters,
			'ratios'      => Gemini::RATIOS,
			'sizes'       => Settings::SIZES,
			'defaultSize' => Settings::get()['default_size'],
		);

		wp_add_inline_script( self::SLUG, 'window.jcoreBanaani = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Adds the link to the media list view.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param WP_Post               $post    The attachment.
	 *
	 * @return array<string, string>
	 */
	public static function row_actions( array $actions, WP_Post $post ): array {
		if ( self::can_edit( $post ) ) {
			$actions['jcore_banaani'] = self::link( $post, '' );
		}

		return $actions;
	}

	/**
	 * Adds the button to the attachment details modal and the edit screen.
	 *
	 * @param array<string, array<string, mixed>> $fields Form fields.
	 * @param WP_Post                             $post   The attachment.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function attachment_field( array $fields, WP_Post $post ): array {
		if ( self::can_edit( $post ) ) {
			$fields['jcore_banaani'] = array(
				'label' => __( 'Banaani', 'jcore-banaani' ),
				'input' => 'html',
				'html'  => self::link( $post, 'button button-small' ),
			);
		}

		return $fields;
	}

	/**
	 * Returns the URL of the editor.
	 *
	 * @return string
	 */
	private static function url(): string {
		return admin_url( 'upload.php?page=' . self::SLUG );
	}

	/**
	 * Tells whether the current user can open an attachment in the editor.
	 *
	 * @param WP_Post $post The attachment.
	 *
	 * @return bool
	 */
	private static function can_edit( WP_Post $post ): bool {
		return isset( Image::EXTENSIONS[ $post->post_mime_type ] )
			&& current_user_can( 'upload_files' )
			&& current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Builds the link to the editor.
	 *
	 * @param WP_Post $post       The attachment.
	 * @param string  $class_name CSS classes.
	 *
	 * @return string
	 */
	private static function link( WP_Post $post, string $class_name ): string {
		return sprintf(
			'<a href="%s" class="%s">%s</a>',
			esc_url( add_query_arg( 'attachment', $post->ID, self::url() ) ),
			esc_attr( $class_name ),
			esc_html__( 'Edit with Banaani', 'jcore-banaani' )
		);
	}
}
