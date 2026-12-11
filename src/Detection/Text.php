<?php
/**
 * Text normalization and term matching helpers.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

/**
 * String helpers shared by the analyzers.
 */
final class Text {

	/**
	 * Compiled term patterns, keyed by term and stem flag.
	 *
	 * @var array<string, string>
	 */
	private static $patterns = array();

	/**
	 * Lower-case, decode entities, strip tags, and collapse whitespace.
	 *
	 * @param mixed $text Raw text.
	 */
	public static function normalize( $text ): string {
		if ( ! is_scalar( $text ) ) {
			return '';
		}
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/<[^>]*>/', ' ', $text );
		$text = str_replace( array( "\xC2\xA0", "\xE2\x80\x99", "\xE2\x80\x98", "\xE2\x80\x9C", "\xE2\x80\x9D" ), array( ' ', "'", "'", '"', '"' ), $text );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Normalize for phrase comparison: letters, digits, and single spaces only.
	 *
	 * @param mixed $text Raw text.
	 */
	public static function squash( $text ): string {
		$text = (string) preg_replace( '/[^a-z0-9]+/', ' ', self::normalize( $text ) );
		return trim( $text );
	}

	/**
	 * Whether a normalized text contains a lexicon term.
	 *
	 * Matching is word-bounded and case-insensitive. Plain terms also match
	 * simple plurals; stem terms match any word that starts with the term.
	 *
	 * @param string $normalized Text from normalize().
	 * @param string $term       Lexicon term, lower case.
	 * @param bool   $stem       Treat the term as a word stem.
	 */
	public static function contains_term( string $normalized, string $term, bool $stem = false ): bool {
		if ( '' === $normalized || '' === $term ) {
			return false;
		}
		$key = ( $stem ? 's:' : 'w:' ) . $term;
		if ( ! isset( self::$patterns[ $key ] ) ) {
			$quoted                 = preg_quote( self::normalize( $term ), '/' );
			$quoted                 = str_replace( array( '\\-', ' ' ), array( '[-\\s]?', '[\\s\\-]+' ), $quoted );
			$quoted                 = str_replace( "'", "'?", $quoted );
			$suffix                 = $stem ? '[a-z]*' : "(?:s|es|'s)?";
			self::$patterns[ $key ] = '/(?<![a-z0-9])' . $quoted . $suffix . '(?![a-z0-9])/u';
		}
		return 1 === preg_match( self::$patterns[ $key ], $normalized );
	}
}
