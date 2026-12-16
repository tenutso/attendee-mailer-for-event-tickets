<?php
/**
 * Reminders: each one is an amet_reminder post targeting one event or all events.
 *
 * post_title = name, post_content = body, post_status publish = on / draft = off.
 * Meta: _amet_event_id (0 = all events), _amet_filters (recipient filters), _amet_value,
 * _amet_unit, _amet_direction (before|after), _amet_anchor (start|end), _amet_subject,
 * _amet_scope (all-events reminders only: categories, tags and organizers it is limited to),
 * _amet_late (1: also send to people who register after it went out, until the event starts),
 * _amet_service (1: service message, sent even to people who unsubscribed from all messages).
 *
 * As a rule array, a reminder's id is 'p' . post ID; that id keys the amet_reminders plan rows.
 */

namespace AttendeeMailer\Reminders;

use AttendeeMailer\Attendees\Resolver;

defined( 'ABSPATH' ) || exit;

class Rules {

	const POST_TYPE = 'amet_reminder';

	/** Event meta: this event ignores all-events reminders. */
	const SKIP_GLOBAL = '_amet_skip_global';

	const UNITS = array(
		'minutes' => MINUTE_IN_SECONDS,
		'hours'   => HOUR_IN_SECONDS,
		'days'    => DAY_IN_SECONDS,
	);

	public static function unit_labels() {
		return array(
			'minutes' => __( 'minutes', 'attendee-mailer-for-event-tickets' ),
			'hours'   => __( 'hours', 'attendee-mailer-for-event-tickets' ),
			'days'    => __( 'days', 'attendee-mailer-for-event-tickets' ),
		);
	}

	/** Scope fields of an all-events reminder. Empty lists mean "no limit". */
	const SCOPE_FIELDS = array( 'categories', 'tags', 'organizers' );

	/** A reminder before the start may still go out this long after the start. */
	const START_GRACE = 10 * MINUTE_IN_SECONDS;

	public static function register() {
		add_action( 'init', function () {
			register_post_type( self::POST_TYPE, array(
				'label'           => __( 'Attendee reminders', 'attendee-mailer-for-event-tickets' ),
				'public'          => false,
				'show_ui'         => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title', 'editor', 'revisions' ),
				'capability_type' => 'post',
			) );
		} );
	}

	/**
	 * Reminders stay off in capture mode: a captured reminder would be marked sent
	 * and never reach attendees once capture is turned off.
	 */
	public static function active() {
		if ( \AttendeeMailer\Mail\Mailer::capture_mode() && ! ( defined( 'AMET_CAPTURE_REMINDERS' ) && AMET_CAPTURE_REMINDERS ) ) {
			return false;
		}
		return (bool) amet_option( 'reminders_active' );
	}

	public static function skips_global( $event_id ) {
		return (bool) get_post_meta( $event_id, self::SKIP_GLOBAL, true );
	}

	/**
	 * Rule array for a reminder post.
	 */
	public static function from_post( $post ) {
		$post = get_post( $post );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$m = function ( $key, $default ) use ( $post ) {
			$v = get_post_meta( $post->ID, $key, true );
			return '' === $v ? $default : $v;
		};
		return array(
			'id'        => 'p' . $post->ID,
			'post_id'   => (int) $post->ID,
			'label'     => $post->post_title,
			'enabled'   => 'publish' === $post->post_status,
			'event_id'  => (int) $m( '_amet_event_id', 0 ),
			'filters'   => Resolver::sanitize_filters( (array) $m( '_amet_filters', array() ) ),
			'value'     => (int) $m( '_amet_value', 1 ),
			'unit'      => isset( self::UNITS[ $m( '_amet_unit', '' ) ] ) ? $m( '_amet_unit', '' ) : 'days',
			'direction' => 'after' === $m( '_amet_direction', '' ) ? 'after' : 'before',
			'anchor'    => 'end' === $m( '_amet_anchor', '' ) ? 'end' : 'start',
			'subject'   => (string) $m( '_amet_subject', '' ),
			'body'      => $post->post_content,
			'scope'     => self::sanitize_scope( $m( '_amet_scope', array() ) ),
			'late'      => (bool) $m( '_amet_late', 0 ),
			'service'   => (bool) $m( '_amet_service', 0 ),
		);
	}

	/**
	 * @param mixed $in Array with categories, tags and organizers (IDs).
	 * @return array{categories:int[],tags:int[],organizers:int[]}
	 */
	public static function sanitize_scope( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array();
		foreach ( self::SCOPE_FIELDS as $field ) {
			$out[ $field ] = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $in[ $field ] ?? array() ) ) ) ) );
		}
		return $out;
	}

	/**
	 * Whether an all-events reminder is limited to some categories, tags or organizers.
	 */
	public static function has_scope( $rule ) {
		return 0 === (int) $rule['event_id'] && (bool) array_filter( $rule['scope'] ?? array() );
	}

	/**
	 * Organizer IDs of an event.
	 *
	 * @return int[]
	 */
	public static function event_organizers( $event_id ) {
		$ids = function_exists( 'tribe_get_organizer_ids' ) ? tribe_get_organizer_ids( $event_id ) : get_post_meta( $event_id, '_EventOrganizerID', false );
		return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	}

	/**
	 * Whether an event is inside a reminder's scope. Each non-empty field must match
	 * (any of its values); a category also matches its subcategories.
	 */
	public static function in_scope( $rule, $event_id ) {
		if ( ! self::has_scope( $rule ) ) {
			return true;
		}
		$scope = $rule['scope'];
		if ( $scope['categories'] ) {
			$cats = $scope['categories'];
			foreach ( $scope['categories'] as $cat ) {
				$children = get_term_children( $cat, 'tribe_events_cat' );
				if ( is_array( $children ) ) {
					$cats = array_merge( $cats, $children );
				}
			}
			if ( ! has_term( array_map( 'intval', $cats ), 'tribe_events_cat', $event_id ) ) {
				return false;
			}
		}
		if ( $scope['tags'] && ! has_term( $scope['tags'], 'post_tag', $event_id ) ) {
			return false;
		}
		if ( $scope['organizers'] && ! array_intersect( $scope['organizers'], self::event_organizers( $event_id ) ) ) {
			return false;
		}
		return true;
	}

	public static function get( $post_id ) {
		return self::from_post( $post_id );
	}

	/**
	 * Reminders (on and off), optionally only those for one event or for all events (0).
	 *
	 * @param int|null $event_id Null for every reminder.
	 * @return array[] Rule arrays, keyed by id.
	 */
	public static function query( $event_id = null ) {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		);
		if ( null !== $event_id ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'   => '_amet_event_id',
					'value' => (int) $event_id,
					'type'  => 'NUMERIC',
				),
			);
		}
		$out = array();
		foreach ( get_posts( $args ) as $post ) {
			$rule               = self::from_post( $post );
			$out[ $rule['id'] ] = $rule;
		}
		return $out;
	}

	/**
	 * Reminders that apply to an event: its own, plus all-events ones unless it skips them
	 * or is outside their scope.
	 */
	public static function for_event( $event_id ) {
		return (array) apply_filters( 'amet_event_reminder_rules', self::for_event_unfiltered( $event_id ), $event_id );
	}

	/**
	 * How the amet_event_reminder_rules filter changes an event's reminders.
	 *
	 * @return array{added:string[],removed:string[],changed:string[]}|null Reminder labels, or null when nothing changes.
	 */
	public static function code_changes( $event_id ) {
		if ( ! has_filter( 'amet_event_reminder_rules' ) ) {
			return null;
		}
		$before = self::for_event_unfiltered( $event_id );
		$after  = self::for_event( $event_id );
		$label  = function ( $rule, $key ) {
			return is_array( $rule ) && isset( $rule['value'], $rule['unit'], $rule['anchor'], $rule['direction'] ) ? self::label( $rule ) : (string) $key;
		};
		$out = array(
			'added'   => array(),
			'removed' => array(),
			'changed' => array(),
		);
		foreach ( $after as $key => $rule ) {
			if ( ! isset( $before[ $key ] ) ) {
				$out['added'][] = $label( $rule, $key );
			} elseif ( maybe_serialize( $before[ $key ] ) !== maybe_serialize( $rule ) ) {
				$out['changed'][] = $label( $rule, $key );
			}
		}
		foreach ( $before as $key => $rule ) {
			if ( ! isset( $after[ $key ] ) ) {
				$out['removed'][] = $label( $rule, $key );
			}
		}
		return array_filter( $out ) ? $out : null;
	}

	/**
	 * Notice for an event whose reminders are changed by custom code.
	 */
	public static function render_code_notice( $event_id ) {
		$changes = self::code_changes( $event_id );
		if ( ! $changes ) {
			return;
		}
		$parts = array(
			/* translators: %s: comma-separated reminder names. */
			'added'   => __( 'added: %s', 'attendee-mailer-for-event-tickets' ),
			/* translators: %s: comma-separated reminder names. */
			'removed' => __( 'removed: %s', 'attendee-mailer-for-event-tickets' ),
			/* translators: %s: comma-separated reminder names. */
			'changed' => __( 'changed: %s', 'attendee-mailer-for-event-tickets' ),
		);
		$details = array();
		foreach ( $parts as $key => $format ) {
			if ( $changes[ $key ] ) {
				$details[] = sprintf( $format, implode( ', ', $changes[ $key ] ) );
			}
		}
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Rules for this event are modified by custom code.', 'attendee-mailer-for-event-tickets' ) . '</strong> ';
		/* translators: 1: filter name, 2: list of changes. */
		echo esc_html( sprintf( __( 'A theme or plugin uses the %1$s filter (%2$s). Reminders follow the modified rules, so the lists here may not match what is sent.', 'attendee-mailer-for-event-tickets' ), 'amet_event_reminder_rules', implode( '; ', $details ) ) );
		echo '</p></div>';
	}

	/**
	 * As for_event(), before the amet_event_reminder_rules filter.
	 */
	public static function for_event_unfiltered( $event_id ) {
		$rules = self::query( (int) $event_id );
		if ( ! self::skips_global( $event_id ) ) {
			foreach ( self::query( 0 ) as $key => $rule ) {
				if ( self::in_scope( $rule, $event_id ) ) {
					$rules[ $key ] = $rule;
				}
			}
		}
		return $rules;
	}

	/**
	 * Create or update a reminder.
	 *
	 * @param array $data label, enabled, event_id, filters, value, unit, direction, anchor, subject, body, scope, late, service.
	 * @return int|\WP_Error Post ID.
	 */
	public static function save( $data, $post_id = 0 ) {
		$enabled = ! empty( $data['enabled'] );
		$subject = sanitize_text_field( $data['subject'] ?? '' );
		$body    = amet_kses_body( $data['body'] ?? '' );
		if ( $enabled && ( '' === $subject || '' === trim( wp_strip_all_tags( $body ) ) ) ) {
			return new \WP_Error( 'amet_empty', __( 'Enter a subject and a message before turning the reminder on.', 'attendee-mailer-for-event-tickets' ) );
		}
		$postarr = array(
			'post_type'    => self::POST_TYPE,
			'post_title'   => sanitize_text_field( $data['label'] ?? '' ),
			'post_content' => $body,
			'post_status'  => $enabled ? 'publish' : 'draft',
		);
		if ( $post_id ) {
			$postarr['ID'] = (int) $post_id;
		}
		// The body was cleaned by amet_kses_body() above. WordPress would run kses on it again for
		// users without unfiltered_html, which strips {meta:KEY} links, so skip that second pass here.
		$kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $kses ) {
			remove_filter( 'content_save_pre', 'wp_filter_post_kses' );
		}
		$id = wp_insert_post( wp_slash( $postarr ), true );
		if ( $kses ) {
			add_filter( 'content_save_pre', 'wp_filter_post_kses' );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$filters = Resolver::sanitize_filters( $data['filters'] ?? array() );
		unset( $filters['attendee_ids'] );
		$event_id = (int) ( $data['event_id'] ?? 0 );
		if ( ! $event_id ) {
			$filters['tickets'] = array(); // Ticket types differ per event.
		}
		update_post_meta( $id, '_amet_event_id', $event_id );
		update_post_meta( $id, '_amet_filters', $filters );
		update_post_meta( $id, '_amet_value', min( 1000, absint( $data['value'] ?? 0 ) ) );
		update_post_meta( $id, '_amet_unit', isset( self::UNITS[ $data['unit'] ?? '' ] ) ? $data['unit'] : 'days' );
		update_post_meta( $id, '_amet_direction', 'after' === ( $data['direction'] ?? '' ) ? 'after' : 'before' );
		update_post_meta( $id, '_amet_anchor', 'end' === ( $data['anchor'] ?? '' ) ? 'end' : 'start' );
		update_post_meta( $id, '_amet_subject', $subject );
		update_post_meta( $id, '_amet_late', empty( $data['late'] ) ? 0 : 1 );
		update_post_meta( $id, '_amet_service', empty( $data['service'] ) ? 0 : 1 );
		update_post_meta( $id, '_amet_scope', $event_id ? self::sanitize_scope( array() ) : self::sanitize_scope( $data['scope'] ?? array() ) );
		return (int) $id;
	}

	public static function offset( $rule ) {
		return max( 0, (int) $rule['value'] ) * ( self::UNITS[ $rule['unit'] ] ?? HOUR_IN_SECONDS );
	}

	private static function event_ts( $event_id, $which ) {
		$v = get_post_meta( $event_id, 'end' === $which ? '_EventEndDateUTC' : '_EventStartDateUTC', true );
		return $v ? strtotime( $v . ' UTC' ) : null;
	}

	/**
	 * UTC timestamp when a reminder is due for an event, or null if the event has no dates.
	 */
	public static function due( $event_id, $rule ) {
		$anchor = self::event_ts( $event_id, $rule['anchor'] );
		if ( null === $anchor ) {
			return null;
		}
		return 'after' === $rule['direction'] ? $anchor + self::offset( $rule ) : $anchor - self::offset( $rule );
	}

	/**
	 * Latest time a reminder may still go out, or null for no limit.
	 * Before start: until shortly after the start. During the event: until the end. After the end: no limit.
	 */
	public static function expires( $event_id, $rule ) {
		if ( 'start' === $rule['anchor'] && 'before' === $rule['direction'] ) {
			$start = self::event_ts( $event_id, 'start' );
			return $start ? $start + self::START_GRACE : null;
		}
		if ( 'after' === $rule['direction'] && 'end' === $rule['anchor'] ) {
			return null;
		}
		return self::event_ts( $event_id, 'end' );
	}

	public static function describe( $rule ) {
		$n     = (int) $rule['value'];
		$end   = 'end' === $rule['anchor'];
		$after = 'after' === $rule['direction'];
		if ( 0 === $n ) {
			return $end ? __( 'When the event ends', 'attendee-mailer-for-event-tickets' ) : __( 'When the event starts', 'attendee-mailer-for-event-tickets' );
		}
		switch ( $rule['unit'] ) {
			case 'minutes':
				/* translators: %d: number of minutes. */
				$amount = sprintf( _n( '%d minute', '%d minutes', $n, 'attendee-mailer-for-event-tickets' ), $n );
				break;
			case 'hours':
				/* translators: %d: number of hours. */
				$amount = sprintf( _n( '%d hour', '%d hours', $n, 'attendee-mailer-for-event-tickets' ), $n );
				break;
			default:
				/* translators: %d: number of days. */
				$amount = sprintf( _n( '%d day', '%d days', $n, 'attendee-mailer-for-event-tickets' ), $n );
		}
		if ( $after ) {
			/* translators: %s: amount of time, e.g. "2 days". */
			return sprintf( $end ? __( '%s after the event ends', 'attendee-mailer-for-event-tickets' ) : __( '%s after the event starts', 'attendee-mailer-for-event-tickets' ), $amount );
		}
		/* translators: %s: amount of time, e.g. "2 days". */
		return sprintf( $end ? __( '%s before the event ends', 'attendee-mailer-for-event-tickets' ) : __( '%s before the event starts', 'attendee-mailer-for-event-tickets' ), $amount );
	}

	/**
	 * Short summary of who a reminder goes to.
	 */
	public static function describe_recipients( $rule ) {
		$f     = $rule['filters'];
		$parts = array();
		if ( $f['tickets'] && $rule['event_id'] ) {
			/* translators: %d: number of ticket types. */
			$parts[] = sprintf( _n( '%d ticket type', '%d ticket types', count( $f['tickets'] ), 'attendee-mailer-for-event-tickets' ), count( $f['tickets'] ) );
		}
		$parts[] = array(
			'all' => __( 'everyone', 'attendee-mailer-for-event-tickets' ),
			'in'  => __( 'checked in', 'attendee-mailer-for-event-tickets' ),
			'out' => __( 'not checked in', 'attendee-mailer-for-event-tickets' ),
		)[ $f['checkin'] ];
		if ( 'going' !== $f['rsvp'] ) {
			$parts[] = 'not_going' === $f['rsvp'] ? __( 'RSVP not going', 'attendee-mailer-for-event-tickets' ) : __( 'all RSVP answers', 'attendee-mailer-for-event-tickets' );
		}
		if ( ! empty( $rule['service'] ) ) {
			$parts[] = __( 'service message', 'attendee-mailer-for-event-tickets' );
		}
		if ( array( 'completed' ) !== $f['statuses'] ) {
			/* translators: %s: comma-separated order statuses. */
			$parts[] = sprintf( __( 'orders: %s', 'attendee-mailer-for-event-tickets' ), $f['statuses'] ? implode( ', ', $f['statuses'] ) : __( 'none', 'attendee-mailer-for-event-tickets' ) );
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Where a reminder applies, e.g. "All events in: Behind the Mic".
	 */
	public static function describe_scope( $rule ) {
		if ( $rule['event_id'] ) {
			return get_the_title( $rule['event_id'] );
		}
		if ( ! self::has_scope( $rule ) ) {
			return __( 'All events', 'attendee-mailer-for-event-tickets' );
		}
		$names = function ( $ids, $taxonomy ) {
			$out = array();
			foreach ( $ids as $id ) {
				$name = $taxonomy ? ( get_term( $id, $taxonomy )->name ?? '' ) : get_the_title( $id );
				$out[] = '' !== (string) $name ? html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) : '#' . $id;
			}
			return implode( ', ', $out );
		};
		$scope = $rule['scope'];
		$parts = array();
		if ( $scope['categories'] ) {
			/* translators: %s: comma-separated event categories. */
			$parts[] = sprintf( __( 'in: %s', 'attendee-mailer-for-event-tickets' ), $names( $scope['categories'], 'tribe_events_cat' ) );
		}
		if ( $scope['tags'] ) {
			/* translators: %s: comma-separated tags. */
			$parts[] = sprintf( __( 'tagged: %s', 'attendee-mailer-for-event-tickets' ), $names( $scope['tags'], 'post_tag' ) );
		}
		if ( $scope['organizers'] ) {
			/* translators: %s: comma-separated organizer names. */
			$parts[] = sprintf( __( 'organized by: %s', 'attendee-mailer-for-event-tickets' ), $names( $scope['organizers'], '' ) );
		}
		/* translators: %s: limits, e.g. "in: Behind the Mic; tagged: zoom". */
		return sprintf( __( 'All events %s', 'attendee-mailer-for-event-tickets' ), implode( '; ', $parts ) );
	}

	public static function label( $rule ) {
		return '' !== ( $rule['label'] ?? '' ) ? $rule['label'] : self::describe( $rule );
	}

	/**
	 * Display name for a plan row's rule key.
	 */
	public static function label_for( $event_id, $rule_key ) {
		if ( preg_match( '/^p(\d+)$/', (string) $rule_key, $m ) ) {
			$rule = self::get( (int) $m[1] );
			if ( $rule ) {
				return self::label( $rule );
			}
			return __( 'Deleted reminder', 'attendee-mailer-for-event-tickets' );
		}
		return (string) $rule_key;
	}

	/**
	 * Who may create or edit a reminder for this target. All-events reminders affect every event.
	 */
	public static function user_can_edit( $event_id ) {
		return $event_id ? amet_user_can_message( $event_id ) : current_user_can( 'manage_options' );
	}
}
