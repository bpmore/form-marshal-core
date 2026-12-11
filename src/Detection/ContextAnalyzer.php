<?php
/**
 * Form-level context: title, description, pages, notifications, confirmations, feeds.
 *
 * @package FormMarshalCore
 */

namespace Bpmore\FormMarshalCore\Detection;

/**
 * Produces form-level health signals and egress findings.
 */
final class ContextAnalyzer {

	/**
	 * Weight for health terms in an embedding page's title or term names.
	 */
	const PAGE_FACTOR = 0.8;

	/**
	 * Weight for health terms in an embedding page's ancestor titles.
	 */
	const ANCESTOR_FACTOR = 0.6;

	/**
	 * Weight for health terms inside HTML content fields.
	 */
	const HTML_FACTOR = 0.6;

	/**
	 * Recipient classes, most concerning first.
	 */
	const RECIPIENT_ORDER = array( 'external_personal', 'external_other', 'dynamic', 'invalid', 'internal_known' );

	/**
	 * Lexicon.
	 *
	 * @var Lexicon
	 */
	private $lexicon;

	/**
	 * Field analyzer (reused for term matching).
	 *
	 * @var FieldAnalyzer
	 */
	private $fields;

	/**
	 * Constructor.
	 *
	 * @param Lexicon       $lexicon Lexicon.
	 * @param FieldAnalyzer $fields  Field analyzer.
	 */
	public function __construct( Lexicon $lexicon, FieldAnalyzer $fields ) {
		$this->lexicon = $lexicon;
		$this->fields  = $fields;
	}

	/**
	 * Health signals from the form itself and its embedding pages.
	 *
	 * @param array<string, mixed> $form    Form.
	 * @param FormContext          $context Context.
	 * @return array<int, Signal>
	 */
	public function health( array $form, FormContext $context ): array {
		$signals = array_merge(
			$this->fields->health_terms( Text::normalize( $form['title'] ?? '' ), 'title_term', 1.0, 0 ),
			$this->fields->health_terms( Text::normalize( $form['description'] ?? '' ), 'form_description_term', 1.0, 0 )
		);

		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			if ( 'html' === FieldAnalyzer::effective_type( (array) $field ) ) {
				$signals = array_merge( $signals, $this->fields->health_terms( Text::normalize( $field['content'] ?? '' ), 'html_term', self::HTML_FACTOR, (int) ( $field['id'] ?? 0 ) ) );
			}
		}

		foreach ( $context->pages as $page ) {
			$post_id   = (int) ( $page['post_id'] ?? 0 );
			$post_type = (string) ( $page['post_type'] ?? '' );
			if ( '' !== $post_type && isset( $context->health_post_types[ $post_type ] ) ) {
				$signals[] = new Signal( Signal::KIND_HEALTH, 'health', $context->health_post_types[ $post_type ], 'page_post_type', $post_id . ':' . $post_type );
			}
			foreach ( $this->fields->health_terms( Text::normalize( $page['title'] ?? '' ), 'page_title', self::PAGE_FACTOR, 0 ) as $signal ) {
				$signal->evidence_ref = $post_id . ':' . $signal->evidence_ref;
				$signals[]            = $signal;
			}
			foreach ( (array) ( $page['terms'] ?? array() ) as $term ) {
				$taxonomy = (string) ( $term['taxonomy'] ?? '' );
				$ref      = $post_id . ':' . $taxonomy . ':' . (int) ( $term['term_id'] ?? 0 );
				if ( isset( $context->health_taxonomies[ $taxonomy ] ) ) {
					$signals[] = new Signal( Signal::KIND_HEALTH, 'health', $context->health_taxonomies[ $taxonomy ], 'page_taxonomy', $ref );
					continue;
				}
				foreach ( $this->fields->health_terms( Text::normalize( $term['name'] ?? '' ), 'page_term', self::PAGE_FACTOR, 0 ) as $signal ) {
					$signal->evidence_ref = $ref . ':' . $signal->evidence_ref;
					$signals[]            = $signal;
				}
			}
			foreach ( (array) ( $page['ancestors'] ?? array() ) as $ancestor ) {
				$ancestor_id = is_array( $ancestor ) ? (int) ( $ancestor['post_id'] ?? 0 ) : 0;
				$title       = is_array( $ancestor ) ? ( $ancestor['title'] ?? '' ) : $ancestor;
				foreach ( $this->fields->health_terms( Text::normalize( $title ), 'page_ancestor', self::ANCESTOR_FACTOR, 0 ) as $signal ) {
					$signal->evidence_ref = $post_id . ':' . $ancestor_id . ':' . $signal->evidence_ref;
					$signals[]            = $signal;
				}
			}
		}//end foreach

		return $signals;
	}

	/**
	 * Instrument signals at the form level (title and description).
	 *
	 * @param array<string, mixed> $form Form.
	 * @return array<int, Signal>
	 */
	public function instrument( array $form ): array {
		$texts   = array(
			'title_term'            => Text::normalize( $form['title'] ?? '' ),
			'form_description_term' => Text::normalize( $form['description'] ?? '' ),
		);
		$signals = array();
		foreach ( $texts as $source => $text ) {
			foreach ( $this->lexicon->instrument_names() as $name ) {
				// Very short names (phq, gad, cage) only count in the title.
				if ( strlen( $name ) <= 4 && 'title_term' !== $source ) {
					continue;
				}
				if ( Text::contains_term( $text, $name ) ) {
					$signals[] = new Signal( Signal::KIND_INSTRUMENT, 'instrument', 0.95, 'instrument_name', $name . '@' . $source );
					break;
				}
			}
		}
		return $signals;
	}

	/**
	 * Egress and data-handling signals.
	 *
	 * @param array<string, mixed> $form    Form.
	 * @param FormContext          $context Context.
	 * @return array<int, Signal>
	 */
	public function egress( array $form, FormContext $context ): array {
		$signals = array();

		foreach ( (array) ( $form['notifications'] ?? array() ) as $key => $notification ) {
			$notification = (array) $notification;
			if ( isset( $notification['isActive'] ) && ! $notification['isActive'] ) {
				continue;
			}
			$id        = (string) ( $notification['id'] ?? $key );
			$class     = $this->notification_recipient_class( $notification, $context );
			$carries   = self::carries_entry_data( (string) ( $notification['message'] ?? '' ) ) || self::carries_entry_data( (string) ( $notification['subject'] ?? '' ) );
			$signals[] = new Signal( Signal::KIND_EGRESS, 'egress_email', $carries ? 1.0 : 0.5, $class, $id );
		}

		foreach ( (array) ( $form['confirmations'] ?? array() ) as $key => $confirmation ) {
			$confirmation = (array) $confirmation;
			$id           = (string) ( $confirmation['id'] ?? $key );
			$type         = (string) ( $confirmation['type'] ?? 'message' );
			if ( 'message' === $type && self::carries_entry_data( (string) ( $confirmation['message'] ?? '' ) ) ) {
				$signals[] = new Signal( Signal::KIND_EGRESS, 'egress_confirmation', 1.0, 'message_merge_tag', $id );
			} elseif ( in_array( $type, array( 'redirect', 'page' ), true ) && self::carries_entry_data( (string) ( $confirmation['queryString'] ?? '' ) ) ) {
				$signals[] = new Signal( Signal::KIND_EGRESS, 'egress_confirmation', 1.0, 'redirect_query', $id );
			}
		}

		foreach ( $context->feeds as $feed ) {
			$slug      = (string) ( $feed['slug'] ?? 'unknown' );
			$signals[] = new Signal( Signal::KIND_EGRESS, 'egress_feed', 1.0, 'feed', $slug . ':' . (int) ( $feed['id'] ?? 0 ) );
		}

		// Storage notes only apply when the form keeps submissions.
		$stores   = ! array_key_exists( 'stores_entries', $form ) || ! empty( $form['stores_entries'] );
		$personal = (array) ( $form['personalData'] ?? array() );
		if ( $stores && empty( $personal['preventIP'] ) ) {
			$signals[] = new Signal( Signal::KIND_REVIEW, 'ip_capture', 1.0, 'personal_data', 'preventIP_off' );
		}
		$retention = (string) ( $personal['retention']['policy'] ?? 'retain' );
		if ( $stores && 'retain' === $retention ) {
			$signals[] = new Signal( Signal::KIND_REVIEW, 'retention_none', 1.0, 'personal_data', 'retain' );
		}
		if ( ! empty( $form['save']['enabled'] ) ) {
			$signals[] = new Signal( Signal::KIND_REVIEW, 'drafts', 1.0, 'save_and_continue', 'enabled' );
		}

		return $signals;
	}

	/**
	 * Whether a message or query string includes entry data.
	 *
	 * @param string $text Message.
	 */
	public static function carries_entry_data( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}
		if ( false !== strpos( $text, '{all_fields' ) || false !== strpos( $text, '{pricing_fields' ) ) {
			return true;
		}
		return 1 === preg_match( '/\{[^{}]*:\d+(?:\.\d+)?(?::[^{}]*)?\}/', $text );
	}

	/**
	 * Worst recipient class across a notification's recipients.
	 *
	 * @param array<string, mixed> $notification Notification.
	 * @param FormContext          $context      Context.
	 */
	public function notification_recipient_class( array $notification, FormContext $context ): string {
		$to_type    = (string) ( $notification['toType'] ?? 'email' );
		$recipients = array();

		if ( 'field' === $to_type ) {
			return 'dynamic';
		}
		if ( 'routing' === $to_type ) {
			foreach ( (array) ( $notification['routing'] ?? array() ) as $rule ) {
				$recipients[] = (string) ( ( (array) $rule )['email'] ?? '' );
			}
		} else {
			$recipients[] = (string) ( $notification['to'] ?? '' );
		}
		$recipients[] = (string) ( $notification['bcc'] ?? '' );
		$recipients[] = (string) ( $notification['cc'] ?? '' );

		$classes = array();
		foreach ( $recipients as $list ) {
			foreach ( preg_split( '/[,;\s]+/', $list ) as $address ) {
				$address = trim( (string) $address );
				if ( '' !== $address ) {
					$classes[] = $this->recipient_class( $address, $context );
				}
			}
		}
		if ( ! $classes ) {
			return 'invalid';
		}
		foreach ( self::RECIPIENT_ORDER as $class ) {
			if ( in_array( $class, $classes, true ) ) {
				return $class;
			}
		}
		return 'invalid';
	}

	/**
	 * Classify one recipient address.
	 *
	 * @param string      $address Address or merge tag.
	 * @param FormContext $context Context.
	 */
	public function recipient_class( string $address, FormContext $context ): string {
		if ( '{admin_email}' === $address ) {
			if ( '' === $context->admin_email ) {
				return 'dynamic';
			}
			$address = $context->admin_email;
		}
		if ( false !== strpos( $address, '{' ) ) {
			return 'dynamic';
		}
		if ( ! preg_match( '/^[^@\s]+@([a-z0-9.\-]+\.[a-z]{2,})$/i', $address, $m ) ) {
			return 'invalid';
		}
		$domain = strtolower( $m[1] );
		foreach ( $context->internal_domains as $internal ) {
			if ( $domain === $internal || substr( $domain, -strlen( '.' . $internal ) ) === '.' . $internal ) {
				return 'internal_known';
			}
		}
		if ( in_array( $domain, $this->lexicon->personal_email_domains(), true ) ) {
			return 'external_personal';
		}
		return 'external_other';
	}
}
