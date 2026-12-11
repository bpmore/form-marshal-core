<?php
/**
 * One piece of evidence behind a finding.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

/**
 * A tag with a confidence and a machine-readable reason.
 *
 * Signals never carry prose or entry data. `evidence_ref` holds a lexicon
 * term, a field type, a pattern ID, a post ID, or a hit count; the report
 * turns these into sentences at render time using the live form.
 */
final class Signal {

	const KIND_IDENTIFIER = 'identifier';
	const KIND_HEALTH     = 'health';
	const KIND_INSTRUMENT = 'instrument';
	const KIND_EGRESS     = 'egress';
	const KIND_REVIEW     = 'review';

	/**
	 * Signal kind (one of the KIND_ constants).
	 *
	 * @var string
	 */
	public $kind;

	/**
	 * Tag, for example `email`, `health`, `instrument`, `egress_email`.
	 *
	 * @var string
	 */
	public $tag;

	/**
	 * Confidence from 0 to 1.
	 *
	 * @var float
	 */
	public $confidence;

	/**
	 * Evidence type, for example `field_type`, `label_term`, `page_term`.
	 *
	 * @var string
	 */
	public $evidence_type;

	/**
	 * Evidence reference (term, type, pattern ID, post ID, or count).
	 *
	 * @var string
	 */
	public $evidence_ref;

	/**
	 * Field ID, or 0 for form-level signals.
	 *
	 * @var int
	 */
	public $field_id;

	/**
	 * Constructor.
	 *
	 * @param string $kind          Kind.
	 * @param string $tag           Tag.
	 * @param float  $confidence    Confidence.
	 * @param string $evidence_type Evidence type.
	 * @param string $evidence_ref  Evidence reference.
	 * @param int    $field_id      Field ID or 0.
	 */
	public function __construct( string $kind, string $tag, float $confidence, string $evidence_type, string $evidence_ref = '', int $field_id = 0 ) {
		$this->kind          = $kind;
		$this->tag           = $tag;
		$this->confidence    = round( max( 0.0, min( 1.0, $confidence ) ), 2 );
		$this->evidence_type = $evidence_type;
		$this->evidence_ref  = $evidence_ref;
		$this->field_id      = $field_id;
	}

	/**
	 * Plain array form (the findings table row shape).
	 *
	 * @return array{kind: string, tag: string, confidence: float, evidence_type: string, evidence_ref: string, field_id: int}
	 */
	public function to_array(): array {
		return array(
			'kind'          => $this->kind,
			'tag'           => $this->tag,
			'confidence'    => $this->confidence,
			'evidence_type' => $this->evidence_type,
			'evidence_ref'  => $this->evidence_ref,
			'field_id'      => $this->field_id,
		);
	}

	/**
	 * The signals that best explain a verdict, strongest first.
	 *
	 * A PHI verdict leads with its strongest health (and instrument) signal, so
	 * a short list never explains a health form with identifiers alone.
	 *
	 * @param array<int|string, Signal> $signals Signals.
	 * @param int                       $limit   Maximum signals.
	 * @param string                    $verdict Finding class, for example `phi`.
	 * @return array<int, Signal>
	 */
	public static function strongest( array $signals, int $limit, string $verdict = '' ): array {
		$pool = array_values(
			array_filter(
				$signals,
				static function ( Signal $signal ) {
					return in_array( $signal->kind, array( self::KIND_IDENTIFIER, self::KIND_HEALTH, self::KIND_INSTRUMENT ), true ) && $signal->confidence >= 0.5;
				}
			)
		);
		usort(
			$pool,
			static function ( Signal $a, Signal $b ) {
				return $b->confidence <=> $a->confidence;
			}
		);
		$leads = array();
		if ( 'phi_instrument' === $verdict ) {
			$leads = array( self::KIND_INSTRUMENT, self::KIND_HEALTH, self::KIND_IDENTIFIER );
		} elseif ( 'phi' === $verdict ) {
			$leads = array( self::KIND_HEALTH, self::KIND_IDENTIFIER );
		}
		$picked = array();
		foreach ( $leads as $kind ) {
			foreach ( $pool as $index => $signal ) {
				if ( $kind === $signal->kind ) {
					$picked[] = $signal;
					unset( $pool[ $index ] );
					break;
				}
			}
		}
		return array_slice( array_merge( $picked, array_values( $pool ) ), 0, max( 0, $limit ) );
	}

	/**
	 * Rebuild from a stored row.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	public static function from_array( array $row ): self {
		return new self(
			(string) ( $row['kind'] ?? '' ),
			(string) ( $row['tag'] ?? '' ),
			(float) ( $row['confidence'] ?? 0 ),
			(string) ( $row['evidence_type'] ?? '' ),
			(string) ( $row['evidence_ref'] ?? '' ),
			(int) ( $row['field_id'] ?? 0 )
		);
	}
}
