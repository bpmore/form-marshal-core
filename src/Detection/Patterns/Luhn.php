<?php
/**
 * Luhn checksum.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Luhn (mod 10) check used by card and NPI patterns.
 */
final class Luhn {

	/**
	 * Whether a digit string passes the Luhn check.
	 *
	 * @param string $digits Digits only.
	 */
	public static function valid( string $digits ): bool {
		if ( '' === $digits || ! ctype_digit( $digits ) ) {
			return false;
		}
		$sum    = 0;
		$double = false;
		for ( $i = strlen( $digits ) - 1; $i >= 0; $i-- ) {
			$d = (int) $digits[ $i ];
			if ( $double ) {
				$d *= 2;
				if ( $d > 9 ) {
					$d -= 9;
				}
			}
			$sum   += $d;
			$double = ! $double;
		}
		return 0 === $sum % 10;
	}
}
