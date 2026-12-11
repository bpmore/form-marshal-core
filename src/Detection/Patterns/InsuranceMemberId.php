<?php
/**
 * Health plan member ID shapes.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Matches a labeled member, policy, or subscriber number, or the common
 * shape of a three-letter plan prefix followed by 6 to 12 digits.
 */
final class InsuranceMemberId implements PatternInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'insurance_id';
	}

	/**
	 * {@inheritDoc}
	 */
	public function tag(): string {
		return 'health_plan';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $value Value.
	 */
	public function matches( string $value ): bool {
		if ( preg_match( '/\b(?:member|policy|subscriber|group|medicaid|medicare)\s*(?:id|#|no\.?|number)\s*+(?:[:#]\s*+)?[A-Z0-9-]{6,15}\b/i', $value ) ) {
			return true;
		}
		return 1 === preg_match( '/\b[A-Z]{3}\d{6,12}\b/', $value );
	}
}
