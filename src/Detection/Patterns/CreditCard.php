<?php
/**
 * Payment card number.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Matches 13 to 19 digits (spaces or dashes allowed) with a known network
 * prefix that pass the Luhn check.
 */
final class CreditCard implements PatternInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'card';
	}

	/**
	 * {@inheritDoc}
	 */
	public function tag(): string {
		return 'payment';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $value Value.
	 */
	public function matches( string $value ): bool {
		if ( ! preg_match_all( '/(?<![\d])(?:\d[ -]?){12,18}\d(?![\d])/', $value, $m ) ) {
			return false;
		}
		foreach ( $m[0] as $candidate ) {
			$digits = (string) preg_replace( '/\D/', '', $candidate );
			$len    = strlen( $digits );
			if ( $len >= 13 && $len <= 19 && preg_match( '/^(?:4|5[1-5]|2[2-7]|3[47]|6(?:011|5))/', $digits ) && Luhn::valid( $digits ) ) {
				return true;
			}
		}
		return false;
	}
}
