<?php
/**
 * Duplicate a whole course as a fresh draft (R2-03, E-410).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Course;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\AuthoringService;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Import\Rights;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Deep copy of a course into a new draft course (E-410):
 *
 * - new posts (course, modules, lessons, course FAQ) with new IDs, new
 *   UIDs (`ccap_source_map`, source `local`) and new activity UIDs; every
 *   copy carries `_ccap_copied_from_uid` like the module/lesson copy of
 *   R1-05; modules and lessons keep their status, the course is a draft;
 * - structure (order, "required", prerequisites), activity definitions,
 *   content media links, access rules (free/drip/trial limits), bundle
 *   relations, course settings overrides, SEO and rights metadata are
 *   copied; IDs inside them (modules, lessons, exam rules) point to the
 *   copies;
 * - exam rules (draft and published, not retired) become draft rules with
 *   their blueprint sections; fixed variants become draft variants;
 * - questions and flashcards are shared, not copied: pools, inline
 *   questions and variants reference the same bank objects (R0-06: the
 *   question bank is versioned on its own, R1-05 shares them the same way);
 *   media are shared as well;
 * - never copied: course revisions (the copy starts without one), grants,
 *   enrollments, groups, staff assignments, progress, attempts, exam
 *   sessions, submissions, certificates, notes, import mappings, audit;
 *   the enrollment switch (`_ccap_enrollment`) starts open.
 *
 * Rights: the source needs the edit right (M-03) and the actor the right
 * to create courses. Course, module and lesson posts from a foreign source
 * (imported, not own content, R0-10 §2.2) are refused with
 * `ccap_duplicate_foreign`: a local copy would lose the delivery lock of
 * foreign content.
 */
final class CourseDuplicator {

	/**
	 * Post meta copied from the course (settings overrides, SEO, language, rights, cover).
	 */
	public const COURSE_META = array( '_ccap_settings', '_ccap_language', '_ccap_listing', '_ccap_seo_index', '_ccap_rights', '_thumbnail_id' );

	/**
	 * Post meta copied from modules and lessons (besides the activity definition).
	 */
	public const ITEM_META = array( '_ccap_rights', '_thumbnail_id' );

	/**
	 * Constructor.
	 *
	 * @param Database      $db     Database access.
	 * @param PolicyService $policy Policy.
	 */
	public function __construct( private Database $db, private PolicyService $policy ) {
	}

	/**
	 * Instance for the current site.
	 *
	 * @return self
	 */
	public static function current(): self {
		return new self( Database::current(), PolicyService::instance() );
	}

	/**
	 * Duplicate a course.
	 *
	 * @param Actor $actor     Actor (edit right on the source, may create courses).
	 * @param int   $course_id Source course.
	 * @return array{course_id: int, modules: int, lessons: int, exam_rules: int, variants: int, skipped: list<string>}
	 * @throws CourseException 404 unknown course, 403 without rights, 409 `ccap_duplicate_foreign`.
	 */
	public function duplicate( Actor $actor, int $course_id ): array {
		$relations = new Relations( $this->db );
		$source    = $relations->post( $course_id, Relations::COURSE_TYPE );
		if ( null === $source || in_array( $source->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown course.', 404 );
		}
		CourseException::unless_allowed( $this->policy->decide( $actor, PolicyService::EDIT_COURSE, array( $course_id ) ), 'Not allowed to duplicate this course.' );
		$type = get_post_type_object( Relations::COURSE_TYPE );
		if ( $actor->user_id <= 0 || null === $type || ! user_can( $actor->user_id, (string) $type->cap->create_posts ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to create courses.', 403 );
		}
		$structure = CourseStructure::current();
		$links     = $structure->modules( $course_id );
		$lessons   = $structure->lessons_of( array_column( $links, 'module_id' ) );
		$this->refuse_foreign( $course_id, $links, $lessons );

		$result = $this->db->transaction(
			function () use ( $actor, $source, $links, $lessons, $structure ): array {
				$identity = new ObjectIdentity( $this->db );
				$skipped  = array();
				$course   = $this->copy_post( $actor, $source, 'draft', 0, self::COURSE_META, true );
				// Modules first: the structure must exist before lessons and activities (M-06 resolves through it).
				$module_map = array();
				foreach ( $links as $link ) {
					$module = get_post( $link['module_id'] );
					if ( ! $module instanceof \WP_Post ) {
						continue;
					}
					$module_map[ $link['module_id'] ] = $this->copy_post( $actor, $module, $module->post_status, 0, self::ITEM_META, false );
				}
				$lesson_map = array();
				foreach ( $lessons as $module_id => $list ) {
					foreach ( $list as $lesson ) {
						if ( isset( $module_map[ $module_id ] ) ) {
							$lesson_map[ (int) $lesson->ID ] = $this->copy_post( $actor, $lesson, $lesson->post_status, $module_map[ $module_id ], self::ITEM_META, false );
						}
					}
				}
				$rules = $this->copy_exam_rules( (int) $source->ID, $course, $module_map );
				foreach ( $links as $link ) {
					if ( isset( $module_map[ $link['module_id'] ] ) ) {
						$structure->assign_module( $actor, $course, $module_map[ $link['module_id'] ], $link['sort_order'], $link['required'], self::remap_rules( $link['rules'], $module_map, $lesson_map, $rules['ids'] ) );
					}
				}
				PolicyService::flush();
				foreach ( $lesson_map as $from => $to ) {
					$this->copy_activity( $from, $to, $module_map, $lesson_map, $rules );
				}
				$this->copy_pools( $module_map );
				$this->copy_inline_questions( $lesson_map );
				$this->copy_media_links( 'course', array( (int) $source->ID => $course ) );
				$this->copy_media_links( 'module', $module_map );
				$this->copy_media_links( 'lesson', $lesson_map );
				$this->copy_access_rules( (int) $source->ID, $course, $module_map );
				$variants = $this->copy_variants( (int) $source->ID, $course );
				$this->copy_faq( $actor, (int) $source->ID, $course );
				foreach ( CourseRelations::current()->contained( (int) $source->ID ) as $contained ) {
					try {
						CourseRelations::current()->add( $actor, $course, (int) $contained );
					} catch ( CourseException $e ) {
						$skipped[] = 'bundle:' . (int) $contained . ':' . $e->error_code;
					}
				}
				\CourseCaptain\Cache\StructureCache::invalidate();
				\CourseCaptain\Cache\CacheStore::bump_course( $course );
				PolicyService::flush();
				$new_post = get_post( $course );
				AuditLog::write(
					$this->db,
					$actor,
					'course_duplicated',
					'course',
					$new_post instanceof \WP_Post ? $identity->ensure( $new_post ) : (string) $course,
					null,
					array(
						'source'     => $identity->ensure( $source ),
						'modules'    => count( $module_map ),
						'lessons'    => count( $lesson_map ),
						'exam_rules' => count( $rules['ids'] ),
						'variants'   => $variants,
						'skipped'    => $skipped,
					)
				);
				return array(
					'course_id'  => $course,
					'modules'    => count( $module_map ),
					'lessons'    => count( $lesson_map ),
					'exam_rules' => count( $rules['ids'] ),
					'variants'   => $variants,
					'skipped'    => $skipped,
				);
			}
		);
		/**
		 * Result.
		 *
		 * @var array{course_id: int, modules: int, lessons: int, exam_rules: int, variants: int, skipped: list<string>} $result
		 */
		return $result;
	}

	/**
	 * Refuse foreign course, module and lesson posts (R0-10 §2.2).
	 *
	 * @param int                         $course_id Course.
	 * @param list<array{module_id: int}> $links     Modules.
	 * @param array<int, list<\WP_Post>>  $lessons   Lessons per module.
	 * @return void
	 * @throws CourseException 409 `ccap_duplicate_foreign`.
	 */
	private function refuse_foreign( int $course_id, array $links, array $lessons ): void {
		$rights  = Rights::current();
		$map     = $this->db->table( 'ccap_source_map' );
		$objects = array( array( 'course', $course_id ) );
		foreach ( $links as $link ) {
			$objects[] = array( 'module', (int) $link['module_id'] );
		}
		foreach ( $lessons as $list ) {
			foreach ( $list as $lesson ) {
				$objects[] = array( 'lesson', (int) $lesson->ID );
			}
		}
		foreach ( $objects as list( $type, $id ) ) {
			$system = (string) $this->db->scalar( $this->db->prepare( "SELECT source_system FROM `{$map}` WHERE object_type = %s AND object_id = %d", $type, $id ) );
			if ( ! $rights->own_system( $system ) ) {
				throw new CourseException( 'ccap_duplicate_foreign', 'Courses with foreign imported content cannot be duplicated.', 409, array( 'object' => esc_html( $type ) ) );
			}
		}
	}

	/**
	 * Copy one post (course, module or lesson) with its copied meta.
	 *
	 * @param Actor    $actor  Actor (new author).
	 * @param \WP_Post $post   Source.
	 * @param string   $status Status of the copy.
	 * @param int      $parent_id Parent of the copy (module of a lesson).
	 * @param array    $keys   Meta keys to copy.
	 * @param bool     $rename Add "(copy)" to the title.
	 * @phpstan-param list<string> $keys
	 * @return int New post ID.
	 * @throws CourseException When the post cannot be written.
	 */
	private function copy_post( Actor $actor, \WP_Post $post, string $status, int $parent_id, array $keys, bool $rename ): int {
		$copy = wp_insert_post(
			array(
				'post_type'    => $post->post_type,
				'post_status'  => in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $status : 'draft',
				/* translators: %s: original title */
				'post_title'   => wp_slash( $rename ? sprintf( __( '%s (copy)', 'course-captain' ), $post->post_title ) : $post->post_title ),
				'post_content' => wp_slash( $post->post_content ),
				'post_excerpt' => wp_slash( $post->post_excerpt ),
				'post_parent'  => $parent_id,
				'menu_order'   => $post->menu_order,
				'post_author'  => $actor->user_id,
			),
			true
		);
		if ( is_wp_error( $copy ) ) {
			throw new CourseException( 'ccap_validation_failed', esc_html( $copy->get_error_message() ), 422 );
		}
		$copy = (int) $copy;
		foreach ( $keys as $key ) {
			$value = get_post_meta( (int) $post->ID, $key, true );
			if ( '' === $value || null === $value || false === $value ) {
				continue;
			}
			if ( Rights::COURSE_META === $key ) {
				// The copy's rights are local data, not those of an import (Rights::import_meta()).
				$raw = json_decode( (string) $value, true );
				if ( ! is_array( $raw ) ) {
					continue;
				}
				unset( $raw['_source'] );
				$value = (string) wp_json_encode( $raw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			}
			update_post_meta( $copy, $key, wp_slash( $value ) );
		}
		$uid = ( new ObjectIdentity( $this->db ) )->ensure( $post );
		update_post_meta( $copy, AuthoringService::COPIED_FROM_META, $uid );
		return $copy;
	}

	/**
	 * Activity definition of a lesson copy; references to lessons, modules
	 * and exam rules of the source course point to the copies.
	 *
	 * @param int                                                      $from       Source lesson.
	 * @param int                                                      $to         Copy.
	 * @param array<int, int>                                          $module_map Module IDs.
	 * @param array<int, int>                                          $lesson_map Lesson IDs.
	 * @param array{ids: array<int, int>, uids: array<string, string>} $rules      Exam rule IDs and UIDs.
	 * @return void
	 */
	private function copy_activity( int $from, int $to, array $module_map, array $lesson_map, array $rules ): void {
		$rule_uids  = $rules['uids'];
		$definition = ActivityService::definition( $from );
		if ( '' === $definition['type'] ) {
			return;
		}
		$settings = $definition['settings'];
		if ( isset( $settings['rule_uid'] ) && is_string( $settings['rule_uid'] ) && isset( $rule_uids[ $settings['rule_uid'] ] ) ) {
			$settings['rule_uid'] = $rule_uids[ $settings['rule_uid'] ];
		}
		if ( isset( $settings['prerequisites'] ) && is_array( $settings['prerequisites'] ) ) {
			$settings['prerequisites'] = self::remap_prerequisites( $settings['prerequisites'], $module_map, $lesson_map, $rules['ids'] );
		}
		// Stored as defined (no re-validation): the copy keeps exactly what the source had.
		update_post_meta( $to, ObjectIdentity::ACTIVITY_TYPE_META, $definition['type'] );
		update_post_meta( $to, ActivityService::SETTINGS_META, wp_slash( (string) wp_json_encode( $settings ) ) );
		update_post_meta( $to, ActivityService::RULE_META, wp_slash( (string) wp_json_encode( $definition['rule'] ) ) );
	}

	/**
	 * Module rules JSON with remapped prerequisites.
	 *
	 * @param string|null     $json       Rules.
	 * @param array<int, int> $module_map Module IDs.
	 * @param array<int, int> $lesson_map Lesson IDs.
	 * @param array<int, int> $rule_map   Exam rule IDs.
	 * @return string|null
	 */
	private static function remap_rules( ?string $json, array $module_map, array $lesson_map, array $rule_map ): ?string {
		if ( null === $json ) {
			return null;
		}
		$rules = json_decode( $json, true );
		if ( ! is_array( $rules ) ) {
			return $json;
		}
		if ( isset( $rules['prerequisites'] ) && is_array( $rules['prerequisites'] ) ) {
			$rules['prerequisites'] = self::remap_prerequisites( $rules['prerequisites'], $module_map, $lesson_map, $rule_map );
		}
		return (string) wp_json_encode( $rules );
	}

	/**
	 * Prerequisites `{type, id}` pointing to the copies; entries outside the
	 * course stay as they are.
	 *
	 * @param array<mixed>    $entries    Prerequisites.
	 * @param array<int, int> $module_map Module IDs.
	 * @param array<int, int> $lesson_map Lesson IDs.
	 * @param array<int, int> $rule_map   Exam rule IDs.
	 * @return array<mixed>
	 */
	public static function remap_prerequisites( array $entries, array $module_map, array $lesson_map, array $rule_map ): array {
		foreach ( $entries as $i => $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['id'] ) ) {
				continue;
			}
			$id  = (int) $entry['id'];
			$map = array(
				'completed_activity' => $lesson_map,
				'completed_module'   => $module_map,
				'passed_exam'        => $rule_map,
			)[ (string) ( $entry['type'] ?? '' ) ] ?? array();
			if ( isset( $map[ $id ] ) ) {
				$entries[ $i ]['id'] = $map[ $id ];
			}
		}
		return $entries;
	}

	/**
	 * Exam rules (draft and published) as draft rules of the copy.
	 *
	 * @param int             $from       Source course.
	 * @param int             $to         Copy.
	 * @param array<int, int> $module_map Module IDs.
	 * @return array{ids: array<int, int>, uids: array<string, string>}
	 */
	private function copy_exam_rules( int $from, int $to, array $module_map ): array {
		$out   = array(
			'ids'  => array(),
			'uids' => array(),
		);
		$table = $this->db->table( 'ccap_exam_rule' );
		foreach ( $this->db->rows( $this->db->prepare( "SELECT * FROM `{$table}` WHERE course_id = %d AND status IN ('draft', 'published') ORDER BY id", $from ) ) as $row ) {
			$passing  = json_decode( (string) $row['passing_rule'], true );
			$passing  = is_array( $passing ) ? self::remap_passing( $passing, $module_map ) : array();
			$settings = json_decode( (string) $row['settings'], true );
			$settings = is_array( $settings ) ? $settings : array();
			// A copied published rule is a draft again: its materialized values resolve live until it is published.
			unset( $settings['resolved'] );
			$uid        = $this->db->uuid();
			$rule       = $this->db->insert(
				'ccap_exam_rule',
				array(
					'uid'                => $uid,
					'course_id'          => $to,
					'version'            => (string) $row['version'],
					'status'             => 'draft',
					'valid_from'         => $row['valid_from'],
					'valid_until'        => $row['valid_until'],
					'time_limit_seconds' => null === $row['time_limit_seconds'] ? null : (int) $row['time_limit_seconds'],
					'passing_rule'       => (string) wp_json_encode( $passing ),
					'settings'           => (string) wp_json_encode( $settings ),
				),
				array( 'created_at', 'updated_at' )
			);
			$blueprints = $this->db->table( 'ccap_exam_blueprint' );
			foreach ( $this->db->rows( $this->db->prepare( "SELECT module_id, question_count, rules FROM `{$blueprints}` WHERE rule_id = %d ORDER BY id", (int) $row['id'] ) ) as $section ) {
				if ( ! isset( $module_map[ (int) $section['module_id'] ] ) ) {
					continue;
				}
				$this->db->insert(
					'ccap_exam_blueprint',
					array(
						'rule_id'        => $rule,
						'module_id'      => $module_map[ (int) $section['module_id'] ],
						'question_count' => (int) $section['question_count'],
						'rules'          => $section['rules'],
					)
				);
			}
			$out['ids'][ (int) $row['id'] ]      = $rule;
			$out['uids'][ (string) $row['uid'] ] = $uid;
		}
		return $out;
	}

	/**
	 * Passing rule with parts pointing to the module copies.
	 *
	 * @param array<string, mixed> $passing    Passing rule.
	 * @param array<int, int>      $module_map Module IDs.
	 * @return array<string, mixed>
	 */
	private static function remap_passing( array $passing, array $module_map ): array {
		if ( ! isset( $passing['parts'] ) || ! is_array( $passing['parts'] ) ) {
			return $passing;
		}
		foreach ( $passing['parts'] as $i => $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}
			if ( isset( $part['section'] ) && isset( $module_map[ (int) $part['section'] ] ) ) {
				$passing['parts'][ $i ]['section'] = $module_map[ (int) $part['section'] ];
			}
			if ( isset( $part['sections'] ) && is_array( $part['sections'] ) ) {
				$passing['parts'][ $i ]['sections'] = array_map( static fn( $s ) => $module_map[ (int) $s ] ?? $s, $part['sections'] );
			}
		}
		return $passing;
	}

	/**
	 * Fixed variants (not retired) as draft variants with the same questions.
	 *
	 * @param int $from Source course.
	 * @param int $to   Copy.
	 * @return int Variants copied.
	 */
	private function copy_variants( int $from, int $to ): int {
		$count = 0;
		foreach ( \CourseCaptain\Exam\ExamRules::current()->variants( $from, false ) as $variant ) {
			$id = $this->db->insert(
				'ccap_exam_variant',
				array(
					'uid'        => $this->db->uuid(),
					'course_id'  => $to,
					'variant_no' => $variant['variant_no'],
					'status'     => 'draft',
					'sort_order' => $variant['variant_no'],
				),
				array( 'created_at', 'updated_at' )
			);
			foreach ( $variant['questions'] as $i => $question ) {
				$this->db->insert(
					'ccap_exam_variant_question',
					array(
						'variant_id'  => $id,
						'question_id' => $question,
						'position'    => $i + 1,
					)
				);
			}
			++$count;
		}
		return $count;
	}

	/**
	 * Question pools of the module copies (shared questions).
	 *
	 * @param array<int, int> $module_map Module IDs.
	 * @return void
	 */
	private function copy_pools( array $module_map ): void {
		$table = $this->db->table( 'ccap_module_question' );
		foreach ( $module_map as $from => $to ) {
			$this->db->execute( $this->db->prepare( "INSERT IGNORE INTO `{$table}` (module_id, question_id, sort_order, required) SELECT %d, question_id, sort_order, required FROM `{$table}` WHERE module_id = %d ORDER BY id", $to, $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
		}
	}

	/**
	 * Inline questions and cards of the lesson copies (shared questions).
	 *
	 * @param array<int, int> $lesson_map Lesson IDs.
	 * @return void
	 */
	private function copy_inline_questions( array $lesson_map ): void {
		$table = $this->db->table( 'ccap_activity_question' );
		foreach ( $lesson_map as $from => $to ) {
			$this->db->execute( $this->db->prepare( "INSERT IGNORE INTO `{$table}` (activity_id, question_id, sort_order) SELECT %d, question_id, sort_order FROM `{$table}` WHERE activity_id = %d ORDER BY id", $to, $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
		}
	}

	/**
	 * Media links of the copies (shared media).
	 *
	 * @param string          $type Object type.
	 * @param array<int, int> $map  Object IDs.
	 * @return void
	 */
	private function copy_media_links( string $type, array $map ): void {
		$table = $this->db->table( 'ccap_content_media' );
		foreach ( $map as $from => $to ) {
			$this->db->execute( $this->db->prepare( "INSERT IGNORE INTO `{$table}` (object_type, object_id, media_id, role, sort_order, caption_override, alt_override) SELECT object_type, %d, media_id, role, sort_order, caption_override, alt_override FROM `{$table}` WHERE object_type = %s AND object_id = %d ORDER BY id", $to, $type, $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
		}
	}

	/**
	 * Access rules of the course (free, drip, trial limits); grants are never copied.
	 *
	 * @param int             $from       Source course.
	 * @param int             $to         Copy.
	 * @param array<int, int> $module_map Module IDs.
	 * @return void
	 */
	private function copy_access_rules( int $from, int $to, array $module_map ): void {
		$table = $this->db->table( 'ccap_access_rule' );
		foreach ( $this->db->rows( $this->db->prepare( "SELECT * FROM `{$table}` WHERE course_id = %d ORDER BY id", $from ) ) as $row ) {
			$module = null === $row['module_id'] ? null : (int) $row['module_id'];
			if ( null !== $module && $module > 0 ) {
				if ( ! isset( $module_map[ $module ] ) ) {
					continue;
				}
				$module = $module_map[ $module ];
			}
			$this->db->insert(
				'ccap_access_rule',
				array(
					'course_id'   => $to,
					'module_id'   => $module,
					'scope'       => (string) $row['scope'],
					'access_type' => (string) $row['access_type'],
					'limit_type'  => $row['limit_type'],
					'limit_value' => null === $row['limit_value'] ? null : (int) $row['limit_value'],
					'valid_from'  => $row['valid_from'],
					'valid_until' => $row['valid_until'],
				),
				array( 'created_at', 'updated_at' )
			);
		}
	}

	/**
	 * Course FAQ entries (E-16) as entries of the copy.
	 *
	 * @param Actor $actor Actor.
	 * @param int   $from  Source course.
	 * @param int   $to    Copy.
	 * @return void
	 */
	private function copy_faq( Actor $actor, int $from, int $to ): void {
		$posts = get_posts(
			array(
				'post_type'        => Relations::FAQ_TYPE,
				'post_parent'      => $from,
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts'      => -1,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'suppress_filters' => true,
			)
		);
		foreach ( $posts as $faq ) {
			if ( $faq instanceof \WP_Post ) {
				$this->copy_post( $actor, $faq, $faq->post_status, $to, array(), false );
			}
		}
	}
}
