<?php
/**
 * Email address.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Matches an email address anywhere in the value.
 */
final class Email implements PatternInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'email';
	}

	/**
	 * {@inheritDoc}
	 */
	public function tag(): string {
		return 'email';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $value Value.
	 */
	public function matches( string $value ): bool {
		// Start only where the local part starts, and never give characters back: a long
		// value without a full address is then checked in one pass instead of one per position.
		return 1 === preg_match( '/(?<![a-z0-9._%+\-])[a-z0-9._%+\-]++@[a-z0-9.\-]+\.[a-z]{2,}/i', $value );
	}
}
