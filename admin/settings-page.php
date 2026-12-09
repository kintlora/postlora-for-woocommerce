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

	public static function handle_save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'postlora-for-woocommerce' ) );
		}
		check_admin_referer( 'postlora_save_settings_nonce' );

		$post_str = static function ( $key, $default = '' ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified via check_admin_referer(); callers sanitize per field type.
			return isset( $_POST[ $key ] ) ? trim( (string) wp_unslash( $_POST[ $key ] ) ) : (string) $default;
		};

		$mode = sanitize_key( $post_str( 'postlora_ai_mode', 'byom_cloud' ) );
		if ( ! in_array( $mode, array( 'byom_cloud', 'self_hosted', 'managed' ), true ) ) {
			$mode = 'byom_cloud';
		}
		update_option( 'postlora_ai_mode', $mode );

		update_option( 'postlora_widget_enabled', '' !== $post_str( 'postlora_widget_enabled' ) ? 1 : 0 );
		update_option( 'postlora_hide_on_checkout', '' !== $post_str( 'postlora_hide_on_checkout' ) ? 1 : 0 );
		update_option( 'postlora_enable_wismo', '' !== $post_str( 'postlora_enable_wismo' ) ? 1 : 0 );
		update_option( 'postlora_enable_returns', '' !== $post_str( 'postlora_enable_returns' ) ? 1 : 0 );
		update_option( 'postlora_enable_credit', '' !== $post_str( 'postlora_enable_credit' ) ? 1 : 0 );

		// BYOM Cloud API settings (key stays strictly in merchant WP database, encrypted at rest).
		$presets       = Postlora_Local_LLM::get_byom_presets();
		$byom_provider = sanitize_key( $post_str( 'postlora_byom_provider', 'openai' ) );
		if ( ! isset( $presets[ $byom_provider ] ) ) {
			$byom_provider = 'openai';
		}
		update_option( 'postlora_byom_provider', $byom_provider );
		update_option( 'postlora_byom_base_url', esc_url_raw( $post_str( 'postlora_byom_base_url' ) ) );
		update_option( 'postlora_byom_model', sanitize_text_field( $post_str( 'postlora_byom_model' ) ) );
		$new_byom_key = sanitize_text_field( $post_str( 'postlora_byom_api_key' ) );
		if ( '' !== $new_byom_key ) {
			update_option( 'postlora_byom_api_key_enc', Postlora_Security::encrypt_secret( $new_byom_key ) );
		} elseif ( '' !== $post_str( 'postlora_clear_byom_key' ) ) {
			delete_option( 'postlora_byom_api_key_enc' );
		}

		// Free Self-Hosted Open-Weight (Ollama / llama.cpp / vLLM / LM Studio / Local Gateways) settings.
		$self_presets  = Postlora_Local_LLM::get_self_hosted_presets();
		$self_provider = sanitize_key( $post_str( 'postlora_self_hosted_provider', 'ollama_native' ) );
		if ( ! isset( $self_presets[ $self_provider ] ) ) {
			$self_provider = 'ollama_native';
		}
		update_option( 'postlora_self_hosted_provider', $self_provider );
		update_option( 'postlora_self_hosted_url', esc_url_raw( $post_str( 'postlora_self_hosted_url' ) ) );
		update_option( 'postlora_self_hosted_model', sanitize_text_field( $post_str( 'postlora_self_hosted_model' ) ) );
		$new_local_key = sanitize_text_field( $post_str( 'postlora_self_hosted_key' ) );
		if ( '' !== $new_local_key ) {
			update_option( 'postlora_self_hosted_key_enc', Postlora_Security::encrypt_secret( $new_local_key ) );
		}

		// Optional Paid Managed AI ($8/mo or $79/yr) via postlora-api.kintlora.com.
		update_option( 'postlora_managed_endpoint', esc_url_raw( $post_str( 'postlora_managed_endpoint', POSTLORA_MANAGED_DEFAULT_ENDPOINT ) ) );
		update_option( 'postlora_managed_store_id', sanitize_text_field( $post_str( 'postlora_managed_store_id' ) ) );
		$new_managed_secret = sanitize_text_field( $post_str( 'postlora_managed_secret' ) );
		if ( '' !== $new_managed_secret ) {
			update_option( 'postlora_managed_secret_enc', Postlora_Security::encrypt_secret( $new_managed_secret ) );
		}

		// Support, Widget Branding & Store Policy FAQ Context.
		$brand_color = sanitize_hex_color( $post_str( 'postlora_brand_color', '#143e31' ) );
		update_option( 'postlora_brand_color', $brand_color ? $brand_color : '#143e31' );
		update_option( 'postlora_store_policy', substr( sanitize_textarea_field( $post_str( 'postlora_store_policy' ) ), 0, 2500 ) );
		update_option( 'postlora_fluent_support_enabled', '' !== $post_str( 'postlora_fluent_support_enabled' ) ? 1 : 0 );
		update_option( 'postlora_handoff_email', sanitize_email( $post_str( 'postlora_handoff_email', (string) get_option( 'admin_email', '' ) ) ) );
		update_option( 'postlora_portal_url', esc_url_raw( $post_str( 'postlora_portal_url' ) ) );
		update_option( 'postlora_return_instructions', wp_kses_post( $post_str( 'postlora_return_instructions' ) ) );
		update_option( 'postlora_audit_retention_days', max( 7, min( 365, absint( $post_str( 'postlora_audit_retention_days', '90' ) ) ) ) );

		// Optional Bot Protection (Turnstile).
		update_option( 'postlora_turnstile_site_key', sanitize_text_field( $post_str( 'postlora_turnstile_site_key' ) ) );
		update_option( 'postlora_turnstile_secret_key', sanitize_text_field( $post_str( 'postlora_turnstile_secret_key' ) ) );

		$active_tab = sanitize_key( $post_str( 'postlora_active_tab', 'ai' ) );
		if ( ! in_array( $active_tab, array( 'ai', 'widget', 'audit' ), true ) ) {
			$active_tab = 'ai';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'postlora-settings',
					'tab'     => $active_tab,
					'updated' => '1',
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

		$mode             = (string) get_option( 'postlora_ai_mode', 'byom_cloud' );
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
		$self_test_nonce  = wp_create_nonce( 'wp_rest' );
		$self_test_url    = rest_url( 'postlora/v1/admin/self-test' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selector for navigation.
		$active_tab       = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : 'ai';
		if ( ! in_array( $active_tab, array( 'ai', 'widget', 'audit' ), true ) ) {
			$active_tab = 'ai';
		}
		$tab_base_url     = admin_url( 'admin.php?page=postlora-settings' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Postlora for WooCommerce', 'postlora-for-woocommerce' ); ?> <span style="font-size:13px;font-weight:400;color:#64748b;">by Kintlora Studio · v<?php echo esc_html( POSTLORA_VERSION ); ?></span></h1>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post-redirect status notice. ?>
			<?php if ( ! empty( $_GET['updated'] ) ) : ?>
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
				<strong><?php esc_html_e( 'Kintlora Integration Status:', 'postlora-for-woocommerce' ); ?></strong>
				<?php if ( $kintlora_active ) : ?>
					<span style="color:#15803d;font-weight:600;"><?php esc_html_e( 'Detected & Connected — Item-level partial returns, 110% Store Credit, and EU 2023/2673 withdrawal routing are unlocked.', 'postlora-for-woocommerce' ); ?></span>
				<?php else : ?>
					<span style="color:#b45309;"><?php esc_html_e( 'Standalone Mode (WISMO Order Tracking & Human Handoff active). Install the free Kintlora for WooCommerce plugin to unlock item-level returns, 110% Store Credit, and EU 2023/2673 withdrawal routing.', 'postlora-for-woocommerce' ); ?></span>
					<a class="button button-small" style="margin-left:8px;" href="<?php echo esc_url( admin_url( 'plugin-install.php?s=kintlora&tab=search&type=term' ) ); ?>"><?php esc_html_e( 'Install Free Kintlora Plugin', 'postlora-for-woocommerce' ); ?></a>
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
					<?php echo esc_html( sprintf( '%s (%d)', __( 'Audit Log', 'postlora-for-woocommerce' ), count( $recent_logs ) ) ); ?>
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
									<input type="radio" name="postlora_ai_mode" value="byom_cloud" <?php checked( $mode, 'byom_cloud' ); ?>>
									<strong><?php esc_html_e( 'Free — Bring Your Own Cloud API (BYOM · $0)', 'postlora-for-woocommerce' ); ?></strong>
									<span class="description"><?php esc_html_e( 'Runs directly from your WordPress server to OpenAI, Anthropic (Claude), Google Gemini, Mistral EU, OpenRouter, DeepSeek, Groq, or any OpenAI-compatible API. Zero data sent to Kintlora.', 'postlora-for-woocommerce' ); ?></span>
								</label>
								<label style="display:block;margin-bottom:8px;">
									<input type="radio" name="postlora_ai_mode" value="self_hosted" <?php checked( $mode, 'self_hosted' ); ?>>
									<strong><?php esc_html_e( 'Free — Self-Hosted Open-Weight Model ($0)', 'postlora-for-woocommerce' ); ?></strong>
									<span class="description"><?php esc_html_e( 'Connect to your own Ollama (Native /api/chat or OpenAI-compatible), llama.cpp, vLLM, LM Studio, or local gateway (recommended: Qwen3 4B or Gemma 4 E4B). 100% private, zero external requests.', 'postlora-for-woocommerce' ); ?></span>
								</label>
								<label style="display:block;">
									<input type="radio" name="postlora_ai_mode" value="managed" <?php checked( $mode, 'managed' ); ?>>
									<strong><?php esc_html_e( 'Managed AI by Kintlora Studio — Up to 100 Stores & Unlimited Chats ($79/yr or $8/mo)', 'postlora-for-woocommerce' ); ?></strong>
									<span class="description"><?php esc_html_e( 'Zero API key or server needed. Up to 100 WooCommerce stores and unlimited conversations under one flat-rate account, zero inference retention, EU operational storage. Includes 100 free pilot conversations/month (1 store) when paired.', 'postlora-for-woocommerce' ); ?></span>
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
							<input type="url" name="postlora_managed_endpoint" value="<?php echo esc_attr( (string) get_option( 'postlora_managed_endpoint', POSTLORA_MANAGED_DEFAULT_ENDPOINT ) ); ?>" class="regular-text" placeholder="https://postlora-api.kintlora.com">
							<br>
							<input type="text" name="postlora_managed_store_id" value="<?php echo esc_attr( (string) get_option( 'postlora_managed_store_id', '' ) ); ?>" class="regular-text" style="margin-top:6px;" placeholder="Store ID (from kintlora.com/app/postlora)">
							<br>
							<input type="password" name="postlora_managed_secret" value="" class="regular-text" style="margin-top:6px;" placeholder="<?php echo $has_managed_sec ? esc_attr__( 'HMAC Secret saved (leave blank to keep)', 'postlora-for-woocommerce' ) : esc_attr__( 'HMAC Secret', 'postlora-for-woocommerce' ); ?>" autocomplete="new-password">
							<p class="description">
								<a href="https://kintlora.com/app/postlora" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Pair your stores (100 free pilot convs/mo) or subscribe for up to 100 stores & unlimited chats ($79/yr or $8/mo) at kintlora.com/app/postlora', 'postlora-for-woocommerce' ); ?></a>
							</p>
						</td>
					</tr>
				</table>

				<p>
					<button type="button" id="postlora-self-test-btn" class="button button-secondary"><?php esc_html_e( 'Run Connectivity & Tool-Calling Self-Test', 'postlora-for-woocommerce' ); ?></button>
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
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="postlora_hide_on_checkout" value="1" <?php checked( (int) get_option( 'postlora_hide_on_checkout', 1 ), 1 ); ?>> <?php esc_html_e( 'Hide widget on Checkout page (recommended for conversion & EU compliance)', 'postlora-for-woocommerce' ); ?></label>
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="postlora_enable_wismo" value="1" <?php checked( (int) get_option( 'postlora_enable_wismo', 1 ), 1 ); ?>> <?php esc_html_e( 'Allow verified order & shipment tracking lookup (WISMO)', 'postlora-for-woocommerce' ); ?></label>
							<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="postlora_enable_returns" value="1" <?php checked( (int) get_option( 'postlora_enable_returns', 1 ), 1 ); ?>> <?php esc_html_e( 'Allow two-phase confirmed return submissions (requires Kintlora)', 'postlora-for-woocommerce' ); ?></label>
							<label style="display:block;"><input type="checkbox" name="postlora_enable_credit" value="1" <?php checked( (int) get_option( 'postlora_enable_credit', 1 ), 1 ); ?>> <?php esc_html_e( 'Show instant 110% Store Credit offer button when approved by Kintlora', 'postlora-for-woocommerce' ); ?></label>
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
								<?php esc_html_e( 'Answers general pre- and post-purchase policy questions accurately with zero vector-DB setup. Never overrides OTP verification or return guardrails.', 'postlora-for-woocommerce' ); ?>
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
						<td><input type="url" name="postlora_portal_url" value="<?php echo esc_attr( (string) get_option( 'postlora_portal_url', '' ) ); ?>" class="regular-text" placeholder="Auto-detected from Kintlora if blank"></td>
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
							<input type="text" name="postlora_turnstile_site_key" value="<?php echo esc_attr( (string) get_option( 'postlora_turnstile_site_key', '' ) ); ?>" class="regular-text" placeholder="Turnstile Site Key (optional)">
							<br>
							<input type="password" name="postlora_turnstile_secret_key" value="<?php echo esc_attr( (string) get_option( 'postlora_turnstile_secret_key', '' ) ); ?>" class="regular-text" style="margin-top:6px;" placeholder="Turnstile Secret Key (optional)" autocomplete="new-password">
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
		<script>
		(function(){
			var tabLinks = document.querySelectorAll('a[data-postlora-tab]');
			var tabPanels = document.querySelectorAll('[data-postlora-panel]');
			var tabInput = document.getElementById('postlora-active-tab-input');
			var saveBar = document.getElementById('postlora-save-bar');
			function activateTab(tab, updateHistory) {
				tabLinks.forEach(function(link){
					var isActive = link.getAttribute('data-postlora-tab') === tab;
					link.classList.toggle('nav-tab-active', isActive);
				});
				tabPanels.forEach(function(panel){
					panel.style.display = panel.getAttribute('data-postlora-panel') === tab ? '' : 'none';
				});
				if (tabInput) tabInput.value = tab;
				if (saveBar) saveBar.style.display = tab === 'audit' ? 'none' : '';
				if (updateHistory && window.history && window.history.replaceState) {
					var url = new URL(window.location.href);
					url.searchParams.set('tab', tab);
					url.searchParams.delete('updated');
					window.history.replaceState(null, '', url.toString());
				}
			}
			tabLinks.forEach(function(link){
				link.addEventListener('click', function(ev){
					ev.preventDefault();
					activateTab(link.getAttribute('data-postlora-tab') || 'ai', true);
				});
			});

			var modeRadios = document.querySelectorAll('input[name="postlora_ai_mode"]');
			var modeRows = document.querySelectorAll('tr[data-postlora-mode-row]');
			var out = document.getElementById('postlora-self-test-out');
			function syncModeRows() {
				var active = 'byom_cloud';
				modeRadios.forEach(function(r){ if (r.checked) active = r.value; });
				modeRows.forEach(function(row){
					row.style.display = row.getAttribute('data-postlora-mode-row') === active ? '' : 'none';
				});
			}
			modeRadios.forEach(function(r){
				r.addEventListener('change', function(){
					syncModeRows();
					if (out) out.textContent = '';
				});
			});
			syncModeRows();

			var byomPresets = <?php echo wp_json_encode( $byom_presets ); ?>;
			var byomProviderSel = document.getElementById('postlora-byom-provider');
			var byomBaseUrlInput = document.getElementById('postlora-byom-base-url');
			var byomModelInput = document.getElementById('postlora-byom-model');
			var byomProtoBadge = document.getElementById('postlora-byom-protocol-badge');
			var protoLabelAnthropic = <?php echo wp_json_encode( __( 'Protocol: Native Anthropic Messages API (/v1/messages)', 'postlora-for-woocommerce' ) ); ?>;
			var protoLabelOpenAI = <?php echo wp_json_encode( __( 'Protocol: OpenAI-Compatible (/chat/completions)', 'postlora-for-woocommerce' ) ); ?>;
			function syncByomProtocolBadge() {
				if (!byomProtoBadge) return;
				var key = byomProviderSel ? byomProviderSel.value : 'openai';
				var urlVal = byomBaseUrlInput ? (byomBaseUrlInput.value || '').trim().toLowerCase() : '';
				var isAnthropic = key === 'anthropic' || urlVal.indexOf('api.anthropic.com') !== -1 || /\/messages\/?$/.test(urlVal);
				byomProtoBadge.textContent = isAnthropic ? protoLabelAnthropic : protoLabelOpenAI;
				byomProtoBadge.style.background = isAnthropic ? '#fef3c7' : '#eef2ff';
				byomProtoBadge.style.color = isAnthropic ? '#92400e' : '#3730a3';
			}
			if (byomProviderSel) {
				byomProviderSel.addEventListener('change', function(){
					var preset = byomPresets[byomProviderSel.value];
					if (preset && preset.base_url && byomBaseUrlInput) {
						byomBaseUrlInput.value = preset.base_url;
					}
					if (preset && preset.default_model && byomModelInput) {
						byomModelInput.value = preset.default_model;
					}
					syncByomProtocolBadge();
					if (out) out.textContent = '';
				});
			}
			if (byomBaseUrlInput) {
				byomBaseUrlInput.addEventListener('input', syncByomProtocolBadge);
			}
			syncByomProtocolBadge();

			var selfPresets = <?php echo wp_json_encode( $self_presets ); ?>;
			var selfProviderSel = document.getElementById('postlora-self-hosted-provider');
			var selfUrlInput = document.getElementById('postlora-self-hosted-url');
			var selfModelInput = document.getElementById('postlora-self-hosted-model');
			var selfProtoBadge = document.getElementById('postlora-self-hosted-protocol-badge');
			var protoLabelOllama = <?php echo wp_json_encode( __( 'Protocol: Native Ollama API (/api/chat)', 'postlora-for-woocommerce' ) ); ?>;
			var protoLabelOpenAIV1 = <?php echo wp_json_encode( __( 'Protocol: OpenAI-Compatible (/v1/chat/completions)', 'postlora-for-woocommerce' ) ); ?>;
			function syncSelfProtocolBadge() {
				if (!selfProtoBadge) return;
				var key = selfProviderSel ? selfProviderSel.value : 'ollama_native';
				var urlVal = selfUrlInput ? (selfUrlInput.value || '').trim().toLowerCase() : '';
				var isOllama = key === 'ollama_native' || /\/api\/chat\/?$/.test(urlVal);
				var isAnth = !isOllama && (key === 'custom_anth' || /\/messages\/?$/.test(urlVal));
				if (isOllama) {
					selfProtoBadge.textContent = protoLabelOllama;
					selfProtoBadge.style.background = '#dcfce7';
					selfProtoBadge.style.color = '#166534';
				} else if (isAnth) {
					selfProtoBadge.textContent = protoLabelAnthropic;
					selfProtoBadge.style.background = '#fef3c7';
					selfProtoBadge.style.color = '#92400e';
				} else {
					selfProtoBadge.textContent = protoLabelOpenAIV1;
					selfProtoBadge.style.background = '#eef2ff';
					selfProtoBadge.style.color = '#3730a3';
				}
			}
			if (selfProviderSel) {
				selfProviderSel.addEventListener('change', function(){
					var preset = selfPresets[selfProviderSel.value];
					if (preset && preset.base_url && selfUrlInput) {
						selfUrlInput.value = preset.base_url;
					}
					if (preset && preset.default_model && selfModelInput) {
						selfModelInput.value = preset.default_model;
					}
					syncSelfProtocolBadge();
					if (out) out.textContent = '';
				});
			}
			if (selfUrlInput) {
				selfUrlInput.addEventListener('input', syncSelfProtocolBadge);
			}
			syncSelfProtocolBadge();

			var btn = document.getElementById('postlora-self-test-btn');
			if (btn && out) {
				btn.addEventListener('click', function(){
					btn.disabled = true;
					out.style.color = '#475569';
					out.textContent = 'Running self-test...';
					fetch(<?php echo wp_json_encode( $self_test_url ); ?>, {
						method: 'POST',
						headers: { 'X-WP-Nonce': <?php echo wp_json_encode( $self_test_nonce ); ?> }
					}).then(function(r){ return r.json(); }).then(function(d){
						out.style.color = d.ok ? '#15803d' : '#b91c1c';
						out.textContent = d.message || (d.ok ? 'Passed' : 'Failed');
					}).catch(function(e){
						out.style.color = '#b91c1c';
						out.textContent = e.message || 'Network error';
					}).finally(function(){ btn.disabled = false; });
				});
			}

			var colorInput = document.getElementById('postlora-brand-color');
			var colorHex = document.getElementById('postlora-brand-color-hex');
			var colorReset = document.getElementById('postlora-brand-color-reset');
			if (colorInput && colorHex) {
				colorInput.addEventListener('input', function(){ colorHex.textContent = colorInput.value; });
			}
			if (colorReset && colorInput && colorHex) {
				colorReset.addEventListener('click', function(){
					colorInput.value = '#143e31';
					colorHex.textContent = '#143e31';
				});
			}

			var importBtn = document.getElementById('postlora-import-policy-btn');
			var policyBox = document.getElementById('postlora-store-policy');
			var suggestedPolicy = <?php echo wp_json_encode( $suggested_policy ); ?>;
			if (importBtn && policyBox && suggestedPolicy) {
				importBtn.addEventListener('click', function(){
					policyBox.value = suggestedPolicy;
				});
			}
		})();
		</script>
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
