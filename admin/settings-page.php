<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce -> Postlora Admin Settings, Diagnostics, Self-Test & Audit Log Export.
 */
class Postlora_Admin_Settings {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 65 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_postlora_save_settings', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_postlora_export_audit_csv', array( __CLASS__, 'handle_csv_export' ) );
	}

	public static function register_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Postlora AI Support', 'postlora-for-woocommerce' ),
			__( 'Postlora', 'postlora-for-woocommerce' ),
			'manage_woocommerce',
			'postlora-settings',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueue admin settings script strictly on the Postlora settings page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public static function enqueue_admin_assets( $hook_suffix ) {
		if ( 'woocommerce_page_postlora-settings' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_script(
			'postlora-admin',
			POSTLORA_PLUGIN_URL . 'assets/js/postlora-admin.js',
			array(),
			POSTLORA_VERSION,
			true
		);
		wp_localize_script(
			'postlora-admin',
			'PostloraAdminConfig',
			array(
				'byomPresets'     => Postlora_Local_LLM::get_byom_presets(),
				'selfPresets'     => Postlora_Local_LLM::get_self_hosted_presets(),
				'selfTestUrl'     => esc_url_raw( rest_url( 'postlora/v1/admin/self-test' ) ),
				'selfTestNonce'   => wp_create_nonce( 'wp_rest' ),
				'suggestedPolicy' => self::extract_wc_policy_snippet(),
				'labels'          => array(
					'protoAnthropic'  => __( 'Protocol: Native Anthropic Messages API (/v1/messages)', 'postlora-for-woocommerce' ),
					'protoOpenAI'     => __( 'Protocol: OpenAI-Compatible (/chat/completions)', 'postlora-for-woocommerce' ),
					'protoOllama'     => __( 'Protocol: Native Ollama API (/api/chat)', 'postlora-for-woocommerce' ),
					'protoOpenAIV1'   => __( 'Protocol: OpenAI-Compatible (/v1/chat/completions)', 'postlora-for-woocommerce' ),
					'runningSelfTest' => __( 'Running self-test...', 'postlora-for-woocommerce' ),
					'passed'          => __( 'Passed', 'postlora-for-woocommerce' ),
					'failed'          => __( 'Failed', 'postlora-for-woocommerce' ),
					'networkError'    => __( 'Network error', 'postlora-for-woocommerce' ),
				),
			)
		);
	}

	public static function handle_save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'postlora-for-woocommerce' ) );
		}
		check_admin_referer( 'postlora_save_settings_nonce' );

		$post_val = static function ( $key, $sanitizer, $default = '' ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_admin_referer().
			if ( ! isset( $_POST[ $key ] ) ) {
				return (string) $default;
			}
			switch ( $sanitizer ) {
				case 'sanitize_key':
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_admin_referer().
					return sanitize_key( wp_unslash( $_POST[ $key ] ) );
				case 'esc_url_raw':
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_admin_referer().
					return esc_url_raw( trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) );
				case 'sanitize_textarea_field':
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_admin_referer().
					return sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) );
				case 'sanitize_email':
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_admin_referer().
					return sanitize_email( wp_unslash( $_POST[ $key ] ) );
				case 'wp_kses_post':
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_admin_referer().
					return wp_kses_post( wp_unslash( $_POST[ $key ] ) );
				default:
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_admin_referer().
					return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
		};

		$mode = $post_val( 'postlora_ai_mode', 'sanitize_key', 'off' );
		if ( ! in_array( $mode, array( 'byom_cloud', 'self_hosted', 'managed' ), true ) ) {
			$mode = 'off';
		}
		$missing_consent = 'managed' === $mode && '1' !== $post_val( 'postlora_managed_opt_in', 'sanitize_text_field' );
		if ( $missing_consent ) {
			$mode = 'off';
		}
		if ( 'managed' === $mode ) {
			update_option( 'postlora_managed_opt_in', '1' );
		} else {
			delete_option( 'postlora_managed_opt_in' );
		}
		update_option( 'postlora_ai_mode', $mode );

		update_option( 'postlora_widget_enabled', '' !== $post_val( 'postlora_widget_enabled', 'sanitize_text_field' ) ? 1 : 0 );
		update_option( 'postlora_hide_on_checkout', '' !== $post_val( 'postlora_hide_on_checkout', 'sanitize_text_field' ) ? 1 : 0 );
		update_option( 'postlora_enable_wismo', '' !== $post_val( 'postlora_enable_wismo', 'sanitize_text_field' ) ? 1 : 0 );
		update_option( 'postlora_enable_returns', '' !== $post_val( 'postlora_enable_returns', 'sanitize_text_field' ) ? 1 : 0 );
		update_option( 'postlora_enable_credit', '' !== $post_val( 'postlora_enable_credit', 'sanitize_text_field' ) ? 1 : 0 );

		// BYOM Cloud API settings (key stays strictly in merchant WP database, encrypted at rest).
		$presets       = Postlora_Local_LLM::get_byom_presets();
		$byom_provider = $post_val( 'postlora_byom_provider', 'sanitize_key', 'openai' );
		if ( ! isset( $presets[ $byom_provider ] ) ) {
			$byom_provider = 'openai';
		}
		update_option( 'postlora_byom_provider', $byom_provider );
		update_option( 'postlora_byom_base_url', $post_val( 'postlora_byom_base_url', 'esc_url_raw' ) );
		update_option( 'postlora_byom_model', $post_val( 'postlora_byom_model', 'sanitize_text_field' ) );
		$new_byom_key = $post_val( 'postlora_byom_api_key', 'sanitize_text_field' );
		if ( '' !== $new_byom_key ) {
			update_option( 'postlora_byom_api_key_enc', Postlora_Security::encrypt_secret( $new_byom_key ) );
		} elseif ( '' !== $post_val( 'postlora_clear_byom_key', 'sanitize_text_field' ) ) {
			delete_option( 'postlora_byom_api_key_enc' );
		}

		// Free Self-Hosted Open-Weight (Ollama / llama.cpp / vLLM / LM Studio / Local Gateways) settings.
		$self_presets  = Postlora_Local_LLM::get_self_hosted_presets();
		$self_provider = $post_val( 'postlora_self_hosted_provider', 'sanitize_key', 'ollama_native' );
		if ( ! isset( $self_presets[ $self_provider ] ) ) {
			$self_provider = 'ollama_native';
		}
		update_option( 'postlora_self_hosted_provider', $self_provider );
		update_option( 'postlora_self_hosted_url', $post_val( 'postlora_self_hosted_url', 'esc_url_raw' ) );
		update_option( 'postlora_self_hosted_model', $post_val( 'postlora_self_hosted_model', 'sanitize_text_field' ) );
		$new_local_key = $post_val( 'postlora_self_hosted_key', 'sanitize_text_field' );
		if ( '' !== $new_local_key ) {
			update_option( 'postlora_self_hosted_key_enc', Postlora_Security::encrypt_secret( $new_local_key ) );
		}

		// Optional Paid Managed AI ($8/mo or $79/yr) via postlora-api.kintlora.com.
		update_option( 'postlora_managed_endpoint', $post_val( 'postlora_managed_endpoint', 'esc_url_raw', POSTLORA_MANAGED_DEFAULT_ENDPOINT ) );
		update_option( 'postlora_managed_store_id', $post_val( 'postlora_managed_store_id', 'sanitize_text_field' ) );
		$new_managed_secret = $post_val( 'postlora_managed_secret', 'sanitize_text_field' );
		if ( '' !== $new_managed_secret ) {
			update_option( 'postlora_managed_secret_enc', Postlora_Security::encrypt_secret( $new_managed_secret ) );
		}

		// Support, Widget Branding & Store Policy FAQ Context.
		$brand_color = sanitize_hex_color( $post_val( 'postlora_brand_color', 'sanitize_text_field', '#143e31' ) );
		update_option( 'postlora_brand_color', $brand_color ? $brand_color : '#143e31' );
		update_option( 'postlora_store_policy', substr( $post_val( 'postlora_store_policy', 'sanitize_textarea_field' ), 0, 2500 ) );
		update_option( 'postlora_fluent_support_enabled', '' !== $post_val( 'postlora_fluent_support_enabled', 'sanitize_text_field' ) ? 1 : 0 );
		update_option( 'postlora_handoff_email', $post_val( 'postlora_handoff_email', 'sanitize_email', (string) get_option( 'admin_email', '' ) ) );
		update_option( 'postlora_portal_url', $post_val( 'postlora_portal_url', 'esc_url_raw' ) );
		update_option( 'postlora_return_instructions', $post_val( 'postlora_return_instructions', 'wp_kses_post' ) );
		update_option( 'postlora_audit_retention_days', max( 7, min( 365, absint( $post_val( 'postlora_audit_retention_days', 'sanitize_text_field', '90' ) ) ) ) );

		// Optional Bot Protection (Turnstile).
		update_option( 'postlora_turnstile_site_key', $post_val( 'postlora_turnstile_site_key', 'sanitize_text_field' ) );
		update_option( 'postlora_turnstile_secret_key', $post_val( 'postlora_turnstile_secret_key', 'sanitize_text_field' ) );

		$active_tab = $post_val( 'postlora_active_tab', 'sanitize_key', 'ai' );
		if ( ! in_array( $active_tab, array( 'ai', 'widget', 'audit' ), true ) ) {
			$active_tab = 'ai';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'postlora-settings',
					'tab'     => $missing_consent ? 'ai' : $active_tab,
					'updated' => $missing_consent ? 'managed_off' : '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function handle_csv_export() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'postlora-for-woocommerce' ) );
		}
		check_admin_referer( 'postlora_export_csv_nonce' );

		$rows = Postlora_Audit::get_recent( 500 );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="postlora-audit-' . gmdate( 'Ymd-His' ) . '.csv"' );

		$csv_line = static function ( array $cells ) {
			return implode(
				',',
				array_map(
					static function ( $v ) {
						$s = (string) $v;
						// Prevent CSV formula injection in Excel/Sheets.
						if ( '' !== $s && in_array( $s[0], array( '=', '+', '-', '@' ), true ) ) {
							$s = "'" . $s;
						}
						return '"' . str_replace( '"', '""', $s ) . '"';
					},
					$cells
				)
			) . "\r\n";
		};

		$csv = $csv_line( array( 'ID', 'Timestamp (UTC)', 'Conversation ID', 'Order ID', 'Event', 'AI Mode', 'Auth Method', 'Details JSON' ) );
		foreach ( $rows as $r ) {
			$csv .= $csv_line(
				array(
					$r['id'],
					$r['created_at'],
					$r['conversation_id'],
					$r['order_id'],
					$r['event_type'],
					$r['ai_mode'],
					$r['auth_method'],
					$r['payload_json'],
				)
			);
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain CSV download response with text/csv header.
		echo $csv;
		exit;
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$mode             = Postlora_Security::ai_mode();
		$byom_presets     = Postlora_Local_LLM::get_byom_presets();
		$byom_base_url    = (string) get_option( 'postlora_byom_base_url', 'https://api.openai.com/v1' );
		$byom_provider    = (string) get_option( 'postlora_byom_provider', '' );
		if ( '' === $byom_provider || ! isset( $byom_presets[ $byom_provider ] ) ) {
			$byom_provider = Postlora_Local_LLM::infer_byom_provider( $byom_base_url );
		}
		$byom_is_anth     = Postlora_Local_LLM::is_anthropic_request( $byom_provider, $byom_base_url );
		$self_presets     = Postlora_Local_LLM::get_self_hosted_presets();
		$self_base_url    = (string) get_option( 'postlora_self_hosted_url', 'http://127.0.0.1:11434' );
		$self_provider    = (string) get_option( 'postlora_self_hosted_provider', '' );
		if ( '' === $self_provider || ! isset( $self_presets[ $self_provider ] ) ) {
			$self_provider = Postlora_Local_LLM::infer_self_hosted_provider( $self_base_url );
		}
		$self_is_ollama   = Postlora_Local_LLM::is_ollama_native_request( $self_provider, $self_base_url );
		$self_is_anth     = ! $self_is_ollama && Postlora_Local_LLM::is_anthropic_request( $self_provider, $self_base_url );
		$kintlora_active  = Postlora_Orders::is_kintlora_active();
		$fluent_active    = Postlora_REST_API::is_fluent_support_active();
		$stats            = Postlora_Audit::get_30d_stats();
		$recent_logs      = Postlora_Audit::get_recent( 25 );
		$has_byom_key     = '' !== trim( (string) get_option( 'postlora_byom_api_key_enc', '' ) );
		$has_managed_sec  = '' !== trim( (string) get_option( 'postlora_managed_secret_enc', '' ) );
		$brand_color      = sanitize_hex_color( (string) get_option( 'postlora_brand_color', '#143e31' ) ) ?: '#143e31';
		$store_policy     = (string) get_option( 'postlora_store_policy', '' );
		$suggested_policy = self::extract_wc_policy_snippet();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selector for navigation.
		$active_tab       = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : 'ai';
		if ( ! in_array( $active_tab, array( 'ai', 'widget', 'audit' ), true ) ) {
			$active_tab = 'ai';
		}
		$tab_base_url     = admin_url( 'admin.php?page=postlora-settings' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Postlora for WooCommerce', 'postlora-for-woocommerce' ); ?> <span style="font-size:13px;font-weight:400;color:#64748b;">by Kintlora · v<?php echo esc_html( POSTLORA_VERSION ); ?></span></h1>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post-redirect status notice. ?>
			<?php $updated = isset( $_GET['updated'] ) ? sanitize_text_field( wp_unslash( $_GET['updated'] ) ) : ''; ?>
			<?php if ( 'managed_off' === $updated || ( 'off' === $mode && 'managed' === get_option( 'postlora_ai_mode' ) ) ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Managed AI and the chat widget are off. To enable them, select Managed AI, check the data sharing box and save your settings.', 'postlora-for-woocommerce' ); ?></p></div>
			<?php elseif ( '1' === $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Postlora settings saved.', 'postlora-for-woocommerce' ); ?></p></div>
			<?php endif; ?>

			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin:16px 0 18px;max-width:960px;">
				<div class="card" style="margin:0;padding:14px;"><strong><?php esc_html_e( '30d Conversations', 'postlora-for-woocommerce' ); ?></strong><div style="font-size:24px;margin-top:4px;"><?php echo esc_html( (string) $stats['conversations'] ); ?></div></div>
				<div class="card" style="margin:0;padding:14px;"><strong><?php esc_html_e( 'Verified Lookups', 'postlora-for-woocommerce' ); ?></strong><div style="font-size:24px;margin-top:4px;"><?php echo esc_html( (string) $stats['order_lookups'] ); ?></div></div>
				<div class="card" style="margin:0;padding:14px;"><strong><?php esc_html_e( 'Returns Submitted', 'postlora-for-woocommerce' ); ?></strong><div style="font-size:24px;margin-top:4px;"><?php echo esc_html( (string) $stats['returns_submitted'] ); ?></div></div>
				<div class="card" style="margin:0;padding:14px;"><strong><?php esc_html_e( 'Store Credits Issued', 'postlora-for-woocommerce' ); ?></strong><div style="font-size:24px;margin-top:4px;"><?php echo esc_html( (string) $stats['credits_issued'] ); ?></div></div>
				<div class="card" style="margin:0;padding:14px;"><strong><?php esc_html_e( 'Human Handoffs', 'postlora-for-woocommerce' ); ?></strong><div style="font-size:24px;margin-top:4px;"><?php echo esc_html( (string) $stats['human_handoffs'] ); ?></div></div>
			</div>

			<div class="card" style="max-width:960px;padding:14px 18px;margin-bottom:18px;">
				<strong><?php esc_html_e( 'Kintlora for WooCommerce', 'postlora-for-woocommerce' ); ?></strong><br>
				<?php if ( $kintlora_active ) : ?>
					<span style="color:#15803d;font-weight:600;"><?php esc_html_e( 'Active. Your return policy controls eligible items and credit offers. Withdrawal links use your configured EU withdrawal page.', 'postlora-for-woocommerce' ); ?></span>
				<?php else : ?>
					<span style="color:#b45309;"><?php esc_html_e( 'Optional. Postlora works on its own for order tracking, policy questions and human handoff. Add the returns plugin for item-level returns, eligible credit offers and EU withdrawal links.', 'postlora-for-woocommerce' ); ?></span>
					<a class="button button-small" style="margin-left:8px;" href="<?php echo esc_url( admin_url( 'plugin-install.php?s=kintlora&tab=search&type=term' ) ); ?>"><?php esc_html_e( 'Find Kintlora for WooCommerce', 'postlora-for-woocommerce' ); ?></a>
				<?php endif; ?>
				<?php if ( $fluent_active ) : ?>
					<div style="margin-top:8px;padding-top:8px;border-top:1px solid #e2e8f0;">
						<strong><?php esc_html_e( 'Fluent Support:', 'postlora-for-woocommerce' ); ?></strong>
						<span style="color:#15803d;font-weight:600;"><?php esc_html_e( 'Detected & Connected — Human handoffs automatically create Fluent Support tickets (falls back to email if disabled).', 'postlora-for-woocommerce' ); ?></span>
					</div>
				<?php endif; ?>
			</div>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Postlora settings tabs', 'postlora-for-woocommerce' ); ?>" style="max-width:960px;margin-bottom:16px;">
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'ai', $tab_base_url ) ); ?>" class="nav-tab<?php echo 'ai' === $active_tab ? ' nav-tab-active' : ''; ?>" data-postlora-tab="ai">
					<?php esc_html_e( 'AI Provider', 'postlora-for-woocommerce' ); ?>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'widget', $tab_base_url ) ); ?>" class="nav-tab<?php echo 'widget' === $active_tab ? ' nav-tab-active' : ''; ?>" data-postlora-tab="widget">
					<?php esc_html_e( 'Widget & Guardrails', 'postlora-for-woocommerce' ); ?>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'audit', $tab_base_url ) ); ?>" class="nav-tab<?php echo 'audit' === $active_tab ? ' nav-tab-active' : ''; ?>" data-postlora-tab="audit">
					<?php
					/* translators: %d: Number of recent audit log entries. */
					echo esc_html( sprintf( __( 'Audit Log (%d)', 'postlora-for-woocommerce' ), count( $recent_logs ) ) );
					?>
				</a>
			</nav>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:960px;" id="postlora-settings-form">
				<input type="hidden" name="action" value="postlora_save_settings">
				<input type="hidden" name="postlora_active_tab" id="postlora-active-tab-input" value="<?php echo esc_attr( $active_tab ); ?>">
				<?php wp_nonce_field( 'postlora_save_settings_nonce' ); ?>

				<div data-postlora-panel="ai"<?php echo 'ai' === $active_tab ? '' : ' style="display:none;"'; ?>>
				<h2><?php esc_html_e( 'AI Provider Mode', 'postlora-for-woocommerce' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Mode', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<fieldset>
								<label style="display:block;margin-bottom:8px;">
									<input type="radio" name="postlora_ai_mode" value="off" <?php checked( $mode, 'off' ); ?>>
									<strong><?php esc_html_e( 'Off', 'postlora-for-woocommerce' ); ?></strong>
									<span class="description"><?php esc_html_e( 'Hide the chat widget and stop sending requests to AI providers. Your store connection and saved credentials stay in place.', 'postlora-for-woocommerce' ); ?></span>
								</label>
								<label style="display:block;margin-bottom:8px;">
									<input type="radio" name="postlora_ai_mode" value="byom_cloud" <?php checked( $mode, 'byom_cloud' ); ?>>
									<strong><?php esc_html_e( 'Free — Bring Your Own Cloud API (BYOM · $0)', 'postlora-for-woocommerce' ); ?></strong>
									<span class="description"><?php esc_html_e( 'WordPress sends chats, any saved store policy and verified order summaries directly to your chosen API. Provider fees may apply. No Kintlora account required.', 'postlora-for-woocommerce' ); ?></span>
								</label>
								<label style="display:block;margin-bottom:8px;">
									<input type="radio" name="postlora_ai_mode" value="self_hosted" <?php checked( $mode, 'self_hosted' ); ?>>
									<strong><?php esc_html_e( 'Free — Self-Hosted Open-Weight Model ($0)', 'postlora-for-woocommerce' ); ?></strong>
									<span class="description"><?php esc_html_e( 'Use your own Ollama, llama.cpp, vLLM or LM Studio endpoint. Your model must support tool calling. No Kintlora account required.', 'postlora-for-woocommerce' ); ?></span>
								</label>
								<label style="display:block;">
									<input type="radio" name="postlora_ai_mode" value="managed" <?php checked( $mode, 'managed' ); ?>>
									<strong><?php esc_html_e( 'Postlora Managed AI — optional', 'postlora-for-woocommerce' ); ?></strong>
									<span class="description"><?php esc_html_e( 'The pilot includes one store and 100 conversations per month. For $79/year or $8/month, connect up to 100 stores with no monthly conversation quota. Session and rate limits apply to both. Billing is separate from Kintlora Returns Cloud.', 'postlora-for-woocommerce' ); ?></span>
								</label>
							</fieldset>
						</td>
					</tr>

					<tr data-postlora-mode-row="byom_cloud"<?php echo 'byom_cloud' === $mode ? '' : ' style="display:none;"'; ?>>
						<th scope="row"><?php esc_html_e( 'BYOM Cloud Provider & Model', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:8px;">
								<select id="postlora-byom-provider" name="postlora_byom_provider" class="regular-text">
									<?php foreach ( $byom_presets as $preset_key => $preset ) : ?>
										<option value="<?php echo esc_attr( $preset_key ); ?>" <?php selected( $byom_provider, $preset_key ); ?>><?php echo esc_html( $preset['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
								<span id="postlora-byom-protocol-badge" style="display:inline-block;padding:3px 8px;border-radius:4px;font-size:12px;font-weight:500;background:#eef2ff;color:#3730a3;">
									<?php
									echo esc_html(
										$byom_is_anth
											? __( 'Protocol: Native Anthropic Messages API (/v1/messages)', 'postlora-for-woocommerce' )
											: __( 'Protocol: OpenAI-Compatible (/chat/completions)', 'postlora-for-woocommerce' )
									);
									?>
								</span>
							</div>
							<input type="url" id="postlora-byom-base-url" name="postlora_byom_base_url" value="<?php echo esc_attr( $byom_base_url ); ?>" class="regular-text" placeholder="https://api.openai.com/v1">
							<p class="description"><?php esc_html_e( 'Auto-filled from Provider Preset above (editable for custom gateways/proxies). Gemini URLs without /openai are normalized automatically.', 'postlora-for-woocommerce' ); ?></p>
							<input type="text" id="postlora-byom-model" name="postlora_byom_model" value="<?php echo esc_attr( (string) get_option( 'postlora_byom_model', 'gpt-4o-mini' ) ); ?>" class="regular-text" style="margin-top:6px;" placeholder="gpt-4o-mini / claude-haiku-4-5 / gemini-2.5-flash">
							<br>
							<input type="password" name="postlora_byom_api_key" value="" class="regular-text" style="margin-top:6px;" placeholder="<?php echo $has_byom_key ? esc_attr__( 'Saved (leave blank to keep)', 'postlora-for-woocommerce' ) : esc_attr__( 'Paste your API key', 'postlora-for-woocommerce' ); ?>" autocomplete="new-password">
							<?php if ( $has_byom_key ) : ?>
								<label style="margin-left:8px;"><input type="checkbox" name="postlora_clear_byom_key" value="1"> <?php esc_html_e( 'Clear saved key', 'postlora-for-woocommerce' ); ?></label>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Encrypted at rest inside your WordPress DB (AES-256-GCM). Tip: always set a monthly Spend Limit in your AI provider dashboard.', 'postlora-for-woocommerce' ); ?></p>
						</td>
					</tr>

					<tr data-postlora-mode-row="self_hosted"<?php echo 'self_hosted' === $mode ? '' : ' style="display:none;"'; ?>>
						<th scope="row"><?php esc_html_e( 'Self-Hosted Runtime & Endpoint', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:8px;">
								<select id="postlora-self-hosted-provider" name="postlora_self_hosted_provider" class="regular-text">
									<?php foreach ( $self_presets as $preset_key => $preset ) : ?>
										<option value="<?php echo esc_attr( $preset_key ); ?>" <?php selected( $self_provider, $preset_key ); ?>><?php echo esc_html( $preset['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
								<span id="postlora-self-hosted-protocol-badge" style="display:inline-block;padding:3px 8px;border-radius:4px;font-size:12px;font-weight:500;background:#dcfce7;color:#166534;">
									<?php
									if ( $self_is_ollama ) {
										echo esc_html__( 'Protocol: Native Ollama API (/api/chat)', 'postlora-for-woocommerce' );
									} elseif ( $self_is_anth ) {
										echo esc_html__( 'Protocol: Native Anthropic Messages API (/v1/messages)', 'postlora-for-woocommerce' );
									} else {
										echo esc_html__( 'Protocol: OpenAI-Compatible (/v1/chat/completions)', 'postlora-for-woocommerce' );
									}
									?>
								</span>
							</div>
							<input type="url" id="postlora-self-hosted-url" name="postlora_self_hosted_url" value="<?php echo esc_attr( $self_base_url ); ?>" class="regular-text" placeholder="http://127.0.0.1:11434">
							<p class="description"><?php esc_html_e( 'Auto-filled from Runtime Preset above (editable for Docker / LAN / VPC hosts). Bare OpenAI-compatible hosts automatically append /v1/chat/completions.', 'postlora-for-woocommerce' ); ?></p>
							<input type="text" id="postlora-self-hosted-model" name="postlora_self_hosted_model" value="<?php echo esc_attr( (string) get_option( 'postlora_self_hosted_model', 'qwen3:4b' ) ); ?>" class="regular-text" style="margin-top:6px;" placeholder="qwen3:4b or gemma4:e4b">
							<br>
							<input type="password" name="postlora_self_hosted_key" value="" class="regular-text" style="margin-top:6px;" placeholder="<?php esc_attr_e( 'Optional API key / bearer token (leave blank if none)', 'postlora-for-woocommerce' ); ?>" autocomplete="new-password">
						</td>
					</tr>

					<tr data-postlora-mode-row="managed"<?php echo 'managed' === $mode ? '' : ' style="display:none;"'; ?>>
						<th scope="row"><?php esc_html_e( 'Managed AI Connection', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="postlora_managed_opt_in" value="1" autocomplete="off" <?php checked( $mode, 'managed' ); ?>>
								<?php esc_html_e( 'I authorize Postlora to send shopper messages, site and language details, my store policy and verified order summaries to Kintlora for AI replies.', 'postlora-for-woocommerce' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Order summaries can include items, amounts, destination city and country, tracking and return eligibility. To stop sharing, clear this box and save.', 'postlora-for-woocommerce' ); ?>
								<a href="https://kintlora.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'postlora-for-woocommerce' ); ?></a>
								· <a href="https://kintlora.com/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'postlora-for-woocommerce' ); ?></a>
							</p>
							<p>
								<a href="https://kintlora.com/console/stores" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'WooCommerce stores', 'postlora-for-woocommerce' ); ?></a><br>
								<?php esc_html_e( 'Enable Postlora Managed AI for this store. Reuse your existing WordPress connection or select Connect WordPress to get a key.', 'postlora-for-woocommerce' ); ?>
							</p>
							<p>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=kintlora-store-connection' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'WooCommerce → Kintlora connection', 'postlora-for-woocommerce' ); ?></a><br>
								<?php esc_html_e( 'Enter the key or refresh the connection. Return here to save your provider choice and run the self-test.', 'postlora-for-woocommerce' ); ?>
							</p>
							<details><summary><?php esc_html_e( 'Manual credentials', 'postlora-for-woocommerce' ); ?></summary>
							<input type="url" name="postlora_managed_endpoint" value="<?php echo esc_attr( (string) get_option( 'postlora_managed_endpoint', POSTLORA_MANAGED_DEFAULT_ENDPOINT ) ); ?>" class="regular-text" placeholder="https://postlora-api.kintlora.com">
							<br>
							<input type="text" name="postlora_managed_store_id" value="<?php echo esc_attr( (string) get_option( 'postlora_managed_store_id', '' ) ); ?>" class="regular-text" style="margin-top:6px;" placeholder="<?php esc_attr_e( 'Store ID from Postlora settings in Kintlora Console', 'postlora-for-woocommerce' ); ?>">
							<br>
							<input type="password" name="postlora_managed_secret" value="" class="regular-text" style="margin-top:6px;" placeholder="<?php echo $has_managed_sec ? esc_attr__( 'HMAC Secret saved (leave blank to keep)', 'postlora-for-woocommerce' ) : esc_attr__( 'HMAC Secret', 'postlora-for-woocommerce' ); ?>" autocomplete="new-password">
							</details>
						</td>
					</tr>
				</table>

				<p class="description"><?php esc_html_e( 'Save Postlora Settings before testing. The test checks tool calling for your own model or connectivity for Managed AI.', 'postlora-for-woocommerce' ); ?></p>
				<p>
					<button type="button" id="postlora-self-test-btn" class="button button-secondary"><?php esc_html_e( 'Run self-test', 'postlora-for-woocommerce' ); ?></button>
					<span id="postlora-self-test-out" style="margin-left:10px;font-weight:500;"></span>
				</p>
				</div>

				<div data-postlora-panel="widget"<?php echo 'widget' === $active_tab ? '' : ' style="display:none;"'; ?>>
				<h2><?php esc_html_e( 'Storefront Widget, Actions & Guardrails', 'postlora-for-woocommerce' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Widget & Actions', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="postlora_widget_enabled" value="1" <?php checked( (int) get_option( 'postlora_widget_enabled', 1 ), 1 ); ?>> <?php esc_html_e( 'Enable storefront chat widget (EN / DE / JA / ZH auto-detected)', 'postlora-for-woocommerce' ); ?></label>
							<p class="description"><?php esc_html_e( 'The widget stays hidden until you select and save an AI provider.', 'postlora-for-woocommerce' ); ?></p>
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="postlora_hide_on_checkout" value="1" <?php checked( (int) get_option( 'postlora_hide_on_checkout', 1 ), 1 ); ?>> <?php esc_html_e( 'Hide widget at checkout', 'postlora-for-woocommerce' ); ?></label>
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="postlora_enable_wismo" value="1" <?php checked( (int) get_option( 'postlora_enable_wismo', 1 ), 1 ); ?>> <?php esc_html_e( 'Allow verified order & shipment tracking lookup (WISMO)', 'postlora-for-woocommerce' ); ?></label>
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="postlora_enable_returns" value="1" <?php checked( (int) get_option( 'postlora_enable_returns', 1 ), 1 ); ?>> <?php esc_html_e( 'Allow shoppers to review and confirm item-level returns (requires Kintlora for WooCommerce)', 'postlora-for-woocommerce' ); ?></label>
							<label style="display:block;"><input type="checkbox" name="postlora_enable_credit" value="1" <?php checked( (int) get_option( 'postlora_enable_credit', 1 ), 1 ); ?>> <?php esc_html_e( 'Include instant credit eligibility in the AI order summary', 'postlora-for-woocommerce' ); ?></label>
							<p class="description"><?php esc_html_e( 'In WooCommerce → Kintlora, enable Auto-Approve and Instant Self-Service Credit for eligible orders. Your amount limit and credit bonus apply. A 10% bonus gives a shopper $55 in credit for a $50 return.', 'postlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Widget Brand Color', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<input type="color" id="postlora-brand-color" name="postlora_brand_color" value="<?php echo esc_attr( $brand_color ); ?>" style="width:46px;height:34px;padding:2px;vertical-align:middle;">
							<code id="postlora-brand-color-hex" style="margin-left:8px;vertical-align:middle;"><?php echo esc_html( $brand_color ); ?></code>
							<button type="button" id="postlora-brand-color-reset" class="button button-small" style="margin-left:8px;vertical-align:middle;"><?php esc_html_e( 'Reset Default', 'postlora-for-woocommerce' ); ?></button>
							<p class="description"><?php esc_html_e( 'Matches the chat launcher, header, and primary buttons to your storefront theme. Text contrast adjusts automatically.', 'postlora-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Store Policy & FAQ Context', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<textarea id="postlora-store-policy" name="postlora_store_policy" rows="5" maxlength="2500" class="large-text" placeholder="<?php esc_attr_e( 'Paste your shipping times, international delivery zones, return window, return shipping cost rules, or warranty FAQ (max 2,500 chars). Used by both BYOM/Ollama and Managed AI.', 'postlora-for-woocommerce' ); ?>"><?php echo esc_textarea( $store_policy ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'This text is shared with your selected model for policy questions. Include only information you want shoppers to see.', 'postlora-for-woocommerce' ); ?>
								<?php if ( '' !== $suggested_policy ) : ?>
									<br><button type="button" id="postlora-import-policy-btn" class="button button-small" style="margin-top:6px;"><?php esc_html_e( 'Import Text from WooCommerce Terms / Privacy Page', 'postlora-for-woocommerce' ); ?></button>
								<?php endif; ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Human Handoff Email', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<input type="email" name="postlora_handoff_email" value="<?php echo esc_attr( (string) get_option( 'postlora_handoff_email', get_option( 'admin_email', '' ) ) ); ?>" class="regular-text">
							<label style="display:block;margin-top:8px;">
								<input type="checkbox" name="postlora_fluent_support_enabled" value="1" <?php checked( (int) get_option( 'postlora_fluent_support_enabled', 1 ), 1 ); ?>>
								<?php esc_html_e( 'Automatically create Fluent Support tickets on human handoff (auto-detected when Fluent Support is active; falls back to email above otherwise)', 'postlora-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Self-Service Portal URL (Optional Override)', 'postlora-for-woocommerce' ); ?></th>
						<td><input type="url" name="postlora_portal_url" value="<?php echo esc_attr( (string) get_option( 'postlora_portal_url', '' ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Auto-detected from Kintlora if blank', 'postlora-for-woocommerce' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Return Shipping Instructions', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<textarea name="postlora_return_instructions" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'Shown after an auto-approved return (e.g., return warehouse address & packaging instructions).', 'postlora-for-woocommerce' ); ?>"><?php echo esc_textarea( (string) get_option( 'postlora_return_instructions', '' ) ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Audit Retention (Days)', 'postlora-for-woocommerce' ); ?></th>
						<td><input type="number" min="7" max="365" name="postlora_audit_retention_days" value="<?php echo esc_attr( (string) get_option( 'postlora_audit_retention_days', 90 ) ); ?>" class="small-text"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Optional Bot Protection (Turnstile)', 'postlora-for-woocommerce' ); ?></th>
						<td>
							<p class="description"><?php esc_html_e( 'Only configure these keys if your storefront integration supplies a Turnstile token when requesting email verification codes. The built-in widget does not supply that token.', 'postlora-for-woocommerce' ); ?></p>
							<input type="text" name="postlora_turnstile_site_key" value="<?php echo esc_attr( (string) get_option( 'postlora_turnstile_site_key', '' ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Turnstile Site Key (optional)', 'postlora-for-woocommerce' ); ?>">
							<br>
							<input type="password" name="postlora_turnstile_secret_key" value="<?php echo esc_attr( (string) get_option( 'postlora_turnstile_secret_key', '' ) ); ?>" class="regular-text" style="margin-top:6px;" placeholder="<?php esc_attr_e( 'Turnstile Secret Key (optional)', 'postlora-for-woocommerce' ); ?>" autocomplete="new-password">
						</td>
					</tr>
				</table>
				</div>

				<div id="postlora-save-bar"<?php echo 'audit' === $active_tab ? ' style="display:none;"' : ''; ?>>
					<?php submit_button( __( 'Save Postlora Settings', 'postlora-for-woocommerce' ) ); ?>
				</div>
			</form>

			<div data-postlora-panel="audit" style="max-width:960px;<?php echo 'audit' === $active_tab ? '' : 'display:none;'; ?>">
			<h2><?php esc_html_e( 'Recent Audit Log', 'postlora-for-woocommerce' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:10px;">
				<input type="hidden" name="action" value="postlora_export_audit_csv">
				<?php wp_nonce_field( 'postlora_export_csv_nonce' ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Export Audit Log CSV (Free)', 'postlora-for-woocommerce' ); ?></button>
			</form>

			<table class="widefat striped" style="max-width:960px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Time (UTC)', 'postlora-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Event', 'postlora-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Order', 'postlora-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Mode / Auth', 'postlora-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Details', 'postlora-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $recent_logs ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No audit events recorded yet.', 'postlora-for-woocommerce' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $recent_logs as $log ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $log['created_at'] ); ?></td>
								<td><code><?php echo esc_html( (string) $log['event_type'] ); ?></code></td>
								<td><?php echo $log['order_id'] ? '#' . esc_html( (string) $log['order_id'] ) : '—'; ?></td>
								<td><?php echo esc_html( (string) $log['ai_mode'] . ' / ' . (string) $log['auth_method'] ); ?></td>
								<td><code style="font-size:11px;word-break:break-all;"><?php echo esc_html( substr( (string) $log['payload_json'], 0, 180 ) ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Extract a clean plain-text policy snippet from WooCommerce's Terms or Privacy page (max 2,500 chars).
	 *
	 * @return string
	 */
	private static function extract_wc_policy_snippet() {
		$page_ids = array();
		if ( function_exists( 'wc_terms_and_conditions_page_id' ) ) {
			$page_ids[] = (int) wc_terms_and_conditions_page_id();
		}
		$page_ids[] = (int) get_option( 'wp_page_for_privacy_policy', 0 );

		foreach ( $page_ids as $pid ) {
			if ( $pid <= 0 ) {
				continue;
			}
			$post = get_post( $pid );
			if ( ! ( $post instanceof WP_Post ) || 'publish' !== $post->post_status ) {
				continue;
			}
			$plain = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) ) );
			if ( '' !== $plain ) {
				return substr( $plain, 0, 2500 );
			}
		}
		return '';
	}
}
