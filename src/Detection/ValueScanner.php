<?php
/**
 * Count pattern matches in the entries supplied by a platform adapter.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

use Bpmore\FormMarshalCore\Detection\Patterns\PatternSet;

/**
 * Returns counts per field and detector. Submitted values stay within the scan.
 */
final class ValueScanner {

	/** Maximum number of bytes checked in one value. */
	const MAX_VALUE_BYTES = 16384;

	/** @var PatternSet */
	private $patterns;

	/** @var FieldAnalyzer */
	private $fields;

	public function __construct( PatternSet $patterns, FieldAnalyzer $fields ) {
		$this->patterns = $patterns;
		$this->fields   = $fields;
	}

	/**
	 * Count pattern hits per field. Each entry counts at most once per field and pattern.
	 *
	 * @param array<int, array<int|string, mixed>> $entries Entries.
	 * @param array<int, string>                   $types   Effective type by field ID.
	 * @return array<int, array<string, int>>
	 */
	public function count_hits( array $entries, array $types ): array {
		$hits = array();
		foreach ( $entries as $entry ) {
			$seen = array();
			foreach ( (array) $entry as $key => $value ) {
				if ( ! preg_match( '/^(\d+)(?:\.\d+)?$/', (string) $key, $m ) ) {
					continue;
				}
				$field_id = (int) $m[1];
				if ( ! isset( $types[ $field_id ] ) || ! is_scalar( $value ) || '' === (string) $value ) {
					continue;
				}
				$text = self::bounded( (string) $value );
				foreach ( $this->patterns->all() as $pattern ) {
					$id = $pattern->id();
					if ( empty( $seen[ $field_id ][ $id ] ) && $pattern->matches( $text ) ) {
						$seen[ $field_id ][ $id ] = true;
						$hits[ $field_id ][ $id ] = ( $hits[ $field_id ][ $id ] ?? 0 ) + 1;
					}
				}
				if ( empty( $seen[ $field_id ]['health_terms'] ) && in_array( $types[ $field_id ], array( 'text', 'textarea' ), true ) ) {
					foreach ( $this->fields->health_terms( Text::normalize( $text ), 'sample', 1.0, $field_id ) as $signal ) {
						if ( $signal->confidence >= 0.7 ) {
							$seen[ $field_id ]['health_terms'] = true;
							$hits[ $field_id ]['health_terms'] = ( $hits[ $field_id ]['health_terms'] ?? 0 ) + 1;
							break;
						}
					}
				}
				unset( $text, $value );
			}//end foreach
			unset( $entry );
		}//end foreach
		return $hits;
	}

	/**
	 * The part of a value that is checked (see MAX_VALUE_BYTES).
	 *
	 * @param string $text Value.
	 */
	private static function bounded( string $text ): string {
		if ( strlen( $text ) <= self::MAX_VALUE_BYTES ) {
			return $text;
		}
		// Drop the last character if the cut split it, so checks that need valid UTF-8 still run.
		return (string) preg_replace( '/[\xC0-\xFF][\x80-\xBF]*$/', '', substr( $text, 0, self::MAX_VALUE_BYTES ) );
	}
}
