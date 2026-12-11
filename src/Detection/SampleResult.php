<?php
/**
 * Output of the entry sampler: pattern classes and hit counts, never values.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

/**
 * Per-field pattern hit counts over a bounded entry sample.
 */
final class SampleResult {

	/**
	 * Number of entries sampled.
	 *
	 * @var int
	 */
	public $size;

	/**
	 * Hits: map of field ID to map of pattern ID to hit count.
	 *
	 * @var array<int, array<string, int>>
	 */
	public $hits;

	/**
	 * Constructor.
	 *
	 * @param int                            $size Entries sampled.
	 * @param array<int, array<string, int>> $hits Hit counts.
	 */
	public function __construct( int $size, array $hits ) {
		$this->size = $size;
		$this->hits = $hits;
	}

	/**
	 * Plain array form (safe to store: counts only).
	 *
	 * @return array{size: int, hits: array<int, array<string, int>>}
	 */
	public function to_array(): array {
		return array(
			'size' => $this->size,
			'hits' => $this->hits,
		);
	}
}
