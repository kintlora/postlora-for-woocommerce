=== Postlora – AI Order Tracking & Support Chatbot for WooCommerce ===
Contributors: kintlora
Tags: ai chatbot, customer support, order tracking, ai support, returns
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Multilingual AI chatbot for WooCommerce customer support and verified order tracking (WISMO). Use your own API, Ollama, or optional Managed AI.

== Description ==

[Postlora for WooCommerce](https://kintlora.com/products/postlora) by Kintlora helps shoppers track orders, check store policies and reach a person in English, German, Japanese and Chinese. It works independently of the returns plugin.

[Try the live interactive demo (no signup required)](https://wp-demo.kintlora.com/) | [Product overview & pricing](https://kintlora.com/products/postlora)

= Built for live WooCommerce stores =

* **Off by default**: Activating Postlora does not turn on AI or display a storefront widget until you choose and save a provider.
* **Checkout-safe & page-cache safe**: Hidden on WooCommerce Checkout pages by default, scripts load with `defer`, and no user identity or nonces are written into cached HTML.
* **Verified order privacy**: Requires logged-in order ownership, a WooCommerce order key, or a single-use 6-digit email OTP (plus optional Cloudflare Turnstile) before sharing any order or tracking details.
* **$0 forever with your own API or Ollama (no account required)**: Connect OpenAI, Anthropic, Gemini, Mistral, DeepSeek, Groq, or self-hosted Ollama / llama.cpp / vLLM directly from WordPress — zero chat requests go through Kintlora servers.
* **Optional Managed AI ($8/mo or $79/yr, up to 100 stores)**: Start with the free 1-store pilot (100 conversations/month); paid plan covers up to 100 stores with no monthly conversation quota (session and rate limits apply).

= Order support =

* Verify access before sharing order details. Postlora supports signed-in order owners, WooCommerce order keys and single-use six-digit email codes.
* Read order status and tracking details from WooCommerce, including WooCommerce Shipment Tracking, Advanced Shipment Tracking (AST), AfterShip and Kintlora tracking fields.
* Add policy text or import it from your WooCommerce terms or privacy page. Pick your widget color and set the handoff email address. The widget identifies itself as AI and is hidden at checkout by default.
* Hand off to Fluent Support or your store email. The `postlora_human_handoff` action supports custom integrations.
* Review local audit events, export CSV files and use WordPress personal data export and erasure tools.

= Optional returns and store credit =

Install [Kintlora for WooCommerce](https://wordpress.org/plugins/kintlora-for-woocommerce/) to let shoppers review and confirm eligible item-level returns. Configure the returns portal and EU withdrawal page in that plugin to route photo claims and withdrawal requests.

Instant credit depends on the store’s rules. Enable Auto-Approve and Instant Self-Service Credit in **WooCommerce → Kintlora** and review the credit setting in **Postlora → Widget & Guardrails**. Auto-Approve is off by default. The merchant sets the amount limit and bonus. For example, a 10% bonus turns an eligible $50 return into a $55 store credit coupon if the shopper accepts.

= AI options =

* **Your cloud API or self-hosted model** — Use the free plugin without a Kintlora account. Your provider or hosting costs apply. See the [Ollama setup and Docker Compose example](https://github.com/kintlora/postlora-for-woocommerce#self-hosting).
* **Postlora Managed AI** — The free pilot covers one store and 100 conversations per month. A paid plan covers up to 100 stores for $79/year or $8/month with no monthly conversation quota. Per-conversation and per-store rate limits apply to both. Kintlora Returns Cloud is enabled and billed separately.

= External Services =

AI is off by default. Activating Postlora or connecting a store for Kintlora Returns does not enable chat. In **WooCommerce → Postlora → AI Provider**, select and save a provider. Managed AI also requires the data sharing checkbox, including on upgrades from 0.1.0. To stop sharing, select **Off** and save. This keeps your credentials and subscription.

The model receives recent chat messages, store policy text if configured and, after verification, an order summary. The summary can include order number, status, dates, item names, quantities, amounts, destination city and country, tracking and return eligibility. The provider depends on your selected mode.

* **Bring your own model (BYOM)** — When a shopper chats, WordPress sends the context directly to your chosen API. The self-test sends a sample question and your configured policy to that endpoint. Provider presets include the following services.
  * **OpenAI** (`https://api.openai.com`) — [Terms](https://openai.com/policies/services-agreement/) | [Privacy](https://openai.com/policies/privacy-policy)
  * **Anthropic** (`https://api.anthropic.com`) — [Terms](https://www.anthropic.com/legal/commercial-terms) | [Privacy](https://www.anthropic.com/legal/privacy)
  * **Google Gemini** (`https://generativelanguage.googleapis.com`) — [Terms](https://ai.google.dev/gemini-api/terms) | [Privacy](https://policies.google.com/privacy)
  * **Mistral AI** (`https://api.mistral.ai`) — [Commercial Terms](https://legal.mistral.ai/terms/commercial-terms-of-service/) | [Privacy](https://legal.mistral.ai/terms/privacy-policy/) | [Data Processing Addendum](https://legal.mistral.ai/terms/data-processing-addendum/)
  * **OpenRouter** (`https://openrouter.ai`) — [Terms](https://openrouter.ai/terms) | [Privacy](https://openrouter.ai/privacy)
  * **DeepSeek** (`https://api.deepseek.com`) — [Terms](https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html) | [Privacy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html)
  * **Groq** (`https://api.groq.com`) — [Terms](https://groq.com/terms-of-use/) | [Privacy](https://groq.com/privacy-policy/)
* **Self-hosted model** — WordPress sends the same types of chat and self-test requests directly to the Ollama, llama.cpp, vLLM, LM Studio or compatible endpoint you configure.
* **Shared store connection** — When you connect WordPress in **WooCommerce → Kintlora connection**, WordPress sends the site URL and connection key over HTTPS to `https://kintlora.com/api/v1/woocommerce-stores/connection` to fetch and refresh credentials for enabled products or disconnect the site. This connection is optional for BYOM and self-hosted models.
* **Managed AI** — With Managed AI enabled, the widget sends chat messages, a signed session ticket with site, language and optional policy details, and any signed verified order summary to `https://postlora-api.kintlora.com`. The admin self-test sends a signed connectivity check. Existing installations using manual credentials can use their configured endpoint. See [Kintlora’s Privacy Policy](https://kintlora.com/privacy) and [Terms](https://kintlora.com/terms).
* **Cloudflare Turnstile** — If you configure both keys, the order verification code endpoint requires a Turnstile token. Only enable this with a storefront integration that supplies the token. WordPress sends the token, secret and visitor IP address when available to `https://challenges.cloudflare.com/turnstile/v0/siteverify` for validation. See [Cloudflare Terms](https://www.cloudflare.com/terms/) and [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/).

== Installation ==

1. With WooCommerce 8.8+ active, install **Postlora for WooCommerce** from **Plugins → Add New** (or upload the plugin to `/wp-content/plugins/postlora-for-woocommerce/`) and activate it. See the [setup guide](https://kintlora.com/products/postlora#installation).
2. For BYOM or self-hosting, open **WooCommerce → Postlora → AI Provider** and configure your endpoint, model and any required key. Skip to step 4.
3. For Managed AI, add or select your site in [WooCommerce stores](https://kintlora.com/console/stores) and enable **Postlora Managed AI**. Reuse an existing WordPress connection. For a new connection, click **Connect WordPress** and paste the key in **WooCommerce → Kintlora connection**. Then choose **Managed AI** in **WooCommerce → Postlora → AI Provider** and check the box to authorize data sharing.
4. Click **Save Postlora Settings** before running the self-test. Review **Widget & Guardrails**, save your settings and try an order lookup.

== Frequently Asked Questions ==

= Do I need a Kintlora account or subscription? =

You can connect your own model without either. Managed AI requires a Kintlora account and can start with the free pilot.

= Do I need the returns plugin? =

Postlora handles tracking, policy questions and human handoff on its own. Add Kintlora for WooCommerce for return submissions, eligible credit offers and withdrawal links.

= Why does the Managed AI self-test fail after I connect WordPress? =

Check that Postlora Managed AI is enabled for this store. If it shows Setup pending, select Retry setup in WooCommerce stores. Refresh the connection in WordPress, select Managed AI and check the data sharing box in Postlora. Save your settings and test again.

== Screenshots ==

1. Storefront chat widget answering verified order status and carrier tracking (WISMO) after 6-digit email OTP verification.
2. Optional Kintlora integration rendering an item-level return confirmation card inside the storefront chat.
3. WooCommerce -> Postlora AI Provider settings with Off default, free BYOM Cloud API, free self-hosted Ollama/vLLM, and optional Managed AI modes.
4. Storefront Widget & Guardrails settings: hide-on-checkout toggle, WISMO/return actions, brand color picker, store policy context, and Fluent Support handoff.
5. Local append-only audit log with authentication method, mode, event details, and one-click free CSV export.

== Changelog ==

= 0.1.3 =
* Adds WordPress.org directory screenshots for the storefront chat widget, verified order tracking, optional returns flow, AI provider setup, guardrails, and local audit log.
* Adds a live no-signup demo link and highlights checkout safety, page-cache safety, and verification guardrails at the top of the plugin description.

= 0.1.2 =
* Clarifies the WordPress.org plugin title, short description, and directory tags to highlight AI customer support chatbot, verified order tracking (WISMO), and BYOM / Ollama / Managed AI support.

= 0.1.1 =
* Require explicit opt-in for Managed AI, including on stores with an existing connection.
* Check customer authorization before processing return and store credit requests.
* Update provider terms and privacy links.

= 0.1.0 =
* Initial release with a four-language chat widget, verified order tracking, policy answers, human handoff, local audit logs and optional Kintlora returns integration.
