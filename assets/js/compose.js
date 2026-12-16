/* global AMET, tinymce, wp */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;

	var form = document.getElementById( 'amet-compose' );
	if ( ! form ) {
		return;
	}

	var dirty = false;

	function bodyText() {
		var ed = window.tinymce && tinymce.get( 'amet_body' );
		if ( ed && ! ed.isHidden() ) {
			return ed.getContent( { format: 'text' } ).trim();
		}
		var ta = document.getElementById( 'amet_body' );
		return ta ? ta.value.trim() : '';
	}

	function hasContent() {
		var s = document.getElementById( 'amet-subject' );
		return !! ( ( s && s.value.trim() ) || bodyText() );
	}

	var eventSelect = document.getElementById( 'amet-event' );
	if ( eventSelect ) {
		var originalEvent = eventSelect.value;
		eventSelect.addEventListener( 'change', function () {
			if ( hasContent() || '1' === form.dataset.saved ) {
				if ( ! this.value ) {
					this.value = originalEvent;
					return;
				}
				// Keep what was typed: save it as a draft, then reopen it for the new event.
				if ( window.tinymce ) {
					tinymce.triggerSave();
				}
				dirty = false;
				document.getElementById( 'amet-do' ).value = 'draft';
				form.submit();
				return;
			}
			var url = new URL( window.location.href );
			url.searchParams.set( 'event_id', this.value );
			window.location.href = url.toString();
		} );
	}

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	// The rest of the screen appears once an event (or "All events" for a reminder) is chosen.
	if ( ! document.getElementById( 'amet-subject' ) ) {
		return;
	}
	var isReminder = 'reminder' === form.dataset.kind;

	form.addEventListener( 'input', function () {
		dirty = true;
	} );
	form.addEventListener( 'change', function () {
		dirty = true;
	} );

	// Messages only: the send button follows the send-now / schedule choice.
	var sendBtn = document.getElementById( 'amet-send' );
	if ( sendBtn ) {
		form.querySelectorAll( 'input[name="send_mode"]' ).forEach( function ( r ) {
			r.addEventListener( 'change', function () {
				sendBtn.textContent = 'later' === this.value ? __( 'Schedule message', 'attendee-mailer-for-event-tickets' ) : __( 'Send message', 'attendee-mailer-for-event-tickets' );
			} );
		} );
	}

	var summaryEl = document.getElementById( 'amet-summary' );
	var listEl = document.getElementById( 'amet-recipient-list' );
	var showBtn = document.getElementById( 'amet-show-recipients' );
	var subject = document.getElementById( 'amet-subject' );
	var frame = document.getElementById( 'amet-preview' );
	var previewSubject = document.getElementById( 'amet-preview-subject' );
	var testBtn = document.getElementById( 'amet-test' );
	var testResult = document.getElementById( 'amet-test-result' );
	var sendable = 0;
	var lastField = 'body';

	function editor() {
		return window.tinymce && tinymce.get( 'amet_body' ) && ! tinymce.get( 'amet_body' ).isHidden() ? tinymce.get( 'amet_body' ) : null;
	}

	function post( action, extra ) {
		if ( window.tinymce ) {
			tinymce.triggerSave();
		}
		var data = new FormData( form );
		data.set( 'action', action );
		data.set( 'nonce', AMET.nonce );
		Object.keys( extra || {} ).forEach( function ( k ) {
			data.set( k, extra[ k ] );
		} );
		return fetch( AMET.ajax, { method: 'POST', body: data, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} );
	}

	function debounce( fn, ms ) {
		var t;
		return function () {
			clearTimeout( t );
			t = setTimeout( fn, ms );
		};
	}

	function esc( s ) {
		var d = document.createElement( 'div' );
		d.textContent = null == s ? '' : String( s );
		return d.innerHTML;
	}

	function refreshRecipients() {
		// All-events reminders have no single event to count.
		if ( ! summaryEl ) {
			refreshPreview();
			return;
		}
		summaryEl.textContent = __( 'Counting recipients…', 'attendee-mailer-for-event-tickets' );
		var show = ! listEl.hidden;
		post( 'amet_recipients', { show: show ? 1 : '' } ).then( function ( res ) {
			if ( ! res.success ) {
				summaryEl.textContent = ( res.data && res.data.message ) || __( 'Could not count recipients.', 'attendee-mailer-for-event-tickets' );
				return;
			}
			var s = res.data.summary;
			sendable = s.sendable;
			/* translators: %d: number of attendees. */
			var parts = [ sprintf( _n( '%d attendee matched', '%d attendees matched', s.matched, 'attendee-mailer-for-event-tickets' ), s.matched ) ];
			if ( s.duplicates ) {
				/* translators: %d: number of addresses. */
				parts.push( sprintf( _n( '%d duplicate address merged', '%d duplicate addresses merged', s.duplicates, 'attendee-mailer-for-event-tickets' ), s.duplicates ) );
			}
			if ( s.opted_out ) {
				/* translators: %d: number of people. */
				parts.push( sprintf( _n( '%d person opted out', '%d people opted out', s.opted_out, 'attendee-mailer-for-event-tickets' ), s.opted_out ) );
			}
			if ( s.invalid ) {
				/* translators: %d: number of attendees. */
				parts.push( sprintf( _n( '%d attendee with no valid email', '%d attendees with no valid email', s.invalid, 'attendee-mailer-for-event-tickets' ), s.invalid ) );
			}
			/* translators: %d: number of emails. */
			summaryEl.innerHTML = '<strong>' + esc( sprintf( _n( '%d email will be sent', '%d emails will be sent', s.sendable, 'attendee-mailer-for-event-tickets' ), s.sendable ) ) + '</strong> · ' + esc( parts.join( ' · ' ) );
			if ( show && res.data.list ) {
				renderList( res.data.list );
			}
			refreshPreview();
		} );
	}

	function renderList( list ) {
		if ( ! list.length ) {
			listEl.innerHTML = '<p>' + esc( __( 'No recipients.', 'attendee-mailer-for-event-tickets' ) ) + '</p>';
			return;
		}
		var rows = list.map( function ( r ) {
			return '<tr><td>' + esc( r.name ) + '</td><td>' + esc( r.email ) + '</td><td>' + esc( r.tickets ) + '</td><td>' + ( r.opted_out ? '<span class="amet-badge amet-badge--skipped">' + esc( __( 'Opted out', 'attendee-mailer-for-event-tickets' ) ) + '</span>' : '' ) + '</td></tr>';
		} );
		listEl.innerHTML = '<table class="widefat striped amet-table"><thead><tr><th>' + esc( __( 'Name', 'attendee-mailer-for-event-tickets' ) ) + '</th><th>' + esc( __( 'Email', 'attendee-mailer-for-event-tickets' ) ) + '</th><th>' + esc( __( 'Tickets', 'attendee-mailer-for-event-tickets' ) ) + '</th><th></th></tr></thead><tbody>' + rows.join( '' ) + '</tbody></table>';
	}

	if ( showBtn ) {
		showBtn.addEventListener( 'click', function () {
			listEl.hidden = ! listEl.hidden;
			showBtn.textContent = listEl.hidden ? __( 'Show recipients', 'attendee-mailer-for-event-tickets' ) : __( 'Hide recipients', 'attendee-mailer-for-event-tickets' );
			if ( ! listEl.hidden ) {
				listEl.innerHTML = '<p>' + esc( __( 'Loading…', 'attendee-mailer-for-event-tickets' ) ) + '</p>';
				refreshRecipients();
			}
		} );
	}

	form.querySelectorAll( '.amet-filters input' ).forEach( function ( input ) {
		input.addEventListener( 'change', debounce( refreshRecipients, 250 ) );
	} );

	var refreshPreview = debounce( function () {
		post( 'amet_preview' ).then( function ( res ) {
			if ( res.success ) {
				previewSubject.textContent = res.data.subject;
				frame.srcdoc = res.data.html;
			}
		} );
	}, 500 );

	// Reminders: the preview event (all-events reminders) and the service setting change the preview and count.
	var previewEvent = document.getElementById( 'amet-preview-event' );
	if ( previewEvent ) {
		previewEvent.addEventListener( 'change', refreshPreview );
	}
	var service = form.querySelector( 'input[name="service"]' );
	if ( service ) {
		service.addEventListener( 'change', function () {
			refreshPreview();
			if ( 'function' === typeof refreshRecipients ) {
				refreshRecipients();
			}
		} );
	}

	subject.addEventListener( 'input', refreshPreview );
	subject.addEventListener( 'focus', function () {
		lastField = 'subject';
	} );
	var textarea = document.getElementById( 'amet_body' );
	textarea.addEventListener( 'input', refreshPreview );
	textarea.addEventListener( 'focus', function () {
		lastField = 'body';
	} );

	function hookEditor( ed ) {
		if ( 'amet_body' !== ed.id ) {
			return;
		}
		ed.on( 'input keyup change SetContent', refreshPreview );
		ed.on( 'input change', function () {
			dirty = true;
		} );
		ed.on( 'focus', function () {
			lastField = 'body';
		} );
	}
	if ( window.tinymce ) {
		if ( tinymce.get( 'amet_body' ) ) {
			hookEditor( tinymce.get( 'amet_body' ) );
		}
		tinymce.on( 'AddEditor', function ( e ) {
			hookEditor( e.editor );
		} );
	}

	function insertAtCursor( el, text ) {
		var start = el.selectionStart || 0;
		var end = el.selectionEnd || 0;
		el.value = el.value.slice( 0, start ) + text + el.value.slice( end );
		el.selectionStart = el.selectionEnd = start + text.length;
		el.focus();
	}

	form.querySelectorAll( '.amet-tag' ).forEach( function ( btn ) {
		btn.addEventListener( 'mousedown', function ( e ) {
			e.preventDefault(); // Keep focus where it was.
		} );
		btn.addEventListener( 'click', function () {
			var tag = btn.dataset.tag;
			if ( 'subject' === lastField ) {
				insertAtCursor( subject, tag );
			} else if ( editor() ) {
				editor().execCommand( 'mceInsertContent', false, tag );
			} else {
				insertAtCursor( textarea, tag );
			}
			refreshPreview();
		} );
	} );

	testBtn.addEventListener( 'click', function () {
		testBtn.disabled = true;
		testResult.textContent = __( 'Sending…', 'attendee-mailer-for-event-tickets' );
		post( 'amet_test' ).then( function ( res ) {
			testResult.textContent = ( res.data && res.data.message ) || ( res.success ? __( 'Sent.', 'attendee-mailer-for-event-tickets' ) : __( 'Failed.', 'attendee-mailer-for-event-tickets' ) );
		} ).catch( function () {
			testResult.textContent = __( 'Failed.', 'attendee-mailer-for-event-tickets' );
		} ).finally( function () {
			testBtn.disabled = false;
		} );
	} );

	// Remember which button was clicked, for browsers without SubmitEvent.submitter.
	var lastSubmit = null;
	form.querySelectorAll( 'button[type="submit"]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			lastSubmit = btn;
		} );
	} );

	form.addEventListener( 'submit', function ( e ) {
		if ( window.tinymce ) {
			tinymce.triggerSave();
		}
		var submitter = e.submitter || lastSubmit;
		lastSubmit = null;
		if ( ( submitter && 'draft' === submitter.value ) || 'draft' === document.getElementById( 'amet-do' ).value ) {
			dirty = false;
			return;
		}
		if ( isReminder ) {
			dirty = false;
			return;
		}
		var later = form.querySelector( 'input[name="send_mode"]:checked' ).value === 'later';
		var msg = __( 'Schedule this message? Recipients are worked out when it starts sending.', 'attendee-mailer-for-event-tickets' );
		if ( ! later ) {
			/* translators: %d: number of recipients. */
			msg = sprintf( _n( 'Send this message to %d recipient now?', 'Send this message to %d recipients now?', sendable, 'attendee-mailer-for-event-tickets' ), sendable );
		}
		if ( ! window.confirm( msg ) ) {
			e.preventDefault();
			return;
		}
		dirty = false;
	} );

	refreshRecipients();
}() );
