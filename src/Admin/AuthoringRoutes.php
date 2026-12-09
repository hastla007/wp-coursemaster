<?php
/**
 * REST routes of the authoring screens (R0-19 namespace `course-captain/v1`).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Admin;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Publish\CourseValidator;

defined( 'ABSPATH' ) || exit;

/**
 * Cookie authentication with the `wp_rest` nonce (core); every route checks
 * login in `permission_callback` and the object right in the service, so
 * the HTTP variants return the same 401/403/404 as the PHP API.
 */
final class AuthoringRoutes {

	public const NAMESPACE = 'course-captain/v1';

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function routes(): void {
		$auth = array( self::class, 'logged_in' );
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/structure',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => static fn( \WP_REST_Request $r ) => self::run( static fn( Actor $a ) => AuthoringService::current()->structure( $a, (int) $r['id'] ) ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'PUT',
					'callback'            => static fn( \WP_REST_Request $r ) => self::run( static fn( Actor $a ) => AuthoringService::current()->update_structure( $a, (int) $r['id'], array_values( (array) $r->get_param( 'modules' ) ) ) ),
					'permission_callback' => $auth,
					'args'                => array(
						'modules' => array(
							'type'     => 'array',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/validation',
			array(
				'methods'             => 'GET',
				'callback'            => static fn( \WP_REST_Request $r ) => self::run(
					static function ( Actor $a ) use ( $r ): array {
						AuthoringService::current()->structure( $a, (int) $r['id'] );
						return CourseValidator::validate( (int) $r['id'], 'manual', array_values( array_map( 'strval', (array) ( $r->get_param( 'acknowledged' ) ?? array() ) ) ) );
					}
				),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/publish',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $r ) {
					$acknowledged = array_values( array_map( 'strval', (array) ( $r->get_param( 'acknowledged' ) ?? array() ) ) );
					$response     = self::run( static fn( Actor $a ) => array( 'revision_id' => AuthoringService::current()->publish( $a, (int) $r['id'], (string) ( $r->get_param( 'change_class' ) ?? 'minor' ), null === $r->get_param( 'notes' ) ? null : (string) $r->get_param( 'notes' ), $acknowledged ) ) );
					if ( $response instanceof \WP_Error && in_array( $response->get_error_code(), array( 'ccap_validation_failed', 'ccap_validation_unacknowledged' ), true ) ) {
						$data           = (array) $response->get_error_data();
						$data['report'] = CourseValidator::validate( (int) $r['id'], 'publish', $acknowledged );
						$response->add_data( $data );
					}
					return $response;
				},
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/lessons/(?P<id>\d+)/activity',
			array(
				'methods'             => 'PUT',
				'callback'            => static fn( \WP_REST_Request $r ) => self::run( static fn( Actor $a ) => AuthoringService::current()->define_activity( $a, (int) $r['id'], (string) $r->get_param( 'type' ), (array) ( $r->get_param( 'settings' ) ?? array() ), (array) ( $r->get_param( 'rule' ) ?? array() ) ) ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'callback'            => static fn( \WP_REST_Request $r ) => self::run( static fn( Actor $a ) => AuthoringService::current()->duplicate_course( $a, (int) $r['id'] ), 201 ),
				'permission_callback' => $auth,
			)
		);
		// Course team (R0-07 B-2): read only; changes go through the admin screen.
		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)/staff',
			array(
				'methods'             => 'GET',
				'callback'            => static fn( \WP_REST_Request $r ) => self::no_store( self::run( static fn( Actor $a ) => \CourseCaptain\Course\CourseStaff::current()->team( $a, (int) $r['id'] ) ) ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/course-templates',
			array(
				'methods'             => 'GET',
				'callback'            => static fn() => self::run(
					static function ( Actor $a ): array {
						if ( ! user_can( $a->user_id, 'ccap_edit_courses' ) ) {
							throw new CourseException( 'ccap_forbidden', 'Not allowed.', 403 );
						}
						return array_values( \CourseCaptain\Course\CourseTemplates::catalog() );
					}
				),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/course-templates/(?P<key>[a-z0-9-]+)',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $r ) {
					$dry = in_array( $r->get_param( 'dry_run' ), array( true, 1, '1', 'true' ), true );
					return self::run( static fn( Actor $a ) => \CourseCaptain\Course\CourseTemplates::current()->install( $a, (string) $r['key'], $dry ), $dry ? 200 : 201 );
				},
				'permission_callback' => $auth,
				'args'                => array(
					'dry_run' => array( 'type' => 'boolean' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/items/(?P<id>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'callback'            => static fn( \WP_REST_Request $r ) => self::run( static fn( Actor $a ) => array( 'id' => AuthoringService::current()->duplicate( $a, (int) $r['id'] ) ), 201 ),
				'permission_callback' => $auth,
			)
		);
	}

	/**
	 * Logged-in check (401 otherwise).
	 *
	 * @return bool|\WP_Error
	 */
	public static function logged_in() {
		return is_user_logged_in() ? true : new \WP_Error( 'ccap_auth_required', __( 'Please log in.', 'course-captain' ), array( 'status' => 401 ) );
	}

	/**
	 * Personal data: never cached.
	 *
	 * @param \WP_REST_Response|\WP_Error $response Response.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function no_store( $response ) {
		if ( $response instanceof \WP_REST_Response ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * Run a service call and map domain errors.
	 *
	 * @param callable $call   fn(Actor): mixed.
	 * @param int      $status Success status.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function run( callable $call, int $status = 200 ) {
		try {
			return new \WP_REST_Response( $call( Actor::user( get_current_user_id() ) ), $status );
		} catch ( CourseException $e ) {
			return new \WP_Error( $e->error_code, $e->getMessage(), array( 'status' => $e->status ) + $e->data );
		}
	}
}
