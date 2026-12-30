=== Attendee Mailer for Event Tickets ===
Contributors: amontech
Tags: event tickets, attendees, email, reminders, rsvp
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Email the attendees of your Event Tickets events: filtered messages, scheduling, automatic reminders, delivery logs and one-click unsubscribe.

== Description ==

Event Tickets can sell tickets and take RSVPs, but it can't email the people who registered. Attendee Mailer adds that, working with the attendee data Event Tickets already has.

**Messages**

* Write a message to the attendees of any event, with a live preview and a test send to yourself.
* Choose who gets it: by ticket type, RSVP answer (going / not going), check-in status and order status. A live count shows how many emails will go out.
* Brand it with your logo and accent colour, turn links into buttons, or use your own layout from your theme.
* Personalise it with merge tags such as `{attendee_first_name}`, `{event_title}`, `{event_date}`, `{event_venue}` and `{my_tickets_link}`. Wrap optional text in `{if:event_venue}…{/if}` to show it only when there is a value.
* Insert any of the event's custom fields with `{meta:KEY}`, for example a Zoom link stored in `zoom_url`.
* Add-to-calendar links: `{add_to_calendar_link}` (an .ics file for Apple Calendar, Outlook and Google Calendar) and `{google_calendar_link}`.
* Show the end and the timezone with `{event_end_date}`, `{event_end_time}` and `{event_timezone}` (e.g. "EST").
* Online events (The Events Calendar Pro): `{virtual_url}` and `{virtual_button_text}` insert the meeting link and its button text.
* Send now, schedule for later, or save as a draft. Drafts and scheduled messages can be edited, and any message can be copied as a new one.
* Select attendees on the Event Tickets Attendees screen and use the **Email selected attendees** bulk action to message exactly those people.

**Automatic reminders**

* Create as many reminders as you like, each for one event or for all events: for example 1 day before the start, 2 hours before, or a thank-you and survey 1 hour after the end.
* Each reminder has its own recipients, subject and message, and can be turned on or off.
* Reminders follow date changes, skip times that have already passed, and are not sent once the event has started (or ended, for reminders during the event).
* Optionally also send a reminder to people who register after it went out, until the event starts.
* Events can opt out of the all-events reminders.
* Limit an all-events reminder to events in some categories, with some tags or with some organizers.
* If custom code changes which reminders apply to an event (the `amet_event_reminder_rules` filter), the event's reminder box and the Reminders page say so.

**Delivery**

* Emails are sent in the background with a per-minute limit, batches and automatic retries, so large lists don't time out or overload your mail provider.
* Each message has a delivery log with counters, a progress bar, "resend failed" and a CSV export.
* Uses Action Scheduler (bundled with Event Tickets) when available, otherwise WP-Cron.

**Unsubscribe and privacy**

* Every email has an unsubscribe link: stop one event's reminders, all messages about one event, or all event messages. With an SMTP or mail service, there is also a one-click List-Unsubscribe header for Gmail, Outlook and Apple Mail.
* Opt-outs can be viewed, added and removed by editors.
* Integrates with the WordPress personal data exporter and eraser. Erasing keeps a one-way hash of the address so the person stays unsubscribed.

**Works with**

* Event Tickets with **Tickets Commerce** and/or **RSVP**. The Events Calendar is optional (needed for reminders, which use event dates).
* WooCommerce tickets (Event Tickets Plus) are not supported yet.

== Installation ==

1. Install and activate Event Tickets, then this plugin.
2. Go to **Events → Messaging Settings** (or **Tickets → Messaging Settings** without The Events Calendar) to set the sender name and address, sending speed and unsubscribe footer.
3. Go to **Events → Attendee Messages** to write your first message.
4. To send automatic reminders, add them under **Attendee Messages → Reminders**, then turn on **Send automatic reminders** in Messaging Settings.

For reliable delivery, send email through an SMTP server or mail service (for example with the WP Mail SMTP plugin) using an address on your own domain with SPF and DKIM set up.

== Frequently Asked Questions ==

= How fast are emails sent? =

By default 30 per minute, in batches of 20. Change this under **Messaging Settings → Sending** to match your mail provider's limits. Sending runs in the background; while a message's page is open, it also keeps sending from the browser.

= My scheduled messages and reminders go out late. =

Background sending depends on WP-Cron or Action Scheduler, which only run when the site gets visits. On low-traffic sites, set up a real server cron job that runs WP-Cron every few minutes.

= Who receives a message? =

Recipients are worked out when sending starts, so a scheduled message or reminder also reaches people who registered after it was created. Each address gets one email even if it holds several tickets.

= What about people who register after a reminder was sent? =

By default they don't get it: a reminder goes to the people registered when it is sent. To change that, tick **Also send to people who register after this reminder went out (until the event starts)** on the reminder. New registrants who match the reminder's recipients then get it within a few minutes of registering, or of their order being completed for paid tickets. They are added to the same reminder, so its delivery log shows them, and nobody gets it twice. This stops when the event starts, and reminders sent after the start are never sent late. Unpaid orders are not included until they are completed. People who unsubscribed are skipped and shown as "Opted out" in the delivery log.

= Can an all-events reminder go to only some events? =

Yes. When you edit a reminder for **All events (site-wide)**, tick categories, tags or organizers to limit it. Leave a list unticked for no limit. When you tick more than one list, an event must match each of them (for example, category "Online" *and* organizer "Jo"). A category also includes its subcategories. The reminders list shows the limit, for example "All events in: Behind the Mic".

When an event's categories, tags or organizers change, its reminders are planned again. Planned sends for events that no longer match are cancelled with the reason "Event no longer matches the reminder's categories, tags or organizers".

= The Reminders page says rules are "modified by custom code". =

A theme or plugin on your site uses the `amet_event_reminder_rules` filter to add, remove or change reminders for some events. Reminders follow the changed rules, so an "All events (site-wide)" reminder may not go to every event. The notice lists the affected upcoming events, and each event's "Attendee reminders" box shows what was added, removed or changed. To change this, edit the code that uses the filter.

= How do I use an event's custom fields in a message? =

Write `{meta:KEY}`, where KEY is the custom field's name: for example `{meta:zoom_url}` or `{meta:room}`. It works in the subject, the body, and `{if:meta:KEY}…{/if}` blocks. If the field name ends in `_url` or `_link`, the value is treated as a link, so you can use it in a link's address: `<a href="{meta:zoom_url}">Join</a>`. Other values are inserted as plain text.

Field names starting with an underscore (`_`) are private to plugins and stay empty unless a developer allows them with the `amet_allowed_meta_key` filter. Fields holding lists or other structured data stay empty.

Tags added by code through the `amet_merge_tags` filter appear in the tag picker under "Custom".

= How do attendees add the event to their calendar? =

Link to `{add_to_calendar_link}`, which downloads the event as an .ics file that Apple Calendar, Outlook, Google Calendar and most other calendar apps can open, or to `{google_calendar_link}`, which opens Google Calendar with the event filled in. For example: `<a href="{add_to_calendar_link}">Add to calendar</a> · <a href="{google_calendar_link}">Google Calendar</a>`. Both use The Events Calendar's own export links, so they include the same details as the "Add to calendar" buttons on the event page. The event must be published for the links to work.

= Which timezone do the event dates and times use? =

The same one The Events Calendar shows on your site: the event's own timezone, or the site timezone if you set **Events → Settings → Display → Timezone settings** to show all events in the site timezone. `{event_timezone}` is that timezone's abbreviation at the event's start, for example "EST" or "EDT", so you can write `{event_time}–{event_end_time} {event_timezone}`. For all-day events `{event_time}`, `{event_end_time}` and `{event_timezone}` are empty.

= How do I send the meeting link for an online event? =

With The Events Calendar Pro's virtual events, use `{virtual_url}` for the event's video or meeting link (a connected Zoom, Webex, Microsoft Teams or Google Meet meeting's join link is used when there is no video link), and `{virtual_button_text}` for its button text. Both are empty when the event is not marked as virtual, so you can wrap them: `{if:virtual_url}<a href="{virtual_url}">Join online</a>{/if}`. The tags appear in the tag picker under "Online event" when Pro is active.

Without Pro, store the link in a custom field and use `{meta:KEY}` instead.

= Can people stop reminders but keep other messages? =

Yes. The unsubscribe page offers three choices: **Only automatic reminders about** the event, **All messages about** the event, or **All event messages** from the site. When the link comes from a reminder, the first choice is preselected; the one-click unsubscribe in Gmail, Outlook and Apple Mail also stops only that event's reminders. Editors can add reminder-only opt-outs under **Opt-outs**, and WP-CLI has `wp attendee-mailer optout add EMAIL --event=ID --reminders`.

= Can a reminder reach people who unsubscribed from general messages? =

Yes, if you tick **Service message** on the reminder. Use it for reminders that carry access details, such as the meeting link for an online session, so registrants don't lose them by unsubscribing from your other messages. A service reminder still skips people who unsubscribed from that event, or from that event's reminders. It always ends with a short note: "You are getting this reminder because you registered for … Stop reminders for this event."

= Does unsubscribing stop ticket confirmations? =

No. It only stops messages sent by this plugin. Ticket and order emails from Event Tickets are not affected.

= Can I add my logo and colours? =

Yes. Under **Messaging Settings → Email design**, choose a header logo from the Media Library, its width, and an accent colour. The accent colour is used for links, buttons and a thin bar across the top of each email. If links in that colour would be hard to read on white, they use a darker shade of it.

To turn a link into a button, click in the link in the message editor and choose **Formats → Button**. Buttons use the accent colour (or blue when none is set), with white or dark text, whichever reads better. In the Text tab, add `class="amet-button"` to the link.

= Can I change the email layout? =

Yes. Copy `templates/email-wrapper.php` from the plugin to `yourtheme/attendee-mailer/email-wrapper.php` and edit it there; a child theme's copy is used first. Your copy keeps working across plugin updates. It receives `$content` (the message, already rendered), `$subject` and `$brand` (logo and colours from Email design). Developers can also use the `amet_email_template` filter to load another file, or `amet_email_html` to change the finished HTML.

= Who can send messages? =

Users who can edit others' posts and manage the event's attendees. Change the capability with the `amet_capability` filter. Reminders for all events can only be created by administrators.

= Can I test without emailing attendees? =

Use **Send a test to me** on the message or reminder screen. It uses the event's real details and its first attendee's name and tickets, goes only to your own address, and is not recorded in History; its unsubscribe link is for your own address. For a reminder for all events, choose which event to preview and test with. Developers can add `define( 'AMET_MAIL_CAPTURE', true );` to wp-config.php to write this plugin's emails to files instead of sending them (set `AMET_CAPTURE_DIR` to choose the folder, ideally outside the web root). Automatic reminders are paused while capture mode is on.

= Does it work with recurring events and series? =

Not fully yet, and it has not been tested with The Events Calendar Pro. Reminders are planned from an event's start date as stored on the event. With Pro, a recurring event keeps all its occurrences under one event, so reminders are planned for the first occurrence only, not for each later one. Changing one occurrence re-plans the event as a whole. Series Passes (tickets sold for a whole series) belong to the series rather than to an event, so you can message their holders, but automatic reminders don't apply to them.

For a session that repeats, for example every month, create each session as its own event with its own tickets, for example by duplicating last month's event. Each event then gets its own reminders, and an all-events reminder limited to the sessions' category covers every new session automatically.

= Can the plugin update itself automatically? =

Yes, through WordPress itself: on the **Plugins** screen, click **Enable auto-updates** in the plugin's row. WordPress then installs new versions of this plugin automatically. The plugin doesn't turn this on by itself; it's your choice.

= Does it work with WooCommerce tickets? =

Not yet. It supports Tickets Commerce and RSVP. WooCommerce support may come in a future version.

== Developers ==

All hooks start with `amet_`. Put examples in a small plugin or your theme's functions.php.

= Filters =

**amet_merge_tags** `( array $values, array $recipient, int $event_id, int $message_id )` — add or change merge tag values. New tags appear in the tag picker under "Custom".

    add_filter( 'amet_merge_tags', function ( $values, $recipient, $event_id ) {
        $values['host_name'] = get_post_meta( $event_id, 'host', true );
        return $values;
    }, 10, 3 );

**amet_allowed_meta_key** `( bool $allowed, string $key, int $event_id )` — allow a private (underscore) custom field in `{meta:KEY}`, or block a public one.

    add_filter( 'amet_allowed_meta_key', fn( $ok, $key ) => '_zoom_url' === $key ? true : $ok, 10, 2 );

**amet_event_reminder_rules** `( array $rules, int $event_id )` — add, remove or change the reminders that apply to an event. Keys are reminder IDs (`p` + post ID). The event's reminder box and the Reminders page show a notice when this changes anything.

    add_filter( 'amet_event_reminder_rules', function ( $rules, $event_id ) {
        return has_term( 'private', 'tribe_events_cat', $event_id ) ? array() : $rules;
    }, 10, 2 );

**amet_reminder_skip** `( bool $skip, int $event_id, string $rule_key, array $rule )` — return true to skip a reminder that is due (recorded as "Skipped by a site filter").

**amet_valid_order_statuses** `( string[] $statuses )` — order statuses that count as confirmed by default. Default `array( 'completed' )`.

    add_filter( 'amet_valid_order_statuses', fn( $s ) => array_merge( $s, array( 'pending' ) ) );

**amet_matching_attendees** `( array $rows, int $event_id, array $filters )` — change the attendees a message or reminder goes to, before duplicates are merged.

**amet_is_opted_out** `( bool $opted_out, string $email, int $event_id, array $context )` — override the opt-out check. `$context` has `type` (`message` or `reminder`) and `service` (bool).

**amet_capability** `( string $cap )` — capability needed to message attendees. Default `edit_others_posts`.

    add_filter( 'amet_capability', fn() => 'manage_options' );

**amet_user_can_message** `( bool $can, int $event_id, int $user_id )` — final say on whether a user may message an event's attendees.

**amet_email_template** `( string $path )` — the email layout file. By default it is `yourtheme/attendee-mailer/email-wrapper.php` when the theme has one, else the plugin's own.

    add_filter( 'amet_email_template', fn() => WP_CONTENT_DIR . '/email-layouts/attendee.php' );

**amet_email_html** `( string $html, string $content, array $values )` — change or replace the email's finished HTML.

**amet_email_headers** `( string[] $headers, string $to, array $context )` — change the email headers, for example to add a Bcc.

    add_filter( 'amet_email_headers', function ( $headers ) {
        $headers[] = 'Bcc: archive@example.com';
        return $headers;
    } );

**amet_now** `( int $timestamp )` — the current time used for scheduling. For tests only.

= Actions =

**amet_message_created** `( int $message_id, array $args )` — a message or reminder was created and is about to send or was scheduled.

**amet_message_finished** `( int $message_id )` — a message finished sending. It can fire again for a reminder that later sends to late registrants.

    add_action( 'amet_message_finished', function ( $id ) {
        error_log( "Attendee Mailer message $id finished" );
    } );

**amet_late_recipients_added** `( int $message_id, int $added )` — late registrants were added to a reminder that had already been sent.

**amet_reminder_rescheduled** `( int $event_id, string $rule_key, string $old_start_utc, string $new_start_utc )` — an event's date changed, so a planned reminder was cancelled and planned again for the new date.

= Constants (wp-config.php) =

    define( 'AMET_MAIL_CAPTURE', true );                    // write emails to files instead of sending; pauses reminders
    define( 'AMET_CAPTURE_ALLOW', 'me@example.com, you@example.com' ); // still deliver to these addresses
    define( 'AMET_CAPTURE_DIR', '/home/site/amet-capture' ); // folder for captured emails, ideally outside the web root
    define( 'AMET_CAPTURE_REMINDERS', true );               // plan and "send" reminders in capture mode too

= WP-CLI =

    wp attendee-mailer attendees 123 --rsvp=going --format=table   # attendees and recipient summary
    wp attendee-mailer send_test 123 --to=me@example.com           # test email with the first attendee's data
    wp attendee-mailer run --long                                  # run the sending queue now (for a server cron)
    wp attendee-mailer status 45                                   # a message's delivery counts
    wp attendee-mailer reminders plan 123                          # plan reminders (all upcoming events without an ID)
    wp attendee-mailer reminders list                              # planned reminders
    wp attendee-mailer token encode me@example.com --event=123     # make or check an unsubscribe token
    wp attendee-mailer optout add me@example.com --event=123 --reminders
    wp attendee-mailer optout list

== Screenshots ==

1. Writing a message with recipient filters, merge tags and a live preview.
2. A message's delivery log with progress and counters.
3. The Reminders list.
4. Editing a reminder.
5. Reminders and planned sends on the event edit screen.

== Changelog ==

= 1.2.0 =
* New: Email design settings: a header logo (with width) and an accent colour for links, buttons and a bar across the top of each email. Links use a darker shade when needed to stay readable.
* New: Formats → Button in the message editor turns a link into a button.
* New: themes can override the email layout with `yourtheme/attendee-mailer/email-wrapper.php`; new `amet_email_template` filter.

= 1.1.1 =
* Fix: saving a reminder or draft limited to a ticket type with no attendees yet cleared the limit, so the email went to every ticket type. The edit screens now list all of the event's ticket types, and saved ones that no longer exist.
* Fix: a saved RSVP answer or order status that no current attendee matches is no longer reset when you save.

= 1.1.0 =
* New: limit an all-events reminder to some event categories, tags or organizers.
* New: `{meta:KEY}` merge tag for an event's custom fields, with the `amet_allowed_meta_key` filter for private (underscore) fields.
* Docs: a Developers section listing every filter, action, constant and WP-CLI command, with examples.
* New: choose the event used to preview and test an all-events reminder (defaults to an upcoming event in the reminder's categories, tags or organizers).
* Fix: the unsubscribe link in a preview or test email was the first attendee's, so clicking it in a test unsubscribed that attendee. It is now for the person testing.
* Docs: how reminders behave with recurring events and Series Passes (first occurrence only, not tested with Pro), and how to turn on automatic updates.
* New: unsubscribe from one event's automatic reminders only, from the unsubscribe page, one-click unsubscribe, the Opt-outs screen or WP-CLI (`--reminders`).
* New: per-reminder "Service message" option: sent even to people who unsubscribed from all event messages (but not from that event), always with a short opt-out note.
* Database: the opt-out table gets a `kind` column (upgraded automatically).
* New: per-reminder option to also send it to people who register after it went out, until the event starts.
* New: `{add_to_calendar_link}` (.ics) and `{google_calendar_link}` merge tags.
* New: `{event_end_date}`, `{event_end_time}` and `{event_timezone}` merge tags.
* New: `{virtual_url}` and `{virtual_button_text}` merge tags for The Events Calendar Pro's virtual events.
* New: tags added through the `amet_merge_tags` filter appear in the tag picker under "Custom".
* New: a notice in the event's reminder box and on the Reminders page when custom code (the `amet_event_reminder_rules` filter) changes which reminders apply.

= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 1.2.0 =
Brand your emails with a header logo and an accent colour, turn links into buttons, or use your own email layout from your theme. Emails look the same as before until you set these.

= 1.1.1 =
Fixes reminders and drafts losing their ticket type limit when saved. Check the recipients of reminders limited to one ticket type.

= 1.1.0 =
Limit all-events reminders by category, tag or organizer; new merge tags for custom fields, online events, end times, timezones and calendar links; late registrants; reminder-only and service-message opt-outs. Updates the opt-out table automatically.

= 1.0.0 =
First public release.
