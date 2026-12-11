<?php
/**
 * Date that could be a date of birth.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection\Patterns;

/**
 * Matches a calendar date (m/d/yyyy, m-d-yyyy, yyyy-mm-dd, or "Month d, yyyy")
 * that is a real date between 1900 and one year before the reference date.
 */
final class Dob implements PatternInterface {

	/**
	 * Reference year (defaults to the current year).
	 *
	 * @var int
	 */
	private $year;

	/**
	 * Constructor.
	 *
	 * @param int|null $reference_year Year to measure from.
	 */
	public function __construct( ?int $reference_year = null ) {
		$this->year = $reference_year ? $reference_year : (int) gmdate( 'Y' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'dob';
	}

	/**
	 * {@inheritDoc}
	 */
	public function tag(): string {
		return 'dates';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $value Value.
	 */
	public function matches( string $value ): bool {
		$months = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';
		if ( preg_match( '/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})\b/', $value, $m ) ) {
			return $this->plausible( (int) $m[3], (int) $m[1], (int) $m[2] );
		}
		if ( preg_match( '/\b(\d{4})-(\d{2})-(\d{2})\b/', $value, $m ) ) {
			return $this->plausible( (int) $m[1], (int) $m[2], (int) $m[3] );
		}
		if ( preg_match( '/\b(' . $months . ')\.?\s+(\d{1,2}),?\s+(\d{4})\b/i', $value, $m ) ) {
			$month = (int) gmdate( 'n', (int) strtotime( $m[1] . ' 1 2000 UTC' ) );
			return $this->plausible( (int) $m[3], $month, (int) $m[2] );
		}
		return false;
	}

	/**
	 * Whether a date is valid and in the birth-date window.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @param int $day   Day.
	 */
	private function plausible( int $year, int $month, int $day ): bool {
		return $year >= 1900 && $year < $this->year && checkdate( $month, $day, $year );
	}
}
