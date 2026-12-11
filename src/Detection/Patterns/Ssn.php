<?php
/**
 * US Social Security number.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Matches ddd-dd-dddd, ddd dd dddd, or a bare 9-digit value, excluding
 * numbers the SSA never issues (area 000, 666, 9xx; group 00; serial 0000).
 */
final class Ssn implements PatternInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'ssn';
	}

	/**
	 * {@inheritDoc}
	 */
	public function tag(): string {
		return 'ssn';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $value Value.
	 */
	public function matches( string $value ): bool {
		$value = trim( $value );
		if ( preg_match_all( '/(?<![\d-])(\d{3})([- ])(\d{2})\2(\d{4})(?![\d-])/', $value, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $parts ) {
				if ( self::valid( $parts[1], $parts[3], $parts[4] ) ) {
					return true;
				}
			}
		}
		if ( preg_match( '/^(\d{3})(\d{2})(\d{4})$/', $value, $p ) ) {
			return self::valid( $p[1], $p[2], $p[3] );
		}
		return false;
	}

	/**
	 * Whether the parts could be an issued SSN.
	 *
	 * @param string $area   First three digits.
	 * @param string $group  Middle two digits.
	 * @param string $serial Last four digits.
	 */
	private static function valid( string $area, string $group, string $serial ): bool {
		return '000' !== $area && '666' !== $area && '9' !== $area[0] && '00' !== $group && '0000' !== $serial;
	}
}
