# OxPay Crypto Payment Gateway for Drupal Commerce

[![Live Gateway](https://img.shields.io/badge/Live-oxwallet.app%2Foxpay-7c3aed)](https://oxwallet.app/oxpay)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

Accept **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, Base, ERC-20), USDC, TON, SOL, BTC & more** in **Drupal 10/11 + Drupal Commerce 2/3** with **0.5% flat fee**, **zero KYC**, and **optional Non-Custodial Direct Wallet settlement** powered by **OxPay / OxWallet**.

## Features

- **Native `OffsitePaymentGatewayBase` Plugin:** Seamless off-site redirect via `OxPayRedirectForm` (`PaymentOffsiteForm`).
- **HMAC-SHA256 Verified Webhooks (`onNotify`):** Cryptographically verifies `X-OxPay-Timestamp` + `X-OxPay-Signature` with constant-time `hash_equals`.
- **Automatic Payment & Order Updates:**
  - `PAID` / `OVERPAID`: Marks Commerce Payment as `completed` idempotently and stores `txHash` as `remote_id`.
  - `PARTIALLY_PAID`: Records partial payment state (`authorization`) and saves a detailed partial payment note on the order.
  - `EXPIRED` / `FAILED`: Cancels orders still in `draft` or `pending` state.
  - `webhook.test`: Responds with HTTP 200 verification JSON.

## Installation

```bash
composer require oxlabs/commerce_oxpay
drush en commerce_oxpay -y
drush cr
```

## Configuration

1. Open **[OxWallet Merchant Hub](https://oxwallet.app/oxpay)** and generate your **API Key (`X-OxPay-Key`)** and **Webhook Secret**.
2. In Drupal Admin, go to **Commerce -> Configuration -> Payment -> Payment gateways -> Add payment gateway**.
3. Select **OxPay Crypto Payment Gateway (OxWallet)** and enter:
   - **OxPay API Base URL:** `https://oxwallet.app`
   - **OxPay API Key:** Live (`oxp_live_...`) or Sandbox (`oxp_test_...`) key
   - **Webhook Secret:** Your HMAC-SHA256 webhook secret
   - **Custody Mode:** `Use Store Default`, `Non-Custodial`, or `Custodial`
4. Set your Webhook URL in OxPay Merchant Hub to:
   `https://yourstore.com/payment/notify/<gateway_machine_name>`
   and click **Test Webhook**.

## Links

- **OxPay Merchant Portal:** [https://oxwallet.app/oxpay](https://oxwallet.app/oxpay)
- **Repository:** [https://github.com/Oxchanger/oxpay-drupal-commerce](https://github.com/Oxchanger/oxpay-drupal-commerce)

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Simple Flat Pricing (0% Direct Non-Custodial, 0.5% flat Vault):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_drupal-commerce)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_drupal-commerce)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_drupal-commerce)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_drupal-commerce)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

MIT License — see [LICENSE](LICENSE).
