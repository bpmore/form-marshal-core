<?php
/**
 * US National Provider Identifier.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Ten digits starting with 1 or 2 whose check digit is valid: the Luhn check
 * over the digits prefixed with the card issuer prefix 80840.
 */
final class Npi implements PatternInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'npi';
	}

	/**
	 * {@inheritDoc}
	 */
	public function tag(): string {
		return 'license';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $value Value.
	 */
	public function matches( string $value ): bool {
		if ( ! preg_match_all( '/(?<!\d)[12]\d{9}(?!\d)/', $value, $m ) ) {
			return false;
		}
		foreach ( $m[0] as $candidate ) {
			if ( self::valid( $candidate ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check-digit validation.
	 *
	 * @param string $npi Ten digits.
	 */
	public static function valid( string $npi ): bool {
		return 10 === strlen( $npi ) && ctype_digit( $npi ) && Luhn::valid( '80840' . $npi );
	}
}
