<?php
/**
 * REST routes for editing sessions.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani\Rest;

use Jcore\Banaani\Drafts;
use Jcore\Banaani\Filters;
use Jcore\Banaani\Gemini;
use Jcore\Banaani\Image;
use Jcore\Banaani\Library;
use Jcore\Banaani\Settings;
use Jcore\Banaani\Usage;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the editor does, from opening an image to saving the result.
 */
final class Sessions_Controller extends Controller {

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$session = '/sessions/(?P<session>[a-f0-9]{32})';
		$step    = array(
			'type'     => 'integer',
			'minimum'  => 1,
			'required' => true,
		);
		$text    = array(
			'type'              => 'string',
			'default'           => '',
			'maxLength'         => 1000,
			'sanitize_callback' => 'sanitize_text_field',
		);

		register_rest_route(
			$this->namespace,
			'/sessions',
			$this->upload_route(
				WP_REST_Server::CREATABLE,
				'create_session',
				array(
					'attachment' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				)
			)
		);
		register_rest_route(
			$this->namespace,
			$session,
			array(
				$this->upload_route( WP_REST_Server::READABLE, 'get_session' ),
				$this->upload_route( WP_REST_Server::DELETABLE, 'delete_session' ),
			)
		);
		register_rest_route(
			$this->namespace,
			$session . '/generate',
			$this->upload_route(
				WP_REST_Server::CREATABLE,
				'generate',
				array(
					'prompt'       => array(
						'type'              => 'string',
						'default'           => '',
						'maxLength'         => 5000,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'filter'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'parent'       => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'default'     => 0,
						'description' => 'Step to edit, or 0 to start from nothing.',
					),
					'size'         => array(
						'type'    => 'string',
						'enum'    => Settings::SIZES,
						'default' => Settings::get()['default_size'],
					),
					'aspect_ratio' => array(
						'type'    => 'string',
						'enum'    => array_merge( array( '' ), Gemini::RATIOS ),
						'default' => '',
					),
					'transparent'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				)
			)
		);
		register_rest_route(
			$this->namespace,
			$session . '/steps/(?P<step>\d+)/image',
			$this->upload_route( WP_REST_Server::READABLE, 'get_image' )
		);
		register_rest_route(
			$this->namespace,
			$session . '/save',
			$this->upload_route(
				WP_REST_Server::CREATABLE,
				'save',
				array(
					'step'  => $step,
					'title' => $text,
					'alt'   => $text,
				)
			)
		);
		register_rest_route(
			$this->namespace,
			$session . '/replace',
			$this->upload_route( WP_REST_Server::CREATABLE, 'replace', array( 'step' => $step ) )
		);
		register_rest_route(
			$this->namespace,
			'/attachments/(?P<attachment>\d+)/restore',
			$this->upload_route( WP_REST_Server::CREATABLE, 'restore' )
		);
	}

	/**
	 * Permission callback: anyone who may upload files can use the editor.
	 *
	 * Session ownership and `edit_post` on the image are checked per request.
	 *
	 * @return bool
	 */
	public function upload_permission(): bool {
		return current_user_can( 'upload_files' );
	}

	/**
	 * Handles POST /sessions.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_session( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$attachment = (int) $request['attachment'];
		$file       = null;

		if ( $attachment ) {
			$file = $this->editable_file( $attachment );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
		}

		$session = Drafts::create( get_current_user_id(), $attachment );

		if ( $file && ! is_wp_error( $session ) ) {
			$id      = $session['id'];
			$session = Drafts::add_step(
				$id,
				(string) file_get_contents( $file['path'] ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
				array(
					'parent' => 0,
					'label'  => '',
					'base'   => true,
				)
			);
			if ( is_wp_error( $session ) ) {
				Drafts::delete( $id );
			}
		}

		return is_wp_error( $session ) ? $session : $this->respond( $session );
	}

	/**
	 * Handles GET /sessions/{session}.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_session( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$session = $this->session( $request );

		return is_wp_error( $session ) ? $session : $this->respond( $session );
	}

	/**
	 * Handles DELETE /sessions/{session}.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_session( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$session = $this->session( $request );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		Drafts::delete( $session['id'] );

		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * Handles POST /sessions/{session}/generate.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function generate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$session = $this->session( $request );
		if ( is_wp_error( $session ) ) {
			return $session;
		}

		$prompt      = trim( (string) $request['prompt'] );
		$label       = $prompt;
		$ratio       = (string) $request['aspect_ratio'];
		$transparent = (bool) $request['transparent'];
		$source      = null;

		if ( $request['parent'] ) {
			$source = Drafts::step( $session, (int) $request['parent'] );
			if ( is_wp_error( $source ) ) {
				return $source;
			}
		}

		if ( '' !== $request['filter'] ) {
			$filter = Filters::all()[ $request['filter'] ] ?? null;
			if ( null === $filter || null === $source ) {
				return $this->invalid( __( 'That filter needs an image to work on.', 'jcore-banaani' ) );
			}
			if ( ! empty( $filter['needs_ratio'] ) && '' === $ratio ) {
				return $this->invalid( __( 'Choose an aspect ratio first.', 'jcore-banaani' ) );
			}
			$prompt      = (string) $filter['prompt'];
			$label       = (string) $filter['label'];
			$transparent = (bool) ( $filter['transparent'] ?? $source['alpha'] );
		}
		if ( '' === $prompt ) {
			return $this->invalid( __( 'Describe what you want first.', 'jcore-banaani' ) );
		}

		$image = null;
		if ( null !== $source ) {
			$image = Image::for_api( $source['path'], $source['alpha'] );
			if ( is_wp_error( $image ) ) {
				return $image;
			}
		}

		if ( ! Usage::reserve() ) {
			return new WP_Error( 'jcore_banaani_limit', __( "Today's image limit for this site has been reached.", 'jcore-banaani' ), array( 'status' => 429 ) );
		}

		// If a proxy gives up waiting, finish anyway: the editor looks for the
		// result afterwards.
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( Gemini::TIMEOUT + 60 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Generation takes longer than the usual limit.
		}
		wp_raise_memory_limit( 'image' );
		Drafts::touch( $session['id'] );

		$result = Gemini::generate( $prompt, $image, (string) $request['size'], $ratio, $transparent );
		if ( is_wp_error( $result ) ) {
			// After a lost connection the image may still have been made and billed.
			if ( 'jcore_banaani_connection' !== $result->get_error_code() ) {
				Usage::release();
			}

			return $result;
		}

		$session = Drafts::add_step(
			$session['id'],
			$result['data'],
			array(
				'parent' => (int) $request['parent'],
				'label'  => $label,
				'base'   => false,
			)
		);

		return is_wp_error( $session ) ? $session : $this->respond( $session );
	}

	/**
	 * Handles GET /sessions/{session}/steps/{step}/image with the raw image.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_image( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$step = $this->requested_step( $request );
		if ( is_wp_error( $step ) ) {
			return $step;
		}

		$response = new WP_REST_Response();
		$response->header( 'Content-Type', $step['mime'] );
		$response->header( 'Content-Length', (string) filesize( $step['path'] ) );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$response->header( 'Cache-Control', 'private, no-store' );

		add_filter(
			'rest_pre_serve_request',
			static function ( bool $served, $result ) use ( $response, $step ): bool {
				if ( $served || $result !== $response ) {
					return $served;
				}
				readfile( $step['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a local file.

				return true;
			},
			10,
			2
		);

		return $response;
	}

	/**
	 * Handles POST /sessions/{session}/save.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$step = $this->requested_step( $request );
		if ( is_wp_error( $step ) ) {
			return $step;
		}
		$session = $this->session( $request );

		$id = Library::save_new( $step, (string) $request['title'], (string) $request['alt'], (int) $session['attachment'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		Drafts::delete( $session['id'] );

		return rest_ensure_response( $this->attachment( $id ) );
	}

	/**
	 * Handles POST /sessions/{session}/replace.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function replace( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$step = $this->requested_step( $request );
		if ( is_wp_error( $step ) ) {
			return $step;
		}
		if ( $step['base'] ) {
			return $this->invalid( __( 'This is already the image in the media library.', 'jcore-banaani' ) );
		}

		$session = $this->session( $request );
		$id      = (int) $session['attachment'];
		$file    = $this->editable_file( $id );
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		$result = Library::replace( $id, $step );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		Drafts::delete( $session['id'] );

		return rest_ensure_response( $this->attachment( $id ) );
	}

	/**
	 * Handles POST /attachments/{attachment}/restore.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function restore( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['attachment'];
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return $this->forbidden();
		}

		$result = Library::restore( $id );

		return is_wp_error( $result ) ? $result : rest_ensure_response( $this->attachment( $id ) );
	}

	/**
	 * Builds a route open to users who can upload files.
	 *
	 * @param string               $method   One of the `WP_REST_Server` method constants.
	 * @param string               $callback Method name on this controller.
	 * @param array<string, mixed> $args     Argument schema.
	 *
	 * @return array<string, mixed>
	 */
	private function upload_route( string $method, string $callback, array $args = array() ): array {
		return array( 'permission_callback' => array( $this, 'upload_permission' ) ) + $this->route( $method, $callback, $args );
	}

	/**
	 * Loads the session named in the request.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private function session( WP_REST_Request $request ): array|WP_Error {
		return Drafts::load( (string) $request['session'], get_current_user_id() );
	}

	/**
	 * Loads the step named in the request.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private function requested_step( WP_REST_Request $request ): array|WP_Error {
		$session = $this->session( $request );

		return is_wp_error( $session ) ? $session : Drafts::step( $session, (int) $request['step'] );
	}

	/**
	 * Returns an attachment's file if the user may edit it.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private function editable_file( int $id ): array|WP_Error {
		return current_user_can( 'edit_post', $id ) ? Library::file( $id ) : $this->forbidden();
	}

	/**
	 * Describes a session for the editor, without paths or file names.
	 *
	 * @param array<string, mixed> $session The session.
	 *
	 * @return WP_REST_Response
	 */
	private function respond( array $session ): WP_REST_Response {
		$file  = $session['attachment'] ? $this->editable_file( (int) $session['attachment'] ) : null;
		$file  = is_array( $file ) ? $file : null;
		$steps = array();

		foreach ( $session['steps'] as $step ) {
			$steps[] = array_intersect_key( $step, array_flip( array( 'id', 'parent', 'label', 'base', 'width', 'height', 'mime', 'alpha' ) ) )
				+ array( 'replace' => $file ? Library::preview_replace( $file, $step ) : null );
		}

		return rest_ensure_response(
			array(
				'id'         => $session['id'],
				'attachment' => $file ? $this->attachment( (int) $session['attachment'] ) : null,
				'steps'      => $steps,
			)
		);
	}

	/**
	 * Describes an attachment for the editor.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return array<string, mixed>
	 */
	private function attachment( int $id ): array {
		return array(
			'id'          => $id,
			'title'       => get_post_field( 'post_title', $id, 'raw' ),
			'alt'         => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'url'         => (string) wp_get_attachment_url( $id ),
			'edit_url'    => (string) get_edit_post_link( $id, 'raw' ),
			'can_restore' => Library::can_restore( $id ),
		);
	}

	/**
	 * Error for a request that makes no sense.
	 *
	 * @param string $message Message for the user.
	 *
	 * @return WP_Error
	 */
	private function invalid( string $message ): WP_Error {
		return new WP_Error( 'jcore_banaani_invalid', $message, array( 'status' => 400 ) );
	}

	/**
	 * Error for an image the user may not edit.
	 *
	 * @return WP_Error
	 */
	private function forbidden(): WP_Error {
		return new WP_Error( 'jcore_banaani_forbidden', __( 'You are not allowed to edit this image.', 'jcore-banaani' ), array( 'status' => rest_authorization_required_code() ) );
	}
}
