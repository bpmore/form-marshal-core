<?php
/**
 * Picking the signals that explain a verdict.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Tests;

use Bpmore\FormMarshalCore\Detection\Signal;
use PHPUnit\Framework\TestCase;

final class SignalTest extends TestCase {

	/**
	 * A PHI form with strong identifiers and a weaker health signal.
	 *
	 * @return array<int, Signal>
	 */
	private function phi_signals(): array {
		return array(
			new Signal( Signal::KIND_IDENTIFIER, 'name', 0.9, 'field_type', 'name', 1 ),
			new Signal( Signal::KIND_IDENTIFIER, 'phone', 0.9, 'field_type', 'phone', 2 ),
			new Signal( Signal::KIND_IDENTIFIER, 'email', 0.9, 'field_type', 'email', 3 ),
			new Signal( Signal::KIND_EGRESS, 'egress_email', 1.0, 'notification', '1' ),
			new Signal( Signal::KIND_HEALTH, 'health', 0.4, 'label_term', 'visit', 4 ),
			new Signal( Signal::KIND_HEALTH, 'health', 0.8, 'form_description_term', 'patient' ),
		);
	}

	public function test_phi_leads_with_its_strongest_health_signal(): void {
		$top = Signal::strongest( $this->phi_signals(), 2, 'phi' );
		$this->assertCount( 2, $top );
		$this->assertSame( 'patient', $top[0]->evidence_ref );
		$this->assertSame( Signal::KIND_IDENTIFIER, $top[1]->kind );
	}

	public function test_instrument_leads_then_health_then_identifier(): void {
		$signals   = $this->phi_signals();
		$signals[] = new Signal( Signal::KIND_INSTRUMENT, 'instrument', 0.7, 'title_term', 'phq-9' );
		$kinds     = array_map(
			static function ( Signal $signal ) {
				return $signal->kind;
			},
			Signal::strongest( $signals, 3, 'phi_instrument' )
		);
		$this->assertSame( array( Signal::KIND_INSTRUMENT, Signal::KIND_HEALTH, Signal::KIND_IDENTIFIER ), $kinds );
	}

	public function test_pii_is_strongest_first_and_skips_weak_and_egress(): void {
		$signals = array(
			new Signal( Signal::KIND_IDENTIFIER, 'name', 0.8, 'label_term', 'name', 1 ),
			new Signal( Signal::KIND_EGRESS, 'egress_email', 1.0, 'notification', '1' ),
			new Signal( Signal::KIND_IDENTIFIER, 'email', 0.9, 'field_type', 'email', 2 ),
			new Signal( Signal::KIND_HEALTH, 'health', 0.4, 'label_term', 'visit', 3 ),
		);
		$top     = Signal::strongest( $signals, 5, 'pii' );
		$this->assertCount( 2, $top );
		$this->assertSame( 'email', $top[0]->tag );
		$this->assertSame( 'name', $top[1]->tag );
	}

	public function test_empty_and_zero_limit(): void {
		$this->assertSame( array(), Signal::strongest( array(), 3, 'phi' ) );
		$this->assertSame( array(), Signal::strongest( $this->phi_signals(), 0, 'phi' ) );
	}
}
