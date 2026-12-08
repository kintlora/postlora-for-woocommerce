<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Four-language (EN / DE / JA / ZH) runtime dictionary for storefront widget,
 * EU AI Act Art. 50 disclosure, OTP verification, return confirmation cards, and human handoff.
 */
class Postlora_I18n {

	/**
	 * Normalize a WordPress locale or BCP-47 tag into one of: en, de, ja, zh.
	 *
	 * @param string $raw Locale string.
	 * @return string
	 */
	public static function normalize_lang( $raw = '' ) {
		$tag = strtolower( trim( (string) $raw ) );
		if ( '' === $tag ) {
			$tag = strtolower( (string) determine_locale() );
		}
		if ( 0 === strpos( $tag, 'de' ) ) {
			return 'de';
		}
		if ( 0 === strpos( $tag, 'ja' ) ) {
			return 'ja';
		}
		if ( 0 === strpos( $tag, 'zh' ) ) {
			return 'zh';
		}
		return 'en';
	}

	/**
	 * Return localized storefront widget strings for the requested language.
	 *
	 * @param string $lang Normalized language code (en|de|ja|zh).
	 * @return array<string, string>
	 */
	public static function get_widget_strings( $lang = 'en' ) {
		$lang = self::normalize_lang( $lang );

		$dict = array(
			'en' => array(
				'title'                  => 'Order & Returns Assistant',
				'launcher_label'         => 'Order & Returns',
				'quick_track_label'      => 'Track my order',
				'quick_track_prompt'     => 'I would like to track my order status.',
				'quick_return_label'     => 'Start a return',
				'quick_return_prompt'    => 'I would like to return an item from my order.',
				'quick_human_label'      => 'Talk to a human',
				'ai_disclosure'          => 'AI Assistant (automated support) — Order facts come directly from our store. You can switch to a human agent anytime.',
				'welcome'                => 'Hi! I am the store AI assistant. I can help you check order & shipment status or guide you through a return.',
				'input_placeholder'      => 'Ask about your order or return...',
				'send'                   => 'Send',
				'talk_to_human'          => 'Talk to a human',
				'verify_title'           => 'Verify your order',
				'verify_desc'            => 'Enter your order number and billing email. We will send a one-time 6-digit code.',
				'order_id_label'         => 'Order number',
				'email_label'            => 'Billing email',
				'send_code'              => 'Send 6-digit code',
				'otp_label'              => '6-digit verification code',
				'verify_submit'          => 'Verify order',
				'confirm_return_title'   => 'Confirm your return request',
				'confirm_return_btn'     => 'Confirm & submit return',
				'cancel'                 => 'Cancel',
				'return_submitted'       => 'Return request #%s has been submitted.',
				'return_pending_note'    => 'Status: Pending merchant review. You will receive an email update once reviewed.',
				'return_approved_note'   => 'Status: Approved.',
				'credit_offer_title'     => 'Instant Store Credit Offer',
				'credit_accept_btn'      => 'Accept Store Credit',
				'credit_issued'          => 'Store credit coupon issued: %s',
				'eu_withdrawal_title'    => 'Statutory EU 14-Day Withdrawal',
				'eu_withdrawal_btn'      => 'Open official withdrawal page',
				'photo_portal_title'     => 'Upload Damage Photos',
				'photo_portal_desc'      => 'Damage claims with photos require merchant review. Please upload your photos via our secure returns portal.',
				'photo_portal_btn'       => 'Open returns portal',
				'handoff_title'          => 'Connect with a human agent',
				'handoff_desc'           => 'Leave your email and a short note so our team can reply directly.',
				'handoff_note_label'     => 'How can we help?',
				'handoff_submit'         => 'Send to support team',
				'handoff_sent'           => 'Your request has been sent to our support team (Ticket %s). We will reply by email.',
				'fair_use_fallback'      => 'The AI assistant is temporarily at capacity. You can use our self-service portal or contact a human agent directly.',
				'error_generic'          => 'Something went wrong. Please try again or talk to a human agent.',
			),
			'de' => array(
				'title'                  => 'Bestell- & Retouren-Assistent',
				'launcher_label'         => 'Bestell-Support',
				'quick_track_label'      => 'Bestellung verfolgen',
				'quick_track_prompt'     => 'Ich möchte den Status meiner Bestellung prüfen.',
				'quick_return_label'     => 'Retoure starten',
				'quick_return_prompt'    => 'Ich möchte einen Artikel aus meiner Bestellung zurücksenden.',
				'quick_human_label'      => 'Mitarbeiter kontaktieren',
				'ai_disclosure'          => 'KI-Assistent (automatisierter Support) — Bestelldaten stammen live aus unserem Shop. Sie können jederzeit zu einem Mitarbeiter wechseln.',
				'welcome'                => 'Hallo! Ich bin der KI-Assistent dieses Shops. Ich helfe Ihnen beim Bestell- & Versandstatus oder bei einer Rücksendung.',
				'input_placeholder'      => 'Frage zu Bestellung oder Retoure...',
				'send'                   => 'Senden',
				'talk_to_human'          => 'Mitarbeiter kontaktieren',
				'verify_title'           => 'Bestellung verifizieren',
				'verify_desc'            => 'Geben Sie Bestellnummer und Rechnungs-E-Mail ein. Wir senden einen einmaligen 6-stelligen Code.',
				'order_id_label'         => 'Bestellnummer',
				'email_label'            => 'Rechnungs-E-Mail',
				'send_code'              => '6-stelligen Code senden',
				'otp_label'              => '6-stelliger Bestätigungscode',
				'verify_submit'          => 'Bestellung prüfen',
				'confirm_return_title'   => 'Rücksendung bestätigen',
				'confirm_return_btn'     => 'Retoure verbindlich absenden',
				'cancel'                 => 'Abbrechen',
				'return_submitted'       => 'Ihre Rücksendeanfrage #%s wurde übermittelt.',
				'return_pending_note'    => 'Status: In Prüfung durch den Händler. Sie erhalten eine E-Mail nach der Prüfung.',
				'return_approved_note'   => 'Status: Genehmigt.',
				'credit_offer_title'     => 'Sofortiges Shop-Guthaben',
				'credit_accept_btn'      => 'Shop-Guthaben annehmen',
				'credit_issued'          => 'Gutschein-Code erstellt: %s',
				'eu_withdrawal_title'    => 'Gesetzlicher EU-Widerruf (§ 356a BGB)',
				'eu_withdrawal_btn'      => 'Offizielle Widerrufsseite öffnen',
				'photo_portal_title'     => 'Schadensfotos hochladen',
				'photo_portal_desc'      => 'Reklamationen mit Fotos werden manuell geprüft. Bitte laden Sie Ihre Fotos im sicheren Retourenportal hoch.',
				'photo_portal_btn'       => 'Retourenportal öffnen',
				'handoff_title'          => 'Mit einem Mitarbeiter verbinden',
				'handoff_desc'           => 'Hinterlassen Sie Ihre E-Mail-Adresse und eine kurze Nachricht, damit wir antworten können.',
				'handoff_note_label'     => 'Wie können wir helfen?',
				'handoff_submit'         => 'An Support-Team senden',
				'handoff_sent'           => 'Ihre Anfrage wurde an unser Team weitergeleitet (Ticket %s). Wir antworten per E-Mail.',
				'fair_use_fallback'      => 'Der KI-Assistent ist derzeit ausgelastet. Bitte nutzen Sie das Self-Service-Portal oder kontaktieren Sie einen Mitarbeiter.',
				'error_generic'          => 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es erneut oder wenden Sie sich an einen Mitarbeiter.',
			),
			'ja' => array(
				'title'                  => '注文・返品サポートAI',
				'launcher_label'         => '注文・返品サポート',
				'quick_track_label'      => '注文を追跡する',
				'quick_track_prompt'     => '注文の配送状況を確認したいです。',
				'quick_return_label'     => '返品を申請する',
				'quick_return_prompt'    => '注文した商品の返品を申請したいです。',
				'quick_human_label'      => '担当者に相談する',
				'ai_disclosure'          => 'AIアシスタント（自動応答）— 注文情報はストアの実データから取得します。いつでも人間の担当者へ切り替えられます。',
				'welcome'                => 'こんにちは！ストアのAIアシスタントです。注文・配送状況の確認や返品手続きをご案内します。',
				'input_placeholder'      => '注文状況や返品について入力...',
				'send'                   => '送信',
				'talk_to_human'          => '人間の担当者に繋ぐ',
				'verify_title'           => 'ご注文の本人確認',
				'verify_desc'            => '注文番号とご請求メールアドレスを入力してください。6桁のワンタイム認証コードを送信します。',
				'order_id_label'         => '注文番号',
				'email_label'            => 'ご請求メールアドレス',
				'send_code'              => '6桁コードを送信',
				'otp_label'              => '6桁の認証コード',
				'verify_submit'          => '認証して確認する',
				'confirm_return_title'   => '返品申請の確認',
				'confirm_return_btn'     => '内容を確認して返品申請する',
				'cancel'                 => 'キャンセル',
				'return_submitted'       => '返品申請 #%s を受け付けました。',
				'return_pending_note'    => 'ステータス：店舗確認待ち。確認完了後にメールでご連絡いたします。',
				'return_approved_note'   => 'ステータス：承認済み。',
				'credit_offer_title'     => 'ストアクレジット即時発行のご案内',
				'credit_accept_btn'      => 'ストアクレジットを受け取る',
				'credit_issued'          => 'クーポンコードを発行しました：%s',
				'eu_withdrawal_title'    => 'EU法定契約撤回（14日間）',
				'eu_withdrawal_btn'      => '公式の契約撤回ページを開く',
				'photo_portal_title'     => '破損写真のアップロード',
				'photo_portal_desc'      => '破損写真の添付を伴う申請は店舗による目視確認が必要です。専用ポータルから写真をアップロードしてください。',
				'photo_portal_btn'       => '返品ポータルを開く',
				'handoff_title'          => '担当者へお問い合わせ',
				'handoff_desc'           => 'ご返信先のメールアドレスとご用件を入力してください。',
				'handoff_note_label'     => 'お問い合わせ内容',
				'handoff_submit'         => 'サポートへ送信',
				'handoff_sent'           => '担当者へ引き継ぎました（受付番号 %s）。メールにてご返信いたします。',
				'fair_use_fallback'      => '現在AIサポートが混雑しています。セルフサービスポータルをご利用いただくか、担当者へ直接お問い合わせください。',
				'error_generic'          => 'エラーが発生しました。もう一度お試しいただくか、人間の担当者へお問い合わせください。',
			),
			'zh' => array(
				'title'                  => '订单与退货 AI 客服',
				'launcher_label'         => '订单与退货客服',
				'quick_track_label'      => '查询订单物流',
				'quick_track_prompt'     => '我想查询我的订单物流状态。',
				'quick_return_label'     => '申请退货 / 换货',
				'quick_return_prompt'    => '我想为我的订单申请退货。',
				'quick_human_label'      => '联系人工客服',
				'ai_disclosure'          => 'AI 智能助手（自动客服）— 订单与物流数据均来自店铺实时查询，你随时可以转接人工客服。',
				'welcome'                => '你好！我是本店的 AI 售后助手，可以帮你查询订单物流状态，或协助办理退货申请。',
				'input_placeholder'      => '输入订单查询或退货问题...',
				'send'                   => '发送',
				'talk_to_human'          => '转人工客服',
				'verify_title'           => '验证你的订单',
				'verify_desc'            => '请输入订单号和下单邮箱，我们将向该邮箱发送一次性 6 位验证码。',
				'order_id_label'         => '订单号',
				'email_label'            => '下单邮箱',
				'send_code'              => '发送 6 位验证码',
				'otp_label'              => '6 位邮箱验证码',
				'verify_submit'          => '验证并查询订单',
				'confirm_return_title'   => '确认提交退货申请',
				'confirm_return_btn'     => '确认提交退货',
				'cancel'                 => '取消',
				'return_submitted'       => '退货申请 #%s 已提交成功。',
				'return_pending_note'    => '当前状态：等待商家审核，审核完成后会邮件通知你。',
				'return_approved_note'   => '当前状态：已自动审核通过。',
				'credit_offer_title'     => '即时商店抵用券方案',
				'credit_accept_btn'      => '领取商店抵用券',
				'credit_issued'          => '抵用券已发放：%s',
				'eu_withdrawal_title'    => '欧盟 14 天法定合同撤回',
				'eu_withdrawal_btn'      => '打开官方撤回页面',
				'photo_portal_title'     => '上传商品破损照片',
				'photo_portal_desc'      => '涉及商品破损拍照的退货需商家人工复核，请前往自助退货门户上传照片。',
				'photo_portal_btn'       => '打开退货门户',
				'handoff_title'          => '转接人工客服',
				'handoff_desc'           => '请留下你的联系邮箱和简短说明，方便客服团队直接邮件回复你。',
				'handoff_note_label'     => '请简述需要协助的问题',
				'handoff_submit'         => '提交给人工客服',
				'handoff_sent'           => '已转交人工客服（工单号 %s），我们将尽快通过邮件回复你。',
				'fair_use_fallback'      => '当前 AI 客服访问繁忙，请使用自助门户或直接联系人工客服。',
				'error_generic'          => '处理请求时出现异常，请稍后重试或转人工客服。',
			),
		);

		return $dict[ $lang ] ?? $dict['en'];
	}
}
