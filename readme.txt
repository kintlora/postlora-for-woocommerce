=== Postlora for WooCommerce ===
Contributors: kintlora
Tags: woocommerce, ai support, order tracking, returns, chatbot
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open-source EN/DE/JA/ZH AI support for WooCommerce. Free BYOM/Ollama; optional $79/yr ($8/mo) Managed AI (up to 100 stores & unlimited chats).

== Description ==

**Postlora for WooCommerce** (by [Kintlora Studio](https://kintlora.com/products/postlora)) is a lightweight, guardrailed AI post-purchase support assistant built specifically for WooCommerce stores.

= Two Ways to Run =

1. **Free Forever — Bring Your Own Model (BYOM) or Self-Hosted Open-Weight Models ($0)**
   * Connect your own Cloud API with 1-click presets — OpenAI, Anthropic (Claude native Messages API), Google Gemini, Mistral EU, OpenRouter, DeepSeek, Groq, or any OpenAI-compatible gateway — or your own self-hosted **Ollama / llama.cpp / vLLM** server.
   * **Zero data sent to Kintlora servers.** No license checks, no account required, no conversation limits imposed by us.
2. **Optional Managed AI by Kintlora Studio — Up to 100 Stores & Unlimited Chats ($79/year or $8/month)**
   * Zero API key setup, zero server maintenance, EU-region operational storage and zero inference data retention (never used for model training).
   * **Up to 100 WooCommerce stores & unlimited conversations/messages** under one flat-rate account — zero per-site fees, zero silent overages (automated anti-abuse burst protection only). Starts with 100 free pilot conversations/month (1 store) when paired.

= Core Features (EN / DE / JA / ZH) =

* **Cryptographic Order Ownership Verification**: Never exposes order details on bare order number + email/postcode alone. Supports logged-in order owners, WooCommerce `order_key`, and single-use 6-digit email OTP verification.
* **Standalone Live Order & Shipment Tracking (WISMO)**: Reads WooCommerce order status and tracking numbers from WooCommerce Shipment Tracking, AST, AfterShip, Kintlora, and generic meta (supports EU, US, and JP carriers including DHL, UPS, FedEx, USPS, DPD, Royal Mail, Yamato, Japan Post, and Sagawa).
* **Automatic Integration with Kintlora for WooCommerce**: When [Kintlora for WooCommerce](https://wordpress.org/plugins/kintlora-for-woocommerce/) is active, Postlora automatically unlocks deterministic item-level partial returns (with a two-phase Confirm button card), 110% instant Store Credit offers, damage photo portal links, and EU Directive 2023/2673 (`§ 356a BGB`) statutory withdrawal routing.
* **Store Policy & FAQ Context + Theme Branding + Quick Chips**: Paste your shipping/return policy (or 1-click import from your WooCommerce Terms/Privacy page) to answer general FAQs with zero vector-DB setup, match your brand accent color with automatic WCAG contrast, and offer 1-click first-screen quick buttons (Track / Return / Human).
* **Built-In Compliance & Storefront Safety**:
  * First-interaction AI disclosure compliant with EU AI Act Article 50 (EN/DE/JA/ZH).
  * Automatically hidden on Checkout pages by default and positioned cleanly above EU withdrawal footer bars.
  * Full-page cache safe (async uncached bootstrap — safe with WP Rocket, LiteSpeed, and full-page caches).
  * Human handoff with mandatory guest email capture, automatic **Fluent Support** detection & native ticket creation (falls back to merchant email when Fluent Support is not installed), plus the `postlora_human_handoff` WordPress action hook for custom helpdesk webhooks.
  * Append-only local audit log with CSV export and native WordPress GDPR personal data export/erasure hooks.

== External Services ==

Postlora makes **zero external requests by default** until you explicitly configure a model mode:

* **BYOM Cloud API Mode (Opt-in)**: When you configure your own API endpoint (e.g., OpenAI, Anthropic, Google Gemini, Mistral), chat messages and minimal verified order context are sent directly from your WordPress server to the provider URL you entered.
* **Self-Hosted Open-Weight Mode (Opt-in)**: Connects directly from your WordPress server to your own Ollama / llama.cpp / vLLM endpoint. Zero data leaves your infrastructure.
* **Optional Managed AI Mode (Opt-in)**: Only when you explicitly enable Managed AI and enter your Kintlora Studio Store ID & Secret, the storefront chat widget connects to `https://postlora-api.kintlora.com` (operated by Kintlora Studio with zero inference data retention and EU-region operational storage). See [Privacy Policy](https://kintlora.com/privacy) and [Terms](https://kintlora.com/terms).
* **Optional Cloudflare Turnstile (Opt-in)**: Only loaded when you configure Turnstile keys for anti-bot verification.

== Installation ==

1. Upload `postlora-for-woocommerce` to `/wp-content/plugins/` or install via WordPress Plugins screen.
2. Activate the plugin and go to **WooCommerce → Postlora**.
3. Choose **Free BYOM Cloud API**, **Free Self-Hosted (Ollama / llama.cpp)**, or **Optional Managed AI**, then click **Run Connectivity & Tool-Calling Self-Test**.
4. (Optional) Install the free **Kintlora for WooCommerce** plugin to enable item-level returns, 110% Store Credit offers, and EU 2023/2673 withdrawal routing.

== Changelog ==

= 0.1.0 =
* Initial MVP release: 4-language (EN/DE/JA/ZH) widget & admin UI, cryptographic OTP order verification, standalone WISMO tracking, Kintlora returns & EU withdrawal bridge, free local PHP BYOM/Ollama orchestrator, optional Managed AI mode, and GDPR-ready audit logs.
