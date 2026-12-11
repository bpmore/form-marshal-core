<?php
/**
 * Pattern matchers against positive and negative samples.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Tests;

use Bpmore\FormMarshalCore\Detection\Patterns\CreditCard;
use Bpmore\FormMarshalCore\Detection\Patterns\Dob;
use Bpmore\FormMarshalCore\Detection\Patterns\Email;
use Bpmore\FormMarshalCore\Detection\Patterns\Icd10;
use Bpmore\FormMarshalCore\Detection\Patterns\InsuranceMemberId;
use Bpmore\FormMarshalCore\Detection\Patterns\Luhn;
use Bpmore\FormMarshalCore\Detection\Patterns\Mrn;
use Bpmore\FormMarshalCore\Detection\Patterns\Npi;
use Bpmore\FormMarshalCore\Detection\Patterns\PatternInterface;
use Bpmore\FormMarshalCore\Detection\Patterns\PatternSet;
use Bpmore\FormMarshalCore\Detection\Patterns\Phone;
use Bpmore\FormMarshalCore\Detection\Patterns\Ssn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PatternsTest extends TestCase {

	/**
	 * @return array<string, array{0: PatternInterface, 1: array<int, string>, 2: array<int, string>}>
	 */
	public static function provider(): array {
		return array(
			'ssn'       => array(
				new Ssn(),
				array( '457-55-5462', 'my ssn is 219 09 9999 thanks', '457555462' ),
				array( '000-12-3456', '666-12-3456', '912-34-5678', '123-00-4567', '123-45-0000', '457-55-54620', 'zip 72205-1234', '12345678' ),
			),
			'mrn'       => array(
				new Mrn(),
				array( 'MRN 00123456', 'mrn: 1234567', 'Medical record number #A1234567' ),
				array( '1234567', 'my record is great', 'MRN' ),
			),
			'mrn_site'  => array(
				new Mrn( array( '/\bE\d{9}\b/' ) ),
				array( 'E123456789' ),
				array( 'E12345678', 'MRN 1234567' ),
			),
			'dob'       => array(
				new Dob( 2026 ),
				array( '03/14/1980', '1975-07-04', 'born January 5, 1990', '2/29/2000' ),
				array( '02/30/1990', '03/14/1880', '12/01/2026', '2031-01-01', 'room 12/14' ),
			),
			'icd10'     => array(
				new Icd10(),
				array( 'E11.9', 'dx S72.001A', 'ICD-10: J45', 'U07.1' ),
				array( 'B12', 'vitamin B12 levels', 'room A12', 'version 1.2.3' ),
			),
			'npi'       => array(
				new Npi(),
				array( '1234567893', 'NPI 1245319599' ),
				array( '1234567890', '3234567893', '12345678931' ),
			),
			'insurance' => array(
				new InsuranceMemberId(),
				array( 'Member ID: XJH12345678', 'policy number 88812345', 'ABC123456789' ),
				array( 'member of the team', 'AB123456', 'policy' ),
			),
			'phone'     => array(
				new Phone(),
				array( '(501) 555-0134', '501-555-0134', '+1 501 555 0134', '5015550134' ),
				array( '555-0134', '123-456-7890', '1234' ),
			),
			'email'     => array(
				new Email(),
				array( 'someone@example.org', 'write to a.b+c@sub.example.co.uk today' ),
				array( 'someone at example dot org', '@handle', 'user@localhost' ),
			),
			'card'      => array(
				new CreditCard(),
				array( '4111 1111 1111 1111', '5500-0000-0000-0004', '378282246310005' ),
				array( '4111 1111 1111 1112', '1234 5678 9012 3456', '411111111111' ),
			),
		);
	}

	/**
	 * @param PatternInterface   $pattern   Pattern.
	 * @param array<int, string> $positives Values that must match.
	 * @param array<int, string> $negatives Values that must not match.
	 */
	#[DataProvider('provider')]
	public function test_positive_and_negative_samples( PatternInterface $pattern, array $positives, array $negatives ): void {
		foreach ( $positives as $index => $value ) {
			$this->assertTrue( $pattern->matches( $value ), $pattern->id() . ' positive case ' . $index );
		}
		foreach ( $negatives as $index => $value ) {
			$this->assertFalse( $pattern->matches( $value ), $pattern->id() . ' negative case ' . $index );
		}
	}

	public function test_luhn(): void {
		$this->assertTrue( Luhn::valid( '79927398713' ) );
		$this->assertFalse( Luhn::valid( '79927398710' ) );
		$this->assertFalse( Luhn::valid( '' ) );
		$this->assertFalse( Luhn::valid( '12a4' ) );
	}

	public function test_npi_check_digit_uses_80840_prefix(): void {
		$this->assertTrue( Npi::valid( '1234567893' ) );
		$this->assertFalse( Npi::valid( '1234567894' ) );
	}

	public function test_invalid_admin_mrn_regex_is_ignored(): void {
		$mrn = new Mrn( array( '/[unclosed', '/\bQ\d{4}\b/' ) );
		$this->assertTrue( $mrn->matches( 'Q1234' ) );
	}

	public function test_long_values_without_a_match_are_checked_in_one_pass(): void {
		// Each of these took about 10 seconds when a pattern retried from every position.
		$values = array(
			'email'        => str_repeat( 'a.', 100000 ),
			'mrn'          => 'mrn' . str_repeat( ' ', 200000 ),
			'insurance_id' => 'member id' . str_repeat( ' ', 200000 ),
			'icd10'        => 'icd' . str_repeat( ' ', 200000 ),
		);
		foreach ( $values as $id => $value ) {
			$pattern = PatternSet::default()->get( $id );
			$this->assertNotNull( $pattern, $id );
			$start = microtime( true );
			$this->assertFalse( $pattern->matches( $value ), $id );
			$this->assertLessThan( 1.0, microtime( true ) - $start, $id . ' took too long' );
		}
	}

	public function test_default_set_ids_are_unique(): void {
		$ids = array_map(
			static function ( PatternInterface $p ) {
				return $p->id();
			},
			PatternSet::default()->all()
		);
		$this->assertSame( $ids, array_values( array_unique( $ids ) ) );
		$this->assertNotNull( PatternSet::default()->get( 'ssn' ) );
	}
}
