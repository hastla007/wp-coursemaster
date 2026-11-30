<?php
/**
 * Course export with the fixed questions of a lesson (`quiz[]`, R0-10 §1.3; R2-04 R-1).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\LessonQuestions;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Import\ImportService;
use CourseCaptain\Import\PackageExporter;
use CourseCaptain\Import\PackageValidator;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Question\QuestionPresenter;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Storage\Database;

/**
 * Export → import round trip of lesson question lists.
 *
 * @group R2-04
 * @group IMP-030
 */
final class LessonQuizExportTest extends SchemaTestCase {

	private const SYSTEM = 'site-lq';

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Scratch directory.
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->dir   = get_temp_dir() . 'ccap-lq-' . wp_generate_password( 6, false, false );
		wp_mkdir_p( $this->dir );
		PolicyService::flush();
		wp_set_current_user( $this->admin );
	}

	/**
	 * Scratch files.
	 */
	public function tear_down(): void {
		foreach ( (array) glob( $this->dir . '/*' ) as $file ) {
			wp_delete_file( (string) $file );
		}
		if ( is_dir( $this->dir ) ) {
			rmdir( $this->dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test scratch dir.
		}
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Published post.
	 *
	 * @param string $type      Post type.
	 * @param int    $parent_id Parent.
	 * @param string $title     Title.
	 * @param int    $order     Menu order.
	 * @return int
	 */
	private function post( string $type, int $parent_id, string $title, int $order = 0 ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_parent'  => $parent_id,
				'post_author'  => $this->admin,
				'post_title'   => $title,
				'post_content' => 'Text',
				'menu_order'   => $order,
			)
		);
	}

	/**
	 * Object of a source ID in the import system.
	 *
	 * @param string $type   Object type.
	 * @param string $source Source ID.
	 * @return int
	 */
	private static function object( string $type, string $source ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT object_id FROM `' . $db->table( 'ccap_source_map' ) . '` WHERE source_system = %s AND object_type = %s AND source_id = %s', self::SYSTEM, $type, $source ) );
	}

	/**
	 * Type and text of the current revision of each question, in order.
	 *
	 * @param array $ids Questions.
	 * @phpstan-param list<int> $ids
	 * @return list<string>
	 */
	private static function texts( array $ids ): array {
		$db   = Database::current();
		$repo = QuestionRepository::current();
		$out  = array();
		foreach ( $ids as $id ) {
			$revision = (array) $repo->revision( (int) $db->scalar( $db->prepare( 'SELECT current_revision_id FROM `' . $db->table( 'ccap_question' ) . '` WHERE id = %d', $id ) ) );
			$out[]    = $revision['question_type'] . ': ' . $revision['question_text'];
		}
		return $out;
	}

	/**
	 * Import a package completely.
	 *
	 * @param string $file Package.
	 * @return array<string, array<string, int>> Plan.
	 */
	private function import( string $file ): array {
		$service = ImportService::current();
		$admin   = Actor::user( $this->admin );
		$batch   = $service->upload( $admin, $file );
		self::assertSame( 'validated', $service->validate( $admin, $batch )['status'] );
		$plan = $service->preview( $admin, $batch )['plan'];
		$service->approve( $admin, $batch );
		$service->run( $admin, $batch );
		self::assertSame( 'published', $service->get( $batch )['status'] );
		return $plan;
	}

	/**
	 * Fixed lesson questions set in the lesson editor (R2-04) travel with
	 * the export: `quiz[] {question, sort}` in their order, the questions
	 * and flashcards themselves as `questions` records (once per package,
	 * also when a pool or a second lesson uses them), drafts left out like
	 * for learners, schema 1.0; the import into a fresh source rebuilds the
	 * same lists, and a second export of the imported course is identical.
	 */
	public function test_lesson_questions_round_trip(): void {
		$admin  = Actor::user( $this->admin );
		$course = $this->post( 'ccap_course', 0, 'Fixed questions' );
		$module = $this->post( 'ccap_module', 0, 'Module' );
		CourseStructure::current()->assign_module( $admin, $course, $module, 10 );
		$quiz  = $this->post( 'ccap_lesson', $module, 'Quiz lesson', 10 );
		$cards = $this->post( 'ccap_lesson', $module, 'Card lesson', 20 );
		$plain = $this->post( 'ccap_lesson', $module, 'Text lesson', 30 );
		ActivityService::current()->define( $admin, $quiz, 'quiz', array( 'source' => 'inline' ) );
		ActivityService::current()->define( $admin, $cards, 'flashcard', array() );
		ActivityService::current()->define( $admin, $plain, 'lesson', array() );

		$single = LessonQuestions::quick_create(
			$admin,
			$quiz,
			array(
				'type'    => QuestionTypes::SINGLE,
				'text'    => 'Which colour has the sky?',
				'choices' => "*Blue\nGreen",
				'publish' => '1',
			)
		)['question'];
		$card   = LessonQuestions::quick_create(
			$admin,
			$quiz,
			array(
				'type'    => QuestionTypes::FLASHCARD,
				'text'    => 'Bow',
				'back'    => 'Front end of a boat',
				'publish' => '1',
			)
		)['question'];
		$draft  = LessonQuestions::quick_create(
			$admin,
			$quiz,
			array(
				'type' => QuestionTypes::TRUE_FALSE,
				'text' => 'Not yet published',
				'tf'   => 'true',
			)
		)['question'];
		$pooled = LessonQuestions::quick_create(
			$admin,
			$quiz,
			array(
				'type'    => QuestionTypes::TRUE_FALSE,
				'text'    => 'Water is wet.',
				'tf'      => 'true',
				'publish' => '1',
				'pool'    => '1',
			)
		)['question'];
		self::assertGreaterThan( 0, $single * $card * $draft * $pooled );
		// Order set in the editor: pooled, card, draft, single.
		LessonQuestions::update(
			$admin,
			$quiz,
			array(
				$pooled => 5,
				$card   => 10,
				$draft  => 15,
				$single => 20,
			),
			array()
		);
		LessonQuestions::attach( $admin, $cards, $card, 1 );
		self::assertSame( array( $pooled, $card, $single ), QuestionPresenter::current()->inline_questions( $quiz ) );
		$expected = self::texts( array( $pooled, $card, $single ) );

		$first   = PackageExporter::collect( $admin, array( $course ) );
		$records = $first['records'];
		$sources = array_column( $records['questions'], 'source_id' );
		self::assertCount( 3, $records['questions'], 'each question once, the draft left out' );
		self::assertSame( array( 3, 1 ), array( count( $records['lessons'] ), count( $records['modules'] ) ) );
		$lessons = array_column( $records['lessons'], null, 'title' );
		$quiz_of = static fn( array $lesson ): array => array_column( $lesson['quiz'], 'question' );
		self::assertSame( array( 1, 2, 3 ), array_column( $lessons['Quiz lesson']['quiz'], 'sort' ) );
		self::assertCount( 3, $lessons['Quiz lesson']['quiz'] );
		foreach ( $quiz_of( $lessons['Quiz lesson'] ) as $ref ) {
			self::assertContains( $ref, $sources, 'every referenced question is in the package' );
		}
		self::assertSame( array( $quiz_of( $lessons['Quiz lesson'] )[1] ), $quiz_of( $lessons['Card lesson'] ), 'shared card' );
		self::assertArrayNotHasKey( 'quiz', $lessons['Text lesson'], 'no list, no field: hash unchanged' );
		self::assertSame( array( $quiz_of( $lessons['Quiz lesson'] )[0] ), array_column( $records['modules'][0]['question_pool'], 'question' ) );
		$by_source = array_column( $records['questions'], null, 'source_id' );
		self::assertSame( QuestionTypes::FLASHCARD, $by_source[ $quiz_of( $lessons['Card lesson'] )[0] ]['revision']['question_type'] );
		self::assertSame( 0, PackageExporter::schema_minor( $records ), '`quiz[]` is part of schema 1.0' );

		$p1    = PackageExporter::write( $records, self::SYSTEM, 'Lesson questions', $this->dir . '/p1.zip', PackageExporter::RECORDS_PER_FILE, $first['media'], true, $first['export'], $first['warnings'] );
		$check = PackageValidator::validate( $p1 );
		self::assertTrue( $check['ok'], (string) wp_json_encode( $check['errors'] ) );
		self::assertSame( '1.0.0', $check['manifest']['schema_version'] );

		// Fresh source: no object of the package is known to the import system.
		// The original course frees its slug, as on an empty target site.
		wp_update_post(
			array(
				'ID'        => $course,
				'post_name' => 'fixed-questions-original',
			)
		);
		$plan = $this->import( $p1 );
		foreach ( array( 'courses', 'modules', 'lessons', 'questions' ) as $entity ) {
			self::assertSame( array( 'create' ), array_keys( $plan[ $entity ] ), $entity );
		}
		$new_quiz  = self::object( 'lesson', (string) $lessons['Quiz lesson']['source_id'] );
		$new_cards = self::object( 'lesson', (string) $lessons['Card lesson']['source_id'] );
		self::assertGreaterThan( 0, $new_quiz );
		self::assertNotSame( $quiz, $new_quiz );
		$mapped = array_map( static fn( string $s ): int => self::object( 'question', $s ), $quiz_of( $lessons['Quiz lesson'] ) );
		self::assertNotContains( 0, $mapped );
		self::assertSame( array(), array_intersect( $mapped, array( $single, $card, $draft, $pooled ) ), 'new questions, no UID matching' );
		$imported = QuestionPresenter::current()->inline_questions( $new_quiz );
		self::assertSame( $mapped, $imported, 'same questions in the same order' );
		self::assertSame( $expected, self::texts( $imported ) );
		self::assertSame( array( $mapped[1] ), QuestionPresenter::current()->inline_questions( $new_cards ) );
		self::assertSame( array(), QuestionPresenter::current()->inline_questions( self::object( 'lesson', (string) $lessons['Text lesson']['source_id'] ) ) );

		// Second export of the imported course: the same records, a re-import changes nothing.
		$new_course = self::object( 'course', (string) $records['courses'][0]['source_id'] );
		$second     = PackageExporter::collect( $admin, array( $new_course ) );
		self::assertSame( (string) wp_json_encode( $records ), (string) wp_json_encode( $second['records'] ), 'same records after the round trip' );
		$p2   = PackageExporter::write( $second['records'], self::SYSTEM, 'Lesson questions', $this->dir . '/p2.zip', PackageExporter::RECORDS_PER_FILE, $second['media'], true, $second['export'], $second['warnings'] );
		$plan = $this->import( $p2 );
		foreach ( array( 'courses', 'modules', 'lessons', 'questions' ) as $entity ) {
			self::assertSame( array( 'unchanged' ), array_keys( $plan[ $entity ] ), $entity );
		}
		self::assertSame( $mapped, QuestionPresenter::current()->inline_questions( $new_quiz ) );
	}
}
