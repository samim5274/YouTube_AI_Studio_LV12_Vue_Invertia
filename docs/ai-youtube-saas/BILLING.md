# Billing

Plans live in the database and are edited under **Platform admin > Plans**. `PlatformSeeder` adds Free, Basic, Pro and Enterprise.

> The seeded prices and limits are examples. Set your own before selling. Compare them with your real AI costs first.

Amounts are stored in the smallest unit (poisha or cents), and AI cost in millionths of a US dollar.

## Subscription states

| State | Can make videos | Next |
|---|---|---|
| `trialing` | Yes | `active` when paid, otherwise `expired` with no grace |
| `active` | Yes | `past_due` when the period ends unpaid |
| `past_due` | Yes, for 7 days | `active` when paid, otherwise `expired` |
| `expired` | No | `active` when paid |

- There is one trial per owner.
- An upgrade starts a new full period when it is paid. There is no proration.
- A downgrade starts when the current period ends.
- An expired workspace keeps its data and can still see and pay invoices. Automation and publishing stop.
- Plans do not renew by card. The system creates an invoice 7 days early and the customer pays it.

## Credits

Every change is a line in `credit_transactions`, and the balance is never edited alone. Each line has a unique key, so a repeated job or webhook changes nothing. Monthly credits do not roll over. AI steps cost no credits when customers use their own key; rendering still does.

## Gateways

| Gateway | State |
|---|---|
| SSLCommerz | Implemented and tested against faked responses. **Not yet tested with a real sandbox account.** |
| Manual transfer | Implemented. An administrator approves each one. |

A webhook is accepted only if its signature is valid **and** SSLCommerz confirms the payment, amount and currency when asked directly. The customer's browser returning to the site never activates a plan. Card numbers never reach this server.

**Refunds are recorded, not sent.** The SDK source used for this adapter has no refund call. Send the money in the SSLCommerz panel, then record it under **Platform admin > Payments**.

### Set up SSLCommerz

1. Set `SSLCOMMERZ_STORE_ID`, `SSLCOMMERZ_STORE_PASSWORD` and `SSLCOMMERZ_SANDBOX`.
2. In the merchant panel, set the IPN address to `{APP_URL}/billing/webhook/sslcommerz`.
3. Make a sandbox payment, and check that the invoice turns to Paid.

### Other options considered

Checked by web search on 2026-12-28. Ask each provider before deciding.

| Option | Finding |
|---|---|
| SSLCommerz | Chosen first: one integration for local cards, mobile wallets and bank payments. |
| bKash direct | Its Tokenized Checkout links a customer's wallet to the merchant, and community SDKs describe recurring billing on top. The best next step for automatic renewal. Confirm in bKash's own documentation. |
| Stripe | Secondary sources say businesses registered in Bangladesh cannot open an account. A company in a supported country would be needed. |
| Paddle | Bangladesh was not in the visible part of its unsupported list, but seller payouts were not confirmed. |
| Lemon Squeezy | Lists Bangladesh among its bank payout countries. Worth evaluating for international customers. |
| Polar | Lists Bangladesh among its payout countries. Worth evaluating for international customers. |

To add a gateway, implement `app/Services/Billing/Gateways/PaymentGateway.php` and register it in `PaymentService`.
