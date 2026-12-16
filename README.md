# PaySuite for Easy Digital Downloads

A WordPress plugin that lets you accept payments in [Easy Digital Downloads](https://easydigitaldownloads.com/) (EDD) through [PaySuite](https://paysuite.co.mz) (M-Pesa, e-Mola, Mkesh, card and payment by reference).

The customer is redirected to the PaySuite checkout, pays, and PaySuite notifies your site through a webhook so the order is marked **Complete**.

## Requirements

- WordPress 6.0 or higher
- PHP 7.4 or higher
- Easy Digital Downloads installed and active
- A PaySuite account with an API token and a webhook secret
- WordPress permalinks set to anything other than "Plain" (for example "Post name")

## Installation

1. Copy the `paysuite-edd` folder to `wp-content/plugins/`.
2. Activate **PaySuite for Easy Digital Downloads** under *Plugins*.

## Configuration

1. **Currency.** EDD does not include the Mozambican Metical, so the plugin adds it. Go to *Downloads → Settings → General → Currency Settings*, choose **Metical moçambicano (MZN)** and save. This is also where you choose the symbol position and the thousands and decimal separators.
2. **Credentials.** Open *Downloads → Settings → Payments → PaySuite* and fill in:
   - **API token**: the token of your PaySuite account.
   - **Webhook secret**: used to validate the `X-Signature` header.
3. **Enable the gateway.** Under *Downloads → Settings → Payments → General*, tick **PaySuite** in *Active Gateways* and save.

PaySuite only appears at checkout when the store currency is **MZN**.

## How it works

1. The customer chooses PaySuite at checkout and completes the purchase.
2. The plugin creates the order in EDD with the status **Pending**.
3. The plugin looks up the customer's PaySuite contact by email. If it exists, it uses the `contact_id`; if not, it creates the contact and uses the new id. If this fails, the payment continues without a contact and the PaySuite checkout asks the customer for their details.
4. The plugin creates the payment (`POST /payments`) and redirects the customer to the `checkout_url`.
5. After paying, the customer returns to your site and is taken to the EDD purchase confirmation page.
6. PaySuite calls the webhook and the order becomes **Complete** (or **Failed**).

Access to the downloads is only granted after the webhook confirms the payment. Returning from the checkout never completes an order by itself.

### Payment reference

The reference sent to PaySuite has the format `EDD<order id>X<8 random characters>`, for example `EDD12XaB3dE9fG`. It is stored on the order (`_paysuite_reference`).

PaySuite requires references to be **unique across the whole account** and accepts alphanumeric characters only. The random suffix avoids collisions when several sites or test environments share the same token (the error would be *"The Reference has already been taken"*).

### Webhook

Endpoint:

```
https://YOUR-SITE/wp-json/paysuite-edd/v1/webhook
```

- `POST` method, with the `X-Signature` header (HMAC-SHA256 of the raw body using the webhook secret).
- Handled events: `payment.success` (order completed) and `payment.failed` (order failed).
- The received reference must match the one stored on the order, and if the webhook includes the amount, it must match the order total.
- It is idempotent: repeating the same webhook does not duplicate anything, and a completed order never goes back to failed.
- The endpoint is sent to PaySuite with every payment (`callback_url`), so you do not need to set it in the PaySuite dashboard.

### Return from the checkout

PaySuite receives a short `return_url` with no query string (`/wp-json/paysuite-edd/v1/return/<token>`), which then redirects to the EDD confirmation page. The token is signed, so it cannot be used to open the confirmation page of another order.

> The PaySuite API returns a 500 error for long return URLs (with `?` and several `&`). For this reason the plugin does not send the EDD confirmation URL directly.

## Structure

```
paysuite-edd/
├── paysuite-edd.php                      Main file
└── includes/
    ├── class-paysuite-edd-currency.php   MZN currency
    ├── class-paysuite-edd-settings.php   Settings (token and webhook secret)
    ├── class-paysuite-edd-client.php     API client (payments and contacts)
    ├── class-paysuite-edd-gateway.php    EDD gateway (payment processing)
    └── class-paysuite-edd-webhook.php    Webhook and return route
```

## Local development

Docker environment with WordPress, MariaDB, WP-CLI and Mailpit:

| Service | Address |
| --- | --- |
| Site | http://localhost:8063 |
| Admin | http://localhost:8063/wp-admin (`admin` / `admin`) |
| Emails (Mailpit) | http://localhost:8027 |

```bash
docker compose up -d
docker compose --profile tools run --rm wpcli wp plugin list
```

PaySuite cannot call `localhost`. To test the webhook locally:

1. Expose the site with a tunnel (for example `ngrok http 8063`).
2. Set the public URL in `WORDPRESS_CONFIG_EXTRA` in `docker-compose.yml`:

```php
define('PAYSUITE_EDD_PUBLIC_URL', 'https://xxxx.ngrok-free.app');
```

Only the `callback_url` uses this value. **Do not set it in production.**

To simulate a webhook, use the reference shown in the order note (*Downloads → Payment History*):

```bash
BODY='{"event":"payment.success","data":{"id":"test123","reference":"EDD12XaB3dE9fG"}}'
SIG=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "SECRET" | awk '{print $2}')

curl -i -X POST "http://localhost:8063/?rest_route=/paysuite-edd/v1/webhook" \
  -H "Content-Type: application/json" \
  -H "X-Signature: $SIG" \
  -d "$BODY"
```

Responses: `200` (processed), `401` (invalid signature).

## Troubleshooting

| Symptom | Likely cause |
| --- | --- |
| PaySuite does not appear in *Active Gateways* | The plugin is inactive, or the main file does not load every file in `includes/` |
| PaySuite does not appear at checkout | The store currency is not MZN, or the gateway is not marked as active |
| "The Reference has already been taken" | An old version of the plugin is running, with a reference that has no random suffix |
| "PaySuite refused the payment request" | Check the reason in `debug.log` (the `PaySuite pagamento falhou` line) |
| PaySuite returns a 500 error when creating the payment | Return URL with `?rest_route=`: set the permalinks to "Post name" |
| Webhook returns `401` | The webhook secret differs from the one configured in PaySuite |
| 404 when returning from the checkout | Go to *Settings → Permalinks* and save to refresh the routes |
| Order stays Pending | PaySuite could not call the webhook (check the public URL, HTTPS and the secret) |

To debug, enable `WP_DEBUG` and `WP_DEBUG_LOG` in `wp-config.php` and search for `PaySuite` in `wp-content/debug.log`. With `WP_DEBUG` on, the checkout shows the technical reason for the error to the customer. After debugging, set `WP_DEBUG` back to `false` and delete `debug.log`.

## Limitations

- Only accepts purchases in **MZN**.
- Refunds are not supported yet (make them in the PaySuite dashboard and update the order manually).
- The EDD checkout has no phone field, so the contact is created with name and email only.
- The cart is emptied when the customer is sent to PaySuite. If they give up there, they have to add the product again.


## Support and documentation

- Plugin documentation and source code: [GitHub repository](https://github.com/LazaroMagaia/paysuite-easy-digital-downloads)
- PaySuite website: [paysuite.co.mz](https://paysuite.co.mz)
- PaySuite API documentation: [paysuite.tech/docs](https://paysuite.tech/docs)
- Questions about the plugin or payments: [suporte@paysuite.co.mz](mailto:suporte@paysuite.co.mz)

## License

This plugin is free software, licensed under the [GNU General Public License v2.0 or later](https://www.gnu.org/licenses/gpl-2.0.html). See the [LICENSE](LICENSE) file for the full text.

Copyright 2026 PaySuite.