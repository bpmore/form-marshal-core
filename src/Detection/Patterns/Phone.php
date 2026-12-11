<?php
/**
 * North American phone number.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Matches NANP numbers with or without punctuation and an optional +1.
 */
final class Phone implements PatternInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'phone';
	}

	/**
	 * {@inheritDoc}
	 */
	public function tag(): string {
		return 'phone';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $value Value.
	 */
	public function matches( string $value ): bool {
		return 1 === preg_match( '/(?<![\d-])(?:\+?1[-. ]?)?\(?[2-9]\d{2}\)?[-. ]?[2-9]\d{2}[-. ]?\d{4}(?![\d-])/', $value );
	}
}
