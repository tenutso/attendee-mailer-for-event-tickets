<?php
/**
 * Database tables, secret key and schema upgrades.
 */

namespace AttendeeMailer;

defined( 'ABSPATH' ) || exit;

class Install {

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'amet_' . $name;
	}

	public static function maybe_upgrade() {
		if ( (int) get_option( 'amet_db_version' ) !== AMET_DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate    = $wpdb->get_charset_collate();
		$messages   = self::table( 'messages' );
		$recipients = self::table( 'recipients' );
		$optouts    = self::table( 'optouts' );
		$reminders  = self::table( 'reminders' );

		dbDelta( "CREATE TABLE $messages (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			type VARCHAR(20) NOT NULL DEFAULT 'manual',
			event_id BIGINT(20) UNSIGNED NOT NULL,
			rule_key VARCHAR(20) NULL,
			subject TEXT NOT NULL,
			body LONGTEXT NOT NULL,
			filters LONGTEXT NULL,
			status VARCHAR(20) NOT NULL,
			scheduled_at DATETIME NULL,
			expires_at DATETIME NULL,
			started_at DATETIME NULL,
			finished_at DATETIME NULL,
			total INT(11) NOT NULL DEFAULT 0,
			sent INT(11) NOT NULL DEFAULT 0,
			failed INT(11) NOT NULL DEFAULT 0,
			skipped INT(11) NOT NULL DEFAULT 0,
			waiting INT(11) NOT NULL DEFAULT 0,
			created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY event_status (event_id,status),
			KEY status_sched (status,scheduled_at)
		) $collate;" );

		dbDelta( "CREATE TABLE $recipients (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			message_id BIGINT(20) UNSIGNED NOT NULL,
			email VARCHAR(190) NULL,
			email_hash CHAR(64) NOT NULL,
			name VARCHAR(190) NULL,
			attendee_ids TEXT NULL,
			order_ids TEXT NULL,
			ticket_names TEXT NULL,
			ticket_count SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
			context LONGTEXT NULL,
			status VARCHAR(12) NOT NULL,
			skip_reason VARCHAR(30) NULL,
			attempts TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
			next_attempt_at DATETIME NULL,
			last_error TEXT NULL,
			sending_at DATETIME NULL,
			sent_at DATETIME NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY msg_email (message_id,email_hash),
			KEY msg_status (message_id,status,next_attempt_at),
			KEY email_hash (email_hash),
			KEY sending_at (sending_at)
		) $collate;" );

		dbDelta( "CREATE TABLE $optouts (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			email VARCHAR(190) NULL,
			email_hash CHAR(64) NOT NULL,
			event_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			kind VARCHAR(12) NOT NULL DEFAULT 'all',
			source VARCHAR(20) NOT NULL DEFAULT '',
			message_id BIGINT(20) UNSIGNED NULL,
			created_by BIGINT(20) UNSIGNED NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY hash_event_kind (email_hash,event_id,kind)
		) $collate;" );
		self::drop_index( $optouts, 'hash_event' ); // 1.0 key without kind; dbDelta never drops keys.

		dbDelta( "CREATE TABLE $reminders (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			event_id BIGINT(20) UNSIGNED NOT NULL,
			rule_key VARCHAR(20) NOT NULL,
			event_start_utc DATETIME NOT NULL,
			due_at DATETIME NOT NULL,
			status VARCHAR(12) NOT NULL,
			skip_reason VARCHAR(40) NULL,
			message_id BIGINT(20) UNSIGNED NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY once (event_id,rule_key,event_start_utc),
			KEY due (status,due_at)
		) $collate;" );

		if ( ! get_option( 'amet_secret' ) ) {
			add_option( 'amet_secret', bin2hex( random_bytes( 32 ) ), '', 'no' );
		}
		update_option( 'amet_db_version', AMET_DB_VERSION );
	}


	/**
	 * Drop an index if it exists.
	 */
	private static function drop_index( $table, $index ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $index ) );
		if ( $exists ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i', $table, $index ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	public static function deactivate() {
		Queue\Scheduler::unschedule_all();
		wp_clear_scheduled_hook( 'amet_daily' );
		wp_clear_scheduled_hook( 'amet_hourly' );
	}
}
