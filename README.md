# Postlora for WooCommerce

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/postlora-for-woocommerce?label=WordPress.org)](https://wordpress.org/plugins/postlora-for-woocommerce/)
[![WordPress Plugin Active Installs](https://img.shields.io/wordpress/plugin/installs/postlora-for-woocommerce)](https://wordpress.org/plugins/postlora-for-woocommerce/)
[![License: GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

Postlora answers shipping and policy questions in English, German, Japanese and Chinese. Before sharing an order’s status or tracking details, it verifies the shopper’s access. Shoppers can ask for a person by email or through Fluent Support.

[Install from WordPress.org](https://wordpress.org/plugins/postlora-for-woocommerce/) · [Try the demo store](https://wp-demo.kintlora.com/) · [Run Ollama](#self-hosting) · [Connect Managed AI](#managed-ai) · [Product and pricing](https://kintlora.com/products/postlora)

## Installation

Use WordPress 6.4 or later with PHP 8.0 or later and WooCommerce 8.8 or later active. You can use your own model without a Kintlora account.

1. In WordPress Admin, go to **Plugins → Add New**, search for **Postlora for WooCommerce** (or download it from [WordPress.org](https://wordpress.org/plugins/postlora-for-woocommerce/)), and click **Install Now**. To test the latest development code instead, [download the source archive](https://github.com/kintlora/postlora-for-woocommerce/archive/refs/heads/main.zip) into `wp-content/plugins/postlora-for-woocommerce/`.
2. In **Plugins → Installed Plugins**, activate **Postlora for WooCommerce**. AI is off by default and the storefront widget stays hidden until you save a provider. To keep it hidden during setup, uncheck the widget under **WooCommerce → Postlora → Widget & Guardrails**.
3. Under **AI Provider**, choose one of the modes below and complete its setup.
4. Click **Save Postlora Settings**, then run the self-test. It checks the saved provider and tool calling for your own model, or the connection for Managed AI.
5. Review **Widget & Guardrails**. Set your policy text, handoff address and accent color. Enable the widget, save and try a tracking question with a test order.

| Mode | What to configure | Cost |
| --- | --- | --- |
| Bring your own cloud API | Pick a provider, check its endpoint, enter a model with tool calling and supply your API key. | Free plugin. Your provider’s rates apply. |
| [Self-hosted model](#self-hosting) | Supply the model and endpoint on your own infrastructure. | Free plugin. You cover hosting. |
| [Postlora Managed AI](#managed-ai) | Enable the service for your store and connect WordPress once. | Free pilot for one store, then optional monthly or annual billing. |

## Self-hosting

This example runs Ollama on the same machine as WordPress, with WordPress running directly on the host. Save the following as `compose.yaml` in a separate directory outside the WordPress web root.

```yaml
services:
  ollama:
    image: ollama/ollama:latest
    restart: unless-stopped
    ports:
      - "127.0.0.1:11434:11434"
    volumes:
      - ollama_models:/root/.ollama

volumes:
  ollama_models:
```

In that directory, start Ollama and download the model.

```sh
docker compose up -d
docker compose exec ollama ollama pull qwen3:4b
docker compose exec ollama ollama list
```

In **WooCommerce → Postlora → AI Provider**, choose **Self-Hosted Open-Weight Model**, then **Ollama (Native API — /api/chat)**. Set the base URL to `http://127.0.0.1:11434` and the model to `qwen3:4b`. Save and run the self-test.

If WordPress also runs in Docker, place the services on the same private Docker network and use `http://ollama:11434` from the WordPress container. You can omit the published port in that setup.

## Managed AI

1. In [WooCommerce stores](https://kintlora.com/console/stores), add or select your store and click **Enable** next to **Postlora Managed AI**. If the status shows **Setup pending**, choose **Retry setup**.
2. If WordPress is already connected for Kintlora Returns Cloud, reuse that connection. Otherwise, select **Connect WordPress** and paste the key into **WooCommerce → Kintlora connection** in WordPress. Click **Connect store**.
3. In **WooCommerce → Postlora → AI Provider**, select **Managed AI**, review the data sharing notice and check the box to authorize it. Save and run the self-test.

Upgrading from 0.1.0 requires this opt-in even if Managed AI was previously selected. Your connection and credentials stay in place. To withdraw consent, select **Off** or another provider and save. This does not cancel your subscription.

The pilot includes 100 conversations per month for one store. A paid plan covers up to 100 stores for $79 per year or $8 per month with no monthly conversation quota. Both have per-conversation and per-store rate limits. Kintlora Returns Cloud has separate billing and activation.

Disconnecting WordPress pauses the shared connection and saved manual credentials for both plugins. Subscriptions remain active. To use manual credentials again, review them in each plugin before choosing **Resume manual connections** under **WooCommerce → Kintlora connection**.

## Optional returns integration

[Install Kintlora for WooCommerce](https://wordpress.org/plugins/kintlora-for-woocommerce/) to let shoppers confirm eligible item-level returns in chat. Configure photo uploads and the EU withdrawal page in the returns plugin for those workflows.

For instant store credit, enable **Auto-Approve** and **Instant Self-Service Credit** in **WooCommerce → Kintlora** and review the credit option under **Postlora → Widget & Guardrails**. Auto-approval is off by default. The returns plugin checks order eligibility and the amount limit. A 10% bonus on a $50 eligible return offers a $55 coupon. The merchant sets the bonus.

## Data and support

WordPress sends chat context to the selected model provider. With your own model, chat requests go directly to your endpoint. Managed AI sends chat messages, optional store policy and signed order summaries to Kintlora. Review [external services in the plugin documentation](readme.txt) and the [privacy policy](https://kintlora.com/privacy).

For support, email [hello@kintlora.com](mailto:hello@kintlora.com). Keep customer details and connection keys out of public issues.

[GPL v2 or later](LICENSE)
