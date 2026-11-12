# Attendee Mailer for Event Tickets

A free WordPress plugin to email the attendees of [Event Tickets](https://wordpress.org/plugins/event-tickets/) events (Tickets Commerce and RSVP):

- Filtered messages with merge tags, live preview and test send
- Drafts, scheduling and background sending with retries and rate limits
- Automatic reminders, per event or for all events
- Delivery logs and CSV export
- Unsubscribe links, one-click List-Unsubscribe and opt-out management
- WordPress personal data export and erase

See [`readme.txt`](readme.txt) for the full description, FAQ and changelog.

## Development

- Requires WordPress 6.5+, PHP 7.4+ and Event Tickets.
- Build a release zip with the files not listed in `.distignore`.
- `assets-wporg/` holds the WordPress.org banner and icon (they go in the SVN `assets/` folder, not the plugin zip).
- Set `define( 'AMET_MAIL_CAPTURE', true );` in `wp-config.php` to write the plugin's emails to files instead of sending them while testing.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
