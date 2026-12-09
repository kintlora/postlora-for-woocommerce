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

= External Services =

Postlora makes **zero external requests by default** until you explicitly configure a model mode or optional anti-bot protection:

* **BYOM Cloud API Mode (Opt-in)**: When you choose BYOM Cloud API mode and enter your own API key and endpoint URL, customer chat messages, optional store policy context, and minimal verified order summaries (order number, status, line items, and tracking — never passwords or payment details) are sent directly from your WordPress server to the provider URL you configured whenever a shopper sends a chat message or you run the admin self-test. Built-in convenience presets are provided for:
  * **OpenAI** (`https://api.openai.com`) — [Terms](https://openai.com/policies/terms-of-use) | [Privacy](https://openai.com/policies/privacy-policy)
  * **Anthropic** (`https://api.anthropic.com`) — [Terms](https://www.anthropic.com/legal/commercial-terms) | [Privacy](https://www.anthropic.com/legal/privacy)
  * **Google Gemini** (`https://generativelanguage.googleapis.com`) — [Terms](https://ai.google.dev/gemini-api/terms) | [Privacy](https://policies.google.com/privacy)
  * **Mistral AI** (`https://api.mistral.ai`) — [Terms](https://mistral.ai/terms/) | [Privacy](https://mistral.ai/privacy/)
  * **OpenRouter** (`https://openrouter.ai`) — [Terms](https://openrouter.ai/terms) | [Privacy](https://openrouter.ai/privacy)
  * **DeepSeek** (`https://api.deepseek.com`) — [Terms](https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html) | [Privacy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html)
  * **Groq** (`https://api.groq.com`) — [Terms](https://groq.com/terms-of-use/) | [Privacy](https://groq.com/privacy-policy/)
* **Self-Hosted Open-Weight Mode (Opt-in)**: Connects directly from your WordPress server to your own Ollama, llama.cpp, vLLM, or LM Studio endpoint. Zero data is sent to third-party services.
* **Optional Managed AI & Shared Store Connection (Opt-in)**: Only when you explicitly connect your site via **WooCommerce → Kintlora connection** or manually configure a Store ID and HMAC secret, WordPress connects to `https://kintlora.com/api/v1/woocommerce-stores/connection` (sending the site URL and connection key to fetch or disconnect enabled product credentials) and the storefront chat widget and admin self-test connect to `https://postlora-api.kintlora.com` (operated by Kintlora Studio with zero inference data retention and EU-region operational storage). Data sent during chat: chat messages, optional store policy text, and HMAC-signed verified order summaries. See [Privacy Policy](https://kintlora.com/privacy) and [Terms](https://kintlora.com/terms).
* **Optional Cloudflare Turnstile (Opt-in)**: Only when you explicitly configure Turnstile Site & Secret keys, your WordPress server calls `https://challenges.cloudflare.com/turnstile/v0/siteverify` during order verification code requests to validate the Turnstile challenge token and visitor IP address. See [Cloudflare Terms](https://www.cloudflare.com/terms/) and [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/).

== Installation ==

1. Upload `postlora-for-woocommerce` to `/wp-content/plugins/` or install via WordPress Plugins screen.
2. Activate the plugin and go to **WooCommerce → Postlora**.
3. Choose **Free BYOM Cloud API**, **Free Self-Hosted (Ollama / llama.cpp)**, or **Optional Managed AI**, then click **Run Connectivity & Tool-Calling Self-Test**.
4. (Optional) Install the free **Kintlora for WooCommerce** plugin to enable item-level returns, 110% Store Credit offers, and EU 2023/2673 withdrawal routing.
5. For the optional shared store connection, add this site in https://kintlora.com/console/stores and enter the connection key once in **WooCommerce → Kintlora connection**. WordPress sends the site URL and key over HTTPS to https://kintlora.com/api/v1/woocommerce-stores/connection for the enabled products’ credentials.

== Frequently Asked Questions ==

= Does Postlora require a paid subscription or Kintlora account? =

No. BYOM Cloud API mode and Self-Hosted Open-Weight mode (Ollama, llama.cpp, vLLM, LM Studio) are 100% free with zero license gates, zero conversation limits imposed by us, and zero data sent to Kintlora servers. Managed AI is completely optional.

= Does Postlora send data to external servers by default? =

No. Postlora makes zero external network requests until you explicitly configure an AI provider or optional Cloudflare Turnstile keys.

= Do I need Kintlora for WooCommerce installed? =

No. Postlora works standalone for verified order & shipment tracking (WISMO), Store Policy FAQs, and human handoff (email or Fluent Support). Installing the free Kintlora for WooCommerce plugin automatically unlocks item-level partial returns, 110% instant Store Credit offers, and EU 2023/2673 withdrawal routing.

== Changelog ==

= 0.1.0 =
* Initial MVP release: 4-language (EN/DE/JA/ZH) widget & admin UI, cryptographic OTP order verification, standalone WISMO tracking, Kintlora returns & EU withdrawal bridge, free local PHP BYOM/Ollama orchestrator, optional Managed AI mode, and GDPR-ready audit logs.
