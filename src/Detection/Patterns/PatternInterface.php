<?php
/**
 * Contract for value patterns used by the entry sampler.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * A value pattern: answers "does this value look like X", nothing more.
 */
interface PatternInterface {

	/**
	 * Stable pattern ID, stored with hit counts.
	 */
	public function id(): string;

	/**
	 * Tag the pattern implies (an identifier tag, or `health`).
	 */
	public function tag(): string;

	/**
	 * Whether the value matches.
	 *
	 * @param string $value Raw value. Implementations must not store it.
	 */
	public function matches( string $value ): bool;
}
