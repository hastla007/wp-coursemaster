<?php
/**
 * REST routes of the private learning notes (R2-01, E-397).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Learning;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Learner\LearnerQueries;
use CourseCaptain\Learner\LearnerRoutes;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\StorageException;

defined( 'ABSPATH' ) || exit;

/**
 * Every route needs a login (401 `ccap_auth_required`; cookie requests
 * additionally the `wp_rest` nonce of WordPress) and only ever touches the
 * caller's own notes: the user comes from the session, never from a
 * parameter. Foreign or unknown note UIDs answer 404. Responses carry
 * `Cache-Control: private, no-store`.
 */
final class NoteRoutes {

	private const UID    = '(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})';
	private const COURSE = '(?P<course>[0-9a-f-]+)';

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Routes.
	 *
	 * @return void
	 */
	public static function routes(): void {
		$notes  = static fn(): Notes => Notes::current();
		$body   = array(
			'body' => array(
				'type'     => 'string',
				'required' => true,
			),
		);
		$routes = array(
			// Own notes, newest change first; `q` searches the text, `course` filters.
			array(
				'/me/notes',
				'GET',
				static function ( Actor $a, \WP_REST_Request $r ) use ( $notes ): \WP_REST_Response {
					$course = (string) ( $r->get_param( 'course' ) ?? '' );
					$page   = $notes()->search( $a, (string) ( $r->get_param( 'q' ) ?? '' ), '' === $course ? null : self::course_id( $course ), (int) ( $r->get_param( 'page' ) ?? 1 ), (int) ( $r->get_param( 'per_page' ) ?? 20 ) );
					$result = new \WP_REST_Response( $page['items'] );
					$result->header( 'X-WP-Total', (string) $page['total'] );
					$result->header( 'X-WP-TotalPages', (string) $page['pages'] );
					return $result;
				},
				array(
					'q'        => array( 'type' => 'string' ),
					'course'   => array( 'type' => 'string' ),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => Notes::PER_PAGE_MAX,
					),
				),
			),
			array( '/me/notes/' . self::UID, 'GET', static fn( Actor $a, \WP_REST_Request $r ) => $notes()->get( $a, (string) $r['uid'] ), array() ),
			array(
				'/me/notes/' . self::UID,
				'PUT',
				static function ( Actor $a, \WP_REST_Request $r ) use ( $notes ): \WP_REST_Response {
					$match  = trim( (string) $r->get_header( 'if_match' ), ' "W/' );
					$note   = $notes()->update( $a, (string) $r['uid'], (string) $r->get_param( 'body' ), '' === $match ? null : (int) $match );
					$result = new \WP_REST_Response( $note );
					$result->header( 'ETag', '"' . $note['row_version'] . '"' );
					return $result;
				},
				$body,
			),
			array(
				'/me/notes/' . self::UID,
				'DELETE',
				static function ( Actor $a, \WP_REST_Request $r ) use ( $notes ): array {
					$notes()->delete( $a, (string) $r['uid'] );
					return array( 'deleted' => true );
				},
				array(),
			),
			array( '/courses/' . self::COURSE . '/lessons/(?P<lesson>\d+)/notes', 'GET', static fn( Actor $a, \WP_REST_Request $r ) => $notes()->for_lesson( $a, self::course_id( (string) $r['course'] ), (int) $r['lesson'] ), array() ),
			array(
				'/courses/' . self::COURSE . '/lessons/(?P<lesson>\d+)/notes',
				'POST',
				static fn( Actor $a, \WP_REST_Request $r ): \WP_REST_Response => new \WP_REST_Response( $notes()->create( $a, self::course_id( (string) $r['course'] ), (int) $r['lesson'], (string) $r->get_param( 'body' ) ), 201 ),
				$body,
			),
		);
		foreach ( $routes as $route ) {
			list( $path, $method, $callback, $args ) = $route;
			register_rest_route(
				LearnerRoutes::NAMESPACE,
				$path,
				array(
					'methods'             => $method,
					'callback'            => static fn( \WP_REST_Request $r ) => self::run( $callback, $r ),
					'permission_callback' => array( LearnerRoutes::class, 'logged_in' ),
					'args'                => $args,
				)
			);
		}
	}

	/**
	 * Course reference (ID or UID) or 404.
	 *
	 * @param string $reference Reference.
	 * @return int
	 * @throws CourseException 404.
	 */
	private static function course_id( string $reference ): int {
		$id = LearnerQueries::current()->course_id( $reference );
		if ( $id <= 0 ) {
			throw new CourseException( 'ccap_not_found', 'Unknown course.', 404 );
		}
		return $id;
	}

	/**
	 * Run and map errors; responses are never cached.
	 *
	 * @param callable         $callback fn(Actor, WP_REST_Request).
	 * @param \WP_REST_Request $request  Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function run( callable $callback, \WP_REST_Request $request ) {
		try {
			$result   = $callback( Actor::user( get_current_user_id() ), $request );
			$response = $result instanceof \WP_REST_Response ? $result : new \WP_REST_Response( $result );
			$response->header( 'Cache-Control', 'private, no-store' );
			return $response;
		} catch ( CourseException $e ) {
			return new \WP_Error( $e->error_code, $e->getMessage(), array( 'status' => $e->status ) + $e->data );
		} catch ( StorageException $e ) {
			// K-2 (R0-37 §3.4, MIG-016; R3-11): new code before the 1.1.0 migration has no
			// `ccap_note` table yet – answer 503 like the lesson page, never 500.
			unset( $e );
			return new \WP_Error(
				'ccap_temporarily_unavailable',
				'Notes are not available at the moment.',
				array(
					'status'    => 503,
					'retryable' => true,
				)
			);
		}
	}
}
