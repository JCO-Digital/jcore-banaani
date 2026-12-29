<?php
/**
 * REST routes for the settings.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani\Rest;

use Jcore\Banaani\Settings;
use Jcore\Banaani\Usage;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes the settings to administrators. The API key can be set, never read.
 */
final class Settings_Controller extends Controller {

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				$this->route( WP_REST_Server::READABLE, 'get_settings' ),
				$this->route(
					WP_REST_Server::EDITABLE,
					'update_settings',
					array(
						'api_key'      => array(
							'type'              => 'string',
							'maxLength'         => 500,
							'sanitize_callback' => static fn( $value ): string => trim( sanitize_text_field( $value ) ),
						),
						'daily_limit'  => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 100000,
						),
						'default_size' => array(
							'type' => 'string',
							'enum' => Settings::SIZES,
						),
					)
				),
			)
		);
	}

	/**
	 * Handles GET /settings.
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings(): WP_REST_Response {
		$settings = Settings::get();
		unset( $settings['api_key'] );

		return rest_ensure_response(
			$settings + array(
				'key_source' => Settings::key_source(),
				'used_today' => Usage::today(),
			)
		);
	}

	/**
	 * Handles POST /settings. Only keys present in the request change.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response
	 */
	public function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$changes = array();
		foreach ( array( 'api_key', 'daily_limit', 'default_size' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$changes[ $key ] = $request->get_param( $key );
			}
		}
		Settings::update( $changes );

		return $this->get_settings();
	}
}
