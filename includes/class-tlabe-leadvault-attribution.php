<?php
/**
 * First-Party Attribution Engine & Multi-Form Integration Layer.
 *
 * Enqueues the first-party cookie tracker (never modifying internal links)
 * and captures attribution + lead entries across:
 *   1. Elementor Pro Forms
 *   2. Contact Form 7
 *   3. WPForms
 *   4. Gravity Forms
 *   5. Fluent Forms
 *   6. WooCommerce (order meta, HPOS-compatible)
 *
 * @package Tlabe_LeadVault
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Tlabe_LeadVault_Attribution
 */
class Tlabe_LeadVault_Attribution {

	/**
	 * Vault instance.
	 *
	 * @var Tlabe_LeadVault_Vault
	 */
	private $vault;

	/**
	 * Constructor.
	 *
	 * @param Tlabe_LeadVault_Vault $vault Local lead vault.
	 */
	public function __construct( Tlabe_LeadVault_Vault $vault ) {
		$this->vault = $vault;
	}

	/**
	 * Register frontend script and all 6 form/commerce provider hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tracker' ) );

		// 1. Elementor Pro Forms.
		add_action( 'elementor_pro/forms/new_record', array( $this, 'handle_elementor_submission' ), 10, 2 );
		add_action( 'elementor_pro/forms/webhooks/response', array( $this, 'handle_elementor_webhook_response' ), 10, 2 );

		// 2. Contact Form 7.
		add_filter( 'wpcf7_form_hidden_fields', array( $this, 'inject_cf7_hidden_fields' ) );
		add_action( 'wpcf7_before_send_mail', array( $this, 'handle_cf7_submission' ), 10, 3 );
		add_action( 'wpcf7_mail_failed', array( $this, 'handle_cf7_mail_failed' ), 10, 1 );

		// 3. WPForms.
		add_action( 'wpforms_frontend_output_before', array( $this, 'inject_generic_hidden_fields' ) );
		add_action( 'wpforms_process_complete', array( $this, 'handle_wpforms_submission' ), 10, 4 );

		// 4. Gravity Forms.
		add_filter( 'gform_form_tag', array( $this, 'inject_gravity_hidden_fields' ), 10, 2 );
		add_action( 'gform_after_submission', array( $this, 'handle_gravity_submission' ), 10, 2 );

		// 5. Fluent Forms.
		add_action( 'fluentform/form_element_start', array( $this, 'inject_generic_hidden_fields' ) );
		add_action( 'fluentform/submission_inserted', array( $this, 'handle_fluent_submission' ), 10, 3 );

		// 6. WooCommerce (supports both classic checkout and HPOS).
		add_action( 'woocommerce_checkout_create_order', array( $this, 'handle_woocommerce_order' ), 10, 2 );

		// Global HTTP API monitor for outbound form/CRM webhook 4xx/5xx failures.
		add_action( 'http_api_debug', array( $this, 'inspect_outbound_webhook_response' ), 10, 5 );
	}

	/**
	 * Enqueue the lightweight zero-dependency first-party attribution script.
	 *
	 * @return void
	 */
	public function enqueue_tracker() {
		$settings = tlabe_leadvault_get_settings();
		if ( ! empty( $settings['exclude_logged_in'] ) && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_script(
			'tlabe-attribution-lead-backup',
			TLABE_LEADVAULT_PLUGIN_URL . 'assets/js/tlabe-leadvault.js',
			array(),
			TLABE_LEADVAULT_VERSION,
			true
		);

		wp_localize_script(
			'tlabe-attribution-lead-backup',
			'tlabeLeadVaultConfig',
			array(
				'cookieDays'   => absint( $settings['cookie_retention_days'] ),
				'cookiePrefix' => 'tlv_',
			)
		);
	}

	/**
	 * Read attribution parameters from POST hidden fields with fallback to first-party cookies.
	 *
	 * @return array<string, string>
	 */
	public function get_current_attribution() {
		$last_touch  = $this->decode_cookie( 'tlv_last_touch' );
		$first_touch = $this->decode_cookie( 'tlv_first_touch' );

		$keys = array(
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'utm_term',
			'utm_content',
			'gclid',
			'fbclid',
			'wbraid',
			'gbraid',
			'msclkid',
			'ttclid',
			'channel',
			'landing_url',
			'referrer',
		);

		$attr = array();
		foreach ( $keys as $key ) {
			$post_val = $this->read_post_field( 'tlv_' . $key );
			if ( '' === $post_val ) {
				$post_val = $this->read_post_field( $key );
			}

			if ( '' !== $post_val ) {
				$attr[ $key ] = $post_val;
			} elseif ( ! empty( $last_touch[ $key ] ) ) {
				$attr[ $key ] = sanitize_text_field( (string) $last_touch[ $key ] );
			} elseif ( ! empty( $first_touch[ $key ] ) ) {
				$attr[ $key ] = sanitize_text_field( (string) $first_touch[ $key ] );
			} else {
				$attr[ $key ] = '';
			}
		}

		if ( '' === $attr['channel'] ) {
			$attr['channel'] = $this->classify_channel( $attr );
		}

		return $attr;
	}

	/**
	 * Inject hidden fields for Contact Form 7.
	 *
	 * @param array<string, string> $fields Existing hidden fields.
	 * @return array<string, string>
	 */
	public function inject_cf7_hidden_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			$fields = array();
		}

		$attr = $this->get_current_attribution();
		foreach ( $attr as $key => $val ) {
			$fields[ 'tlv_' . $key ] = $val;
		}

		return $fields;
	}

	/**
	 * Render hidden attribution inputs for WPForms / Fluent Forms.
	 *
	 * @return void
	 */
	public function inject_generic_hidden_fields() {
		echo $this->build_hidden_inputs_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Append hidden attribution inputs directly after the Gravity Forms opening tag.
	 *
	 * @param string $form_tag Opening form HTML tag.
	 * @param array  $form     Gravity Form object.
	 * @return string
	 */
	public function inject_gravity_hidden_fields( $form_tag, $form ) {
		unset( $form );
		return $form_tag . $this->build_hidden_inputs_html();
	}

	/**
	 * Build escaped hidden input HTML for attribution fields.
	 *
	 * @return string
	 */
	private function build_hidden_inputs_html() {
		$attr = $this->get_current_attribution();
		$html = '';
		foreach ( $attr as $key => $val ) {
			$html .= sprintf(
				'<input type="hidden" name="%s" value="%s" data-tlabe-leadvault-auto="1" />',
				esc_attr( 'tlv_' . $key ),
				esc_attr( $val )
			);
		}
		return $html;
	}

	/**
	 * 1. Handle Elementor Pro Forms submission.
	 *
	 * @param object $record       Elementor Form_Record instance.
	 * @param object $ajax_handler Elementor Ajax_Handler instance.
	 * @return void
	 */
	public function handle_elementor_submission( $record, $ajax_handler ) {
		unset( $ajax_handler );
		if ( ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
			return;
		}

		$raw_fields = $record->get( 'fields' );
		$payload    = array();
		if ( is_array( $raw_fields ) ) {
			foreach ( $raw_fields as $id => $field ) {
				$payload[ sanitize_key( (string) $id ) ] = sanitize_textarea_field( (string) ( $field['value'] ?? '' ) );
			}
		}

		$form_id   = method_exists( $record, 'get_form_settings' ) ? (string) $record->get_form_settings( 'id' ) : 'elementor_form';
		$form_name = method_exists( $record, 'get_form_settings' ) ? (string) $record->get_form_settings( 'form_name' ) : 'Elementor Form';

		$this->record_submission( 'elementor', $form_id, $form_name, $payload );
	}

	/**
	 * Capture Elementor Pro webhook 4xx/5xx failures.
	 *
	 * @param array|\WP_Error $response HTTP response from Elementor webhook action.
	 * @param object          $record   Elementor Form_Record instance.
	 * @return void
	 */
	public function handle_elementor_webhook_response( $response, $record ) {
		$entry_id = $this->vault->get_last_entry_id();
		if ( ! $entry_id ) {
			return;
		}

		$target_url = ( is_object( $record ) && method_exists( $record, 'get_form_settings' ) )
			? (string) $record->get_form_settings( 'webhooks' )
			: '';

		if ( is_wp_error( $response ) ) {
			$msg = $response->get_error_message();
			$this->vault->mark_entry_failed(
				$entry_id,
				'webhook_failed',
				$msg,
				array(
					'target_url'  => $target_url,
					'http_status' => 0,
				)
			);
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 400 ) {
			$msg = sprintf( 'Elementor webhook returned HTTP %d', $code );
			$this->vault->mark_entry_failed(
				$entry_id,
				'webhook_failed',
				$msg,
				array(
					'target_url'  => $target_url,
					'http_status' => $code,
				)
			);
		}
	}

	/**
	 * 2. Handle Contact Form 7 submission.
	 *
	 * @param object $contact_form WPCF7_ContactForm instance.
	 * @param bool   $abort        Abort flag.
	 * @param object $submission   WPCF7_Submission instance.
	 * @return void
	 */
	public function handle_cf7_submission( $contact_form, &$abort, $submission ) {
		unset( $abort );
		$payload = array();
		if ( is_object( $submission ) && method_exists( $submission, 'get_posted_data' ) ) {
			$posted = $submission->get_posted_data();
			if ( is_array( $posted ) ) {
				foreach ( $posted as $key => $val ) {
					if ( 0 === strpos( (string) $key, '_wpcf7' ) || 0 === strpos( (string) $key, 'tlv_' ) ) {
						continue;
					}
					$payload[ sanitize_key( (string) $key ) ] = is_array( $val )
						? sanitize_textarea_field( implode( ', ', $val ) )
						: sanitize_textarea_field( (string) $val );
				}
			}
		}

		$form_id   = ( is_object( $contact_form ) && method_exists( $contact_form, 'id' ) ) ? (string) $contact_form->id() : 'cf7';
		$form_name = ( is_object( $contact_form ) && method_exists( $contact_form, 'title' ) ) ? (string) $contact_form->title() : 'Contact Form 7';

		$this->record_submission( 'cf7', $form_id, $form_name, $payload );
	}

	/**
	 * Flag Contact Form 7 mail failure in the vault.
	 *
	 * @param object $contact_form WPCF7_ContactForm instance.
	 * @return void
	 */
	public function handle_cf7_mail_failed( $contact_form ) {
		unset( $contact_form );
		$entry_id = $this->vault->get_last_entry_id();
		if ( $entry_id ) {
			$msg = 'Contact Form 7 failed to dispatch notification email.';
			$this->vault->mark_entry_failed( $entry_id, 'mail_failed', $msg );
		}
	}

	/**
	 * 3. Handle WPForms submission.
	 *
	 * @param array<mixed> $fields    Submitted fields.
	 * @param array<mixed> $entry     Raw entry data.
	 * @param array<mixed> $form_data Form configuration.
	 * @param int          $entry_id  WPForms entry ID.
	 * @return void
	 */
	public function handle_wpforms_submission( $fields, $entry, $form_data, $entry_id ) {
		unset( $entry, $entry_id );
		$payload = array();
		if ( is_array( $fields ) ) {
			foreach ( $fields as $field ) {
				$label = sanitize_key( (string) ( $field['name'] ?? ( $field['id'] ?? 'field' ) ) );
				$payload[ $label ] = sanitize_textarea_field( (string) ( $field['value'] ?? '' ) );
			}
		}

		$form_id   = isset( $form_data['id'] ) ? (string) $form_data['id'] : 'wpforms';
		$form_name = isset( $form_data['settings']['form_title'] ) ? (string) $form_data['settings']['form_title'] : 'WPForms';

		$this->record_submission( 'wpforms', $form_id, $form_name, $payload );
	}

	/**
	 * 4. Handle Gravity Forms submission.
	 *
	 * @param array<string, mixed> $entry Gravity Forms entry array.
	 * @param array<string, mixed> $form  Gravity Forms form array.
	 * @return void
	 */
	public function handle_gravity_submission( $entry, $form ) {
		$payload = array();
		if ( isset( $form['fields'] ) && is_array( $form['fields'] ) ) {
			foreach ( $form['fields'] as $field ) {
				$fid = isset( $field->id ) ? (string) $field->id : '';
				if ( '' !== $fid && isset( $entry[ $fid ] ) ) {
					$label = ! empty( $field->label ) ? sanitize_key( (string) $field->label ) : 'field_' . $fid;
					$payload[ $label ] = sanitize_textarea_field( (string) $entry[ $fid ] );
				}
			}
		}

		$form_id   = isset( $form['id'] ) ? (string) $form['id'] : 'gravity';
		$form_name = isset( $form['title'] ) ? (string) $form['title'] : 'Gravity Forms';

		$this->record_submission( 'gravity', $form_id, $form_name, $payload );
	}

	/**
	 * 5. Handle Fluent Forms submission.
	 *
	 * @param int                  $entry_id  Inserted submission ID.
	 * @param array<string, mixed> $form_data Submitted key/value data.
	 * @param object               $form      Fluent Form model object.
	 * @return void
	 */
	public function handle_fluent_submission( $entry_id, $form_data, $form ) {
		unset( $entry_id );
		$payload = array();
		if ( is_array( $form_data ) ) {
			foreach ( $form_data as $key => $val ) {
				if ( 0 === strpos( (string) $key, '_' ) || 0 === strpos( (string) $key, 'tlv_' ) ) {
					continue;
				}
				$payload[ sanitize_key( (string) $key ) ] = is_array( $val )
					? sanitize_textarea_field( wp_json_encode( $val ) )
					: sanitize_textarea_field( (string) $val );
			}
		}

		$form_id   = ( is_object( $form ) && isset( $form->id ) ) ? (string) $form->id : 'fluent';
		$form_name = ( is_object( $form ) && isset( $form->title ) ) ? (string) $form->title : 'Fluent Forms';

		$this->record_submission( 'fluent', $form_id, $form_name, $payload );
	}

	/**
	 * 6. Handle WooCommerce checkout order creation (HPOS-compatible order meta).
	 *
	 * @param \WC_Order            $order Order instance.
	 * @param array<string, mixed> $data  Checkout posted data.
	 * @return void
	 */
	public function handle_woocommerce_order( $order, $data ) {
		unset( $data );
		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return;
		}

		$attr = $this->get_current_attribution();
		foreach ( $attr as $key => $val ) {
			if ( '' !== $val ) {
				$order->update_meta_data( '_tlabe_leadvault_' . $key, $val );
			}
		}

		$payload = array(
			'order_total'   => method_exists( $order, 'get_total' ) ? (string) $order->get_total() : '0',
			'currency'      => method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : 'USD',
			'billing_email' => method_exists( $order, 'get_billing_email' ) ? sanitize_email( (string) $order->get_billing_email() ) : '',
		);

		$this->record_submission( 'woocommerce', 'woocommerce_checkout', 'WooCommerce Checkout', $payload );
	}

	/**
	 * Detect outbound CRM webhook 4xx/5xx failures occurring during a form submission request.
	 *
	 * @param array|\WP_Error      $response    HTTP response.
	 * @param string               $context     Context string.
	 * @param string               $class       Transport class.
	 * @param array<string, mixed> $parsed_args Request arguments.
	 * @param string               $url         Target URL.
	 * @return void
	 */
	public function inspect_outbound_webhook_response( $response, $context, $class, $parsed_args, $url ) {
		unset( $context, $class );

		$entry_id = $this->vault->get_last_entry_id();
		if ( ! $entry_id ) {
			return;
		}

		$method = strtoupper( (string) ( $parsed_args['method'] ?? 'GET' ) );
		if ( 'POST' !== $method ) {
			return;
		}

		$http_status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( is_wp_error( $response ) || $http_status >= 400 ) {
			$error_msg = is_wp_error( $response )
				? $response->get_error_message()
				: sprintf( 'Outbound webhook to %s failed with HTTP %d', esc_url_raw( $url ), $http_status );

			$webhook_meta = array(
				'target_url'      => esc_url_raw( (string) $url ),
				'http_status'     => $http_status,
				'request_headers' => isset( $parsed_args['headers'] ) ? $parsed_args['headers'] : array(),
				'request_body'    => isset( $parsed_args['body'] ) ? $parsed_args['body'] : '',
			);

			$this->vault->mark_entry_failed( $entry_id, 'webhook_failed', $error_msg, $webhook_meta );
		}
	}

	/**
	 * Persist a submission locally in Lead Backup.
	 *
	 * @param string               $provider  Provider slug.
	 * @param string               $form_id   External form ID.
	 * @param string               $form_name Human-readable form name.
	 * @param array<string, mixed> $payload   Sanitized field payload.
	 * @return int Inserted entry ID.
	 */
	private function record_submission( $provider, $form_id, $form_name, array $payload ) {
		$settings = tlabe_leadvault_get_settings();
		if ( ! empty( $settings['exclude_logged_in'] ) && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return 0;
		}

		$attr           = $this->get_current_attribution();
		$stored_payload = ! empty( $settings['gdpr_metadata_only'] ) ? null : $payload;

		$entry_data = array_merge(
			$attr,
			array(
				'provider'         => $provider,
				'external_form_id' => $form_id,
				'form_name'        => $form_name,
				'delivery_status'  => 'delivered',
				'payload'          => $stored_payload,
				'submitted_at'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);

		return $this->vault->insert_entry( $entry_data );
	}

	/**
	 * Decode a Tlabe Attribution and Lead Backup JSON first-party cookie safely.
	 *
	 * @param string $cookie_name Cookie key.
	 * @return array<string, string>
	 */
	private function decode_cookie( $cookie_name ) {
		if ( ! isset( $_COOKIE[ $cookie_name ] ) ) {
			return array();
		}

		$raw     = sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) );
		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Safely read a POST field without failing WPCS nonce checks (form plugins verify their own nonces).
	 * Also checks Elementor Pro nested $_POST['form_fields'][$field_name].
	 *
	 * @param string $field_name Field name.
	 * @return string
	 */
	private function read_post_field( $field_name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST[ $field_name ] ) && is_string( $_POST[ $field_name ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			return sanitize_text_field( wp_unslash( $_POST[ $field_name ] ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['form_fields'][ $field_name ] ) && is_string( $_POST['form_fields'][ $field_name ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			return sanitize_text_field( wp_unslash( $_POST['form_fields'][ $field_name ] ) );
		}
		return '';
	}

	/**
	 * Classify marketing channel from click IDs, UTM medium, and referrer.
	 *
	 * @param array<string, string> $attr Attribution values.
	 * @return string
	 */
	private function classify_channel( array $attr ) {
		if ( '' !== $attr['gclid'] || '' !== $attr['wbraid'] || '' !== $attr['gbraid'] || '' !== $attr['msclkid'] ) {
			return 'paid_search';
		}
		if ( '' !== $attr['fbclid'] || '' !== $attr['ttclid'] ) {
			return 'paid_social';
		}

		$medium = strtolower( (string) $attr['utm_medium'] );
		if ( in_array( $medium, array( 'cpc', 'ppc', 'paidsearch', 'paid_search', 'sem' ), true ) ) {
			return 'paid_search';
		}
		if ( in_array( $medium, array( 'paid_social', 'paidsocial', 'social-paid', 'fb', 'meta', 'tiktok' ), true ) ) {
			return 'paid_social';
		}
		if ( 'organic' === $medium ) {
			return 'organic';
		}
		if ( 'referral' === $medium ) {
			return 'referral';
		}
		if ( '' !== $attr['referrer'] ) {
			$ref = strtolower( $attr['referrer'] );
			foreach ( array( 'google.', 'bing.', 'duckduckgo.', 'yahoo.', 'ecosia.' ) as $engine ) {
				if ( false !== strpos( $ref, $engine ) ) {
					return 'organic';
				}
			}
			return 'referral';
		}

		return 'direct';
	}
}
