<?php
/**
 * Per-field signal extraction.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

/**
 * Reads one field (type, mask, label, admin label, description, placeholder,
 * choices) and returns identifier, health, and instrument signals.
 *
 * Each field is a descriptor array supplied by the platform adapter.
 */
final class FieldAnalyzer {

	/**
	 * Field types that never collect data.
	 */
	const SKIP_TYPES = array( 'html', 'section', 'page', 'captcha' );

	/**
	 * Field type to identifier tag and confidence.
	 */
	const TYPE_TAGS = array(
		'name'       => array( 'name', 0.9 ),
		'email'      => array( 'email', 0.9 ),
		'phone'      => array( 'phone', 0.9 ),
		'address'    => array( 'geographic', 0.9 ),
		'date'       => array( 'dates', 0.5 ),
		'fileupload' => array( 'file_upload', 0.6 ),
		'post_image' => array( 'photo', 0.9 ),
		'creditcard' => array( 'payment', 0.9 ),
		'signature'  => array( 'signature', 0.9 ),
		'website'    => array( 'url', 0.6 ),
		'password'   => array( 'credentials', 0.9 ),
		'username'   => array( 'credentials', 0.9 ),
	);

	/**
	 * Types whose inputType carries the real input (quiz, survey, poll, post custom field).
	 */
	const WRAPPER_TYPES = array( 'quiz', 'survey', 'poll', 'post_custom_field', 'post_tags', 'post_category', 'product', 'option', 'shipping' );

	/**
	 * Words in a label that invite narrative answers.
	 */
	const NARRATIVE_WORDS = array( 'describe', 'description', 'question', 'questions', 'problem', 'tell us', 'comment', 'comments', 'message', 'explain', 'details', 'concern', 'concerns', 'reason', 'anything else', 'history', 'how we can' );

	/**
	 * Weight applied to health terms found in descriptions and placeholders:
	 * they often hold examples ("e.g. main hospital lobby") rather than the question.
	 */
	const HEALTH_HELP_TEXT_FACTOR = 0.6;

	/**
	 * Weight applied to identifier terms found in descriptions and placeholders.
	 */
	const IDENTIFIER_HELP_TEXT_FACTOR = 0.75;

	/**
	 * Cap for health signals from choice text.
	 */
	const CHOICE_HEALTH_CAP = 0.7;

	/**
	 * Lexicon.
	 *
	 * @var Lexicon
	 */
	private $lexicon;

	/**
	 * Input masks that indicate an MRN.
	 *
	 * @var array<int, string>
	 */
	private $mrn_masks;

	/**
	 * Constructor.
	 *
	 * @param Lexicon            $lexicon   Lexicon.
	 * @param array<int, string> $mrn_masks Site MRN input masks.
	 */
	public function __construct( Lexicon $lexicon, array $mrn_masks = array() ) {
		$this->lexicon   = $lexicon;
		$this->mrn_masks = $mrn_masks;
	}

	/**
	 * Effective input type of a field.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	public static function effective_type( array $field ): string {
		$type  = strtolower( (string) ( $field['type'] ?? '' ) );
		$input = strtolower( (string) ( $field['inputType'] ?? '' ) );
		if ( '' !== $input && in_array( $type, self::WRAPPER_TYPES, true ) ) {
			return $input;
		}
		return $type;
	}

	/**
	 * Whether the field collects data at all.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	public static function collects_data( array $field ): bool {
		$type = self::effective_type( $field );
		return ! in_array( $type, self::SKIP_TYPES, true ) && false === strpos( $type, 'captcha' );
	}

	/**
	 * Context-independent signals for one field.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array<int, Signal>
	 */
	public function analyze( array $field ): array {
		if ( ! self::collects_data( $field ) ) {
			return array();
		}

		$id      = (int) ( $field['id'] ?? 0 );
		$type    = self::effective_type( $field );
		$signals = array();

		$label       = Text::normalize( $field['label'] ?? '' );
		$admin_label = Text::normalize( $field['adminLabel'] ?? '' );
		$help        = array(
			'description_term' => Text::normalize( $field['description'] ?? '' ),
			'placeholder_term' => Text::normalize( $field['placeholder'] ?? '' ),
		);
		$choices     = self::choice_texts( $field );

		$allowlisted = $this->lexicon->is_allowlisted_label( (string) ( $field['label'] ?? '' ) );

		if ( ! $allowlisted ) {
			// Field type.
			if ( isset( self::TYPE_TAGS[ $type ] ) ) {
				list( $tag, $confidence ) = self::TYPE_TAGS[ $type ];
				$signals[]                = new Signal( Signal::KIND_IDENTIFIER, $tag, $confidence, 'field_type', $type, $id );
			}

			// Input mask.
			$mask = self::mask( $field );
			if ( '' !== $mask ) {
				$mask_tag = $this->mask_tag( $mask );
				if ( $mask_tag ) {
					$signals[] = new Signal( Signal::KIND_IDENTIFIER, $mask_tag, 0.95, 'input_mask', $mask_tag, $id );
				}
			}

			// Lexicon terms in label, admin label, description, placeholder.
			$signals = array_merge( $signals, $this->identifier_terms( $label, 'label_term', 1.0, $id, $type ) );
			$signals = array_merge( $signals, $this->identifier_terms( $admin_label, 'admin_label_term', 1.0, $id, $type ) );
			foreach ( $help as $evidence_type => $text ) {
				$signals = array_merge( $signals, $this->identifier_terms( $text, $evidence_type, self::IDENTIFIER_HELP_TEXT_FACTOR, $id, $type ) );
			}

			// A question about a patient, physician, or provider is about an identifiable person.
			foreach ( array(
				'label_term'       => $label,
				'description_term' => $help['description_term'],
			) as $source => $text ) {
				foreach ( $this->lexicon->person_roles() as $role ) {
					if ( Text::contains_term( $text, $role ) ) {
						$signals[] = new Signal( Signal::KIND_IDENTIFIER, 'name', 0.5, 'person_reference', $role . '@' . $source, $id );
						break 2;
					}
				}
			}

			// A named person in choices or help text ("Dr. Rivera", "Dr. [Provider]").
			$raw_texts = array_merge(
				array( (string) ( $field['description'] ?? '' ), (string) ( $field['placeholder'] ?? '' ) ),
				self::choice_texts( $field, false )
			);
			foreach ( $raw_texts as $raw ) {
				if ( preg_match( '/\b(?:Dr|Mr|Mrs|Ms|Mx)\.?\s+(?:\[|[A-Z][a-z])/', $raw ) ) {
					$signals[] = new Signal( Signal::KIND_IDENTIFIER, 'name', 0.6, 'person_named', 'honorific', $id );
					break;
				}
			}

			// Hidden field that can be filled from the query string. Weight is set by the classifier.
			if ( 'hidden' === $type && ! empty( $field['allowsPrepopulate'] ) ) {
				$signals[] = new Signal( Signal::KIND_REVIEW, 'other_unique', 0.6, 'hidden_prepopulate', 'allowsPrepopulate', $id );
			}
		} else {
			$signals[] = new Signal( Signal::KIND_REVIEW, 'allowlisted', 1.0, 'allowlisted', 'label', $id );
		}//end if

		// Health terms.
		$signals = array_merge( $signals, $this->health_terms( $label, 'label_term', 1.0, $id ) );
		$signals = array_merge( $signals, $this->health_terms( $admin_label, 'admin_label_term', 1.0, $id ) );
		foreach ( $help as $evidence_type => $text ) {
			$signals = array_merge( $signals, $this->health_terms( $text, $evidence_type, self::HEALTH_HELP_TEXT_FACTOR, $id ) );
		}
		foreach ( $choices as $choice ) {
			foreach ( $this->health_terms( $choice, 'choice_term', 1.0, $id ) as $signal ) {
				$signal->confidence = min( $signal->confidence, self::CHOICE_HEALTH_CAP );
				$signals[]          = $signal;
			}
		}

		// Free text.
		if ( 'textarea' === $type ) {
			$signals[] = new Signal( Signal::KIND_HEALTH, 'free_text', 0.4, 'textarea', 'textarea', $id );
		}

		// Instrument items and response scales.
		$squashed = Text::squash( $field['label'] ?? '' );
		foreach ( $this->lexicon->instrument_items() as $item ) {
			if ( '' !== $item && false !== strpos( $squashed, $item ) ) {
				$signals[] = new Signal( Signal::KIND_INSTRUMENT, 'instrument', 0.7, 'instrument_item', $item, $id );
				break;
			}
		}
		$scale = $this->matching_scale( $field );
		if ( '' !== $scale ) {
			$signals[] = new Signal( Signal::KIND_INSTRUMENT, 'instrument', 0.6, 'instrument_scale', $scale, $id );
		}

		return self::dedupe( $signals );
	}

	/**
	 * Whether the label invites a narrative answer.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	public static function invites_narrative( array $field ): bool {
		$type = self::effective_type( $field );
		if ( ! in_array( $type, array( 'text', 'textarea' ), true ) ) {
			return false;
		}
		if ( 'textarea' === $type ) {
			return true;
		}
		$text = Text::normalize( ( $field['label'] ?? '' ) . ' ' . ( $field['description'] ?? '' ) );
		foreach ( self::NARRATIVE_WORDS as $word ) {
			if ( Text::contains_term( $text, $word ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalized choice texts.
	 *
	 * @param array<string, mixed> $field     Field.
	 * @param bool                 $normalize Normalize the text.
	 * @return array<int, string>
	 */
	public static function choice_texts( array $field, bool $normalize = true ): array {
		$out = array();
		foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
			$text  = is_array( $choice ) ? (string) ( $choice['text'] ?? '' ) : (string) $choice;
			$out[] = $normalize ? Text::normalize( $text ) : $text;
		}
		return $out;
	}

	/**
	 * The field's input mask, if any.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	private static function mask( array $field ): string {
		if ( empty( $field['inputMask'] ) ) {
			return '';
		}
		return (string) ( $field['inputMaskValue'] ?? '' );
	}

	/**
	 * Identifier tag implied by an input mask.
	 *
	 * @param string $mask Mask.
	 */
	private function mask_tag( string $mask ): string {
		if ( in_array( $mask, $this->mrn_masks, true ) ) {
			return 'mrn';
		}
		$shape = (string) preg_replace( '/[9a*]/i', '9', $mask );
		if ( '999-99-9999' === $shape ) {
			return 'ssn';
		}
		if ( in_array( $shape, array( '(999) 999-9999', '999-999-9999', '999.999.9999', '+9 (999) 999-9999' ), true ) ) {
			return 'phone';
		}
		return '';
	}

	/**
	 * Identifier signals from lexicon terms in one text.
	 *
	 * @param string $text          Normalized text.
	 * @param string $evidence_type Evidence type.
	 * @param float  $factor        Confidence factor.
	 * @param int    $field_id      Field ID.
	 * @param string $type          Effective field type.
	 * @return array<int, Signal>
	 */
	private function identifier_terms( string $text, string $evidence_type, float $factor, int $field_id, string $type ): array {
		if ( '' === $text ) {
			return array();
		}
		$without_names = $this->strip_phrases( $text, $this->lexicon->exclusions( 'name' ) );
		$without_other = str_replace( array( 'ip address', 'web address' ), ' ', $text );
		$mentions_mail = 'email' === $type || Text::contains_term( $text, 'email' ) || Text::contains_term( $text, 'e-mail' );
		$is_help_text  = in_array( $evidence_type, array( 'description_term', 'placeholder_term' ), true );
		$is_upload     = in_array( $type, array( 'fileupload', 'post_image' ), true );

		$signals = array();
		foreach ( $this->lexicon->identifier_terms() as $row ) {
			$tag  = (string) $row['tag'];
			$term = (string) $row['term'];
			// Help text often mentions credentials it does not collect ("we will send you the password").
			if ( 'credentials' === $tag && $is_help_text ) {
				continue;
			}
			// "Pictures" in a question is not a photo; only upload fields collect photos.
			if ( 'photo' === $tag && ! $is_upload ) {
				continue;
			}
			$haystack = 'name' === $tag ? $without_names : ( 'geographic' === $tag ? $without_other : $text );
			$haystack = 'name' === $tag ? $without_names : ( 'geographic' === $tag ? $without_other : $text );
			if ( ! Text::contains_term( $haystack, $term, ! empty( $row['stem'] ) ) ) {
				continue;
			}
			$confidence = (float) $row['weight'] * $factor;
			$evidence   = $evidence_type;
			// "Email address" is not a place. Keep the tag for review but let it carry no weight.
			if ( 'geographic' === $tag && 'address' === $term && $mentions_mail ) {
				$confidence = 0.3;
				$evidence   = 'ambiguous_term';
			}
			$signals[] = new Signal( Signal::KIND_IDENTIFIER, $tag, $confidence, $evidence, $term, $field_id );
		}//end foreach
		return $signals;
	}

	/**
	 * Health signals from lexicon terms in one text.
	 *
	 * @param string $text          Normalized text.
	 * @param string $evidence_type Evidence type.
	 * @param float  $factor        Confidence factor.
	 * @param int    $field_id      Field ID.
	 * @return array<int, Signal>
	 */
	public function health_terms( string $text, string $evidence_type, float $factor, int $field_id ): array {
		if ( '' === $text ) {
			return array();
		}
		$text    = $this->strip_phrases( $text, $this->lexicon->exclusions( 'health' ) );
		$signals = array();
		foreach ( $this->lexicon->health_terms() as $row ) {
			if ( Text::contains_term( $text, (string) $row['term'], ! empty( $row['stem'] ) ) ) {
				$signals[] = new Signal( Signal::KIND_HEALTH, 'health', (float) $row['weight'] * $factor, $evidence_type, (string) $row['term'], $field_id );
			}
		}
		return $signals;
	}

	/**
	 * Response scale the field's choices match, if any.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	private function matching_scale( array $field ): string {
		$choices = array_map( array( Text::class, 'squash' ), self::choice_texts( $field ) );
		if ( count( $choices ) < 3 ) {
			return '';
		}
		foreach ( $this->lexicon->instrument_scales() as $key => $scale ) {
			$needed = min( count( $scale ), 3 );
			if ( count( array_intersect( $scale, $choices ) ) >= $needed ) {
				return (string) $key;
			}
		}
		return '';
	}

	/**
	 * Remove phrases from a text.
	 *
	 * @param string             $text    Normalized text.
	 * @param array<int, string> $phrases Phrases.
	 */
	private function strip_phrases( string $text, array $phrases ): string {
		foreach ( $phrases as $phrase ) {
			$text = str_replace( Text::normalize( $phrase ), ' ', $text );
		}
		return $text;
	}

	/**
	 * Keep the strongest signal per kind, tag, evidence type, and reference.
	 * Identifier signals collapse further to one per tag and evidence type, so
	 * "email" and "e-mail" in one label count once.
	 *
	 * @param array<int, Signal> $signals Signals.
	 * @return array<int, Signal>
	 */
	private static function dedupe( array $signals ): array {
		$out = array();
		foreach ( $signals as $signal ) {
			$ref = Signal::KIND_IDENTIFIER === $signal->kind ? '' : $signal->evidence_ref;
			$key = $signal->kind . '|' . $signal->tag . '|' . $signal->evidence_type . '|' . $ref;
			if ( ! isset( $out[ $key ] ) || $out[ $key ]->confidence < $signal->confidence ) {
				$out[ $key ] = $signal;
			}
		}
		return array_values( $out );
	}
}
