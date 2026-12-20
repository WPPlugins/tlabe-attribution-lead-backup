<?php
/**
 * WordPress Admin Interface for Tlabe Attribution and Lead Backup.
 *
 * Provides Lead Backup & Error Log screen, Lead Detail / Email Resend,
 * Google Ads Offline Conversion CSV export, Dashboard Widget, Form Health Check,
 * and Settings screen. Enforces manage_options capability, nonces, sanitization,
 * and output escaping.
 *
 * @package Tlabe_LeadVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Tlabe_LeadVault_Admin
 */
class Tlabe_LeadVault_Admin {

	/**
	 * Vault instance.
	 *
	 * @var Tlabe_LeadVault_Vault
	 */
	private $vault;

	/**
	 * Constructor.
	 *
	 * @param Tlabe_LeadVault_Vault $vault Vault instance.
	 */
	public function __construct( Tlabe_LeadVault_Vault $vault ) {
		$this->vault = $vault;
	}

	/**
	 * Register wp-admin hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
		add_action( 'admin_post_tlabe_leadvault_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_tlabe_leadvault_update_status', array( $this, 'handle_update_status' ) );
		add_action( 'admin_post_tlabe_leadvault_resend_email', array( $this, 'handle_resend_email' ) );
		add_action( 'admin_post_tlabe_leadvault_health_check', array( $this, 'handle_health_check' ) );
		add_action( 'admin_post_tlabe_leadvault_export_csv', array( $this, 'handle_export_csv' ) );
		add_action( 'admin_post_tlabe_leadvault_export_gads_csv', array( $this, 'handle_export_gads_csv' ) );
		add_action( 'admin_post_tlabe_leadvault_delete_entry', array( $this, 'handle_delete_entry' ) );
	}

	/**
	 * Register wp-admin Dashboard summary widget.
	 *
	 * @return void
	 */
	public function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'tlabe_leadvault_dashboard_widget',
			__( 'Tlabe Attribution and Lead Backup - Attribution & Form Health (30 Days)', 'tlabe-attribution-lead-backup' ),
			array( $this, 'render_dashboard_widget' )
		);
	}

	/**
	 * Render wp-admin Home Dashboard Widget.
	 *
	 * @return void
	 */
	public function render_dashboard_widget() {
		$counts    = $this->vault->get_summary_counts();
		$breakdown = $this->vault->get_channel_breakdown( 30 );
		$vault_url = admin_url( 'admin.php?page=tlabe-leadvault' );
		$fail_url  = admin_url( 'admin.php?page=tlabe-leadvault&status=mail_failed' );
		$settings  = admin_url( 'admin.php?page=tlabe-leadvault-settings' );
		?>
		<div class="tlabe-leadvault-widget">
			<div class="tlabe-leadvault-widget-kpis">
				<div>
					<span class="tlabe-leadvault-widget-num"><?php echo esc_html( (string) $counts['last_7d'] ); ?></span>
					<span class="tlabe-leadvault-widget-lbl"><?php esc_html_e( 'Leads (7d)', 'tlabe-attribution-lead-backup' ); ?></span>
				</div>
				<div>
					<span class="tlabe-leadvault-widget-num"><?php echo esc_html( (string) $counts['paid'] ); ?></span>
					<span class="tlabe-leadvault-widget-lbl"><?php esc_html_e( 'Paid Ad Leads', 'tlabe-attribution-lead-backup' ); ?></span>
				</div>
				<div>
					<span class="tlabe-leadvault-widget-num <?php echo $counts['failed'] > 0 ? 'is-alert' : ''; ?>">
						<?php echo esc_html( (string) $counts['failed'] ); ?>
					</span>
					<span class="tlabe-leadvault-widget-lbl"><?php esc_html_e( 'Failures', 'tlabe-attribution-lead-backup' ); ?></span>
				</div>
			</div>

			<p class="tlabe-leadvault-widget-channels">
				<strong><?php esc_html_e( '30d Channels:', 'tlabe-attribution-lead-backup' ); ?></strong>
				<?php
				echo esc_html(
					sprintf(
						'Paid Search: %d | Paid Social: %d | Organic: %d | Referral: %d | Direct: %d',
						$breakdown['paid_search'],
						$breakdown['paid_social'],
						$breakdown['organic'],
						$breakdown['referral'],
						$breakdown['direct']
					)
				);
				?>
			</p>

			<p class="tlabe-leadvault-widget-links">
				<a href="<?php echo esc_url( $vault_url ); ?>" class="button button-primary button-small"><?php esc_html_e( 'Open Lead Backup', 'tlabe-attribution-lead-backup' ); ?></a>
				<?php if ( $counts['failed'] > 0 ) : ?>
					<a href="<?php echo esc_url( $fail_url ); ?>" class="button button-small"><?php esc_html_e( 'View Failed Leads', 'tlabe-attribution-lead-backup' ); ?></a>
				<?php endif; ?>
				<a href="<?php echo esc_url( $settings ); ?>" class="button button-link"><?php esc_html_e( 'Settings & Health Check', 'tlabe-attribution-lead-backup' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Add Tlabe Attribution and Lead Backup menu and submenus in wp-admin.
	 *
	 * @return void
	 */
	public function register_menus() {
		add_menu_page(
			__( 'Tlabe Attribution and Lead Backup', 'tlabe-attribution-lead-backup' ),
			__( 'Tlabe Attribution and Lead Backup', 'tlabe-attribution-lead-backup' ),
			'manage_options',
			'tlabe-attribution-lead-backup',
			array( $this, 'render_vault_page' ),
			'dashicons-shield-alt',
			58
		);

		add_submenu_page(
			'tlabe-attribution-lead-backup',
			__( 'Lead Backup & Error Log', 'tlabe-attribution-lead-backup' ),
			__( 'Lead Backup', 'tlabe-attribution-lead-backup' ),
			'manage_options',
			'tlabe-attribution-lead-backup',
			array( $this, 'render_vault_page' )
		);

		add_submenu_page(
			'tlabe-attribution-lead-backup',
			__( 'Tlabe Attribution and Lead Backup Settings', 'tlabe-attribution-lead-backup' ),
			__( 'Settings', 'tlabe-attribution-lead-backup' ),
			'manage_options',
			'tlabe-leadvault-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Load admin CSS on Tlabe Attribution and Lead Backup screens and wp-admin Dashboard widget.
	 *
	 * @param string $hook_suffix Current admin screen hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, 'tlabe-attribution-lead-backup' ) && 'index.php' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'tlabe-leadvault-admin',
			TLABE_LEADVAULT_PLUGIN_URL . 'assets/css/tlabe-leadvault-admin.css',
			array(),
			TLABE_LEADVAULT_VERSION
		);
	}

	/**
	 * Render Lead Backup & Error Log page (plus Lead Detail & Resend view).
	 *
	 * @return void
	 */
	public function render_vault_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'tlabe-attribution-lead-backup' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status_filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lead_status_filter = isset( $_GET['lead_status'] ) ? sanitize_key( wp_unslash( $_GET['lead_status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$provider_filter = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notice_code = isset( $_GET['tlv_notice'] ) ? sanitize_key( wp_unslash( $_GET['tlv_notice'] ) ) : '';

		$counts    = $this->vault->get_summary_counts();
		$breakdown = $this->vault->get_channel_breakdown( 30 );
		$entries   = $this->vault->query_entries(
			array(
				'status'      => $status_filter,
				'lead_status' => $lead_status_filter,
				'provider'    => $provider_filter,
				'search'      => $search,
				'page'        => $paged,
				'per_page'    => 25,
			)
		);

		$selected_entry = $view_id > 0 ? $this->vault->get_entry( $view_id ) : null;

		$export_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=tlabe_leadvault_export_csv' ),
			'tlabe_leadvault_export_csv'
		);
		$export_gads_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=tlabe_leadvault_export_gads_csv' ),
			'tlabe_leadvault_export_gads_csv'
		);
		?>
		<div class="wrap tlabe-leadvault-wrap">
			<h1><?php esc_html_e( 'Tlabe Attribution and Lead Backup - Attribution & Error Log', 'tlabe-attribution-lead-backup' ); ?></h1>
			<p><?php esc_html_e( 'First-party UTM, GCLID, and FBCLID attribution captured without rewriting internal links or breaking GA4 sessions.', 'tlabe-attribution-lead-backup' ); ?></p>

			<?php $this->render_vault_notice( $notice_code ); ?>

			<div class="tlabe-leadvault-stats-grid">
				<div class="tlabe-leadvault-stat-card">
					<div class="tlabe-leadvault-stat-label"><?php esc_html_e( 'Total Vault Entries', 'tlabe-attribution-lead-backup' ); ?></div>
					<div class="tlabe-leadvault-stat-value"><?php echo esc_html( (string) $counts['total'] ); ?></div>
				</div>
				<div class="tlabe-leadvault-stat-card">
					<div class="tlabe-leadvault-stat-label"><?php esc_html_e( 'Leads (Last 7 Days)', 'tlabe-attribution-lead-backup' ); ?></div>
					<div class="tlabe-leadvault-stat-value"><?php echo esc_html( (string) $counts['last_7d'] ); ?></div>
				</div>
				<div class="tlabe-leadvault-stat-card">
					<div class="tlabe-leadvault-stat-label"><?php esc_html_e( 'Paid Search / Social', 'tlabe-attribution-lead-backup' ); ?></div>
					<div class="tlabe-leadvault-stat-value"><?php echo esc_html( (string) $counts['paid'] ); ?></div>
				</div>
				<div class="tlabe-leadvault-stat-card <?php echo $counts['failed'] > 0 ? 'is-alert' : ''; ?>">
					<div class="tlabe-leadvault-stat-label"><?php esc_html_e( 'Mail / Webhook Failures', 'tlabe-attribution-lead-backup' ); ?></div>
					<div class="tlabe-leadvault-stat-value"><?php echo esc_html( (string) $counts['failed'] ); ?></div>
				</div>
			</div>

			<div class="tlabe-leadvault-channel-strip">
				<strong><?php esc_html_e( '30-Day Channel Attribution:', 'tlabe-attribution-lead-backup' ); ?></strong>
				<span class="tlabe-leadvault-code-pill"><?php echo esc_html( 'Paid Search: ' . $breakdown['paid_search'] ); ?></span>
				<span class="tlabe-leadvault-code-pill"><?php echo esc_html( 'Paid Social: ' . $breakdown['paid_social'] ); ?></span>
				<span class="tlabe-leadvault-code-pill"><?php echo esc_html( 'Organic: ' . $breakdown['organic'] ); ?></span>
				<span class="tlabe-leadvault-code-pill"><?php echo esc_html( 'Referral: ' . $breakdown['referral'] ); ?></span>
				<span class="tlabe-leadvault-code-pill"><?php echo esc_html( 'Direct: ' . $breakdown['direct'] ); ?></span>
			</div>

			<?php if ( is_array( $selected_entry ) ) : ?>
				<?php $this->render_entry_detail_card( $selected_entry ); ?>
			<?php endif; ?>

			<div class="tlabe-leadvault-toolbar">
				<form method="get" class="tlabe-leadvault-filters">
					<input type="hidden" name="page" value="tlabe-leadvault" />
					<select name="status">
						<option value=""><?php esc_html_e( 'All Delivery Statuses', 'tlabe-attribution-lead-backup' ); ?></option>
						<option value="delivered" <?php selected( $status_filter, 'delivered' ); ?>><?php esc_html_e( 'Delivered', 'tlabe-attribution-lead-backup' ); ?></option>
						<option value="mail_failed" <?php selected( $status_filter, 'mail_failed' ); ?>><?php esc_html_e( 'Mail Failed', 'tlabe-attribution-lead-backup' ); ?></option>
						<option value="webhook_failed" <?php selected( $status_filter, 'webhook_failed' ); ?>><?php esc_html_e( 'Webhook Failed', 'tlabe-attribution-lead-backup' ); ?></option>
					</select>
					<select name="lead_status">
						<option value=""><?php esc_html_e( 'All Lead Stages', 'tlabe-attribution-lead-backup' ); ?></option>
						<option value="new" <?php selected( $lead_status_filter, 'new' ); ?>><?php esc_html_e( 'New', 'tlabe-attribution-lead-backup' ); ?></option>
						<option value="qualified" <?php selected( $lead_status_filter, 'qualified' ); ?>><?php esc_html_e( 'Qualified', 'tlabe-attribution-lead-backup' ); ?></option>
						<option value="won" <?php selected( $lead_status_filter, 'won' ); ?>><?php esc_html_e( 'Won', 'tlabe-attribution-lead-backup' ); ?></option>
						<option value="lost" <?php selected( $lead_status_filter, 'lost' ); ?>><?php esc_html_e( 'Lost', 'tlabe-attribution-lead-backup' ); ?></option>
					</select>
					<select name="provider">
						<option value=""><?php esc_html_e( 'All Providers', 'tlabe-attribution-lead-backup' ); ?></option>
						<?php
						$providers = array( 'elementor', 'cf7', 'wpforms', 'gravity', 'fluent', 'woocommerce', 'wp_mail' );
						foreach ( $providers as $prov ) :
							?>
							<option value="<?php echo esc_attr( $prov ); ?>" <?php selected( $provider_filter, $prov ); ?>>
								<?php echo esc_html( strtoupper( $prov ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search UTM, GCLID, form...', 'tlabe-attribution-lead-backup' ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'tlabe-attribution-lead-backup' ); ?></button>
				</form>

				<div class="tlabe-leadvault-export-actions">
					<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary">
						<?php esc_html_e( 'Export All CSV', 'tlabe-attribution-lead-backup' ); ?>
					</a>
					<a href="<?php echo esc_url( $export_gads_url ); ?>" class="button button-primary">
						<?php esc_html_e( 'Export Google Ads Offline CSV', 'tlabe-attribution-lead-backup' ); ?>
					</a>
				</div>
			</div>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Submitted (UTC)', 'tlabe-attribution-lead-backup' ); ?></th>
						<th><?php esc_html_e( 'Form & Provider', 'tlabe-attribution-lead-backup' ); ?></th>
						<th><?php esc_html_e( 'Delivery / Stage', 'tlabe-attribution-lead-backup' ); ?></th>
						<th><?php esc_html_e( 'Channel', 'tlabe-attribution-lead-backup' ); ?></th>
						<th><?php esc_html_e( 'UTM Source / Campaign', 'tlabe-attribution-lead-backup' ); ?></th>
						<th><?php esc_html_e( 'Click ID (GCLID/FBCLID)', 'tlabe-attribution-lead-backup' ); ?></th>
						<th><?php esc_html_e( 'Error / Note', 'tlabe-attribution-lead-backup' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'tlabe-attribution-lead-backup' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $entries ) ) : ?>
						<tr>
							<td colspan="8"><?php esc_html_e( 'No lead entries recorded yet.', 'tlabe-attribution-lead-backup' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $entries as $row ) : ?>
							<?php
							$entry_id   = absint( $row['id'] );
							$click_id   = '' !== $row['gclid'] ? 'gclid: ' . $row['gclid'] : ( '' !== $row['fbclid'] ? 'fbclid: ' . $row['fbclid'] : ( '' !== $row['wbraid'] ? 'wbraid: ' . $row['wbraid'] : '-' ) );
							$view_url   = admin_url( 'admin.php?page=tlabe-leadvault&entry_id=' . $entry_id );
							$delete_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=tlabe_leadvault_delete_entry&entry_id=' . $entry_id ),
								'tlabe_leadvault_delete_entry_' . $entry_id
							);
							$lead_stage = ! empty( $row['lead_status'] ) ? $row['lead_status'] : 'new';
							?>
							<tr>
								<td><?php echo esc_html( (string) $row['submitted_at'] ); ?></td>
								<td>
									<strong><?php echo esc_html( (string) ( $row['form_name'] ? $row['form_name'] : $row['external_form_id'] ) ); ?></strong><br />
									<span class="tlabe-leadvault-code-pill"><?php echo esc_html( (string) $row['provider'] ); ?></span>
								</td>
								<td>
									<span class="tlabe-leadvault-badge tlabe-leadvault-badge-<?php echo esc_attr( (string) $row['delivery_status'] ); ?>">
										<?php echo esc_html( (string) $row['delivery_status'] ); ?>
									</span>
									<span class="tlabe-leadvault-badge tlabe-leadvault-badge-stage-<?php echo esc_attr( (string) $lead_stage ); ?>">
										<?php echo esc_html( ucfirst( (string) $lead_stage ) ); ?>
									</span>
								</td>
								<td>
									<span class="tlabe-leadvault-badge tlabe-leadvault-badge-channel">
										<?php echo esc_html( (string) $row['channel'] ); ?>
									</span>
								</td>
								<td>
									<?php echo esc_html( (string) ( $row['utm_source'] ? $row['utm_source'] : '(none)' ) ); ?>
									<?php if ( ! empty( $row['utm_campaign'] ) ) : ?>
										<br /><small><?php echo esc_html( (string) $row['utm_campaign'] ); ?></small>
									<?php endif; ?>
								</td>
								<td><code><?php echo esc_html( substr( $click_id, 0, 32 ) ); ?></code></td>
								<td><?php echo esc_html( (string) ( $row['error_message'] ? $row['error_message'] : '-' ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( $view_url ); ?>" class="button button-small"><?php esc_html_e( 'View', 'tlabe-attribution-lead-backup' ); ?></a>
									<a href="<?php echo esc_url( $delete_url ); ?>" class="button-link-delete" onclick="return confirm('Delete this entry?');">
										<?php esc_html_e( 'Delete', 'tlabe-attribution-lead-backup' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render status notices for Lead Backup actions.
	 *
	 * @param string $notice_code Query notice key.
	 * @return void
	 */
	private function render_vault_notice( $notice_code ) {
		if ( 'status_updated' === $notice_code ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Lead stage and conversion value updated.', 'tlabe-attribution-lead-backup' ) . '</p></div>';
		} elseif ( 'resend_ok' === $notice_code ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Lead notification email resent to site admin email and entry marked delivered.', 'tlabe-attribution-lead-backup' ) . '</p></div>';
		} elseif ( 'resend_fail' === $notice_code ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Resend email failed via wp_mail(). Check your WordPress SMTP configuration.', 'tlabe-attribution-lead-backup' ) . '</p></div>';
		}
	}

	/**
	 * Render full Lead Details, Status Tagging, and 1-Click Email Resend card.
	 *
	 * @param array<string, mixed> $entry Vault row.
	 * @return void
	 */
	private function render_entry_detail_card( array $entry ) {
		$entry_id   = absint( $entry['id'] );
		$payload    = ! empty( $entry['payload_json'] ) ? json_decode( (string) $entry['payload_json'], true ) : null;
		$close_url  = admin_url( 'admin.php?page=tlabe-leadvault' );
		$resend_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=tlabe_leadvault_resend_email&entry_id=' . $entry_id ),
			'tlabe_leadvault_resend_email_' . $entry_id
		);
		$lead_stage = ! empty( $entry['lead_status'] ) ? (string) $entry['lead_status'] : 'new';
		?>
		<div class="tlabe-leadvault-detail-card">
			<div class="tlabe-leadvault-detail-header">
				<h2>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: Entry ID, 2: Form Name */
							__( 'Lead #%1$d Details - %2$s', 'tlabe-attribution-lead-backup' ),
							$entry_id,
							$entry['form_name'] ? $entry['form_name'] : $entry['external_form_id']
						)
					);
					?>
				</h2>
				<div class="tlabe-leadvault-detail-actions">
					<a href="<?php echo esc_url( $resend_url ); ?>" class="button button-secondary">
						<?php esc_html_e( 'Resend Lead Email to Admin', 'tlabe-attribution-lead-backup' ); ?>
					</a>
					<a href="<?php echo esc_url( $close_url ); ?>" class="button"><?php esc_html_e( 'Close', 'tlabe-attribution-lead-backup' ); ?></a>
				</div>
			</div>

			<div class="tlabe-leadvault-detail-grid">
				<div>
					<h3><?php esc_html_e( 'Submitted Form Fields', 'tlabe-attribution-lead-backup' ); ?></h3>
					<?php if ( is_array( $payload ) && ! empty( $payload ) ) : ?>
						<table class="widefat striped">
							<tbody>
								<?php foreach ( $payload as $field_key => $field_val ) : ?>
									<tr>
										<th><?php echo esc_html( (string) $field_key ); ?></th>
										<td><?php echo esc_html( is_scalar( $field_val ) ? (string) $field_val : wp_json_encode( $field_val ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'No form field payload stored (GDPR Metadata-Only mode or empty submission).', 'tlabe-attribution-lead-backup' ); ?></p>
					<?php endif; ?>
				</div>

				<div>
					<h3><?php esc_html_e( 'Attribution & Delivery Metadata', 'tlabe-attribution-lead-backup' ); ?></h3>
					<table class="widefat striped">
						<tbody>
							<tr><th><?php esc_html_e( 'Channel', 'tlabe-attribution-lead-backup' ); ?></th><td><?php echo esc_html( (string) $entry['channel'] ); ?></td></tr>
							<tr><th><?php esc_html_e( 'UTM Source / Medium / Campaign', 'tlabe-attribution-lead-backup' ); ?></th><td><?php echo esc_html( trim( $entry['utm_source'] . ' / ' . $entry['utm_medium'] . ' / ' . $entry['utm_campaign'], ' /' ) ?: '-' ); ?></td></tr>
							<tr><th><?php esc_html_e( 'GCLID / WBRAID / GBRAID', 'tlabe-attribution-lead-backup' ); ?></th><td><code><?php echo esc_html( trim( $entry['gclid'] . ' ' . $entry['wbraid'] . ' ' . $entry['gbraid'] ) ?: '-' ); ?></code></td></tr>
							<tr><th><?php esc_html_e( 'FBCLID / TTCLID / MSCLKID', 'tlabe-attribution-lead-backup' ); ?></th><td><code><?php echo esc_html( trim( $entry['fbclid'] . ' ' . $entry['ttclid'] . ' ' . $entry['msclkid'] ) ?: '-' ); ?></code></td></tr>
							<tr><th><?php esc_html_e( 'Landing URL', 'tlabe-attribution-lead-backup' ); ?></th><td><?php echo ! empty( $entry['landing_url'] ) ? esc_html( (string) $entry['landing_url'] ) : '-'; ?></td></tr>
							<tr><th><?php esc_html_e( 'Referrer', 'tlabe-attribution-lead-backup' ); ?></th><td><?php echo ! empty( $entry['referrer'] ) ? esc_html( (string) $entry['referrer'] ) : '-'; ?></td></tr>
							<?php if ( ! empty( $entry['webhook_target_url'] ) ) : ?>
								<tr><th><?php esc_html_e( 'Webhook Target', 'tlabe-attribution-lead-backup' ); ?></th><td><?php echo esc_html( (string) $entry['webhook_target_url'] . ' (HTTP ' . absint( $entry['webhook_http_status'] ) . ')' ); ?></td></tr>
							<?php endif; ?>
						</tbody>
					</table>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tlabe-leadvault-status-form">
						<input type="hidden" name="action" value="tlabe_leadvault_update_status" />
						<input type="hidden" name="entry_id" value="<?php echo esc_attr( (string) $entry_id ); ?>" />
						<?php wp_nonce_field( 'tlabe_leadvault_update_status_' . $entry_id, 'tlabe_leadvault_status_nonce' ); ?>
						<label>
							<?php esc_html_e( 'Lead Stage:', 'tlabe-attribution-lead-backup' ); ?>
							<select name="lead_status">
								<option value="new" <?php selected( $lead_stage, 'new' ); ?>><?php esc_html_e( 'New', 'tlabe-attribution-lead-backup' ); ?></option>
								<option value="qualified" <?php selected( $lead_stage, 'qualified' ); ?>><?php esc_html_e( 'Qualified', 'tlabe-attribution-lead-backup' ); ?></option>
								<option value="won" <?php selected( $lead_stage, 'won' ); ?>><?php esc_html_e( 'Won', 'tlabe-attribution-lead-backup' ); ?></option>
								<option value="lost" <?php selected( $lead_stage, 'lost' ); ?>><?php esc_html_e( 'Lost', 'tlabe-attribution-lead-backup' ); ?></option>
							</select>
						</label>
						<label>
							<?php esc_html_e( 'Value:', 'tlabe-attribution-lead-backup' ); ?>
							<input type="number" step="0.01" min="0" name="conversion_value" value="<?php echo esc_attr( (string) $entry['conversion_value'] ); ?>" class="small-text" />
						</label>
						<button type="submit" class="button button-primary button-small"><?php esc_html_e( 'Update Stage', 'tlabe-attribution-lead-backup' ); ?></button>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Settings page and 1-Click Form & Attribution Health Check.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'tlabe-attribution-lead-backup' ) );
		}

		$settings = tlabe_leadvault_get_settings();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$saved_flag = isset( $_GET['updated'] ) && '1' === $_GET['updated'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$health_flag  = isset( $_GET['health_checked'] ) && '1' === $_GET['health_checked'];
		$health_state = get_option( 'tlabe_leadvault_last_health_check', null );
		$providers    = $this->detect_installed_providers();
		$purge_cron   = wp_next_scheduled( 'tlabe_leadvault_daily_purge_event' );
		?>
		<div class="wrap tlabe-leadvault-wrap">
			<h1><?php esc_html_e( 'Tlabe Attribution and Lead Backup Settings', 'tlabe-attribution-lead-backup' ); ?></h1>

			<?php if ( $saved_flag ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'tlabe-attribution-lead-backup' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $health_flag && is_array( $health_state ) ) : ?>
				<div class="notice <?php echo ! empty( $health_state['mail_ok'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible">
					<p>
						<?php
						echo esc_html(
							sprintf(
								'Health Check (%s): wp_mail() %s | Alert Webhook: %s',
								(string) ( $health_state['checked_at'] ?? '' ),
								! empty( $health_state['mail_ok'] ) ? 'PASSED' : 'FAILED (' . (string) ( $health_state['mail_error'] ?? 'SMTP error' ) . ')',
								(string) ( $health_state['webhook_status'] ?? 'Not configured' )
							)
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<div class="tlabe-leadvault-settings-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="tlabe_leadvault_save_settings" />
					<?php wp_nonce_field( 'tlabe_leadvault_save_settings', 'tlabe_leadvault_nonce' ); ?>

					<h2><?php esc_html_e( 'First-Party Attribution & Local Lead Backup', 'tlabe-attribution-lead-backup' ); ?></h2>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="cookie_retention_days"><?php esc_html_e( 'Cookie Retention (Days)', 'tlabe-attribution-lead-backup' ); ?></label></th>
							<td>
								<input type="number" id="cookie_retention_days" name="cookie_retention_days" min="1" max="365" value="<?php echo esc_attr( (string) $settings['cookie_retention_days'] ); ?>" class="small-text" />
								<p class="description"><?php esc_html_e( 'First-party cookies store first-touch and last-touch UTMs & Click IDs without modifying internal links.', 'tlabe-attribution-lead-backup' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="vault_retention_days"><?php esc_html_e( 'Lead Backup Auto-Purge', 'tlabe-attribution-lead-backup' ); ?></label></th>
							<td>
								<select id="vault_retention_days" name="vault_retention_days">
									<option value="30" <?php selected( (int) $settings['vault_retention_days'], 30 ); ?>>30 <?php esc_html_e( 'days', 'tlabe-attribution-lead-backup' ); ?></option>
									<option value="60" <?php selected( (int) $settings['vault_retention_days'], 60 ); ?>>60 <?php esc_html_e( 'days', 'tlabe-attribution-lead-backup' ); ?></option>
									<option value="90" <?php selected( (int) $settings['vault_retention_days'], 90 ); ?>>90 <?php esc_html_e( 'days', 'tlabe-attribution-lead-backup' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Entries older than this window are automatically purged daily from the custom table.', 'tlabe-attribution-lead-backup' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'GDPR Metadata-Only Mode', 'tlabe-attribution-lead-backup' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="gdpr_metadata_only" value="1" <?php checked( ! empty( $settings['gdpr_metadata_only'] ) ); ?> />
									<?php esc_html_e( 'Strip visitor PII (name, email, phone, message) and record only form ID, status, timestamp, attribution source, and click IDs.', 'tlabe-attribution-lead-backup' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Exclude Logged-In Admins', 'tlabe-attribution-lead-backup' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="exclude_logged_in" value="1" <?php checked( ! empty( $settings['exclude_logged_in'] ) ); ?> />
									<?php esc_html_e( 'Skip attribution tracking and Lead Backup recording when site administrators submit test forms.', 'tlabe-attribution-lead-backup' ); ?>
								</label>
							</td>
						</tr>
					</table>

					<h2><?php esc_html_e( 'Instant Failure Alerts (Slack / Discord)', 'tlabe-attribution-lead-backup' ); ?></h2>
					<table class="form-table">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable Failure Alerts', 'tlabe-attribution-lead-backup' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="alert_on_failures" value="1" <?php checked( ! empty( $settings['alert_on_failures'] ) ); ?> />
									<?php esc_html_e( 'Send an instant Slack or Discord notification when wp_mail() or a CRM webhook fails.', 'tlabe-attribution-lead-backup' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alert_webhook_url"><?php esc_html_e( 'Slack / Discord Webhook URL', 'tlabe-attribution-lead-backup' ); ?></label></th>
							<td>
								<input type="url" id="alert_webhook_url" name="alert_webhook_url" value="<?php echo esc_attr( (string) $settings['alert_webhook_url'] ); ?>" class="regular-text" placeholder="https://hooks.slack.com/services/..." />
							</td>
						</tr>
					</table>

					<h2><?php esc_html_e( 'Google Ads Offline Conversion Export Defaults', 'tlabe-attribution-lead-backup' ); ?></h2>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="gads_conversion_name"><?php esc_html_e( 'Conversion Action Name', 'tlabe-attribution-lead-backup' ); ?></label></th>
							<td>
								<input type="text" id="gads_conversion_name" name="gads_conversion_name" value="<?php echo esc_attr( (string) $settings['gads_conversion_name'] ); ?>" class="regular-text" />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gads_currency"><?php esc_html_e( 'Currency Code (ISO)', 'tlabe-attribution-lead-backup' ); ?></label></th>
							<td>
								<input type="text" id="gads_currency" name="gads_currency" maxlength="3" value="<?php echo esc_attr( (string) $settings['gads_currency'] ); ?>" class="small-text" />
							</td>
						</tr>
					</table>

					<?php submit_button( __( 'Save Settings', 'tlabe-attribution-lead-backup' ) ); ?>
				</form>
			</div>

			<div class="tlabe-leadvault-settings-card">
				<h2><?php esc_html_e( 'Form & Attribution Health Check', 'tlabe-attribution-lead-backup' ); ?></h2>
				<table class="widefat striped" style="margin-bottom: 14px;">
					<tbody>
						<tr>
							<th><?php esc_html_e( 'Detected Form / Commerce Integrations', 'tlabe-attribution-lead-backup' ); ?></th>
							<td>
								<?php if ( empty( $providers ) ) : ?>
									<?php esc_html_e( 'None detected yet (works with any custom HTML form automatically via JavaScript).', 'tlabe-attribution-lead-backup' ); ?>
								<?php else : ?>
									<?php echo esc_html( implode( ', ', $providers ) ); ?>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Daily Auto-Purge WP-Cron', 'tlabe-attribution-lead-backup' ); ?></th>
							<td><?php echo $purge_cron ? esc_html( 'Scheduled (' . gmdate( 'Y-m-d H:i:s', (int) $purge_cron ) . ' UTC)' ) : esc_html__( 'Not scheduled (reactivate plugin to restore)', 'tlabe-attribution-lead-backup' ); ?></td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Test Target Email', 'tlabe-attribution-lead-backup' ); ?></th>
							<td><?php echo esc_html( (string) get_option( 'admin_email' ) ); ?></td>
						</tr>
					</tbody>
				</table>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="tlabe_leadvault_health_check" />
					<?php wp_nonce_field( 'tlabe_leadvault_health_check', 'tlabe_leadvault_health_nonce' ); ?>
					<button type="submit" class="button button-secondary">
						<?php esc_html_e( 'Run Test Email & Alert Webhook Check', 'tlabe-attribution-lead-backup' ); ?>
					</button>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle settings save with capability and nonce verification.
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'tlabe-attribution-lead-backup' ) );
		}
		check_admin_referer( 'tlabe_leadvault_save_settings', 'tlabe_leadvault_nonce' );

		$cookie_days = isset( $_POST['cookie_retention_days'] ) ? max( 1, min( 365, absint( $_POST['cookie_retention_days'] ) ) ) : 90;
		$vault_days  = isset( $_POST['vault_retention_days'] ) ? absint( $_POST['vault_retention_days'] ) : 60;
		if ( ! in_array( $vault_days, array( 30, 60, 90 ), true ) ) {
			$vault_days = 60;
		}

		$conv_name = isset( $_POST['gads_conversion_name'] ) ? sanitize_text_field( wp_unslash( $_POST['gads_conversion_name'] ) ) : 'Qualified Lead';
		$currency  = isset( $_POST['gads_currency'] ) ? strtoupper( substr( sanitize_text_field( wp_unslash( $_POST['gads_currency'] ) ), 0, 3 ) ) : 'USD';

		$updated = array(
			'cookie_retention_days' => $cookie_days,
			'vault_retention_days'  => $vault_days,
			'gdpr_metadata_only'    => ! empty( $_POST['gdpr_metadata_only'] ),
			'exclude_logged_in'     => ! empty( $_POST['exclude_logged_in'] ),
			'alert_on_failures'     => ! empty( $_POST['alert_on_failures'] ),
			'alert_webhook_url'     => isset( $_POST['alert_webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['alert_webhook_url'] ) ) : '',
			'gads_conversion_name'  => '' !== $conv_name ? $conv_name : 'Qualified Lead',
			'gads_currency'         => 3 === strlen( $currency ) ? $currency : 'USD',
		);

		update_option( TLABE_LEADVAULT_OPTION_KEY, $updated );

		wp_safe_redirect( admin_url( 'admin.php?page=tlabe-leadvault-settings&updated=1' ) );
		exit;
	}

	/**
	 * Update lead qualification status and conversion value.
	 *
	 * @return void
	 */
	public function handle_update_status() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'tlabe-attribution-lead-backup' ) );
		}

		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		check_admin_referer( 'tlabe_leadvault_update_status_' . $entry_id, 'tlabe_leadvault_status_nonce' );

		$lead_status      = isset( $_POST['lead_status'] ) ? sanitize_key( wp_unslash( $_POST['lead_status'] ) ) : 'new';
		$conversion_value = isset( $_POST['conversion_value'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['conversion_value'] ) ) : 0.00;

		if ( $entry_id > 0 ) {
			$this->vault->update_lead_status( $entry_id, $lead_status, $conversion_value );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=tlabe-leadvault&entry_id=' . $entry_id . '&tlv_notice=status_updated' ) );
		exit;
	}

	/**
	 * Resend a captured Lead Backup entry to the site admin email via wp_mail().
	 *
	 * @return void
	 */
	public function handle_resend_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'tlabe-attribution-lead-backup' ) );
		}

		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;
		check_admin_referer( 'tlabe_leadvault_resend_email_' . $entry_id );

		$entry = $entry_id > 0 ? $this->vault->get_entry( $entry_id ) : null;
		if ( ! is_array( $entry ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tlabe-leadvault' ) );
			exit;
		}

		$to      = sanitize_email( (string) get_option( 'admin_email' ) );
		$subject = sprintf( '[Tlabe Attribution and Lead Backup Resend] %s (%s)', $entry['form_name'] ? $entry['form_name'] : $entry['external_form_id'], $entry['channel'] );
		$lines   = array(
			'Submitted (UTC): ' . $entry['submitted_at'],
			'Provider: ' . $entry['provider'],
			'Channel: ' . $entry['channel'],
			'UTM Source / Campaign: ' . $entry['utm_source'] . ' / ' . $entry['utm_campaign'],
			'GCLID: ' . $entry['gclid'],
			'FBCLID: ' . $entry['fbclid'],
			'Landing URL: ' . $entry['landing_url'],
			'',
			'--- Form Fields ---',
		);

		$payload = ! empty( $entry['payload_json'] ) ? json_decode( (string) $entry['payload_json'], true ) : null;
		if ( is_array( $payload ) ) {
			foreach ( $payload as $k => $v ) {
				$lines[] = $k . ': ' . ( is_scalar( $v ) ? (string) $v : wp_json_encode( $v ) );
			}
		}

		$sent = wp_mail( $to, $subject, implode( "\n", $lines ) );
		if ( $sent ) {
			$this->vault->mark_entry_delivered( $entry_id );
		}

		$notice = $sent ? 'resend_ok' : 'resend_fail';
		wp_safe_redirect( admin_url( 'admin.php?page=tlabe-leadvault&entry_id=' . $entry_id . '&tlv_notice=' . $notice ) );
		exit;
	}

	/**
	 * Run 1-click wp_mail() and optional Slack/Discord webhook health self-test.
	 *
	 * @return void
	 */
	public function handle_health_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'tlabe-attribution-lead-backup' ) );
		}
		check_admin_referer( 'tlabe_leadvault_health_check', 'tlabe_leadvault_health_nonce' );

		$mail_error = '';
		$capture_fn = static function ( $wp_error ) use ( &$mail_error ) {
			if ( is_wp_error( $wp_error ) ) {
				$mail_error = $wp_error->get_error_message();
			}
		};

		add_action( 'wp_mail_failed', $capture_fn, 5 );
		$mail_ok = wp_mail(
			sanitize_email( (string) get_option( 'admin_email' ) ),
			'[Tlabe Attribution and Lead Backup] Form & Mailer Health Check',
			'Your WordPress site successfully sent a Tlabe Attribution and Lead Backup test email at ' . gmdate( 'Y-m-d H:i:s' ) . ' UTC.'
		);
		remove_action( 'wp_mail_failed', $capture_fn, 5 );

		$settings       = tlabe_leadvault_get_settings();
		$webhook_status = 'Not configured';
		if ( ! empty( $settings['alert_on_failures'] ) && ! empty( $settings['alert_webhook_url'] ) ) {
			$res = $this->vault->dispatch_failure_alert( 0, 'health_check', 'Test alert from Tlabe Attribution and Lead Backup Settings.', array(), true );
			if ( is_wp_error( $res ) ) {
				$webhook_status = 'Failed (' . $res->get_error_message() . ')';
			} else {
				$code           = (int) wp_remote_retrieve_response_code( $res );
				$webhook_status = ( $code >= 200 && $code < 300 ) ? 'PASSED (HTTP ' . $code . ')' : 'HTTP ' . $code;
			}
		}

		update_option(
			'tlabe_leadvault_last_health_check',
			array(
				'checked_at'     => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
				'mail_ok'        => (bool) $mail_ok,
				'mail_error'     => $mail_error,
				'webhook_status' => $webhook_status,
			),
			false
		);

		wp_safe_redirect( admin_url( 'admin.php?page=tlabe-leadvault-settings&health_checked=1' ) );
		exit;
	}

	/**
	 * Export Lead Backup entries as CSV.
	 *
	 * @return void
	 */
	public function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'tlabe-attribution-lead-backup' ) );
		}
		check_admin_referer( 'tlabe_leadvault_export_csv' );

		$entries = $this->vault->query_entries( array( 'per_page' => 500 ) );
		$headers = array(
			'ID',
			'Submitted (UTC)',
			'Provider',
			'Form ID',
			'Form Name',
			'Delivery Status',
			'Lead Stage',
			'Conversion Value',
			'Channel',
			'UTM Source',
			'UTM Medium',
			'UTM Campaign',
			'UTM Term',
			'UTM Content',
			'GCLID',
			'FBCLID',
			'WBRAID',
			'GBRAID',
			'MSCLKID',
			'TTCLID',
			'Landing URL',
			'Referrer',
			'Error Message',
		);

		$rows = array();
		foreach ( $entries as $row ) {
			$rows[] = array(
				$row['id'],
				$row['submitted_at'],
				$row['provider'],
				$row['external_form_id'],
				$row['form_name'],
				$row['delivery_status'],
				$row['lead_status'],
				$row['conversion_value'],
				$row['channel'],
				$row['utm_source'],
				$row['utm_medium'],
				$row['utm_campaign'],
				$row['utm_term'],
				$row['utm_content'],
				$row['gclid'],
				$row['fbclid'],
				$row['wbraid'],
				$row['gbraid'],
				$row['msclkid'],
				$row['ttclid'],
				$row['landing_url'],
				$row['referrer'],
				$row['error_message'],
			);
		}

		$this->stream_csv( 'tlabe-leadvault-' . gmdate( 'Y-m-d' ) . '.csv', $headers, $rows );
	}

	/**
	 * Export GCLID leads formatted for Google Ads Offline Conversion imports.
	 *
	 * @return void
	 */
	public function handle_export_gads_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'tlabe-attribution-lead-backup' ) );
		}
		check_admin_referer( 'tlabe_leadvault_export_gads_csv' );

		$settings = tlabe_leadvault_get_settings();
		$entries  = $this->vault->query_entries(
			array(
				'only_gclid' => true,
				'per_page'   => 500,
			)
		);

		$headers = array(
			'Google Click ID',
			'Conversion Name',
			'Conversion Time',
			'Conversion Value',
			'Conversion Currency',
		);

		$rows = array();
		foreach ( $entries as $row ) {
			$rows[] = array(
				$row['gclid'],
				(string) $settings['gads_conversion_name'],
				$row['submitted_at'] . '+0000',
				$row['conversion_value'],
				(string) $settings['gads_currency'],
			);
		}

		$this->stream_csv( 'tlabe-leadvault-google-ads-offline-' . gmdate( 'Y-m-d' ) . '.csv', $headers, $rows );
	}

	/**
	 * Delete a single entry from the Lead Backup.
	 *
	 * @return void
	 */
	public function handle_delete_entry() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'tlabe-attribution-lead-backup' ) );
		}

		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;
		check_admin_referer( 'tlabe_leadvault_delete_entry_' . $entry_id );

		if ( $entry_id > 0 ) {
			$this->vault->delete_entry( $entry_id );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=tlabe-leadvault' ) );
		exit;
	}

	/**
	 * Detect active WordPress form and commerce plugins.
	 *
	 * @return array<int, string>
	 */
	private function detect_installed_providers() {
		$detected = array();

		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$detected[] = 'Elementor Pro';
		}
		if ( defined( 'WPCF7_VERSION' ) ) {
			$detected[] = 'Contact Form 7';
		}
		if ( defined( 'WPFORMS_VERSION' ) ) {
			$detected[] = 'WPForms';
		}
		if ( class_exists( 'GFAPI' ) ) {
			$detected[] = 'Gravity Forms';
		}
		if ( defined( 'FLUENTFORM_VERSION' ) ) {
			$detected[] = 'Fluent Forms';
		}
		if ( class_exists( 'WooCommerce' ) ) {
			$detected[] = 'WooCommerce';
		}

		return $detected;
	}

	/**
	 * Stream escaped RFC-4180 CSV output safely without PHPCS filesystem warnings.
	 *
	 * @param string                        $filename Download filename.
	 * @param array<int, string>            $headers  Column headers.
	 * @param array<int, array<int, mixed>> $rows     Data rows.
	 * @return void
	 */
	private function stream_csv( $filename, array $headers, array $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );

		$lines   = array();
		$lines[] = $this->format_csv_line( $headers );
		foreach ( $rows as $row ) {
			$lines[] = $this->format_csv_line( $row );
		}

		echo implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Format a single CSV row with formula-injection protection.
	 *
	 * @param array<int, mixed> $fields Row values.
	 * @return string
	 */
	private function format_csv_line( array $fields ) {
		$escaped = array();
		foreach ( $fields as $field ) {
			$val = (string) $field;
			// Neutralize CSV spreadsheet formula injection (=, +, -, @).
			if ( '' !== $val && in_array( $val[0], array( '=', '+', '-', '@' ), true ) ) {
				$val = "'" . $val;
			}
			$escaped[] = '"' . str_replace( '"', '""', $val ) . '"';
		}

		return implode( ',', $escaped );
	}
}
