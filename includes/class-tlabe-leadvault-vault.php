<?php
/**
 * Failsafe Local Lead Backup, Failure Logger, and Single-Site Alert Dispatcher.
 *
 * Stores form submissions in a dedicated indexed custom database table
 * ({prefix}tlabe_leadvault_entries) with configurable 30/60/90-day auto-purge
 * so wp_posts and wp_postmeta never bloat. Hooks wp_mail_failed and
 * webhook/form failure events to flag broken submissions in wp-admin and
 * optionally notify Slack or Discord webhooks.
 *
 * @package Tlabe_LeadVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Tlabe_LeadVault_Vault
 */
class Tlabe_LeadVault_Vault {

	/**
	 * Track the most recent entry ID created in the current PHP request
	 * so subsequent wp_mail_failed or webhook error hooks can flag it.
	 *
	 * @var int|null
	 */
	private $last_entry_id = null;

	/**
	 * Return the full prefixed custom table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'tlabe_leadvault_entries';
	}

	/**
	 * Create or update the indexed custom database table via dbDelta.
	 *
	 * @return void
	 */
	public static function create_table() {
		global $wpdb;

		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			external_entry_hash VARCHAR(64) NOT NULL,
			provider VARCHAR(32) NOT NULL,
			external_form_id VARCHAR(120) NOT NULL,
			form_name VARCHAR(255) NOT NULL DEFAULT '',
			delivery_status VARCHAR(32) NOT NULL DEFAULT 'delivered',
			lead_status VARCHAR(24) NOT NULL DEFAULT 'new',
			conversion_value DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			error_message TEXT NULL,
			webhook_target_url VARCHAR(500) NULL,
			webhook_http_status SMALLINT(5) UNSIGNED NULL,
			utm_source VARCHAR(191) NOT NULL DEFAULT '',
			utm_medium VARCHAR(191) NOT NULL DEFAULT '',
			utm_campaign VARCHAR(191) NOT NULL DEFAULT '',
			utm_term VARCHAR(191) NOT NULL DEFAULT '',
			utm_content VARCHAR(191) NOT NULL DEFAULT '',
			gclid VARCHAR(191) NOT NULL DEFAULT '',
			fbclid VARCHAR(191) NOT NULL DEFAULT '',
			wbraid VARCHAR(191) NOT NULL DEFAULT '',
			gbraid VARCHAR(191) NOT NULL DEFAULT '',
			msclkid VARCHAR(191) NOT NULL DEFAULT '',
			ttclid VARCHAR(191) NOT NULL DEFAULT '',
			channel VARCHAR(32) NOT NULL DEFAULT 'direct',
			landing_url TEXT NULL,
			referrer TEXT NULL,
			payload_json LONGTEXT NULL,
			submitted_at DATETIME NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY idx_entry_hash (external_entry_hash),
			KEY idx_provider_form (provider, external_form_id),
			KEY idx_delivery_status (delivery_status),
			KEY idx_lead_status (lead_status),
			KEY idx_submitted_at (submitted_at),
			KEY idx_channel (channel)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Register WordPress hooks for mail failure capture and daily auto-purge.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_mail_failed', array( $this, 'handle_wp_mail_failed' ), 10, 1 );
		add_action( 'tlabe_leadvault_daily_purge_event', array( $this, 'purge_expired_entries' ) );
	}

	/**
	 * Insert a new lead submission record into {prefix}tlabe_leadvault_entries.
	 *
	 * @param array<string, mixed> $data Lead submission data.
	 * @return int Inserted row ID (0 on failure).
	 */
	public function insert_entry( array $data ) {
		global $wpdb;

		$now_gmt = gmdate( 'Y-m-d H:i:s' );
		$hash    = isset( $data['external_entry_hash'] ) && '' !== $data['external_entry_hash']
			? sanitize_text_field( (string) $data['external_entry_hash'] )
			: hash( 'sha256', wp_json_encode( $data ) . '|' . microtime( true ) . '|' . wp_rand() );

		$payload_json = null;
		if ( ! empty( $data['payload'] ) ) {
			$payload_json = wp_json_encode( $data['payload'] );
		}

		$row = array(
			'external_entry_hash' => substr( $hash, 0, 64 ),
			'provider'            => sanitize_key( (string) ( $data['provider'] ?? 'unknown' ) ),
			'external_form_id'    => sanitize_text_field( (string) ( $data['external_form_id'] ?? '0' ) ),
			'form_name'           => sanitize_text_field( (string) ( $data['form_name'] ?? '' ) ),
			'delivery_status'     => $this->sanitize_delivery_status( (string) ( $data['delivery_status'] ?? 'delivered' ) ),
			'lead_status'         => $this->sanitize_lead_status( (string) ( $data['lead_status'] ?? 'new' ) ),
			'conversion_value'    => isset( $data['conversion_value'] ) ? (float) $data['conversion_value'] : 0.00,
			'error_message'       => isset( $data['error_message'] ) ? sanitize_textarea_field( (string) $data['error_message'] ) : null,
			'webhook_target_url'  => isset( $data['webhook_target_url'] ) ? esc_url_raw( (string) $data['webhook_target_url'] ) : null,
			'webhook_http_status' => isset( $data['webhook_http_status'] ) ? absint( $data['webhook_http_status'] ) : null,
			'utm_source'          => sanitize_text_field( (string) ( $data['utm_source'] ?? '' ) ),
			'utm_medium'          => sanitize_text_field( (string) ( $data['utm_medium'] ?? '' ) ),
			'utm_campaign'        => sanitize_text_field( (string) ( $data['utm_campaign'] ?? '' ) ),
			'utm_term'            => sanitize_text_field( (string) ( $data['utm_term'] ?? '' ) ),
			'utm_content'         => sanitize_text_field( (string) ( $data['utm_content'] ?? '' ) ),
			'gclid'               => sanitize_text_field( (string) ( $data['gclid'] ?? '' ) ),
			'fbclid'              => sanitize_text_field( (string) ( $data['fbclid'] ?? '' ) ),
			'wbraid'              => sanitize_text_field( (string) ( $data['wbraid'] ?? '' ) ),
			'gbraid'              => sanitize_text_field( (string) ( $data['gbraid'] ?? '' ) ),
			'msclkid'             => sanitize_text_field( (string) ( $data['msclkid'] ?? '' ) ),
			'ttclid'              => sanitize_text_field( (string) ( $data['ttclid'] ?? '' ) ),
			'channel'             => sanitize_key( (string) ( $data['channel'] ?? 'direct' ) ),
			'landing_url'         => esc_url_raw( (string) ( $data['landing_url'] ?? '' ) ),
			'referrer'            => esc_url_raw( (string) ( $data['referrer'] ?? '' ) ),
			'payload_json'        => $payload_json,
			'submitted_at'        => sanitize_text_field( (string) ( $data['submitted_at'] ?? $now_gmt ) ),
			'created_at'          => $now_gmt,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert( self::table_name(), $row );

		if ( false === $inserted ) {
			return 0;
		}

		$this->last_entry_id = (int) $wpdb->insert_id;
		return $this->last_entry_id;
	}

	/**
	 * Flag an existing entry (or log a standalone mail failure) when wp_mail fails.
	 *
	 * @param \WP_Error $wp_error The WP_Error passed by wp_mail_failed.
	 * @return void
	 */
	public function handle_wp_mail_failed( $wp_error ) {
		if ( ! is_wp_error( $wp_error ) ) {
			return;
		}

		$error_message = sanitize_textarea_field( $wp_error->get_error_message() );

		if ( $this->last_entry_id ) {
			$this->mark_entry_failed( $this->last_entry_id, 'mail_failed', $error_message );
			return;
		}

		$error_data = $wp_error->get_error_data();
		$entry_id   = $this->insert_entry(
			array(
				'provider'         => 'wp_mail',
				'external_form_id' => 'wp_mail_failed',
				'form_name'        => 'WordPress Mailer',
				'delivery_status'  => 'mail_failed',
				'error_message'    => $error_message,
				'payload'          => is_array( $error_data ) ? array(
					'to'      => isset( $error_data['to'] ) ? $error_data['to'] : '',
					'subject' => isset( $error_data['subject'] ) ? $error_data['subject'] : '',
				) : array(),
			)
		);

		if ( $entry_id > 0 ) {
			$this->dispatch_failure_alert( $entry_id, 'mail_failed', $error_message );
		}
	}

	/**
	 * Flag an entry with a mail or webhook delivery failure and optionally alert Slack/Discord.
	 *
	 * @param int                  $entry_id      Entry ID.
	 * @param string               $status        mail_failed or webhook_failed.
	 * @param string               $error_message Human-readable error message.
	 * @param array<string, mixed> $webhook_meta  Optional webhook target_url and http_status.
	 * @return void
	 */
	public function mark_entry_failed( $entry_id, $status, $error_message, array $webhook_meta = array() ) {
		global $wpdb;

		$clean_status = $this->sanitize_delivery_status( $status );
		$clean_error  = sanitize_textarea_field( $error_message );

		$update = array(
			'delivery_status' => $clean_status,
			'error_message'   => $clean_error,
		);

		if ( ! empty( $webhook_meta['target_url'] ) ) {
			$update['webhook_target_url'] = esc_url_raw( (string) $webhook_meta['target_url'] );
		}
		if ( isset( $webhook_meta['http_status'] ) ) {
			$update['webhook_http_status'] = absint( $webhook_meta['http_status'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			self::table_name(),
			$update,
			array( 'id' => absint( $entry_id ) )
		);

		$this->dispatch_failure_alert( absint( $entry_id ), $clean_status, $clean_error, $webhook_meta );
	}

	/**
	 * Mark an entry as delivered after a successful resend.
	 *
	 * @param int $entry_id Entry ID.
	 * @return void
	 */
	public function mark_entry_delivered( $entry_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			self::table_name(),
			array(
				'delivery_status' => 'delivered',
				'error_message'   => null,
			),
			array( 'id' => absint( $entry_id ) )
		);
	}

	/**
	 * Update qualification status and conversion value for a captured lead.
	 *
	 * @param int    $entry_id         Entry ID.
	 * @param string $lead_status      new|qualified|won|lost.
	 * @param float  $conversion_value Monetary conversion value.
	 * @return bool
	 */
	public function update_lead_status( $entry_id, $lead_status, $conversion_value = 0.00 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			self::table_name(),
			array(
				'lead_status'      => $this->sanitize_lead_status( $lead_status ),
				'conversion_value' => max( 0.00, round( (float) $conversion_value, 2 ) ),
			),
			array( 'id' => absint( $entry_id ) ),
			array( '%s', '%f' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Send an optional non-blocking Slack or Discord webhook alert on delivery failures.
	 *
	 * @param int                  $entry_id      Entry ID.
	 * @param string               $failure_type  mail_failed or webhook_failed.
	 * @param string               $error_message Error text.
	 * @param array<string, mixed> $webhook_meta  Optional metadata.
	 * @param bool                 $blocking      Whether to wait for response.
	 * @return array|\WP_Error|null
	 */
	public function dispatch_failure_alert( $entry_id, $failure_type, $error_message, array $webhook_meta = array(), $blocking = false ) {
		$settings    = tlabe_leadvault_get_settings();
		$webhook_url = isset( $settings['alert_webhook_url'] ) ? esc_url_raw( (string) $settings['alert_webhook_url'] ) : '';

		if ( empty( $settings['alert_on_failures'] ) || '' === $webhook_url ) {
			return null;
		}

		$entry     = $entry_id > 0 ? $this->get_entry( $entry_id ) : null;
		$form_name = $entry && ! empty( $entry['form_name'] ) ? $entry['form_name'] : 'WordPress Form';
		$site_name = get_bloginfo( 'name' );
		$vault_url = admin_url( 'admin.php?page=tlabe-leadvault&entry_id=' . absint( $entry_id ) );

		$lines = array(
			sprintf( '[Tlabe Attribution and Lead Backup Alert] %s on %s', strtoupper( $failure_type ), $site_name ),
			sprintf( 'Form: %s', $form_name ),
			sprintf( 'Error: %s', $error_message ),
		);
		if ( ! empty( $webhook_meta['target_url'] ) ) {
			$lines[] = sprintf( 'Target: %s (HTTP %d)', $webhook_meta['target_url'], absint( $webhook_meta['http_status'] ?? 0 ) );
		}
		if ( $entry_id > 0 ) {
			$lines[] = sprintf( 'Lead Backup: %s', $vault_url );
		}

		$message    = implode( "\n", $lines );
		$is_discord = false !== stripos( $webhook_url, 'discord.com/api/webhooks' ) || false !== stripos( $webhook_url, 'discordapp.com/api/webhooks' );
		$body       = $is_discord ? array( 'content' => $message ) : array( 'text' => $message );

		return wp_remote_post(
			$webhook_url,
			array(
				'timeout'     => $blocking ? 5 : 3,
				'blocking'    => (bool) $blocking,
				'redirection' => 2,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( $body ),
			)
		);
	}

	/**
	 * Fetch a single entry by ID.
	 *
	 * @param int $entry_id Entry ID.
	 * @return array<string, mixed>|null
	 */
	public function get_entry( $entry_id ) {
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $table, absint( $entry_id ) ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Query entries for wp-admin Lead Backup table or CSV exports.
	 *
	 * @param array<string, mixed> $args Filter arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public function query_entries( array $args = array() ) {
		global $wpdb;

		$table       = self::table_name();
		$per_page    = isset( $args['per_page'] ) ? max( 1, min( 500, absint( $args['per_page'] ) ) ) : 25;
		$page        = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;
		$offset      = ( $page - 1 ) * $per_page;
		$status      = ! empty( $args['status'] ) ? $this->sanitize_delivery_status( (string) $args['status'] ) : '';
		$lead_status = ! empty( $args['lead_status'] ) ? $this->sanitize_lead_status( (string) $args['lead_status'] ) : '';
		$provider    = ! empty( $args['provider'] ) ? sanitize_key( (string) $args['provider'] ) : '';
		$only_gclid  = ! empty( $args['only_gclid'] );
		$search_term = ! empty( $args['search'] ) ? '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%' : '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i
				WHERE ( %s = "" OR delivery_status = %s )
				AND ( %s = "" OR lead_status = %s )
				AND ( %s = "" OR provider = %s )
				AND ( %d = 0 OR gclid <> "" )
				AND ( %s = "%%" OR form_name LIKE %s OR utm_source LIKE %s OR utm_campaign LIKE %s OR gclid LIKE %s OR fbclid LIKE %s OR error_message LIKE %s )
				ORDER BY submitted_at DESC, id DESC
				LIMIT %d OFFSET %d',
				$table,
				$status,
				$status,
				$lead_status,
				$lead_status,
				$provider,
				$provider,
				$only_gclid ? 1 : 0,
				$search_term,
				$search_term,
				$search_term,
				$search_term,
				$search_term,
				$search_term,
				$search_term,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Return summary counters for the wp-admin Lead Backup header and Dashboard widget.
	 *
	 * @return array<string, int>
	 */
	public function get_summary_counts() {
		global $wpdb;
		$table    = self::table_name();
		$since_7d = gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE delivery_status IN ('mail_failed', 'webhook_failed')", $table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$paid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE channel IN ('paid_search', 'paid_social')", $table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$last_7d = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE submitted_at >= %s', $table, $since_7d )
		);

		return array(
			'total'   => $total,
			'failed'  => $failed,
			'paid'    => $paid,
			'last_7d' => $last_7d,
		);
	}

	/**
	 * Return 30-day lead counts grouped by attribution channel.
	 *
	 * @param int $days Lookback window in days.
	 * @return array<string, int>
	 */
	public function get_channel_breakdown( $days = 30 ) {
		global $wpdb;
		$table = self::table_name();
		$since = gmdate( 'Y-m-d H:i:s', time() - ( absint( $days ) * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT channel, COUNT(*) AS total FROM %i WHERE submitted_at >= %s GROUP BY channel',
				$table,
				$since
			),
			ARRAY_A
		);

		$breakdown = array(
			'paid_search' => 0,
			'paid_social' => 0,
			'organic'     => 0,
			'referral'    => 0,
			'direct'      => 0,
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$ch = sanitize_key( (string) ( $row['channel'] ?? '' ) );
				if ( isset( $breakdown[ $ch ] ) ) {
					$breakdown[ $ch ] = (int) $row['total'];
				}
			}
		}

		return $breakdown;
	}

	/**
	 * Delete a single entry by ID.
	 *
	 * @param int $entry_id Entry ID.
	 * @return bool
	 */
	public function delete_entry( $entry_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( self::table_name(), array( 'id' => absint( $entry_id ) ), array( '%d' ) );
		return false !== $deleted;
	}

	/**
	 * Purge entries older than the configured retention window (30/60/90 days).
	 *
	 * @return int Number of deleted rows.
	 */
	public function purge_expired_entries() {
		global $wpdb;

		$settings       = tlabe_leadvault_get_settings();
		$retention_days = absint( $settings['vault_retention_days'] );
		if ( ! in_array( $retention_days, array( 30, 60, 90 ), true ) ) {
			$retention_days = 60;
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $retention_days * DAY_IN_SECONDS ) );
		$table  = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE submitted_at < %s', $table, $cutoff )
		);

		return (int) $deleted;
	}

	/**
	 * Return the last entry ID inserted during the current request.
	 *
	 * @return int|null
	 */
	public function get_last_entry_id() {
		return $this->last_entry_id;
	}

	/**
	 * Ensure delivery status matches allowed enum values.
	 *
	 * @param string $status Raw status string.
	 * @return string
	 */
	private function sanitize_delivery_status( $status ) {
		$allowed = array( 'delivered', 'mail_failed', 'webhook_failed' );
		return in_array( $status, $allowed, true ) ? $status : 'delivered';
	}

	/**
	 * Ensure lead qualification status matches allowed enum values.
	 *
	 * @param string $status Raw lead status string.
	 * @return string
	 */
	private function sanitize_lead_status( $status ) {
		$allowed = array( 'new', 'qualified', 'won', 'lost' );
		return in_array( $status, $allowed, true ) ? $status : 'new';
	}
}
