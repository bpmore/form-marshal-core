<?php
/**
 * Scoring rules and examples from the specification.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Tests;

use Bpmore\FormMarshalCore\Detection\Classifier;
use Bpmore\FormMarshalCore\Detection\ContextAnalyzer;
use Bpmore\FormMarshalCore\Detection\FieldAnalyzer;
use Bpmore\FormMarshalCore\Detection\FormContext;
use Bpmore\FormMarshalCore\Detection\Lexicon;
use Bpmore\FormMarshalCore\Detection\SampleResult;
use Bpmore\FormMarshalCore\Detection\Signal;
use PHPUnit\Framework\TestCase;

final class ClassifierRulesTest extends TestCase {

	/**
	 * @param array<int, array<string, mixed>> $fields Fields.
	 * @param array<string, mixed>             $extra  Extra form keys.
	 * @return array<string, mixed>
	 */
	private function form( array $fields, array $extra = array() ): array {
		$id = 0;
		foreach ( $fields as &$field ) {
			$field['id'] = $field['id'] ?? ++$id;
		}
		unset( $field );
		return array_merge(
			array(
				'id'     => 1,
				'title'  => 'Contact us',
				'fields' => $fields,
			),
			$extra
		);
	}

	private function classifier(): Classifier {
		return new Classifier( Lexicon::default() );
	}

	public function test_single_email_on_general_page_is_pii(): void {
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'email',
						'label' => 'Email',
					),
				)
			)
		);
		$this->assertSame( 'pii', $finding->get_class() );
		$this->assertSame( 'moderate', $finding->get_severity() );
	}

	public function test_same_form_on_page_with_condition_term_is_phi(): void {
		$context = new FormContext(
			array(
				'pages'             => array(
					array(
						'post_id' => 10,
						'title'   => 'Contact',
						'terms'   => array(
							array(
								'taxonomy' => 'condition',
								'term_id'  => 5,
								'name'     => 'Breast cancer',
							),
						),
					),
				),
				'health_taxonomies' => array( 'condition' => 0.8 ),
			)
		);
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'email',
						'label' => 'Email',
					),
				)
			),
			$context
		);
		$this->assertSame( 'phi', $finding->get_class() );
		$types = array_map(
			static function ( Signal $s ) {
				return $s->evidence_type;
			},
			$finding->get_signals( Signal::KIND_HEALTH )
		);
		$this->assertContains( 'page_taxonomy', $types );
	}

	public function test_embedding_in_a_health_post_type_is_health_context(): void {
		$context = new FormContext(
			array(
				'pages'             => array(
					array(
						'post_id'   => 12,
						'post_type' => 'condition',
						'title'     => 'Knees',
					),
				),
				'health_post_types' => array( 'condition' => 0.8 ),
			)
		);
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'email',
						'label' => 'Email',
					),
				)
			),
			$context
		);
		$this->assertSame( 'phi', $finding->get_class() );
	}

	public function test_page_terms_without_a_configured_taxonomy_use_the_lexicon(): void {
		$context = new FormContext(
			array(
				'pages' => array(
					array(
						'post_id' => 10,
						'title'   => 'Visit us',
						'terms'   => array(
							array(
								'taxonomy' => 'category',
								'term_id'  => 3,
								'name'     => 'Diabetes treatment',
							),
						),
					),
				),
			)
		);
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'email',
						'label' => 'Email',
					),
				)
			),
			$context
		);
		$this->assertSame( 'phi', $finding->get_class() );
	}

	public function test_date_of_birth_and_describe_symptoms_is_phi_anywhere(): void {
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'text',
						'label' => 'Date of birth',
					),
					array(
						'type'  => 'textarea',
						'label' => 'Describe your symptoms',
					),
				)
			)
		);
		$this->assertSame( 'phi', $finding->get_class() );
		$this->assertSame( array( 'dates' ), $finding->get_categories() );
	}

	public function test_health_context_alone_is_phi(): void {
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'radio',
						'label' => 'Have you been diagnosed with a heart condition?',
					),
				)
			)
		);
		$this->assertSame( 'phi', $finding->get_class() );
		$this->assertSame( 0.0, $finding->get_identifier_score() );
		$this->assertSame( 'high', $finding->get_severity() );
	}

	public function test_instrument_without_identifiers_is_phi_instrument(): void {
		$scale   = array( 'Not at all', 'Several days', 'More than half the days', 'Nearly every day' );
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'    => 'radio',
						'label'   => 'Little interest or pleasure in doing things',
						'choices' => $scale,
					),
					array(
						'type'    => 'radio',
						'label'   => 'Feeling down, depressed, or hopeless',
						'choices' => $scale,
					),
				),
				array( 'title' => 'Check-in' )
			)
		);
		$this->assertSame( 'phi_instrument', $finding->get_class() );
		$this->assertSame( 'critical', $finding->get_severity() );
	}

	public function test_instrument_named_in_title(): void {
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'radio',
						'label' => 'Question 1',
					),
				),
				array( 'title' => 'PHQ-9 questionnaire' )
			)
		);
		$this->assertSame( 'phi_instrument', $finding->get_class() );
	}

	public function test_short_instrument_names_do_not_fire_from_descriptions(): void {
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'text',
						'label' => 'Company',
					),
				),
				array( 'description' => 'Pick up gear from the cage by the door.' )
			)
		);
		$this->assertSame( 'clear', $finding->get_class() );
	}

	public function test_ssn_mask_is_critical(): void {
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'           => 'text',
						'label'          => 'ID',
						'inputMask'      => true,
						'inputMaskValue' => '999-99-9999',
					),
				)
			)
		);
		$this->assertSame( array( 'ssn' => 0.95 ), $finding->get_field_identifier_tags( 1 ) );
		$this->assertSame( 'pii', $finding->get_class() );
		$this->assertSame( 'critical', $finding->get_severity() );
	}

	public function test_terms_and_conditions_is_not_health(): void {
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'email',
						'label' => 'Email',
					),
					array(
						'type'  => 'consent',
						'label' => 'I accept the terms and conditions',
					),
				)
			)
		);
		$this->assertSame( 'pii', $finding->get_class() );
	}

	public function test_non_person_names_are_not_name_identifiers(): void {
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'text',
						'label' => 'Event name',
					),
				)
			)
		);
		$this->assertSame( array(), $finding->get_field_identifier_tags( 1 ) );
	}

	public function test_email_address_label_keeps_weightless_geographic_tag(): void {
		$finding = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'type'  => 'text',
						'label' => 'Email address',
					),
				)
			)
		);
		$tags    = $finding->get_field_identifier_tags( 1 );
		$this->assertSame( 0.3, $tags['geographic'] );
		$this->assertSame( array( 'email' ), $finding->get_categories() );
	}

	public function test_hidden_prepopulate_weighs_more_on_health_forms(): void {
		$hidden = array(
			'type'              => 'hidden',
			'label'             => 'ref',
			'allowsPrepopulate' => true,
		);
		$plain  = $this->classifier()->classify( $this->form( array( $hidden ) ) );
		$health = $this->classifier()->classify( $this->form( array( $hidden ), array( 'title' => 'Patient intake' ) ) );
		$this->assertSame( array( 'other_unique' => 0.4 ), $plain->get_field_identifier_tags( 1 ) );
		$this->assertSame( 'clear', $plain->get_class() );
		$this->assertSame( array( 'other_unique' => 0.6 ), $health->get_field_identifier_tags( 1 ) );
	}

	public function test_allowlisted_label_gets_no_identifier_tags(): void {
		$lexicon = Lexicon::from_policy( array( 'allowlist' => array( 'Newsletter email' ) ) );
		$finding = ( new Classifier( $lexicon ) )->classify(
			$this->form(
				array(
					array(
						'type'  => 'email',
						'label' => 'Newsletter email',
					),
				)
			)
		);
		$this->assertSame( 'clear', $finding->get_class() );
	}

	public function test_policy_lexicon_additions_and_removals(): void {
		$lexicon    = Lexicon::from_policy(
			array(
				'health' => array( 'wellness portal' ),
				'remove' => array( 'appointment' ),
			)
		);
		$classifier = new Classifier( $lexicon );
		$this->assertSame(
			'phi',
			$classifier->classify(
				$this->form(
					array(
						array(
							'type'  => 'email',
							'label' => 'Email',
						),
					),
					array( 'title' => 'Wellness portal help' )
				)
			)->get_class()
		);
		$this->assertSame(
			'pii',
			$classifier->classify(
				$this->form(
					array(
						array(
							'type'  => 'email',
							'label' => 'Email',
						),
					),
					array( 'title' => 'Appointment' )
				)
			)->get_class()
		);
	}

	public function test_thresholds_are_configurable(): void {
		$classifier = new Classifier( Lexicon::default(), array( 'identifier' => 0.95 ) );
		$this->assertSame(
			'clear',
			$classifier->classify(
				$this->form(
					array(
						array(
							'type'  => 'email',
							'label' => 'Email',
						),
					)
				)
			)->get_class()
		);
		$this->assertSame( 0.95, $classifier->thresholds()['identifier'] );
	}

	public function test_sampled_ssn_escalates_and_single_health_hit_does_not(): void {
		$form    = $this->form(
			array(
				array(
					'type'  => 'textarea',
					'label' => 'Message',
				),
			)
		);
		$context = ( new FormContext() )->with_sample(
			new SampleResult(
				50,
				array(
					1 => array(
						'ssn'          => 1,
						'health_terms' => 1,
					),
				)
			)
		);
		$finding = $this->classifier()->classify( $form, $context );
		$this->assertSame( 'pii', $finding->get_class() );
		$this->assertSame( 'critical', $finding->get_severity() );

		$context = ( new FormContext() )->with_sample( new SampleResult( 50, array( 1 => array( 'health_terms' => 5 ) ) ) );
		$this->assertSame( 0.6, $this->classifier()->classify( $form, $context )->get_health_score() );
	}

	public function test_sampled_past_date_in_free_text_is_not_a_category(): void {
		$form    = $this->form(
			array(
				array(
					'type'  => 'textarea',
					'label' => 'Comments',
				),
				array(
					'type'  => 'hidden',
					'label' => 'Stamp',
				),
			)
		);
		$context = ( new FormContext() )->with_sample(
			new SampleResult(
				20,
				array(
					1 => array( 'dob' => 4 ),
					2 => array( 'dob' => 20 ),
				)
			)
		);
		$finding = $this->classifier()->classify( $form, $context );
		$this->assertSame( array( 'dates' => 0.5 ), $finding->get_field_identifier_tags( 1 ) );
		$this->assertSame( array( 'dates' => 0.7 ), $finding->get_field_identifier_tags( 2 ) );
	}

	public function test_conditional_field_inherits_health(): void {
		$finding   = $this->classifier()->classify(
			$this->form(
				array(
					array(
						'id'    => 1,
						'type'  => 'radio',
						'label' => 'Are you a current patient?',
					),
					array(
						'id'               => 2,
						'type'             => 'text',
						'label'            => 'More',
						'conditionalLogic' => array( 'rules' => array( array( 'fieldId' => 1 ) ) ),
					),
				)
			)
		);
		$inherited = array_filter(
			$finding->get_signals( Signal::KIND_HEALTH ),
			static function ( Signal $s ) {
				return 'conditional_inherit' === $s->evidence_type && 2 === $s->field_id;
			}
		);
		$this->assertCount( 1, $inherited );
	}

	public function test_recipient_classes(): void {
		$lexicon  = Lexicon::default();
		$analyzer = new ContextAnalyzer( $lexicon, new FieldAnalyzer( $lexicon ) );
		$context  = new FormContext(
			array(
				'internal_domains' => array( 'example.org' ),
				'admin_email'      => 'admin@example.org',
			)
		);
		$this->assertSame( 'internal_known', $analyzer->recipient_class( 'a@example.org', $context ) );
		$this->assertSame( 'internal_known', $analyzer->recipient_class( 'a@mail.example.org', $context ) );
		$this->assertSame( 'external_other', $analyzer->recipient_class( 'a@example.net', $context ) );
		$this->assertSame( 'external_personal', $analyzer->recipient_class( 'someone@gmail.com', $context ) );
		$this->assertSame( 'dynamic', $analyzer->recipient_class( '{Email:3}', $context ) );
		$this->assertSame( 'internal_known', $analyzer->recipient_class( '{admin_email}', $context ) );
		$this->assertSame( 'invalid', $analyzer->recipient_class( 'not-an-address', $context ) );
		$this->assertSame(
			'external_personal',
			$analyzer->notification_recipient_class(
				array(
					'toType' => 'email',
					'to'     => 'a@example.org, b@gmail.com',
				),
				$context
			)
		);
	}

	public function test_personal_recipient_on_phi_form_is_its_own_finding(): void {
		$form    = $this->form(
			array(
				array(
					'type'  => 'textarea',
					'label' => 'Describe your symptoms',
				),
			),
			array(
				'notifications' => array(
					'n1' => array(
						'id'      => 'n1',
						'toType'  => 'email',
						'to'      => 'someone@gmail.com',
						'message' => '{all_fields}',
					),
				),
			)
		);
		$finding = $this->classifier()->classify( $form );
		$tags    = array_map(
			static function ( Signal $s ) {
				return $s->tag;
			},
			$finding->get_signals( Signal::KIND_REVIEW )
		);
		$this->assertContains( 'personal_recipient_on_phi', $tags );
		$this->assertTrue( ContextAnalyzer::carries_entry_data( 'Hi {Name:1.3}' ) );
		$this->assertFalse( ContextAnalyzer::carries_entry_data( 'Thanks {form_title}' ) );
	}

	public function test_form_hash_changes_when_a_label_changes(): void {
		$a = $this->form(
			array(
				array(
					'type'  => 'text',
					'label' => 'One',
				),
			)
		);
		$b = $this->form(
			array(
				array(
					'type'  => 'text',
					'label' => 'Two',
				),
			)
		);
		$this->assertNotSame( Classifier::form_hash( $a ), Classifier::form_hash( $b ) );
		$this->assertSame( Classifier::form_hash( $a ), Classifier::form_hash( $a ) );
	}

	/**
	 * A form with one HTML field, a notification, and a redirect confirmation.
	 */
	private function routed_form(): array {
		return $this->form(
			array(
				array(
					'type'    => 'html',
					'label'   => '',
					'content' => '<p>Questions about your visit</p>',
				),
				array(
					'type'             => 'text',
					'label'            => 'Name',
					'conditionalLogic' => array(
						'actionType' => 'show',
						'logicType'  => 'all',
						'rules'      => array(),
					),
				),
			),
			array(
				'notifications' => array(
					'n1' => array(
						'id'       => 'n1',
						'isActive' => true,
						'to'       => 'team@example.org',
						'message'  => 'New message',
					),
				),
				'confirmations' => array(
					'c1' => array(
						'id'          => 'c1',
						'type'        => 'redirect',
						'url'         => 'https://example.org/thanks',
						'queryString' => '',
					),
				),
				'personalData'  => array( 'retention' => array( 'policy' => 'retain' ) ),
			)
		);
	}

	public function test_form_hash_covers_what_the_form_sends_and_shows(): void {
		$form  = $this->routed_form();
		$hash  = Classifier::form_hash( $form );
		$edits = array(
			'notification recipient' => array( 'notifications', 'n1', 'to', 'someone@gmail.com' ),
			'notification body'      => array( 'notifications', 'n1', 'message', '{all_fields}' ),
			'notification bcc'       => array( 'notifications', 'n1', 'bcc', 'someone@gmail.com' ),
			'confirmation query'     => array( 'confirmations', 'c1', 'queryString', 'ssn={SSN:3}' ),
			'HTML content'           => array( 'fields', 0, 'content', '<p>Tell us your diagnosis</p>' ),
			'conditional logic'      => array( 'fields', 1, 'conditionalLogic', null ),
		);
		foreach ( $edits as $name => list( $part, $key, $property, $value ) ) {
			$changed                               = $form;
			$changed[ $part ][ $key ][ $property ] = $value;
			$this->assertNotSame( $hash, Classifier::form_hash( $changed ), $name . ' must change the hash.' );
			$this->assertFalse( Classifier::hash_matches( $hash, $changed ), $name );
		}

		// Retention is checked separately, because approving an exception can set it.
		$retained                                        = $form;
		$retained['personalData']['retention']['policy'] = 'delete';
		$this->assertSame( $hash, Classifier::form_hash( $retained ) );
		$this->assertSame( 64, strlen( $hash ) );
	}

	public function test_form_hash_ignores_key_order_and_scalar_types(): void {
		$form                                      = $this->routed_form();
		$reread                                    = $form;
		$reread['notifications']['n1']             = array_reverse( $form['notifications']['n1'], true );
		$reread['notifications']['n1']['isActive'] = '1';
		$reread['fields'][1]['id']                 = '2';
		$this->assertSame( Classifier::form_hash( $form ), Classifier::form_hash( $reread ) );
	}

	public function test_form_hash_has_no_collisions_from_separators(): void {
		// The old fingerprint joined fields with "|" and newlines, so text that looks like a
		// field could later become one without changing it.
		$planted = $this->form(
			array(
				array(
					'id'          => 5,
					'type'        => 'textarea',
					'label'       => 'L',
					'description' => "Please describe|||0|\n9|text||Social Security Number||",
				),
			)
		);
		$split   = $this->form(
			array(
				array(
					'id'          => 5,
					'type'        => 'textarea',
					'label'       => 'L',
					'description' => 'Please describe',
				),
				array(
					'id'    => 9,
					'type'  => 'text',
					'label' => 'Social Security Number',
				),
			)
		);
		$this->assertSame( Classifier::legacy_form_hash( $planted ), Classifier::legacy_form_hash( $split ), 'The two forms collide under the old fingerprint.' );
		$this->assertNotSame( Classifier::form_hash( $planted ), Classifier::form_hash( $split ) );
	}

	public function test_an_old_fingerprint_matches_only_the_same_form(): void {
		$form             = $this->routed_form();
		$changed          = $form;
		$changed['title'] = 'Patient intake';
		$this->assertTrue( Classifier::hash_matches( Classifier::legacy_form_hash( $form ), $form ) );
		$this->assertFalse( Classifier::hash_matches( Classifier::legacy_form_hash( $form ), $changed ) );
		$this->assertTrue( Classifier::hash_matches( Classifier::form_hash( $form ), $form ) );
		$this->assertFalse( Classifier::hash_matches( '', $form ) );
	}
}
