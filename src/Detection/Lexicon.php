<?php
/**
 * Default identifier and health-context vocabulary.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

/**
 * Term lists the analyzers match against. The defaults ship with the plugin
 * (no remote updates). Sites and policy packs extend or trim them through the
 * policy's `lexicon` key.
 *
 * Health terms were seeded from the 23 clinical-context patterns used in the
 * reference audit, plus the health context list in the HIPAA definition
 * (condition, treatment, diagnosis, medication, provider relationship,
 * appointment, insurance, payment for care). Weights follow term specificity:
 * 0.8 and up for unambiguous clinical words, about 0.6 to 0.7 for care-setting
 * words, 0.5 and below for words that are often non-clinical.
 */
final class Lexicon {

	/**
	 * Identifier terms: list of array{tag: string, term: string, weight: float, stem?: bool}.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $identifier_terms;

	/**
	 * Health terms: list of array{term: string, weight: float, stem?: bool}.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $health_terms;

	/**
	 * Phrases that stop a health or identifier term from counting.
	 *
	 * @var array<string, array<int, string>>
	 */
	private $exclusions;

	/**
	 * Words that refer to a specific person in a care relationship.
	 *
	 * @var array<int, string>
	 */
	private $person_roles;

	/**
	 * Named screening instruments.
	 *
	 * @var array<int, string>
	 */
	private $instrument_names;

	/**
	 * Distinctive item wording from screening instruments (squashed text).
	 *
	 * @var array<int, string>
	 */
	private $instrument_items;

	/**
	 * Response scales used by screening instruments (squashed choice text).
	 *
	 * @var array<string, array<int, string>>
	 */
	private $instrument_scales;

	/**
	 * Consumer email domains.
	 *
	 * @var array<int, string>
	 */
	private $personal_email_domains;

	/**
	 * Field labels that never receive identifier tags (squashed text).
	 *
	 * @var array<int, string>
	 */
	private $allowlisted_labels;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data Lexicon data in the shape of defaults().
	 */
	public function __construct( array $data ) {
		$this->identifier_terms       = array_values( (array) ( $data['identifier'] ?? array() ) );
		$this->health_terms           = array_values( (array) ( $data['health'] ?? array() ) );
		$this->exclusions             = (array) ( $data['exclusions'] ?? array() );
		$this->person_roles           = array_values( (array) ( $data['person_roles'] ?? array() ) );
		$this->instrument_names       = array_values( (array) ( $data['instrument_names'] ?? array() ) );
		$this->instrument_items       = array_map( array( Text::class, 'squash' ), array_values( (array) ( $data['instrument_items'] ?? array() ) ) );
		$this->instrument_scales      = array_map(
			static function ( $scale ) {
				return array_map( array( Text::class, 'squash' ), (array) $scale );
			},
			(array) ( $data['instrument_scales'] ?? array() )
		);
		$this->personal_email_domains = array_map( 'strtolower', array_values( (array) ( $data['personal_email_domains'] ?? array() ) ) );
		$this->allowlisted_labels     = array_map( array( Text::class, 'squash' ), array_values( (array) ( $data['allowlisted_labels'] ?? array() ) ) );
	}

	/**
	 * The shipped lexicon.
	 */
	public static function default(): self {
		return new self( self::defaults() );
	}

	/**
	 * Build a lexicon from the policy's `lexicon` key.
	 *
	 * Supported keys: `health` (list of extra terms, strings or arrays),
	 * `identifier` (map of tag to list of extra terms), `remove` (terms to drop
	 * from either list), `allowlist` (field labels to ignore), and
	 * `personal_email_domains` (extra consumer domains).
	 *
	 * @param array<string, mixed> $overrides Policy lexicon settings.
	 */
	public static function from_policy( array $overrides ): self {
		$data   = self::defaults();
		$remove = array_map( array( Text::class, 'normalize' ), (array) ( $overrides['remove'] ?? array() ) );

		foreach ( (array) ( $overrides['health'] ?? array() ) as $term ) {
			$data['health'][] = is_array( $term ) ? $term : array(
				'term'   => (string) $term,
				'weight' => 0.7,
			);
		}
		foreach ( (array) ( $overrides['identifier'] ?? array() ) as $tag => $terms ) {
			foreach ( (array) $terms as $term ) {
				$data['identifier'][] = array(
					'tag'    => (string) $tag,
					'term'   => (string) $term,
					'weight' => 0.8,
				);
			}
		}
		if ( $remove ) {
			$keep               = static function ( $row ) use ( $remove ) {
				return ! in_array( Text::normalize( $row['term'] ), $remove, true );
			};
			$data['health']     = array_values( array_filter( $data['health'], $keep ) );
			$data['identifier'] = array_values( array_filter( $data['identifier'], $keep ) );
		}
		$data['allowlisted_labels']     = array_merge( $data['allowlisted_labels'], (array) ( $overrides['allowlist'] ?? array() ) );
		$data['personal_email_domains'] = array_merge( $data['personal_email_domains'], (array) ( $overrides['personal_email_domains'] ?? array() ) );

		return new self( $data );
	}

	/**
	 * Identifier terms.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function identifier_terms(): array {
		return $this->identifier_terms;
	}

	/**
	 * Health terms.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function health_terms(): array {
		return $this->health_terms;
	}

	/**
	 * Exclusion phrases for a term class (`health` or `name`).
	 *
	 * @param string $kind Exclusion list key.
	 * @return array<int, string>
	 */
	public function exclusions( string $kind ): array {
		return array_values( (array) ( $this->exclusions[ $kind ] ?? array() ) );
	}

	/**
	 * Person role words.
	 *
	 * @return array<int, string>
	 */
	public function person_roles(): array {
		return $this->person_roles;
	}

	/**
	 * Instrument names.
	 *
	 * @return array<int, string>
	 */
	public function instrument_names(): array {
		return $this->instrument_names;
	}

	/**
	 * Instrument item wording.
	 *
	 * @return array<int, string>
	 */
	public function instrument_items(): array {
		return $this->instrument_items;
	}

	/**
	 * Instrument response scales.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function instrument_scales(): array {
		return $this->instrument_scales;
	}

	/**
	 * Consumer email domains.
	 *
	 * @return array<int, string>
	 */
	public function personal_email_domains(): array {
		return $this->personal_email_domains;
	}

	/**
	 * Whether a field label is allowlisted.
	 *
	 * @param string $label Field label.
	 */
	public function is_allowlisted_label( string $label ): bool {
		$squashed = Text::squash( $label );
		return '' !== $squashed && in_array( $squashed, $this->allowlisted_labels, true );
	}

	/**
	 * Export as plain data (for the settings JSON export).
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'identifier'             => $this->identifier_terms,
			'health'                 => $this->health_terms,
			'exclusions'             => $this->exclusions,
			'person_roles'           => $this->person_roles,
			'instrument_names'       => $this->instrument_names,
			'instrument_items'       => $this->instrument_items,
			'instrument_scales'      => $this->instrument_scales,
			'personal_email_domains' => $this->personal_email_domains,
			'allowlisted_labels'     => $this->allowlisted_labels,
		);
	}

	/**
	 * Default lexicon data.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$identifier = array();
		$add        = static function ( string $tag, float $weight, array $terms, bool $stem = false ) use ( &$identifier ) {
			foreach ( $terms as $term ) {
				$identifier[] = array(
					'tag'    => $tag,
					'term'   => $term,
					'weight' => $weight,
					'stem'   => $stem,
				);
			}
		};

		// The 18 HIPAA identifiers (45 CFR 164.514(b)) plus government IDs, financial data, and credentials.
		$add( 'name', 0.85, array( 'first name', 'last name', 'full name', 'middle name', 'maiden name', 'surname', 'given name', 'family name' ) );
		$add( 'name', 0.8, array( 'name' ) );
		$add( 'email', 0.85, array( 'email', 'e-mail' ) );
		$add( 'phone', 0.8, array( 'phone', 'telephone', 'cell', 'cell phone', 'mobile number' ) );
		$add( 'fax', 0.85, array( 'fax' ) );
		$add( 'geographic', 0.7, array( 'address' ) );
		$add( 'geographic', 0.75, array( 'street', 'city', 'zip', 'zip code', 'zipcode', 'postal code', 'postcode', 'county', 'apartment', 'mailing address', 'home address' ) );
		$add( 'dates', 0.9, array( 'date of birth', 'birth date', 'birthdate', 'dob', 'birthday' ) );
		$add( 'dates', 0.8, array( 'admission date', 'discharge date', 'date of death', 'date of service' ) );
		$add( 'ssn', 0.95, array( 'social security', 'ssn' ) );
		$add( 'mrn', 0.9, array( 'medical record number', 'medical record', 'mrn', 'patient id', 'patient number', 'chart number' ) );
		$add( 'health_plan', 0.85, array( 'member id', 'member number', 'insurance id', 'insurance number', 'policy number', 'group number', 'subscriber id', 'medicaid number', 'medicare number' ) );
		$add( 'account', 0.8, array( 'account number' ) );
		$add( 'license', 0.8, array( 'license number', "driver's license", 'drivers license', 'npi', 'national provider identifier', 'dea number', 'certificate number' ) );
		$add( 'vehicle', 0.8, array( 'license plate', 'vin', 'vehicle identification' ) );
		$add( 'device', 0.7, array( 'serial number', 'device id', 'udi' ) );
		$add( 'url', 0.6, array( 'website', 'url', 'web address' ) );
		$add( 'ip', 0.8, array( 'ip address' ) );
		$add( 'biometric', 0.85, array( 'fingerprint', 'voiceprint', 'retina', 'biometric' ) );
		$add( 'photo', 0.8, array( 'photo', 'photograph', 'headshot', 'selfie', 'picture' ) );
		$add( 'government_id', 0.9, array( 'passport', 'state id', 'government id', 'military id', 'alien number', 'green card' ) );
		$add( 'payment', 0.9, array( 'credit card', 'card number', 'cvv', 'bank account', 'routing number', 'debit card' ) );
		$add( 'credentials', 0.8, array( 'password', 'username', 'user name' ) );
		$add( 'other_unique', 0.7, array( 'confirmation number', 'reference number', 'id number', 'case number', 'ticket number', 'claim number', 'employee id', 'student id' ) );

		$health = array();
		$h      = static function ( float $weight, array $terms, bool $stem = false ) use ( &$health ) {
			foreach ( $terms as $term ) {
				$health[] = array(
					'term'   => $term,
					'weight' => $weight,
					'stem'   => $stem,
				);
			}
		};

		// Unambiguous clinical vocabulary.
		$h( 0.9, array( 'diagnosis', 'diagnoses', 'diagnosed', 'mental health', 'suicide', 'self harm', 'self-harm', 'hurting yourself', 'better off dead', 'pediatric symptom checklist' ) );
		$h( 0.9, array( 'suicid' ), true );
		$h( 0.85, array( 'symptom', 'medication', 'prescription', 'hospitalization', 'prenatal', 'postnatal', 'gestational', 'trimester', 'primary care' ) );
		$h( 0.8, array( 'patient', 'disease', 'illness', 'disorder', 'syndrome', 'treatment', 'surgery', 'emergency room', 'er visit', 'depression', 'anxiety', 'trauma', 'ptsd', 'drug use', 'substance use', 'covid', 'coronavirus', 'influenza', 'infection', 'fever', 'cough', 'nausea', 'bleeding', 'central venous', 'central line', 'catheter', 'iv line', 'iv therapy', 'cvl', 'milk donor', 'donor eligibility', 'breastmilk', 'breast milk', 'breastfeeding', 'breast feeding', 'blood pressure', 'heart rate', 'severity measure', 'upsetting thoughts', 'upsetting images', 'upsetting dreams', 'stressful event', 'flashback' ) );
		$h( 0.8, array( 'immuniz', 'vaccin', 'pregnan' ), true );
		$h( 0.7, array( 'appointment', 'referral', 'consultation', 'clinic', 'physician', 'doctor', 'clinician', 'therapy', 'dose', 'dosage', 'allergy', 'allergies', 'vitals', 'bmi', 'hopeless', 'worthless', 'department of medicine', 'department of surgery', 'department of pediatrics', 'health plan', 'copay', 'health insurance' ) );
		$h( 0.6, array( 'hospital', 'provider', 'nurse', 'specialist', 'drug', 'drugs', 'medical', 'medicine', 'pain', 'fatigue', 'swelling', 'flu', 'virus', 'discharge', 'condition', 'insurance' ) );
		$h( 0.5, array( 'screening', 'assessment', 'unit', 'ward', 'procedure', 'admission', 'substance', 'sleep', 'appetite', 'nervous', 'restless', 'jumpy', 'due date' ) );
		$h( 0.5, array( 'fidget' ), true );
		$h( 0.4, array( 'weight', 'height', 'drink', 'guilt', 'cut down on' ) );
		$h( 0.4, array( 'concentrat' ), true );
		$h( 0.3, array( 'inventory', 'scale', 'checklist' ) );

		return array(
			'identifier'             => $identifier,
			'health'                 => $health,
			'exclusions'             => array(
				'health' => array( 'terms and conditions', 'terms & conditions', 'conditions of use', 'weather conditions', 'road conditions', 'condition of the item', 'drug-free', 'drug free workplace' ),
				'name'   => array( 'event name', 'organization name', "organization's name", 'organizations name', 'company name', 'business name', 'group name', 'school name', 'class name', 'course name', 'program name', 'project name', 'product name', 'team name', 'facility name', 'agency name', 'employer name', 'file name', 'user name', 'username', 'name of event', 'name of organization', 'name of the event', 'name of your organization', 'name of company', 'name tag', 'screen name', 'domain name' ),
			),
			'person_roles'           => array( 'patient', 'physician', 'provider' ),
			'instrument_names'       => array(
				'phq',
				'phq-2',
				'phq-9',
				'phq-a',
				'gad',
				'gad-2',
				'gad-7',
				'generalized anxiety disorder',
				'general anxiety disorder',
				'cage',
				'cage-aid',
				'audit-c',
				'dast-10',
				'psc',
				'psc-17',
				'psc-35',
				'pediatric symptom checklist',
				'pcl',
				'pcl-5',
				'ptsd checklist',
				'child and adolescent trauma',
				'edinburgh postnatal depression',
				'epds',
				'severity measure for depression',
				'patient health questionnaire',
				'mood disorder questionnaire',
				'columbia suicide severity',
				'ace questionnaire',
			),
			'instrument_items'       => array(
				// PHQ-9 and PHQ-A.
				'little interest or pleasure in doing things',
				'feeling down depressed or hopeless',
				'feeling down depressed irritable or hopeless',
				'trouble falling or staying asleep',
				'feeling tired or having little energy',
				'poor appetite or overeating',
				'poor appetite weight loss or overeating',
				'feeling bad about yourself',
				'trouble concentrating on things',
				'moving or speaking so slowly',
				'better off dead',
				// GAD-7.
				'feeling nervous anxious or on edge',
				'not being able to stop or control worrying',
				'worrying too much about different things',
				'trouble relaxing',
				'being so restless that it is hard to sit still',
				'becoming easily annoyed or irritable',
				'feeling afraid as if something awful might happen',
				// CAGE-AID.
				'cut down on your drinking or drug use',
				'annoyed you by criticizing your drinking or drug use',
				'felt bad or guilty about your drinking or drug use',
				'first thing in the morning to steady your nerves',
				// PSC-17.
				'feels hopeless',
				'feels sad unhappy',
				'seems to be having less fun',
				'fidgety unable to sit still',
				'has trouble concentrating',
				'fights with other children',
				'does not listen to rules',
				'worries a lot',
				// Trauma screens (CATS, PCL-5).
				'upsetting thoughts or pictures about what happened',
				'upsetting thoughts or images about a stressful event',
				'bad dreams related to a stressful event',
				'as if a stressful event is happening right now',
				'emotionally upset when reminded of a stressful event',
				'strong physical reactions when reminded',
				'trying not to remember talk about or have feelings about',
				'avoiding activities people places or things that are reminders',
				'being jumpy',
				'repeated disturbing and unwanted memories',
				'repeated disturbing dreams',
				// Edinburgh Postnatal Depression Scale.
				'able to laugh and see the funny side of things',
				'blamed myself unnecessarily',
				'anxious or worried for no good reason',
				'felt scared or panicky',
				'so unhappy that i have had difficulty sleeping',
				'thought of harming myself',
			),
			'instrument_scales'      => array(
				'phq_gad'  => array( 'not at all', 'several days', 'more than half the days', 'nearly every day' ),
				'psc'      => array( 'never', 'sometimes', 'often' ),
				'pcl'      => array( 'not at all', 'a little bit', 'moderately', 'quite a bit', 'extremely' ),
				'cats'     => array( 'never', 'once in a while', 'half the time', 'almost always' ),
				'severity' => array( 'none', 'mild', 'moderate', 'severe', 'extreme' ),
			),
			'personal_email_domains' => array( 'gmail.com', 'googlemail.com', 'yahoo.com', 'ymail.com', 'icloud.com', 'me.com', 'mac.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'aol.com', 'protonmail.com', 'proton.me', 'gmx.com', 'comcast.net', 'att.net', 'verizon.net' ),
			'allowlisted_labels'     => array(),
		);
	}
}
