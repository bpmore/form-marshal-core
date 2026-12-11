<?php
/**
 * ICD-10-CM diagnosis code.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Matches the dotted form (E11.9, S72.001A) or an undotted code that follows
 * the word ICD. A bare "B12" is not enough: it is too often a vitamin or a room.
 */
final class Icd10 implements PatternInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'icd10';
	}

	/**
	 * {@inheritDoc}
	 */
	public function tag(): string {
		return 'health';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $value Value.
	 */
	public function matches( string $value ): bool {
		if ( preg_match( '/\b[A-Z]\d[0-9AB]\.[0-9A-Z]{1,4}\b/', $value ) ) {
			return true;
		}
		return 1 === preg_match( '/\bicd(?:[- ]?10)?(?:[- ]?cm)?\s*+(?:[:#]\s*+)?[A-Z]\d[0-9AB][0-9A-Z]{0,4}\b/i', $value );
	}
}
