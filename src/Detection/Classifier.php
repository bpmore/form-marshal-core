<?php
/**
 * Form classification.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

/**
 * Combines field, context, instrument, and sample signals into one Finding per form.
 *
 * The identifier score is the highest
 * identifier confidence; the health score is the highest of field health,
 * form context, page context, and sampled health. Then: phi_instrument when
 * the instrument score is 0.9 or more. The default rules classify a form as
 * phi when identifier is at least 0.6 and health at least 0.5, or when health
 * alone is at least 0.7. Other forms are pii when identifier is at least 0.6
 * and clear otherwise.
 */
final class Classifier {

	const CLEAR          = 'clear';
	const PII            = 'pii';
	const PHI            = 'phi';
	const PHI_INSTRUMENT = 'phi_instrument';

	/**
	 * Default thresholds.
	 */
	const DEFAULT_THRESHOLDS = array(
		'instrument'             => 0.9,
		'identifier'             => 0.6,
		'health_with_identifier' => 0.5,
		'health_alone'           => 0.7,
		'category'               => 0.6,
	);

	/**
	 * Sampled pattern to signal confidence.
	 */
	const SAMPLE_CONFIDENCE = array(
		'ssn'          => 0.95,
		'mrn'          => 0.95,
		'card'         => 0.9,
		'npi'          => 0.8,
		'insurance_id' => 0.8,
		'dob'          => 0.7,
		'email'        => 0.7,
		'phone'        => 0.7,
		'icd10'        => 0.85,
		'health_terms' => 0.6,
	);

	/**
	 * Entries that must contain health vocabulary before sampled free text counts as health context.
	 */
	const MIN_HEALTH_TERM_HITS = 2;

	/**
	 * Sampled pattern to tag.
	 */
	const SAMPLE_TAGS = array(
		'ssn'          => 'ssn',
		'mrn'          => 'mrn',
		'card'         => 'payment',
		'npi'          => 'license',
		'insurance_id' => 'health_plan',
		'dob'          => 'dates',
		'email'        => 'email',
		'phone'        => 'phone',
		'icd10'        => 'health',
		'health_terms' => 'health',
	);

	/**
	 * Field analyzer.
	 *
	 * @var FieldAnalyzer
	 */
	private $fields;

	/**
	 * Context analyzer.
	 *
	 * @var ContextAnalyzer
	 */
	private $context;

	/**
	 * Thresholds.
	 *
	 * @var array<string, float>
	 */
	private $thresholds;

	/** @var array<string, string> Optional severity assigned to each form class by a policy pack. */
	private $severityOverrides;

	/**
	 * Constructor.
	 *
	 * @param Lexicon              $lexicon    Lexicon.
	 * @param array<string, float> $thresholds Threshold overrides.
	 * @param array<int, string>   $mrn_masks  Site MRN input masks.
	 * @param array<string,string> $severityOverrides Severity by form class.
	 */
	public function __construct( Lexicon $lexicon, array $thresholds = array(), array $mrn_masks = array(), array $severityOverrides = array() ) {
		$this->fields     = new FieldAnalyzer( $lexicon, $mrn_masks );
		$this->context    = new ContextAnalyzer( $lexicon, $this->fields );
		$this->thresholds = array_map( 'floatval', array_merge( self::DEFAULT_THRESHOLDS, array_intersect_key( $thresholds, self::DEFAULT_THRESHOLDS ) ) );
		$this->severityOverrides = $severityOverrides;
	}

	/**
	 * Thresholds in use.
	 *
	 * @return array<string, float>
	 */
	public function thresholds(): array {
		return $this->thresholds;
	}

	/**
	 * Classify a form.
	 *
	 * @param array<string, mixed> $form    Form array with field descriptor arrays.
	 * @param FormContext|null     $context Scan context.
	 */
	public function classify( array $form, ?FormContext $context = null ): Finding {
		$context = $context ? $context : new FormContext();
		$fields  = array();
		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			$field = (array) $field;
			$id    = (int) ( $field['id'] ?? 0 );
			if ( $id > 0 ) {
				$fields[ $id ] = $field;
			}
		}

		// Pass 1: context-independent signals.
		$signals = array();
		foreach ( $fields as $field ) {
			$signals = array_merge( $signals, $this->fields->analyze( $field ) );
		}
		$signals = array_merge( $signals, $this->context->health( $form, $context ), $this->context->instrument( $form ) );
		$signals = array_merge( $signals, $this->sample_signals( $context, $fields ) );

		$health_score = self::max_confidence( $signals, Signal::KIND_HEALTH );
		$health_ctx   = $health_score >= $this->thresholds['health_with_identifier'];

		// Pass 2: signals that depend on health context.
		$signals = $this->contextual_signals( $signals, $fields, $health_ctx );
		$signals = array_merge( $signals, $this->instrument_rollup( $signals, $health_ctx ) );

		$health_score     = self::max_confidence( $signals, Signal::KIND_HEALTH );
		$identifier_score = self::max_confidence( $signals, Signal::KIND_IDENTIFIER );
		$instrument_score = self::max_confidence( $signals, Signal::KIND_INSTRUMENT );

		$class = self::CLEAR;
		if ( $instrument_score >= $this->thresholds['instrument'] ) {
			$class = self::PHI_INSTRUMENT;
		} elseif ( $identifier_score >= $this->thresholds['identifier'] && $health_score >= $this->thresholds['health_with_identifier'] ) {
			$class = self::PHI;
		} elseif ( $health_score >= $this->thresholds['health_alone'] ) {
			$class = self::PHI;
		} elseif ( $identifier_score >= $this->thresholds['identifier'] ) {
			$class = self::PII;
		}

		$categories = array();
		foreach ( $signals as $signal ) {
			if ( Signal::KIND_IDENTIFIER === $signal->kind && $signal->confidence >= $this->thresholds['category'] ) {
				$categories[ $signal->tag ] = true;
			}
		}
		$categories = array_keys( $categories );
		sort( $categories );

		$egress = $this->context->egress( $form, $context );
		if ( in_array( $class, array( self::PHI, self::PHI_INSTRUMENT ), true ) ) {
			foreach ( $egress as $signal ) {
				if ( 'egress_email' === $signal->tag && 'external_personal' === $signal->evidence_type ) {
					$egress[] = new Signal( Signal::KIND_REVIEW, 'personal_recipient_on_phi', 1.0, 'notification', $signal->evidence_ref );
				}
			}
		}
		$signals = array_merge( $signals, $egress );

		$has_narrative = false;
		foreach ( $signals as $signal ) {
			if ( 'free_text_disclosure' === $signal->tag ) {
				$has_narrative = true;
				break;
			}
		}

		$severity = $this->severityOverrides[ $class ] ?? $this->severity( $class, $health_ctx || self::PHI === $class, $categories, $has_narrative, $identifier_score );

		return new Finding(
			(int) ( $form['id'] ?? 0 ),
			$class,
			$severity,
			$identifier_score,
			$health_score,
			$instrument_score,
			$categories,
			$signals,
			self::form_hash( $form ),
			$context->sample ? $context->sample->size : 0
		);
	}

	/**
	 * Severity from the audit rubric.
	 *
	 * Critical: health context with two or more identifier categories, any
	 * SSN or MRN, or an instrument. High: health context with one identifier,
	 * a free-text disclosure invite, or only auto-captured identifiers.
	 * Moderate: identifiers without health context. Low: otherwise.
	 *
	 * @param string             $form_class       Class.
	 * @param bool               $health_ctx       Health context present.
	 * @param array<int, string> $categories       Identifier categories.
	 * @param bool               $has_narrative    Free-text disclosure invite present.
	 * @param float              $identifier_score Identifier score.
	 */
	private function severity( string $form_class, bool $health_ctx, array $categories, bool $has_narrative, float $identifier_score ): string {
		if ( self::PHI_INSTRUMENT === $form_class || array_intersect( array( 'ssn', 'mrn' ), $categories ) ) {
			return 'critical';
		}
		if ( $health_ctx && count( $categories ) >= 2 ) {
			return 'critical';
		}
		if ( $health_ctx && ( self::PHI === $form_class || $has_narrative || $categories ) ) {
			return 'high';
		}
		if ( $identifier_score >= $this->thresholds['identifier'] ) {
			return 'moderate';
		}
		return 'low';
	}

	/**
	 * Signals that depend on whether the form has health context.
	 *
	 * @param array<int, Signal>               $signals    Signals so far.
	 * @param array<int, array<string, mixed>> $fields     Fields by ID.
	 * @param bool                             $health_ctx Health context present.
	 * @return array<int, Signal>
	 */
	private function contextual_signals( array $signals, array $fields, bool $health_ctx ): array {
		$out          = array();
		$field_health = array();
		foreach ( $signals as $signal ) {
			if ( 'hidden_prepopulate' === $signal->evidence_type ) {
				// Can receive an MRN or account number from a query string on a clinical page.
				$out[] = new Signal( Signal::KIND_IDENTIFIER, 'other_unique', $health_ctx ? 0.6 : 0.4, 'hidden_prepopulate', $signal->evidence_ref, $signal->field_id );
				continue;
			}
			if ( Signal::KIND_HEALTH === $signal->kind && $signal->field_id > 0 && 'free_text' !== $signal->tag ) {
				$field_health[ $signal->field_id ] = max( $field_health[ $signal->field_id ] ?? 0.0, $signal->confidence );
			}
			$out[] = $signal;
		}

		foreach ( $fields as $id => $field ) {
			if ( $health_ctx && FieldAnalyzer::collects_data( $field ) && FieldAnalyzer::invites_narrative( $field ) ) {
				$out[] = new Signal( Signal::KIND_HEALTH, 'free_text_disclosure', 0.5, 'free_text_invite', FieldAnalyzer::effective_type( $field ), $id );
			}
			$logic = $field['conditionalLogic'] ?? null;
			if ( is_array( $logic ) && ! empty( $logic['rules'] ) ) {
				foreach ( (array) $logic['rules'] as $rule ) {
					$source = (int) ( ( (array) $rule )['fieldId'] ?? 0 );
					if ( isset( $field_health[ $source ] ) && $field_health[ $source ] >= 0.5 ) {
						$out[] = new Signal( Signal::KIND_HEALTH, 'health', $field_health[ $source ], 'conditional_inherit', (string) $source, $id );
					}
				}
			}
		}

		return $out;
	}

	/**
	 * Form-level instrument decision from item and scale matches.
	 *
	 * @param array<int, Signal> $signals    Signals.
	 * @param bool               $health_ctx Health context present.
	 * @return array<int, Signal>
	 */
	private function instrument_rollup( array $signals, bool $health_ctx ): array {
		$items  = array();
		$scales = array();
		foreach ( $signals as $signal ) {
			if ( 'instrument_item' === $signal->evidence_type ) {
				$items[ $signal->evidence_ref ] = true;
			} elseif ( 'instrument_scale' === $signal->evidence_type ) {
				$scales[ $signal->field_id ] = $signal->evidence_ref;
			}
		}
		$out = array();
		if ( count( $items ) >= 2 ) {
			$out[] = new Signal( Signal::KIND_INSTRUMENT, 'instrument', 0.95, 'instrument_items', (string) count( $items ) );
		}
		if ( $health_ctx && count( $scales ) >= 3 ) {
			$out[] = new Signal( Signal::KIND_INSTRUMENT, 'instrument', 0.9, 'instrument_scales', (string) count( $scales ) );
		}
		return $out;
	}

	/**
	 * Signals from an entry sample.
	 *
	 * @param FormContext                      $context Context.
	 * @param array<int, array<string, mixed>> $fields  Fields by ID.
	 * @return array<int, Signal>
	 */
	private function sample_signals( FormContext $context, array $fields ): array {
		if ( ! $context->sample || $context->sample->size < 1 ) {
			return array();
		}
		$out = array();
		foreach ( $context->sample->hits as $field_id => $patterns ) {
			foreach ( $patterns as $pattern => $hits ) {
				// A single free-text lexicon hit is too weak to escalate (a search keyword, a stray word).
				$minimum = 'health_terms' === $pattern ? self::MIN_HEALTH_TERM_HITS : 1;
				if ( $hits < $minimum || ! isset( self::SAMPLE_TAGS[ $pattern ] ) ) {
					continue;
				}
				$tag        = self::SAMPLE_TAGS[ $pattern ];
				$kind       = 'health' === $tag ? Signal::KIND_HEALTH : Signal::KIND_IDENTIFIER;
				$confidence = self::SAMPLE_CONFIDENCE[ $pattern ];
				// A past date typed into free text is usually an appointment or event date, not a birth date.
				$type = isset( $fields[ $field_id ] ) ? FieldAnalyzer::effective_type( $fields[ $field_id ] ) : '';
				if ( 'dob' === $pattern && in_array( $type, array( 'text', 'textarea' ), true ) ) {
					$confidence = 0.5;
				}
				$out[] = new Signal( $kind, $tag, $confidence, 'sample_pattern', $pattern . ':' . (int) $hits . '/' . $context->sample->size, (int) $field_id );
			}
		}
		return $out;
	}

	/**
	 * Highest confidence of a kind.
	 *
	 * @param array<int, Signal> $signals Signals.
	 * @param string             $kind    Kind.
	 */
	private static function max_confidence( array $signals, string $kind ): float {
		$max = 0.0;
		foreach ( $signals as $signal ) {
			if ( $kind === $signal->kind && $signal->confidence > $max ) {
				$max = $signal->confidence;
			}
		}
		return $max;
	}

	/**
	 * Fingerprint of what a form collects and where it sends it: title, description,
	 * fields, notifications, and confirmations. Dismissals and approved exceptions are
	 * tied to it, so any change to those parts ends them. Retention is left out because
	 * approval itself can change it (an exception checks retention separately).
	 *
	 * @param array<string, mixed> $form Form.
	 */
	public static function form_hash( array $form ): string {
		$shape = array(
			'title'         => $form['title'] ?? '',
			'description'   => $form['description'] ?? '',
			'fields'        => array_values( (array) ( $form['fields'] ?? array() ) ),
			'notifications' => $form['notifications'] ?? array(),
			'confirmations' => $form['confirmations'] ?? array(),
		);
		// Length-prefixed strings keep separators in field labels and settings unambiguous.
		return hash( 'sha256', serialize( self::hashable( $shape ) ) );
	}

	/**
	 * Whether a stored fingerprint still matches a form. A 32-character one is the
	 * older, weaker fingerprint (see legacy_form_hash); it is honored only for dismissals
	 * and exceptions saved by 0.6.4 or older, which all expire.
	 *
	 * @param string               $stored Stored fingerprint.
	 * @param array<string, mixed> $form   Form.
	 */
	public static function hash_matches( string $stored, array $form ): bool {
		$current = 32 === strlen( $stored ) ? self::legacy_form_hash( $form ) : self::form_hash( $form );
		return hash_equals( $stored, $current );
	}

	/**
	 * Values in a stable shape: maps sorted by key, lists kept in order, and scalars as
	 * strings, so the same saved form gives the same fingerprint whichever path read it.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function hashable( $value ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
				ksort( $value );
			}
			return array_map( array( self::class, 'hashable' ), $value );
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * The fingerprint used through 0.6.4. It joined free text with separators and missed
	 * notifications and confirmations. Kept only for hash_matches; remove once no
	 * dismissal or exception from 0.6.4 or older can still be active.
	 *
	 * @param array<string, mixed> $form Form.
	 */
	public static function legacy_form_hash( array $form ): string {
		$parts = array(
			(string) ( $form['title'] ?? '' ),
			(string) ( $form['description'] ?? '' ),
		);
		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			$field   = (array) $field;
			$parts[] = implode(
				'|',
				array(
					(string) ( $field['id'] ?? '' ),
					(string) ( $field['type'] ?? '' ),
					(string) ( $field['inputType'] ?? '' ),
					(string) ( $field['label'] ?? '' ),
					(string) ( $field['adminLabel'] ?? '' ),
					(string) ( $field['description'] ?? '' ),
					(string) ( $field['placeholder'] ?? '' ),
					(string) ( $field['inputMaskValue'] ?? '' ),
					! empty( $field['allowsPrepopulate'] ) ? '1' : '0',
					implode( ',', FieldAnalyzer::choice_texts( $field, false ) ),
				)
			);
		}
		return md5( implode( "\n", $parts ) );
	}
}
