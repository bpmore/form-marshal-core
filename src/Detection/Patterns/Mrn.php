<?php
/**
 * Medical record number, by configurable regex.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * MRN formats differ by organization, so the patterns come from the policy
 * (`detection.mrn_patterns`). The default only matches a number that is
 * labeled as an MRN in the value itself.
 */
final class Mrn implements PatternInterface {

	/** Generic labeled medical record number used by the built-in policy. */
	const DEFAULT_PATTERN = '/\b(?:mrn|medical record(?: number| no\.?)?)\s*+(?:[:#]\s*+)?[a-z]{0,3}\d{5,12}\b/i';

	/**
	 * Regular expressions.
	 *
	 * @var array<int, string>
	 */
	private $patterns;

	/**
	 * Constructor.
	 *
	 * @param array<int, mixed> $patterns Regexes with delimiters (admin input). Invalid ones are ignored.
	 */
	public function __construct( array $patterns = array() ) {
		$patterns       = $patterns ? $patterns : array( self::DEFAULT_PATTERN );
		$this->patterns = array_values(
			array_filter(
				$patterns,
				static function ( $regex ) {
					// Ignore invalid expressions when validating the configured patterns.
					return is_string( $regex ) && self::valid_pattern( $regex );
				}
			)
		);
	}

	/** Check a configured expression without surfacing a PHP warning during validation. */
	public static function valid_pattern( string $regex ): bool {
		set_error_handler( static function () { return true; }, E_WARNING );
		try {
			return false !== preg_match( $regex, '' );
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'mrn';
	}

	/**
	 * {@inheritDoc}
	 */
	public function tag(): string {
		return 'mrn';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $value Value.
	 */
	public function matches( string $value ): bool {
		foreach ( $this->patterns as $regex ) {
			if ( 1 === preg_match( $regex, $value ) ) {
				return true;
			}
		}
		return false;
	}
}
