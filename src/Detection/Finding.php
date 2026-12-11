<?php
/**
 * Classification result for one form.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

/**
 * Immutable result: class, severity, scores, and the signals behind them.
 */
final class Finding {

	/**
	 * Form ID.
	 *
	 * @var int
	 */
	private $form_id;

	/**
	 * Class (clear, pii, phi, phi_instrument).
	 *
	 * @var string
	 */
	private $class;

	/**
	 * Severity (critical, high, moderate, low).
	 *
	 * @var string
	 */
	private $severity;

	/**
	 * Identifier score.
	 *
	 * @var float
	 */
	private $identifier_score;

	/**
	 * Health score.
	 *
	 * @var float
	 */
	private $health_score;

	/**
	 * Instrument score.
	 *
	 * @var float
	 */
	private $instrument_score;

	/**
	 * Identifier categories at or above the category threshold.
	 *
	 * @var array<int, string>
	 */
	private $categories;

	/**
	 * Signals.
	 *
	 * @var array<int, Signal>
	 */
	private $signals;

	/**
	 * Form hash.
	 *
	 * @var string
	 */
	private $hash;

	/**
	 * Entries sampled.
	 *
	 * @var int
	 */
	private $sample_size;

	/**
	 * Constructor.
	 *
	 * @param int                $form_id          Form ID.
	 * @param string             $form_class       Class.
	 * @param string             $severity         Severity.
	 * @param float              $identifier_score Identifier score.
	 * @param float              $health_score     Health score.
	 * @param float              $instrument_score Instrument score.
	 * @param array<int, string> $categories       Identifier categories.
	 * @param array<int, Signal> $signals          Signals.
	 * @param string             $hash             Form hash.
	 * @param int                $sample_size      Entries sampled.
	 */
	public function __construct( int $form_id, string $form_class, string $severity, float $identifier_score, float $health_score, float $instrument_score, array $categories, array $signals, string $hash, int $sample_size = 0 ) {
		$this->form_id          = $form_id;
		$this->class            = $form_class;
		$this->severity         = $severity;
		$this->identifier_score = round( $identifier_score, 2 );
		$this->health_score     = round( $health_score, 2 );
		$this->instrument_score = round( $instrument_score, 2 );
		$this->categories       = $categories;
		$this->signals          = $signals;
		$this->hash             = $hash;
		$this->sample_size      = $sample_size;
	}

	/**
	 * Form ID.
	 */
	public function get_form_id(): int {
		return $this->form_id;
	}

	/**
	 * Class.
	 */
	public function get_class(): string {
		return $this->class;
	}

	/**
	 * Severity.
	 */
	public function get_severity(): string {
		return $this->severity;
	}

	/**
	 * Identifier score.
	 */
	public function get_identifier_score(): float {
		return $this->identifier_score;
	}

	/**
	 * Health score.
	 */
	public function get_health_score(): float {
		return $this->health_score;
	}

	/**
	 * Instrument score.
	 */
	public function get_instrument_score(): float {
		return $this->instrument_score;
	}

	/**
	 * Identifier categories.
	 *
	 * @return array<int, string>
	 */
	public function get_categories(): array {
		return $this->categories;
	}

	/**
	 * Form hash.
	 */
	public function get_hash(): string {
		return $this->hash;
	}

	/**
	 * Entries sampled.
	 */
	public function get_sample_size(): int {
		return $this->sample_size;
	}

	/**
	 * All signals, optionally of one kind.
	 *
	 * @param string|null $kind Kind filter.
	 * @return array<int, Signal>
	 */
	public function get_signals( ?string $kind = null ): array {
		if ( null === $kind ) {
			return $this->signals;
		}
		return array_values(
			array_filter(
				$this->signals,
				static function ( Signal $signal ) use ( $kind ) {
					return $signal->kind === $kind;
				}
			)
		);
	}

	/**
	 * Identifier tags on one field with their highest confidence.
	 *
	 * @param int $field_id Field ID.
	 * @return array<string, float>
	 */
	public function get_field_identifier_tags( int $field_id ): array {
		$tags = array();
		foreach ( $this->signals as $signal ) {
			if ( Signal::KIND_IDENTIFIER === $signal->kind && $signal->field_id === $field_id ) {
				$tags[ $signal->tag ] = max( $tags[ $signal->tag ] ?? 0.0, $signal->confidence );
			}
		}
		arsort( $tags );
		return $tags;
	}

	/**
	 * Signals sorted strongest first, for "top evidence".
	 *
	 * @param int $limit Maximum signals.
	 * @return array<int, Signal>
	 */
	public function top_evidence( int $limit = 3 ): array {
		return Signal::strongest( $this->signals, $limit, $this->class );
	}

	/**
	 * Summary for storage and CLI output (no prose, no labels).
	 *
	 * @return array<string, mixed>
	 */
	public function to_summary(): array {
		$egress = array();
		foreach ( $this->get_signals( Signal::KIND_EGRESS ) as $signal ) {
			$egress[ $signal->tag ] = true;
		}
		return array(
			'form_id'          => $this->form_id,
			'class'            => $this->class,
			'severity'         => $this->severity,
			'identifier_score' => $this->identifier_score,
			'health_score'     => $this->health_score,
			'instrument_score' => $this->instrument_score,
			'categories'       => $this->categories,
			'egress'           => array_keys( $egress ),
			'hash'             => $this->hash,
			'sample_size'      => $this->sample_size,
		);
	}
}
