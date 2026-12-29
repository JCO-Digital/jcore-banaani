<?php
/**
 * Integration tests, run inside a throwaway WordPress by `pnpm test`.
 *
 * @package Jcore\Banaani
 */

namespace Jcore\Banaani\Tests;

use Jcore\Banaani\Settings;
use Jcore\Banaani\Usage;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.WP.GlobalVariablesOverride, WordPress.NamingConventions.PrefixAllGlobals -- Test script; it owns the whole request.

require_once __DIR__ . '/mu-plugins/mock-gemini.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$failures = array();
$passed   = 0;

$check  = static function ( string $what, bool $ok ) use ( &$failures, &$passed ): void {
	if ( $ok ) {
		++$passed;
	} else {
		$failures[] = $what;
	}
};
$call   = static function ( string $method, string $path, array $params = array() ): \WP_REST_Response {
	$request = new \WP_REST_Request( $method, '/jcore-banaani/v1' . $path );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}

	return rest_do_request( $request );
};
$photo  = static function ( string $name, int $width, int $height, string $type = 'jpeg' ): int {
	$file  = wp_upload_dir()['path'] . '/' . $name;
	$image = imagecreatetruecolor( $width, $height );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 200, 30, 30 ) );
	( 'image' . $type )( $image, $file );
	$id = wp_insert_attachment(
		array(
			'post_title'     => 'Red "photo"',
			'post_mime_type' => 'image/' . $type,
		),
		$file
	);
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );

	return $id;
};
$pixel  = static function ( string $file, float $x = 0.02 ): array {
	$image = imagecreatefromstring( file_get_contents( $file ) );

	return imagecolorsforindex( $image, imagecolorat( $image, (int) ( imagesx( $image ) * $x ), intdiv( imagesy( $image ), 2 ) ) );
};
$is_red = static fn( array $c ): bool => $c['red'] > 150 && $c['blue'] < 80;
$is_new = static fn( array $c ): bool => $c['blue'] > 150 && $c['red'] < 80;
$paths  = static function ( int $id ): array {
	$dir = dirname( get_attached_file( $id ) ) . '/';

	return array_map( static fn( $s ) => $dir . $s['file'], wp_get_attachment_metadata( $id )['sizes'] );
};
$drafts = static fn(): array => (array) glob( wp_upload_dir()['basedir'] . '/jcore-banaani/*', GLOB_ONLYDIR );

$admin  = (int) get_users( array( 'role' => 'administrator' ) )[0]->ID;
$author = wp_create_user( 'author1', 'x', 'author1@example.test' );
$reader = wp_create_user( 'reader1', 'x', 'reader1@example.test' );
( new \WP_User( $author ) )->set_role( 'author' );
( new \WP_User( $reader ) )->set_role( 'subscriber' );

// Settings.
wp_set_current_user( $admin );
$settings = $call( 'POST', '/settings', array( 'api_key' => ' secret-key ' ) )->get_data();
$check( 'key is stored trimmed', 'secret-key' === Settings::api_key() );
$check( 'key is never returned', ! str_contains( wp_json_encode( $settings ), 'secret-key' ) && 'database' === $settings['key_source'] );
wp_set_current_user( $author );
$check( 'authors cannot read settings', 403 === $call( 'GET', '/settings' )->get_status() );
wp_set_current_user( $reader );
$check( 'subscribers cannot open the editor', 403 === $call( 'POST', '/sessions' )->get_status() );

// Creating from nothing.
wp_set_current_user( $admin );
$session  = $call( 'POST', '/sessions' )->get_data();
$path     = '/sessions/' . $session['id'];
$response = $call(
	'POST',
	$path . '/generate',
	array(
		'prompt'       => 'A banana',
		'aspect_ratio' => '16:9',
		'size'         => '1K',
	)
);
$data     = $response->get_data();
$request  = end( $GLOBALS['jcore_banaani_mock_requests'] );
$check( 'generate succeeds', 200 === $response->get_status() && 1 === count( $data['steps'] ) );
$check( 'size is right', 1024 === $data['steps'][0]['width'] && 576 === $data['steps'][0]['height'] );
$check( 'key goes in a header, not the URL', 'secret-key' === $request['args']['headers']['x-goog-api-key'] && ! str_contains( $request['url'], 'secret' ) );
$check( 'Google is asked not to store', false === $request['body']['store'] );
$check( 'usage is counted', 1 === Usage::today() );
$check( 'empty prompt is refused', 400 === $call( 'POST', $path . '/generate' )->get_status() );
$check( 'filter without image is refused', 400 === $call( 'POST', $path . '/generate', array( 'filter' => 'enhance' ) )->get_status() );
$check(
	'unknown ratio is refused',
	400 === $call(
		'POST',
		$path . '/generate',
		array(
			'prompt'       => 'x',
			'aspect_ratio' => '5:1',
		)
	)->get_status()
);

// Ownership.
wp_set_current_user( $author );
$check( 'others cannot read a session', 404 === $call( 'GET', $path )->get_status() );
$check( 'others cannot read a draft', 404 === $call( 'GET', $path . '/steps/1/image' )->get_status() );
wp_set_current_user( $admin );
$check( 'the owner can read a draft', 200 === $call( 'GET', $path . '/steps/1/image' )->get_status() );

// Failures.
$fail  = static function ( int $code, array $body ) use ( $call, $path ): \WP_REST_Response {
	$GLOBALS['jcore_banaani_mock_response'] = array(
		'response' => array( 'code' => $code ),
		'body'     => wp_json_encode( $body ),
	);
	$result                                 = $call( 'POST', $path . '/generate', array( 'prompt' => 'x' ) );
	unset( $GLOBALS['jcore_banaani_mock_response'] );

	return $result;
};
$error = $fail( 400, array( 'error' => array( 'message' => 'Bad thing' ) ) );
$check( 'API errors are passed on', 422 === $error->get_status() && str_contains( $error->get_data()['message'], 'Bad thing' ) );
$error = $fail(
	200,
	array(
		'status' => 'completed',
		'steps'  => array(),
	)
);
$check( 'no image is an error', 'jcore_banaani_no_image' === $error->get_data()['code'] );
$error = $fail(
	200,
	array(
		'steps' => array(
			array(
				'type'    => 'model_output',
				'content' => array(
					array(
						'type' => 'image',
						'data' => 'bm90IGFuIGltYWdl',
					),
				),
			),
		),
	)
);
$check( 'garbage is not stored as an image', 'jcore_banaani_bad_image' === $error->get_data()['code'] );
$used = Usage::today();
$fail( 500, array() );
$check( 'failed requests are not counted', Usage::today() === $used );
Settings::update( array( 'daily_limit' => $used ) );
$check( 'the daily limit holds', 429 === $call( 'POST', $path . '/generate', array( 'prompt' => 'x' ) )->get_status() );
Settings::update( array( 'daily_limit' => 1000 ) );

// Saving as new.
$saved = $call(
	'POST',
	$path . '/save',
	array(
		'step'  => 1,
		'title' => 'Gul "banan" åäö',
		'alt'   => 'En banan',
	)
);
$new   = $saved->get_data();
$check( 'save works', 200 === $saved->get_status() && 'Gul "banan" åäö' === $new['title'] && 'En banan' === $new['alt'] );
$check( 'thumbnails are made', ! empty( wp_get_attachment_metadata( $new['id'] )['sizes'] ) );
$check( 'the session is deleted', 0 === count( $drafts() ) );

// Opens an image, runs one generation and replaces the original with it.
$replace = static function ( int $id, array $params ) use ( $call ): \WP_REST_Response {
	$session = $call( 'POST', '/sessions', array( 'attachment' => $id ) )->get_data();
	$path    = '/sessions/' . $session['id'];
	$call(
		'POST',
		$path . '/generate',
		$params + array(
			'parent' => 1,
			'size'   => '1K',
		)
	);

	return $call( 'POST', $path . '/replace', array( 'step' => 2 ) );
};

// Replacing: small and large (scaled) JPEG, same format.
foreach ( array( array( 1200, 800 ), array( 3000, 2000 ) ) as $size ) {
	$name     = $size[0] . ' px: ';
	$id       = $photo( 'photo-' . $size[0] . '.jpg', ...$size );
	$url      = wp_get_attachment_url( $id );
	$meta     = wp_get_attachment_metadata( $id );
	$thumbs   = $paths( $id );
	$original = wp_get_original_image_path( $id );
	$check( $name . 'starts red', $is_red( $pixel( get_attached_file( $id ) ) ) );

	$result = $replace( $id, array( 'prompt' => 'Make it blue' ) );
	clean_post_cache( $id );
	$after = wp_get_attachment_metadata( $id );
	$check( $name . 'replace works', 200 === $result->get_status() && $result->get_data()['can_restore'] );
	$check( $name . 'URL stays', wp_get_attachment_url( $id ) === $url );
	$check( $name . 'dimensions stay', array( $after['width'], $after['height'] ) === array( $meta['width'], $meta['height'] ) );
	$check( $name . 'thumbnail URLs stay', $paths( $id ) == $thumbs ); // phpcs:ignore Universal.Operators.StrictComparisons -- Order is irrelevant.
	$check( $name . 'metadata names the same files', ( $after['original_image'] ?? '' ) === ( $meta['original_image'] ?? '' ) && $after['file'] === $meta['file'] );
	$check( $name . 'every file is new', array() === array_filter( array_merge( $thumbs, array( get_attached_file( $id ), $original ) ), static fn( $f ) => ! $is_new( $pixel( $f ) ) ) );
	$check( $name . 'title stays', 'Red "photo"' === get_post( $id )->post_title );

	$replace( $id, array( 'prompt' => 'Again' ) );
	$restored = $call( 'POST', "/attachments/$id/restore" );
	$check( $name . 'restore works', 200 === $restored->get_status() && ! $restored->get_data()['can_restore'] );
	$check( $name . 'every file is old again', array() === array_filter( array_merge( $thumbs, array( get_attached_file( $id ), $original ) ), static fn( $f ) => ! $is_red( $pixel( $f ) ) ) );
	$check( $name . 'metadata is as before', wp_get_attachment_metadata( $id )['file'] === $meta['file'] && wp_get_attachment_url( $id ) === $url );
	$check( $name . 'full size original is back', array( $size[0], $size[1] ) === array_slice( getimagesize( $original ), 0, 2 ) );
	wp_delete_attachment( $id, true );
	$check( $name . 'deleting leaves nothing', array() === glob( wp_upload_dir()['path'] . '/photo-' . $size[0] . '*' ) );
}

// Replacing a JPEG with a transparent PNG.
$id     = $photo( 'cutout.jpg', 1200, 800 );
$old    = get_attached_file( $id );
$result = $replace( $id, array( 'filter' => 'remove-background' ) );
$file   = get_attached_file( $id );
$check( 'transparent: is a PNG now', 200 === $result->get_status() && str_ends_with( $file, 'cutout.png' ) && 'image/png' === get_post_mime_type( $id ) );
$check( 'transparent: corner is clear', 127 === $pixel( $file )['alpha'] );
$check( 'transparent: thumbnail is clear', 127 === $pixel( $paths( $id )['medium'] )['alpha'] );
$check( 'transparent: the old file still works', is_file( $old ) && $is_red( $pixel( $old ) ) );
$call( 'POST', "/attachments/$id/restore" );
$check( 'transparent: restore gives the JPEG back', get_attached_file( $id ) === $old && 'image/jpeg' === get_post_mime_type( $id ) );
wp_delete_attachment( $id, true );
$check( 'transparent: deleting leaves nothing', array() === glob( wp_upload_dir()['path'] . '/cutout*' ) );

// A new ratio, and formats kept.
$id = $photo( 'wide.jpg', 1200, 800 );
$replace(
	$id,
	array(
		'filter'       => 'extend',
		'aspect_ratio' => '21:9',
	)
);
$meta = wp_get_attachment_metadata( $id );
$check( 'extend: ratio changes, URL stays', abs( $meta['width'] / $meta['height'] - 21 / 9 ) < 0.01 && str_ends_with( $meta['file'], 'wide.jpg' ) );
$id = $photo( 'flat.png', 900, 600, 'png' );
$replace( $id, array( 'prompt' => 'Make it blue' ) );
$check( 'opaque PNG stays PNG', 'image/png' === getimagesize( get_attached_file( $id ) )['mime'] );
$id = $photo( 'modern.webp', 900, 600, 'webp' );
$replace( $id, array( 'filter' => 'remove-background' ) );
$check( 'WebP keeps its format and gains transparency', 'image/webp' === getimagesize( get_attached_file( $id ) )['mime'] && 127 === $pixel( get_attached_file( $id ) )['alpha'] );

// Permissions on images.
$id = $photo( 'private.jpg', 600, 400 );
wp_update_post(
	array(
		'ID'          => $id,
		'post_author' => $admin,
	)
);
$session = $call( 'POST', '/sessions', array( 'attachment' => $id ) )->get_data();
wp_set_current_user( $author );
$check( "authors cannot open others' images", 403 === $call( 'POST', '/sessions', array( 'attachment' => $id ) )->get_status() );
$check( "authors cannot restore others' images", 403 === $call( 'POST', "/attachments/$id/restore" )->get_status() );

// Cleanup.
$fresh = $call( 'POST', '/sessions' )->get_data();
$check( 'cleanup is scheduled', false !== wp_next_scheduled( 'jcore_banaani_cleanup' ) );
touch( wp_upload_dir()['basedir'] . '/jcore-banaani/' . $session['id'] . '/session.json', time() - 3 * DAY_IN_SECONDS );
do_action( 'jcore_banaani_cleanup' );
$check( 'only stale sessions are removed', array( $fresh['id'] ) === array_map( 'basename', $drafts() ) );

$log = WP_CONTENT_DIR . '/debug.log';
$log = is_file( $log ) ? implode( "\n", preg_grep( '/jcore-banaani/', file( $log, FILE_IGNORE_NEW_LINES ) ) ) : '';
$check( 'nothing is logged: ' . $log, '' === $log );

if ( $failures ) {
	throw new \Exception( sprintf( "%d passed, %d failed:\n- %s", $passed, count( $failures ), implode( "\n- ", $failures ) ) );
}
file_put_contents( __DIR__ . '/.result', "$passed checks passed\n" );
