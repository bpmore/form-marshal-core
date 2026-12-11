<?php
/**
 * Everything about a form that is not in the form array itself.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

/**
 * Scan context: embedding pages, feeds, entry sample, domain lists, counts.
 */
final class FormContext {

	/**
	 * Embedding pages: list of array{post_id: int, title: string, path: string, terms: array, ancestors: array}.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $pages;

	/**
	 * Active add-on feeds: list of array{id: int, slug: string}.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $feeds;

	/**
	 * Entry sample result, when sampling ran.
	 *
	 * @var SampleResult|null
	 */
	public $sample;

	/**
	 * Workforce email domains.
	 *
	 * @var array<int, string>
	 */
	public $internal_domains;

	/**
	 * Taxonomies whose terms count as strong health context: map of taxonomy slug to weight.
	 *
	 * @var array<string, float>
	 */
	public $health_taxonomies;

	/**
	 * Post types that are health content themselves: map of post type to weight.
	 *
	 * @var array<string, float>
	 */
	public $health_post_types;

	/**
	 * Site admin email, used to resolve `{admin_email}` in notifications.
	 *
	 * @var string
	 */
	public $admin_email;

	/**
	 * Entry count, or null when unknown.
	 *
	 * @var int|null
	 */
	public $entry_count;

	/**
	 * Save and Continue draft count, or null when unknown.
	 *
	 * @var int|null
	 */
	public $draft_count;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $args Context values.
	 */
	public function __construct( array $args = array() ) {
		$this->pages             = array_values( (array) ( $args['pages'] ?? array() ) );
		$this->feeds             = array_values( (array) ( $args['feeds'] ?? array() ) );
		$this->sample            = ( $args['sample'] ?? null ) instanceof SampleResult ? $args['sample'] : null;
		$this->internal_domains  = array_values( array_map( 'strtolower', (array) ( $args['internal_domains'] ?? array() ) ) );
		$this->health_taxonomies = array_map( 'floatval', (array) ( $args['health_taxonomies'] ?? array() ) );
		$this->health_post_types = array_map( 'floatval', (array) ( $args['health_post_types'] ?? array() ) );
		$this->admin_email       = (string) ( $args['admin_email'] ?? '' );
		$this->entry_count       = isset( $args['entry_count'] ) ? (int) $args['entry_count'] : null;
		$this->draft_count       = isset( $args['draft_count'] ) ? (int) $args['draft_count'] : null;
	}

	/**
	 * Copy with a sample attached.
	 *
	 * @param SampleResult $sample Sample.
	 */
	public function with_sample( SampleResult $sample ): self {
		$copy         = clone $this;
		$copy->sample = $sample;
		return $copy;
	}
}
