# KramKit Checkout Mollie

This optional Magento 2 module adds Mollie-hosted payments to KramKit Checkout.

## Install with Composer

This release candidate is for staging and provider sandbox testing. From your staging Magento project root, install the exact candidate with Composer.

```sh
composer require 'kramkit/module-checkout-mollie:0.1.0-rc.1'
```

## Supported methods

| Payment method | Magento code |
| --- | --- |
| BANCOMAT Pay | `mollie_methods_bancomatpay` |
| Bancontact | `mollie_methods_bancontact` |
| Bank Transfer | `mollie_methods_banktransfer` |
| Belfius | `mollie_methods_belfius` |
| BLIK | `mollie_methods_blik` |
| Credit Cards | `mollie_methods_creditcard` |
| EPS | `mollie_methods_eps` |
| iDEAL \| Wero | `mollie_methods_ideal` |
| KBC/CBC | `mollie_methods_kbc` |
| MB Way | `mollie_methods_mbway` |
| Multibanco | `mollie_methods_multibanco` |
| MyBank | `mollie_methods_mybank` |
| Pay by Bank | `mollie_methods_paybybank` |
| PayPal | `mollie_methods_paypal` |
| paysafecard | `mollie_methods_paysafecard` |
| Przelewy24 | `mollie_methods_przelewy24` |
| Satispay | `mollie_methods_satispay` |
| Swish | `mollie_methods_swish` |
| TWINT | `mollie_methods_twint` |
| Wero | `mollie_methods_wero` |

## Enable the bridge

1. Extract the archive into `app/code/KramKit/CheckoutMollie` or install `kramkit/module-checkout-mollie` through your normal Magento release process. The package requires `kramkit/module-checkout:^0.6.2` and `mollie/magento2:^3.4.1`.
2. Enable `KramKit_CheckoutMollie` after `KramKit_Checkout` and `Mollie_Payment`, then run the Magento setup and deployment steps for your environment.
3. Configure and enable Mollie and the desired payment methods for the store view under **Stores > Configuration > Mollie**. For hosted cards, set **Use Mollie Components** to **No** in the Credit Card settings. For KBC/CBC, set **Issuer List Style** to **None** so shoppers select their issuer on Mollie's page.
4. Add the supported methods to the allowed payments in KramKit Checkout for the same scope. The storefront uses the payment titles and available methods supplied by Magento for the current cart.

The bridge checks that Mollie and the method are enabled and that the selected Mollie mode has an API key configured. Availability also depends on the Mollie profile and the cart's country, currency, and total. Keep Mollie's Methods API enabled for automatic filtering and configure the method's Magento restrictions for the store. [Mollie payment methods](https://docs.mollie.com/docs/payment-methods)

## Checkout fields and payment status

The bridge uses the standard Magento billing and contact details. Przelewy24 requires an email and Mollie can collect it on the hosted page if needed. [Mollie method-specific parameters](https://docs.mollie.com/reference/extra-payment-parameters)

Mollie or the payment provider handles bank selection, payment codes, and app approval after the redirect. Bank Transfer and Multibanco may remain pending while the shopper completes the payment. Mollie handles payment status, the return, webhooks, and cart recovery. [Mollie hosted checkout](https://docs.mollie.com/docs/hosted-checkout), [Multibanco](https://docs.mollie.com/docs/multibanco)

## Fallback and limitations

- Disable the bridge or remove a method from KramKit's allowed payments to leave that method to the standard Magento checkout wherever the merchant offers it. Disabling the bridge leaves the Mollie configuration intact.
- Use standard Magento checkout for Mollie Components, inline saved cards, express checkout, Apple Pay and Google Pay, and KBC/CBC with a store-rendered issuer list.
- Gift cards, vouchers, direct debit, buy now pay later methods, and methods with additional business or phone data requirements such as Billie, Bizum, MobilePay, and Vipps are outside the supported list. Payment Link and Point of Sale use their own Mollie workflows.
- Keep the Mollie return and webhook routes working on the storefront. If you have configured a custom return, that integration remains responsible for confirming payment and returning the shopper to the appropriate page.
- If token preparation fails, the shopper sees an error and stays in checkout with their cart. Mollie handles failures after order placement according to its configured payment workflow.

Use Mollie's test mode to verify the hosted handoff and confirmed return before enabling the methods for live shoppers. Also check that a canceled payment brings the shopper back with a recoverable cart. [Mollie checkout setup](https://docs.mollie.com/docs/magento-2-set-up-your-checkout)

## Third-party software

KramKit develops this extension independently. Product names identify compatible services and software. The trademarks belong to their respective owners. References to these products do not imply sponsorship or endorsement. The [MIT license](LICENSE) covers KramKit code. Each external package or service retains its own terms.
