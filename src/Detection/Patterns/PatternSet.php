<?php
/**
 * The set of value patterns the sampler runs.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Ordered collection of patterns.
 */
final class PatternSet {

	/**
	 * Patterns.
	 *
	 * @var array<int, PatternInterface>
	 */
	private $patterns;

	/**
	 * Constructor.
	 *
	 * @param array<int, PatternInterface> $patterns Patterns.
	 */
	public function __construct( array $patterns ) {
		$this->patterns = array_values( $patterns );
	}

	/**
	 * Default set.
	 *
	 * @param array<int, string> $mrn_patterns Site MRN regexes.
	 */
	public static function default( array $mrn_patterns = array() ): self {
		return new self(
			array(
				new Ssn(),
				new Mrn( $mrn_patterns ),
				new CreditCard(),
				new Npi(),
				new Icd10(),
				new InsuranceMemberId(),
				new Dob(),
				new Email(),
				new Phone(),
			)
		);
	}

	/**
	 * All patterns.
	 *
	 * @return array<int, PatternInterface>
	 */
	public function all(): array {
		return $this->patterns;
	}

	/**
	 * Pattern by ID.
	 *
	 * @param string $id Pattern ID.
	 */
	public function get( string $id ): ?PatternInterface {
		foreach ( $this->patterns as $pattern ) {
			if ( $pattern->id() === $id ) {
				return $pattern;
			}
		}
		return null;
	}
}
