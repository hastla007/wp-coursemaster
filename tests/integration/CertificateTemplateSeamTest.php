<?php
/**
 * Template seam for the Pro certificate designer (K-05/K-06; E-825…E-827).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Certificate\CertificatePages;
use CourseCaptain\Certificate\CertificateService;
use CourseCaptain\Certificate\CertificateSnapshot;
use CourseCaptain\Certificate\CertificateTemplate;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Tests\Support\CertificateFixture;

/**
 * Real tables.
 *
 * @group P2
 * @group K-06
 */
final class CertificateTemplateSeamTest extends SchemaTestCase {

	use CertificateFixture;

	private const UID = '0b7f1c2e-4a5d-4e6f-8a9b-0c1d2e3f4a5b';

	/**
	 * Contexts the filter saw.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $seen = array();

	/**
	 * Answer of the fake add-on.
	 *
	 * @var mixed
	 */
	private $answer = null;

	/**
	 * Course and the fake designer filter.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->create_certificate_course();
		$this->seen   = array();
		$this->answer = null;
		add_filter( CertificateTemplate::FILTER, array( $this, 'designer' ), 10, 2 );
	}

	/**
	 * Remove the filter.
	 */
	public function tear_down(): void {
		remove_filter( CertificateTemplate::FILTER, array( $this, 'designer' ), 10 );
		parent::tear_down();
	}

	/**
	 * Fake add-on (Pro designer).
	 *
	 * @param mixed                $template Template so far.
	 * @param array<string, mixed> $context  Context.
	 * @return mixed
	 */
	public function designer( $template, array $context ) {
		$this->seen[] = $context;
		if ( $this->answer instanceof \Closure ) {
			return ( $this->answer )();
		}
		return $this->answer ?? $template;
	}

	/**
	 * Image attachment.
	 *
	 * @param string $alt Alt text.
	 * @return int
	 */
	private function image( string $alt ): int {
		$id = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		return $id;
	}

	/**
	 * A valid designer template.
	 *
	 * @param int                  $version Version.
	 * @param array<string, mixed> $extra   Overrides.
	 * @return array<string, mixed>
	 */
	private function template( int $version, array $extra = array() ): array {
		return $extra + array(
			'template_uid'       => self::UID,
			'version'            => $version,
			'kind'               => 'designer',
			'definition'         => array(
				'layout' => 'landscape',
				'blocks' => array( 'logo', 'title', 'holder', 'fields', 'signature' ),
				'v'      => $version,
			),
			'issuer_name'        => 'Akademie Nord',
			'footer_text'        => 'Fußzeile des Designs',
			'logo_id'            => 0,
			'signature_label'    => 'Leitung der Akademie',
			'signature_image_id' => 0,
			'fields'             => array(
				array(
					'key'   => 'holder_name',
					'label' => 'Teilnehmende Person',
				),
				array(
					'key'   => 'certificate_number',
					'label' => 'Nummer',
				),
				array(
					'key'   => 'issued_on',
					'label' => 'Datum',
				),
			),
		);
	}

	/**
	 * Without an add-on (or with `null`) nothing changes: base template, kind
	 * `base`, no fields, no assets; the filter context carries no personal data.
	 */
	public function test_without_answer_the_base_template_is_used(): void {
		$issued   = $this->issue_for( $this->learner_with_completion( 'Ida Basis' )['progress'] );
		$snapshot = self::certificate_snapshot( $issued['certificate_uid'] );
		$base     = CertificateService::template( $this->course );
		self::assertSame( 'base', $snapshot['template']['kind'] );
		self::assertSame( $base['template_uid'], $snapshot['template']['template_uid'] );
		self::assertSame( $base['definition_hash'], $snapshot['template']['definition_hash'] );
		self::assertSame( array(), $snapshot['fields'] );
		self::assertSame( array(), $snapshot['assets'] );
		self::assertCount( 1, $this->seen );
		self::assertSame( array( 'course_id', 'course_uid', 'evidence_type', 'locale' ), array_keys( $this->seen[0] ) );
		self::assertSame( $this->course, $this->seen[0]['course_id'] );
		self::assertSame( CertificateService::EVIDENCE_COURSE, $this->seen[0]['evidence_type'] );
		self::assertStringNotContainsString( 'Ida', (string) wp_json_encode( $this->seen ) );
	}

	/**
	 * E-825…E-827: a designer template is frozen in the snapshot (uid,
	 * version, kind, hash computed by the core), logo and signature image as
	 * reference + SHA-256 + alt, whitelisted fields with their values;
	 * `template_version` column = version. Replacing the logo file later does
	 * not change the issued certificate.
	 */
	public function test_designer_template_is_frozen_at_issuance(): void {
		$logo         = $this->image( 'Logo der Akademie' );
		$sign         = $this->image( 'Unterschrift der Leitung' );
		$this->answer = $this->template(
			3,
			array(
				'logo_id'            => $logo,
				'signature_image_id' => $sign,
			)
		);
		$issued       = $this->issue_for( $this->learner_with_completion( 'Jana Design' )['progress'] );
		$uid          = $issued['certificate_uid'];
		$row          = self::certificate_row( $uid );
		$snapshot     = self::certificate_snapshot( $uid );
		$expected     = 'sha256:' . hash( 'sha256', CertificateSnapshot::canonical_json( $this->answer['definition'] ) );
		self::assertSame(
			array(
				'definition_hash' => $expected,
				'kind'            => 'designer',
				'template_uid'    => self::UID,
				'version'         => 3,
			),
			$snapshot['template']
		);
		self::assertSame( '3', (string) $row['template_version'] );
		self::assertSame( 'Akademie Nord', $snapshot['issuer']['name'] );
		self::assertSame( 'Leitung der Akademie', $snapshot['issuer']['signature_label'] );
		self::assertSame( 'Fußzeile des Designs', $snapshot['texts']['footer'] );
		$file = (string) get_attached_file( $logo );
		self::assertSame(
			array(
				'alt'           => 'Logo der Akademie',
				'attachment_id' => $logo,
				'sha256'        => hash_file( 'sha256', $file ),
			),
			$snapshot['issuer']['logo']
		);
		self::assertSame( 'signature', $snapshot['assets'][0]['role'] );
		self::assertSame( $sign, $snapshot['assets'][0]['attachment_id'] );
		self::assertSame( hash_file( 'sha256', (string) get_attached_file( $sign ) ), $snapshot['assets'][0]['sha256'] );
		self::assertSame(
			array(
				array(
					'key'   => 'holder_name',
					'label' => 'Teilnehmende Person',
					'value' => 'Jana Design',
				),
				array(
					'key'   => 'certificate_number',
					'label' => 'Nummer',
					'value' => CertificateSnapshot::display_id( $uid ),
				),
				array(
					'key'   => 'issued_on',
					'label' => 'Datum',
					'value' => CertificateService::site_date( (string) $row['issued_at'] ),
				),
			),
			$snapshot['fields']
		);
		self::assertTrue( CertificateSnapshot::intact( (string) $row['snapshot'], (string) $row['snapshot_hash'] ) );

		// The logo file changes later: the snapshot keeps the frozen hash (a renderer can detect the change).
		file_put_contents( $file, 'changed image bytes' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		self::assertNotSame( hash_file( 'sha256', $file ), self::certificate_snapshot( $uid )['issuer']['logo']['sha256'] );
	}

	/**
	 * Old certificates keep their template version when the design changes;
	 * a correction keeps the template and number but re-resolves the printed
	 * fields; verification and revocation work as for base certificates.
	 */
	public function test_versions_correction_verification_and_revocation(): void {
		$this->answer = $this->template( 1 );
		$old          = $this->issue_for( $this->learner_with_completion( 'Karl Alt' )['progress'] )['certificate_uid'];
		$this->answer = $this->template( 2 );
		$new          = $this->issue_for( $this->learner_with_completion( 'Lena Neu' )['progress'] )['certificate_uid'];
		$before       = self::certificate_snapshot( $old );
		self::assertSame( 1, $before['template']['version'] );
		self::assertSame( 2, self::certificate_snapshot( $new )['template']['version'] );
		self::assertNotSame( $before['template']['definition_hash'], self::certificate_snapshot( $new )['template']['definition_hash'] );
		self::assertSame( '1', (string) self::certificate_row( $old )['template_version'] );

		$service = CertificateService::current();
		$manager = Actor::user( $this->manager );
		$calls   = count( $this->seen );
		$service->correct( $manager, $old, 'Name nach Heirat geändert', array( 'holder_name' => 'Karl Neu' ) );
		self::assertCount( $calls, $this->seen, 'a correction never asks the add-on again' );
		$after = self::certificate_snapshot( $old );
		self::assertSame( $before['template'], $after['template'] );
		self::assertSame( '1', (string) self::certificate_row( $old )['template_version'] );
		self::assertSame( $before['display_id'], $after['display_id'] );
		self::assertSame( 'Karl Neu', $after['fields'][0]['value'], 'printed field follows the corrected name' );
		self::assertSame( 'Karl Alt', $before['fields'][0]['value'] );

		$verify = $service->verify( CertificateService::token( $old, 2 ) );
		self::assertSame( 'valid', $verify['status'] );
		self::assertSame( 'Akademie Nord', $verify['issuer'] );
		self::assertSame( 'corrected', $service->verify( CertificateService::token( $old, 1 ) )['status'] );
		self::assertArrayNotHasKey( 'fields', $verify, 'public fields unchanged (R0-29 §2.5)' );

		self::assertTrue( $service->revoke( $manager, $new, 'invalid_assessment', 'Bewertung ungültig im Test' ) );
		self::assertSame( 'revoked', $service->verify( CertificateService::token( $new, 1 ) )['status'] );
		self::assertSame( 2, self::certificate_snapshot( $new )['template']['version'], 'revocation keeps the template' );
	}

	/**
	 * Invalid answers and a failing add-on fall back to the base template;
	 * issuance never fails because of the filter.
	 *
	 * @dataProvider invalid_answers
	 * @param string $variant Case.
	 */
	public function test_invalid_answers_fall_back_to_base( string $variant ): void {
		$template = $this->template( 1 );
		switch ( $variant ) {
			case 'unknown_field':
				$template['fields'][] = array(
					'key'   => 'user_email',
					'label' => 'Mail',
				);
				break;
			case 'wrong_hash':
				$template['definition_hash'] = 'sha256:' . str_repeat( '0', 64 );
				break;
			case 'kind_base':
				$template['kind'] = 'base';
				break;
			case 'bad_uid':
				$template['template_uid'] = 'not-a-uuid';
				break;
			case 'version_zero':
				$template['version'] = 0;
				break;
			case 'negative_logo':
				$template['logo_id'] = -1;
				break;
			case 'string':
				$template = 'designer';
				break;
			case 'too_many_fields':
				$template['fields'] = array_fill(
					0,
					CertificateTemplate::MAX_FIELDS + 1,
					array(
						'key'   => 'course_title',
						'label' => 'Kurs',
					)
				);
				break;
			case 'exception':
				$template = static function (): void {
					throw new \RuntimeException( 'designer broken' );
				};
				break;
		}
		$this->answer = $template;
		$issued       = $this->issue_for( $this->learner_with_completion()['progress'] );
		self::assertTrue( $issued['created'] );
		$snapshot = self::certificate_snapshot( $issued['certificate_uid'] );
		self::assertSame( 'base', $snapshot['template']['kind'], $variant );
		self::assertSame( array(), $snapshot['fields'] );
	}

	/**
	 * Cases.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function invalid_answers(): array {
		$out = array();
		foreach ( array( 'unknown_field', 'wrong_hash', 'kind_base', 'bad_uid', 'version_zero', 'negative_logo', 'string', 'too_many_fields', 'exception' ) as $case ) {
			$out[ $case ] = array( $case );
		}
		return $out;
	}

	/**
	 * Rendering: the add-on renderer for its kind, otherwise (add-on off or
	 * frozen) the base layout with the frozen fields and the hint.
	 */
	public function test_rendering_with_and_without_the_add_on(): void {
		$this->answer = $this->template( 1 );
		$uid          = $this->issue_for( $this->learner_with_completion( 'Mia Render' )['progress'] )['certificate_uid'];
		$page         = CertificatePages::certificate_page( Actor::user( $this->manager ), $uid );
		self::assertSame( 200, $page['status'] );
		self::assertStringContainsString( 'Shown in the standard layout.', $page['html'] );
		self::assertStringContainsString( 'Teilnehmende Person', $page['html'] );
		self::assertStringContainsString( 'Mia Render', $page['html'] );

		$renderer = static fn(): array => array( 'designer' => static fn( array $snapshot ): string => '<div class="designer">' . esc_html( (string) $snapshot['template']['template_uid'] ) . '</div>' );
		add_filter( 'course_captain_certificate_renderers', $renderer );
		$page     = CertificatePages::certificate_page( Actor::user( $this->manager ), $uid );
		remove_filter( 'course_captain_certificate_renderers', $renderer );
		self::assertStringContainsString( '<div class="designer">' . self::UID . '</div>', $page['html'] );
		self::assertStringNotContainsString( 'Shown in the standard layout.', $page['html'] );
	}
}
