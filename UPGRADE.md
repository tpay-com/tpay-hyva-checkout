# Upgrade guide: Tpay Hyvä Checkout module (`tpay-com/module-hyva-checkout`) 1.2.0 → 2.0.0

[English](#english) · [Polski](#polski)

## English

### Summary

- **Breaking:** `2.0.0` is a new major release. A Composer constraint such as `^1.2` or `~1.2` will not install it; you must change the constraint yourself.
- **Breaking:** the add-on now needs the base Tpay module (`Tpay_Magento2`) in version `3.0.0` or newer (package `tpay/magento2`, constraint `^3.0`). It uses the class `Tpay\Magento2\Service\CardDataStore`, which older versions of the base module do not have.
- **Breaking for customisations:** the encrypted card data typed in the card form is no longer written to the quote (`card_data` in the payment's additional information) and is no longer sent back to the browser. It is kept only in the server-side checkout session (`Tpay\Magento\Hyva\Model\CardDataSession`) and handed over to the base module when the order is placed.
- **Breaking for customisations:** the public Magewire property `token` of `Tpay\Magento\Hyva\Payment\Method\TpayCard` is replaced by the boolean `hasToken`. The constructors of `Tpay`, `TpayCard` and `TpayGeneric` have one more argument.
- **Breaking for theme overrides:** the `.phtml` templates now escape every value they print, and the card form script has a new `syncToken()` step. Copies of these templates in your theme must be updated.
- The values `short_code` and `card_vendor` saved with a new card are now validated on the server. Values that do not pass are cleared.
- Customers can again choose the card method (`Tpay_Magento2_Cards`) and the Tpay channels shown as separate methods (`generic-<channel ID>`) with Hyvä Checkout `1.3.12` and newer. Since that Hyvä version selecting such a method saved it as the main Tpay method `Tpay_Magento2`. The add-on now has a plugin on `Hyva\Checkout\Magewire\Checkout\Payment\MethodList` that keeps the selected method.
- There are no new configuration fields and no database schema changes in this add-on. The PHP requirement is unchanged, and the Hyvä Checkout constraint is pinned to `~1.3.0` (`1.3.x` / Magewire V1).

### Requirements

| Component | 1.2.0 | 2.0.0 |
| --- | --- | --- |
| PHP | `^8.1` | `^8.1` (unchanged) |
| `hyva-themes/magento2-hyva-checkout` | `^1.3.0` | `~1.3.0` (`1.3.x` / Magewire V1) |
| `hyva-themes/magento2-theme-module` | `^1.3.11` | `^1.3.11` (unchanged) |
| `hyva-themes/magento2-compat-module-fallback` | `^1.1.0` | `^1.1.0` (unchanged) |
| Base Tpay module (`Tpay_Magento2`) | `tpaycom/magento2basic` `^2.8.0` | `tpay/magento2` `^3.0` (`tpay/magento2` replaces `tpaycom/magento2basic`) |

The base module in version `3.0.0` is itself a new major release with its own dependency changes (among others `tpay-com/tpay-openapi-php` `3.0.0` and `tpay-com/tpay-php` `3.0.0`). Read the upgrade guide of the base module before you start, because both modules are upgraded in one Composer run.

The package still conflicts with `snowdog/module-hyva-checkout-tpay`.

### Before you start

1. Make a backup of the database and of the project files (at least `composer.json`, `composer.lock` and `app/etc/config.php`).
2. Run the upgrade on a staging copy of the shop first.
3. Note the versions you have now, so that you can go back to them: run `composer show | grep -i tpay`.
4. Check the Tpay constraints in the `composer.json` of your project. `composer update` does not move to a new major version on its own: a constraint such as `tpay-com/module-hyva-checkout: ^1.2` stays on `1.x`, and `tpay/magento2: ^2.9` (or `tpaycom/magento2basic: ^2.8`) stays on `2.x`. You change these constraints in the upgrade steps below.
5. Check whether your theme overrides any template of this add-on: look for the directory `app/design/frontend/<Vendor>/<theme>/Tpay_HyvaCheckout/`. If it exists, a developer must go through the section "Upgrade steps for developers and integrators" before the upgrade goes to production.
6. Check whether any of your own modules extends or replaces the classes `Tpay\Magento\Hyva\Payment\Method\Tpay`, `TpayCard`, `TpayGeneric` or `Tpay\Magento\Hyva\Magewire\Payment\PlaceOrderServiceProvider`, has a plugin or preference for `Hyva\Checkout\Magewire\Checkout\Payment\MethodList`, or reads `card_data` from the quote payment. If so, a developer must adjust that code first.
7. Plan the upgrade outside peak hours. Customers who typed a new card in the checkout before the upgrade and did not place the order yet will have to type the card again.

You do not need any new credentials for this add-on. The Tpay settings stay in the configuration of the base module.

### Upgrade steps for shop owners and administrators

1. Turn maintenance mode on:
   ```bash
   bin/magento maintenance:enable
   ```
2. Change the constraints and update the add-on together with its dependencies. Both packages move to a new major version, so `composer update` alone is not enough:
   ```bash
   composer require tpay-com/module-hyva-checkout:^2.0 tpay/magento2:^3.0 --with-all-dependencies
   ```
   If your `composer.json` requires `tpaycom/magento2basic`, remove it first with `composer remove tpaycom/magento2basic --no-update`. `tpay/magento2` replaces that package, and a constraint such as `^2.8` on it blocks the base module `3.0.0`.
3. Confirm that `composer show | grep -i tpay` reports `tpay-com/module-hyva-checkout` `2.0.0` and the base module `tpay/magento2` in version `3.0.0` or newer:
   ```bash
   composer show | grep -i tpay
   ```
4. Run the Magento upgrade:
   ```bash
   bin/magento setup:upgrade
   ```
5. Regenerate the dependency injection code (required, because class constructors changed):
   ```bash
   bin/magento setup:di:compile
   ```
6. In production mode, deploy static content:
   ```bash
   bin/magento setup:static-content:deploy
   ```
7. Flush the cache:
   ```bash
   bin/magento cache:flush
   ```
8. Turn maintenance mode off:
   ```bash
   bin/magento maintenance:disable
   ```
9. Go through the checklist in "Verify the upgrade".

This add-on has no post-upgrade configuration. If the upgrade guide of the base module lists configuration steps, do them now.

### Upgrade steps for developers and integrators

1. **The base module must provide `CardDataStore`.**
   - What changed: the new observer `Tpay\Magento\Hyva\Observer\CardDataToOrderPayment` gets `Tpay\Magento2\Service\CardDataStore` injected and calls its methods `put()` and `take()`.
   - Who is affected: every installation.
   - What to do: install the base module in version `3.0.0` or newer (`tpay/magento2:^3.0`). With an older base module `bin/magento setup:di:compile` fails, because the class does not exist.

2. **The card cryptogram is no longer stored in the quote.**
   - What changed: `TpayCard::preserveToken()` stores the encrypted card data in the checkout session through `CardDataSession::store()`. `TpayCard::updated()` removes `card_data` from the quote payment. When the order is placed (event `sales_model_service_quote_submit_before`), `CardDataToOrderPayment` passes the value to `CardDataStore::put()` under the order increment ID and sets the flag `card_payment` on the order payment. The order payment does not get `card_data` either. After a successful order (event `sales_model_service_quote_submit_success`), `Tpay\Magento\Hyva\Observer\ClearCardDataSession` clears the session entry.
   - Who is affected: custom code that reads `card_data` from the quote or the order payment.
   - Before:
     ```php
     $cardData = $quote->getPayment()->getAdditionalInformation('card_data');
     ```
   - After (`$cardDataSession` is an injected `Tpay\Magento\Hyva\Model\CardDataSession`; the result is `null` when nothing was typed in this session for this quote):
     ```php
     $cardData = $this->cardDataSession->get($quote->getId());
     ```
   - What to do: replace such reads. Do not copy the value back to the quote, the order or a public Magewire property. `CardDataSession::store()` accepts only a non-empty Base64 string of at most `CardDataSession::MAX_LENGTH` (`2048`) characters for a non-empty quote ID; any other input clears the stored value and returns `false`. The value is returned only for the quote it was stored for.

3. **`TpayCard::$token` is replaced by `TpayCard::$hasToken`.**
   - What changed: the public string property `token` is gone. The public boolean property `hasToken` tells the browser only whether card data for the current quote waits in the session. `TpayCard::mount()` no longer restores card data from the quote.
   - Who is affected: custom JavaScript, validators and templates that read `token` from the Magewire component `checkout.payment.method.Tpay_Magento2_Cards.Cards`.
   - Before:
     ```js
     let token = component.get('token');
     let saved = component.get('saved');
     if (!token && saved == 'new_card') {
         return false;
     }
     ```
   - After:
     ```js
     let hasToken = component.get('hasToken');
     let saved = component.get('saved');
     if (!hasToken && saved == 'new_card') {
         return false;
     }
     ```
   - What to do: update every override of `component/payment/validator/validate-tpay-card-data.phtml` and any other script that used `token`.

4. **The card form script sends the card data differently.**
   - What changed: in `component/payment/method/tpay-csp-js.phtml` the encryption moved from `recalulate()` to the new function `syncToken()`. The handlers `tpayHyvaCheckoutCardChangeCC`, `tpayHyvaCheckoutCardChangeExp`, `tpayHyvaCheckoutCardChangeCvc` and `tpayHyvaCheckoutCardChangeSave` call `recalulate()` and then `syncToken()`. `syncToken()` calls `preserveToken()` once for each complete and valid card entry, and calls the new Magewire method `TpayCard::clearToken()` when the entry stops being complete or valid. The component state has two new fields, `tokenSent` and `sentFor`.
   - Who is affected: themes that override `tpay-csp-js.phtml`.
   - What to do: copy the new template from the module again and reapply your changes on top of it. The signature `preserveToken(string $token, string $type, string $suffix, bool $save)` is unchanged, but it now ends with `updated($save, 'save')` instead of `updated($token, 'token')`.

5. **`short_code` and `card_vendor` are validated.**
   - What changed: `TpayCard::updated()` first sanitises the public properties. `suffix` must be exactly four digits, otherwise it becomes an empty string. `type` must have the form `tpay-<vendor>-icon`, where `<vendor>` is one of `TpayCard::SUPPORTED_VENDORS` (`visa`, `jcb`, `dinersclub`, `maestro`, `amex`, `mastercard`), otherwise it becomes an empty string. When the customer saves a new card, `short_code` is stored as `****` followed by the four digits (or `false` when `suffix` is empty) and `card_vendor` is stored as the vendor name (or `undefined` when `type` is not accepted).
   - Who is affected: custom code that calls `preserveToken()` with other values, or reads `short_code` / `card_vendor` from the quote payment and expects the old format (the bare four digits).
   - Before:
     ```js
     component.preserveToken(token, 'my-custom-class', cn.slice(-4), save);
     ```
   - After:
     ```js
     component.preserveToken(token, 'tpay-visa-icon', cn.slice(-4), save);
     ```
   - What to do: pass the type in the form `tpay-<vendor>-icon` and a four-digit suffix, and adjust code that reads the stored values.

6. **Constructors of the Magewire components have a new argument.**
   - What changed: `Tpay\Magento\Hyva\Payment\Method\Tpay`, `TpayCard` and `TpayGeneric` take `Tpay\Magento\Hyva\Model\CardDataSession $cardDataSession` as their last constructor argument.
   - Who is affected: classes that extend these components and define their own constructor.
   - Before:
     ```php
     public function __construct(
         SessionCheckout $sessionCheckout,
         CartRepositoryInterface $quoteRepository,
         ConfigurationProvider $tpayConfigProvider,
     ) {
         parent::__construct($sessionCheckout, $quoteRepository, $tpayConfigProvider);
     }
     ```
   - After (example for a class that extends `TpayGeneric`):
     ```php
     public function __construct(
         SessionCheckout $sessionCheckout,
         CartRepositoryInterface $quoteRepository,
         ConfigurationProvider $tpayConfigProvider,
         CardDataSession $cardDataSession,
     ) {
         parent::__construct($sessionCheckout, $quoteRepository, $tpayConfigProvider, $cardDataSession);
     }
     ```
   - What to do: add the argument, pass it to the parent, then run `bin/magento setup:di:compile`.

7. **Switching the payment method clears the data of the other method.**
   - What changed: `Tpay::updated()` removes `card_data`, `card_id`, `card_save`, `card_vendor` and `short_code` (`CardDataToOrderPayment::CARD_KEYS`) from the quote payment and clears `CardDataSession`. `TpayGeneric::updated()` also clears `CardDataSession`. `TpayCard::updated()` removes `group`, `blik_code` and `blik_alias` (`TpayCard::TRANSFER_KEYS`). When the method selected in the checkout is `Tpay_Magento2` or a `generic-<number>` method, `CardDataToOrderPayment` removes the card keys and the `card_payment` flag from the order payment when the order is placed (see step 12 for how the selected method is known).
   - Who is affected: custom code that relied on these values staying in the quote after the customer changed the method.
   - What to do: read the values only while the matching method is selected.

8. **Templates escape their output.**
   - What changed: the values printed in the templates listed below go through `$escaper->escapeHtml()`, `$escaper->escapeHtmlAttr()` or `$escaper->escapeUrl()`. In `tpay.phtml` the attribute `data-preselected-group` is cast to `int`, and the bank group `id`, `name` and `img` are escaped. In `tpay_card.phtml` the saved card `id`, `vendor`, `cardShortCode` and the properties `suffix` and `type` are escaped. In `tpay_card_form.phtml` the `data-rsa` attribute and all translated labels are escaped.
   - Who is affected: themes that override any of:
     - `component/payment/method/tpay.phtml`
     - `component/payment/method/tpay_card.phtml`
     - `component/payment/method/tpay_card_form.phtml`
     - `component/payment/method/tpay_generic.phtml`
     - `component/payment/method/tpay-csp-js.phtml`
     - `component/payment/validator/validate-tpay-card-data.phtml`
     - `button.phtml`
   - Before:
     ```php
     <?= $group['name'] ?>
     ```
   - After:
     ```php
     <?= $escaper->escapeHtml((string) ($group['name'] ?? '')) ?>
     ```
   - What to do: compare each override in `app/design/frontend/<Vendor>/<theme>/Tpay_HyvaCheckout/templates/` with the new file in the module and apply the same escaping. An override made from 1.2.0 keeps printing unescaped values until you update it. The CSS class names used by the templates did not change.

9. **`TpayCards::getPublicKey()` returns only valid Base64.**
   - What changed: `Tpay\Magento\Hyva\ViewModel\TpayCards::getPublicKey()` removes whitespace from the RSA key configured in the base module and returns an empty string when the result is not valid Base64.
   - Who is affected: shops where the card RSA key in the base module configuration is not a Base64 string.
   - What to do: if the `data-rsa` attribute of the card form is empty after the upgrade, correct the RSA key in the configuration of the base module.

10. **`Tpay` component without channel data.**
    - What changed: when reading the Tpay configuration throws an exception in the constructor of `Tpay\Magento\Hyva\Payment\Method\Tpay`, the component now sets its configuration to an empty array.
    - What to do: nothing, unless you extended this class and relied on the property being unset.

11. **The selected card or channel method stays on the quote (Hyvä Checkout `1.3.12` and newer).**
    - What changed: the new frontend plugin `tpay-keep-payment-method-code` (`Tpay\Magento\Hyva\Plugin\KeepTpayPaymentMethodCode`) wraps `Hyva\Checkout\Magewire\Checkout\Payment\MethodList::updatedMethod()`. Since Hyvä Checkout `1.3.12` that method saves the method with `PaymentMethodManagementInterface::set()`, where the base module turns `Tpay_Magento2_Cards` and `generic-<number>` into `Tpay_Magento2`. For these two kinds of codes the plugin does not call the original method. It checks that the code is one of the methods available for the quote (`PaymentMethodManagementInterface::getList()`), saves it with `PaymentMethodManagementInterface::set()`, puts the selected code back on the quote payment, saves the quote and emits the Magewire event `payment_method_selected`. When the method is not available or Magento rejects it, the customer sees "Something went wrong while saving your payment preferences." and the previous method stays selected. Every other code, `Tpay_Magento2` included, goes to Hyvä unchanged.
    - Who is affected: modules with their own plugin on `MethodList::updatedMethod()` or a preference that changes this method, and custom code that listens to `payment_method_selected`.
    - What to do: for `Tpay_Magento2_Cards` and `generic-<number>`, plugins that come after this one in the plugin order and the original method (also one overridden in a preference) are not called. If your code must run for these methods, give your plugin a `sortOrder` that runs it before `tpay-keep-payment-method-code` (which sets no `sortOrder`), or move the logic to the `payment_method_selected` event. Do not disable this plugin: without it, customers on Hyvä Checkout `1.3.12` or newer cannot choose the card or a channel.

12. **The place order service remembers the method selected in the checkout.**
    - What changed: when the order is placed, the payment is imported again and the base module turns the card and channel methods into `Tpay_Magento2`, so during `sales_model_service_quote_submit_before` neither the quote nor the order payment tells the card method from a transfer. `Tpay\Magento\Hyva\Magewire\Payment\PlaceOrderServiceProvider::placeOrder()` now stores the method of the quote payment in the new shared object `Tpay\Magento\Hyva\Model\SelectedPaymentMethod` (in memory only, for the current request), calls the parent method and then removes the entry. `CardDataToOrderPayment` takes the method from `SelectedPaymentMethod` and falls back to the order payment method only when nothing is stored. The constructor of `PlaceOrderServiceProvider` takes two more arguments: `Tpay\Magento\Hyva\Model\SelectedPaymentMethod $selectedPaymentMethod` and the optional `?Hyva\Checkout\Model\Magewire\Payment\AbstractOrderData $orderData = null`, which is passed to the parent constructor. The constructor of `CardDataToOrderPayment` also takes `SelectedPaymentMethod` as its last argument.
    - Who is affected: classes that extend `PlaceOrderServiceProvider` or `CardDataToOrderPayment` and define their own constructor or `placeOrder()`, and custom code that tells a card payment from a transfer by the order payment method while the order is being placed.
    - Before:
      ```php
      public function __construct(
          CartManagementInterface $cartManagement,
          TpayPayment $tpay,
      ) {
          parent::__construct($cartManagement, $tpay);
      }
      ```
    - After:
      ```php
      public function __construct(
          CartManagementInterface $cartManagement,
          TpayPayment $tpay,
          SelectedPaymentMethod $selectedPaymentMethod,
          ?AbstractOrderData $orderData = null,
      ) {
          parent::__construct($cartManagement, $tpay, $selectedPaymentMethod, $orderData);
      }
      ```
    - What to do: add the arguments and pass them to the parent. If you override `placeOrder()`, call `parent::placeOrder()`. To learn the method selected in the checkout during order placement, read `SelectedPaymentMethod::get($quote->getId())` instead of the order payment method. Then run `bin/magento setup:di:compile`.

After the code changes, run `bin/magento setup:di:compile` and `bin/magento cache:flush`.

### Verify the upgrade

- [ ] `bin/magento module:status Tpay_HyvaCheckout` reports the module as enabled.
- [ ] `bin/magento setup:di:compile` ends without errors.
- [ ] The Hyvä checkout shows the Tpay methods, and the bank group names and logos look the same as before.
- [ ] A test payment with a bank transfer group redirects to Tpay and the order changes status after the notification arrives.
- [ ] A test BLIK payment with a code works.
- [ ] A test payment with a new card works: after you type a complete card, the checkout lets you place the order and you are redirected to complete the payment.
- [ ] With an incomplete card the order cannot be placed and the message "No card data" appears.
- [ ] As a logged-in customer with card saving enabled, pay with "Save my card" ticked, then start a second order and check that the card is offered as "Pay with saved card" with `****` and the last four digits, and that the payment with it works.
- [ ] Type a new card, switch to another Tpay method and place the order: the payment follows the selected method, not the card.
- [ ] Select the card method and, if Tpay channels are shown as separate methods, one of the channels: the selection stays on the chosen method and does not jump back to the main Tpay method. Check this especially with Hyvä Checkout `1.3.12` or newer.
- [ ] In the database, `additional_information` of the quote payment (`quote_payment`) and of the order payment (`sales_order_payment`) for the test card order does not contain `card_data`.
- [ ] A refund from the admin panel works as before (it is handled by the base module).

### Rollback

1. Turn maintenance mode on: `bin/magento maintenance:enable`.
2. Restore `composer.json` and `composer.lock` from the backup and run `composer install`. Alternatively run `composer require tpay-com/module-hyva-checkout:1.2.0 tpay/magento2:<previous version> --with-all-dependencies`, where `<previous version>` is the base module version you noted before the upgrade, and restore the previous constraints (for example `tpaycom/magento2basic`, if you removed it).
3. Restore your previous theme overrides and custom code, if you changed them.
4. Run `bin/magento setup:upgrade`, `bin/magento setup:di:compile`, `bin/magento setup:static-content:deploy` (production mode) and `bin/magento cache:flush`.
5. Turn maintenance mode off: `bin/magento maintenance:disable`.

This add-on does not change the database, so you do not need to restore the database because of it. Check the upgrade guide of the base module for its own rollback notes. Customers who were typing a card during the rollback must type it again.

### Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| `composer update` keeps the add-on on `1.x`, or Composer cannot resolve the requirements when installing `2.0.0` | `composer.json` still has a `1.x` constraint for the add-on, a `2.x` constraint for `tpay/magento2`, or a constraint for `tpaycom/magento2basic`. New major versions are not installed automatically. | Change the constraints as shown in step 2 for shop owners (`tpay-com/module-hyva-checkout:^2.0`, `tpay/magento2:^3.0`, remove `tpaycom/magento2basic`). |
| `bin/magento setup:di:compile` fails with a message about `Tpay\Magento2\Service\CardDataStore` | The base module is older than `3.0.0`. | Update the base module, then compile again. |
| `setup:di:compile` or the checkout fails with a constructor argument error in a class that extends `Tpay`, `TpayCard` or `TpayGeneric` | Your class has its own constructor without `CardDataSession`. | Add the argument as shown in step 6 for developers and compile again. |
| A new card is filled in correctly, but the order cannot be placed | The theme overrides `validate-tpay-card-data.phtml` and still reads `component.get('token')`, which no longer exists. | Change it to `component.get('hasToken')` or remove the override. |
| A new card is filled in, but "No card data" is shown when placing the order | The theme overrides `tpay-csp-js.phtml` with a script that does not send the card data, or the value sent is not a Base64 string of at most 2048 characters. | Recreate the override from the new template. |
| The card form does not encrypt anything and `data-rsa` is empty | The RSA key configured in the base module is not valid Base64, so `getPublicKey()` returns an empty string. | Correct the RSA key in the base module configuration and flush the cache. |
| A card is saved with vendor `undefined` or without the last four digits | Custom script passes a `type` that is not `tpay-<vendor>-icon` or a `suffix` that is not four digits. | Pass the values in the required format (step 5 for developers). |
| A customer who typed the card before the upgrade, or on another device, is asked for the card again | Card data is kept only in the checkout session in which it was typed, and is not restored from the quote. | This is expected. The customer types the card again. |
| HTML that you put into a translation or into a bank group name is shown as text | Templates now escape these values. | Move the markup to the template itself. |
| The customer cannot choose the card method or a Tpay channel: the selection jumps back to the main Tpay method (Hyvä Checkout `1.3.12` or newer) | The plugin `tpay-keep-payment-method-code` does not run: the generated code is out of date, or a custom module disables it or replaces `MethodList::updatedMethod()` before it. | Run `bin/magento setup:di:compile` and `bin/magento cache:flush`, and check that `bin/magento dev:di:info "Hyva\Checkout\Magewire\Checkout\Payment\MethodList"` lists the plugin (step 11 for developers). |
| "Something went wrong while saving your payment preferences." appears when the customer selects the card or a Tpay channel | The method is not available for this cart, or Magento rejected it. | Check in the base module configuration that the method or channel is enabled and offered for this cart. |

## Polski

### Podsumowanie

- **Zmiana łamiąca zgodność:** `2.0.0` to nowe wydanie major. Ograniczenie Composera takie jak `^1.2` czy `~1.2` go nie zainstaluje; trzeba je zmienić samodzielnie.
- **Zmiana łamiąca zgodność:** dodatek wymaga teraz modułu bazowego Tpay (`Tpay_Magento2`) w wersji `3.0.0` lub nowszej (pakiet `tpay/magento2`, ograniczenie `^3.0`). Korzysta z klasy `Tpay\Magento2\Service\CardDataStore`, której starsze wersje modułu bazowego nie mają.
- **Zmiana łamiąca zgodność dla własnych modyfikacji:** zaszyfrowane dane karty wpisane w formularzu nie są już zapisywane w koszyku (`card_data` w dodatkowych informacjach płatności) ani odsyłane do przeglądarki. Są trzymane wyłącznie w sesji checkoutu po stronie serwera (`Tpay\Magento\Hyva\Model\CardDataSession`) i przekazywane modułowi bazowemu w chwili składania zamówienia.
- **Zmiana łamiąca zgodność dla własnych modyfikacji:** publiczną właściwość Magewire `token` klasy `Tpay\Magento\Hyva\Payment\Method\TpayCard` zastąpiła flaga `hasToken`. Konstruktory klas `Tpay`, `TpayCard` i `TpayGeneric` mają o jeden argument więcej.
- **Zmiana łamiąca zgodność dla nadpisań w motywie:** szablony `.phtml` escapują teraz każdą wypisywaną wartość, a skrypt formularza karty ma nowy krok `syncToken()`. Kopie tych szablonów w motywie trzeba zaktualizować.
- Wartości `short_code` i `card_vendor` zapisywane przy nowej karcie są sprawdzane po stronie serwera. Wartości, które nie przejdą walidacji, są czyszczone.
- W Hyvä Checkout `1.3.12` i nowszym klienci znów mogą wybrać metodę kartową (`Tpay_Magento2_Cards`) i kanały Tpay pokazywane jako osobne metody (`generic-<ID kanału>`). Od tej wersji Hyvä wybór takiej metody zapisywał ją jako główną metodę Tpay `Tpay_Magento2`. Dodatek ma teraz plugin na `Hyva\Checkout\Magewire\Checkout\Payment\MethodList`, który zachowuje wybraną metodę.
- Dodatek nie wprowadza nowych pól konfiguracji ani zmian w schemacie bazy danych. Wymaganie co do PHP pozostaje bez zmian, a zależność Hyvä Checkout zawężono do `~1.3.0` (`1.3.x` / Magewire V1).

### Wymagania

| Składnik | 1.2.0 | 2.0.0 |
| --- | --- | --- |
| PHP | `^8.1` | `^8.1` (bez zmian) |
| `hyva-themes/magento2-hyva-checkout` | `^1.3.0` | `~1.3.0` (`1.3.x` / Magewire V1) |
| `hyva-themes/magento2-theme-module` | `^1.3.11` | `^1.3.11` (bez zmian) |
| `hyva-themes/magento2-compat-module-fallback` | `^1.1.0` | `^1.1.0` (bez zmian) |
| Moduł bazowy Tpay (`Tpay_Magento2`) | `tpaycom/magento2basic` `^2.8.0` | `tpay/magento2` `^3.0` (`tpay/magento2` zastępuje `tpaycom/magento2basic`) |

Moduł bazowy w wersji `3.0.0` to również nowe wydanie major z własnymi zmianami zależności (między innymi `tpay-com/tpay-openapi-php` `3.0.0` i `tpay-com/tpay-php` `3.0.0`). Zanim zaczniesz, przeczytaj instrukcję aktualizacji modułu bazowego, bo oba moduły aktualizują się w jednym przebiegu Composera.

Pakiet nadal jest w konflikcie z `snowdog/module-hyva-checkout-tpay`.

### Zanim zaczniesz

1. Zrób kopię zapasową bazy danych i plików projektu (co najmniej `composer.json`, `composer.lock` i `app/etc/config.php`).
2. Najpierw przeprowadź aktualizację na kopii testowej sklepu.
3. Zapisz obecne wersje, żeby móc do nich wrócić: uruchom `composer show | grep -i tpay`.
4. Sprawdź ograniczenia pakietów Tpay w `composer.json` projektu. `composer update` sam nie przejdzie na nową wersję major: ograniczenie takie jak `tpay-com/module-hyva-checkout: ^1.2` zostaje na `1.x`, a `tpay/magento2: ^2.9` (albo `tpaycom/magento2basic: ^2.8`) na `2.x`. Te ograniczenia zmienisz w krokach aktualizacji poniżej.
5. Sprawdź, czy motyw nadpisuje któryś szablon dodatku: poszukaj katalogu `app/design/frontend/<Vendor>/<motyw>/Tpay_HyvaCheckout/`. Jeśli istnieje, programista musi przejść sekcję „Kroki dla programistów i integratorów”, zanim aktualizacja trafi na produkcję.
6. Sprawdź, czy któryś z własnych modułów rozszerza lub podmienia klasy `Tpay\Magento\Hyva\Payment\Method\Tpay`, `TpayCard`, `TpayGeneric` albo `Tpay\Magento\Hyva\Magewire\Payment\PlaceOrderServiceProvider`, ma plugin lub preference dla `Hyva\Checkout\Magewire\Checkout\Payment\MethodList`, albo odczytuje `card_data` z płatności koszyka. Jeśli tak, programista musi najpierw dostosować ten kod.
7. Zaplanuj aktualizację poza godzinami szczytu. Klienci, którzy przed aktualizacją wpisali nową kartę w checkoucie i nie złożyli jeszcze zamówienia, będą musieli wpisać ją ponownie.

Dodatek nie wymaga żadnych nowych danych dostępowych. Ustawienia Tpay pozostają w konfiguracji modułu bazowego.

### Kroki dla właścicieli sklepów i administratorów

1. Włącz tryb konserwacji:
   ```bash
   bin/magento maintenance:enable
   ```
2. Zmień ograniczenia i zaktualizuj dodatek razem z zależnościami. Oba pakiety przechodzą na nową wersję major, więc samo `composer update` nie wystarczy:
   ```bash
   composer require tpay-com/module-hyva-checkout:^2.0 tpay/magento2:^3.0 --with-all-dependencies
   ```
   Jeśli `composer.json` wymaga `tpaycom/magento2basic`, najpierw usuń ten wpis poleceniem `composer remove tpaycom/magento2basic --no-update`. `tpay/magento2` zastępuje ten pakiet, a ograniczenie takie jak `^2.8` na nim blokuje moduł bazowy `3.0.0`.
3. Upewnij się, że `composer show | grep -i tpay` pokazuje `tpay-com/module-hyva-checkout` `2.0.0` i moduł bazowy `tpay/magento2` w wersji `3.0.0` lub nowszej:
   ```bash
   composer show | grep -i tpay
   ```
4. Uruchom aktualizację Magento:
   ```bash
   bin/magento setup:upgrade
   ```
5. Wygeneruj ponownie kod wstrzykiwania zależności (to konieczne, bo zmieniły się konstruktory klas):
   ```bash
   bin/magento setup:di:compile
   ```
6. W trybie produkcyjnym wdróż treści statyczne:
   ```bash
   bin/magento setup:static-content:deploy
   ```
7. Wyczyść cache:
   ```bash
   bin/magento cache:flush
   ```
8. Wyłącz tryb konserwacji:
   ```bash
   bin/magento maintenance:disable
   ```
9. Przejdź listę kontrolną z sekcji „Sprawdzenie aktualizacji”.

Ten dodatek nie wymaga żadnej konfiguracji po aktualizacji. Jeśli instrukcja aktualizacji modułu bazowego wymienia kroki konfiguracyjne, wykonaj je teraz.

### Kroki dla programistów i integratorów

1. **Moduł bazowy musi udostępniać `CardDataStore`.**
   - Co się zmieniło: nowy obserwator `Tpay\Magento\Hyva\Observer\CardDataToOrderPayment` dostaje przez wstrzyknięcie `Tpay\Magento2\Service\CardDataStore` i wywołuje jego metody `put()` oraz `take()`.
   - Kogo dotyczy: każdej instalacji.
   - Co zrobić: zainstaluj moduł bazowy w wersji `3.0.0` lub nowszej (`tpay/magento2:^3.0`). Ze starszym modułem bazowym `bin/magento setup:di:compile` kończy się błędem, bo klasa nie istnieje.

2. **Kryptogram karty nie jest już zapisywany w koszyku.**
   - Co się zmieniło: `TpayCard::preserveToken()` zapisuje zaszyfrowane dane karty w sesji checkoutu przez `CardDataSession::store()`. `TpayCard::updated()` usuwa `card_data` z płatności koszyka. W chwili składania zamówienia (zdarzenie `sales_model_service_quote_submit_before`) `CardDataToOrderPayment` przekazuje wartość do `CardDataStore::put()` pod numerem zamówienia (increment ID) i ustawia na płatności zamówienia flagę `card_payment`. Płatność zamówienia również nie dostaje `card_data`. Po udanym złożeniu zamówienia (zdarzenie `sales_model_service_quote_submit_success`) `Tpay\Magento\Hyva\Observer\ClearCardDataSession` czyści wpis w sesji.
   - Kogo dotyczy: własnego kodu, który odczytuje `card_data` z płatności koszyka lub zamówienia.
   - Przed:
     ```php
     $cardData = $quote->getPayment()->getAdditionalInformation('card_data');
     ```
   - Po (`$cardDataSession` to wstrzyknięty `Tpay\Magento\Hyva\Model\CardDataSession`; wynik to `null`, gdy w tej sesji nie wpisano nic dla tego koszyka):
     ```php
     $cardData = $this->cardDataSession->get($quote->getId());
     ```
   - Co zrobić: zamień takie odczyty. Nie kopiuj tej wartości z powrotem do koszyka, zamówienia ani publicznej właściwości Magewire. `CardDataSession::store()` przyjmuje wyłącznie niepusty ciąg Base64 o długości najwyżej `CardDataSession::MAX_LENGTH` (`2048`) znaków i niepusty identyfikator koszyka; każda inna wartość czyści zapisany wpis, a metoda zwraca `false`. Wartość jest zwracana tylko dla koszyka, dla którego ją zapisano.

3. **`TpayCard::$token` zastąpiono przez `TpayCard::$hasToken`.**
   - Co się zmieniło: publiczna właściwość tekstowa `token` zniknęła. Publiczna właściwość logiczna `hasToken` mówi przeglądarce tylko tyle, czy w sesji czekają dane karty dla bieżącego koszyka. `TpayCard::mount()` nie odtwarza już danych karty z koszyka.
   - Kogo dotyczy: własnego JavaScriptu, walidatorów i szablonów, które odczytują `token` z komponentu Magewire `checkout.payment.method.Tpay_Magento2_Cards.Cards`.
   - Przed:
     ```js
     let token = component.get('token');
     let saved = component.get('saved');
     if (!token && saved == 'new_card') {
         return false;
     }
     ```
   - Po:
     ```js
     let hasToken = component.get('hasToken');
     let saved = component.get('saved');
     if (!hasToken && saved == 'new_card') {
         return false;
     }
     ```
   - Co zrobić: popraw każde nadpisanie `component/payment/validator/validate-tpay-card-data.phtml` i każdy inny skrypt, który korzystał z `token`.

4. **Skrypt formularza karty inaczej wysyła dane karty.**
   - Co się zmieniło: w `component/payment/method/tpay-csp-js.phtml` szyfrowanie przeniesiono z `recalulate()` do nowej funkcji `syncToken()`. Funkcje obsługi `tpayHyvaCheckoutCardChangeCC`, `tpayHyvaCheckoutCardChangeExp`, `tpayHyvaCheckoutCardChangeCvc` i `tpayHyvaCheckoutCardChangeSave` wywołują `recalulate()`, a potem `syncToken()`. `syncToken()` wywołuje `preserveToken()` raz dla każdego kompletnego i poprawnego zestawu danych karty, a gdy dane przestają być kompletne lub poprawne, wywołuje nową metodę Magewire `TpayCard::clearToken()`. Stan komponentu ma dwa nowe pola: `tokenSent` i `sentFor`.
   - Kogo dotyczy: motywów, które nadpisują `tpay-csp-js.phtml`.
   - Co zrobić: skopiuj nowy szablon z modułu i nanieś na niego swoje zmiany od nowa. Sygnatura `preserveToken(string $token, string $type, string $suffix, bool $save)` się nie zmieniła, ale metoda kończy się teraz wywołaniem `updated($save, 'save')` zamiast `updated($token, 'token')`.

5. **`short_code` i `card_vendor` są walidowane.**
   - Co się zmieniło: `TpayCard::updated()` najpierw porządkuje publiczne właściwości. `suffix` musi mieć dokładnie cztery cyfry, w przeciwnym razie staje się pustym ciągiem. `type` musi mieć postać `tpay-<vendor>-icon`, gdzie `<vendor>` to jedna z wartości `TpayCard::SUPPORTED_VENDORS` (`visa`, `jcb`, `dinersclub`, `maestro`, `amex`, `mastercard`), w przeciwnym razie staje się pustym ciągiem. Gdy klient zapisuje nową kartę, `short_code` jest zapisywany jako `****` i cztery cyfry (albo `false`, gdy `suffix` jest pusty), a `card_vendor` jako nazwa wystawcy (albo `undefined`, gdy `type` nie został przyjęty).
   - Kogo dotyczy: własnego kodu, który wywołuje `preserveToken()` z innymi wartościami albo odczytuje `short_code` / `card_vendor` z płatności koszyka i oczekuje starego formatu (samych czterech cyfr).
   - Przed:
     ```js
     component.preserveToken(token, 'my-custom-class', cn.slice(-4), save);
     ```
   - Po:
     ```js
     component.preserveToken(token, 'tpay-visa-icon', cn.slice(-4), save);
     ```
   - Co zrobić: przekazuj typ w postaci `tpay-<vendor>-icon` i czterocyfrową końcówkę oraz dostosuj kod odczytujący zapisane wartości.

6. **Konstruktory komponentów Magewire mają nowy argument.**
   - Co się zmieniło: `Tpay\Magento\Hyva\Payment\Method\Tpay`, `TpayCard` i `TpayGeneric` przyjmują `Tpay\Magento\Hyva\Model\CardDataSession $cardDataSession` jako ostatni argument konstruktora.
   - Kogo dotyczy: klas, które rozszerzają te komponenty i definiują własny konstruktor.
   - Przed:
     ```php
     public function __construct(
         SessionCheckout $sessionCheckout,
         CartRepositoryInterface $quoteRepository,
         ConfigurationProvider $tpayConfigProvider,
     ) {
         parent::__construct($sessionCheckout, $quoteRepository, $tpayConfigProvider);
     }
     ```
   - Po (przykład dla klasy rozszerzającej `TpayGeneric`):
     ```php
     public function __construct(
         SessionCheckout $sessionCheckout,
         CartRepositoryInterface $quoteRepository,
         ConfigurationProvider $tpayConfigProvider,
         CardDataSession $cardDataSession,
     ) {
         parent::__construct($sessionCheckout, $quoteRepository, $tpayConfigProvider, $cardDataSession);
     }
     ```
   - Co zrobić: dodaj argument, przekaż go do klasy nadrzędnej, a potem uruchom `bin/magento setup:di:compile`.

7. **Zmiana metody płatności czyści dane drugiej metody.**
   - Co się zmieniło: `Tpay::updated()` usuwa z płatności koszyka `card_data`, `card_id`, `card_save`, `card_vendor` i `short_code` (`CardDataToOrderPayment::CARD_KEYS`) oraz czyści `CardDataSession`. `TpayGeneric::updated()` także czyści `CardDataSession`. `TpayCard::updated()` usuwa `group`, `blik_code` i `blik_alias` (`TpayCard::TRANSFER_KEYS`). Gdy w checkoucie wybrano metodę `Tpay_Magento2` albo `generic-<numer>`, `CardDataToOrderPayment` przy składaniu zamówienia usuwa z płatności zamówienia klucze karty i flagę `card_payment` (skąd wiadomo, jaką metodę wybrano, opisuje krok 12).
   - Kogo dotyczy: własnego kodu, który zakładał, że te wartości zostają w koszyku po zmianie metody przez klienta.
   - Co zrobić: odczytuj te wartości tylko wtedy, gdy wybrana jest odpowiadająca im metoda.

8. **Szablony escapują wypisywane wartości.**
   - Co się zmieniło: wartości wypisywane w szablonach z listy poniżej przechodzą przez `$escaper->escapeHtml()`, `$escaper->escapeHtmlAttr()` albo `$escaper->escapeUrl()`. W `tpay.phtml` atrybut `data-preselected-group` jest rzutowany na `int`, a `id`, `name` i `img` grupy banków są escapowane. W `tpay_card.phtml` escapowane są `id`, `vendor` i `cardShortCode` zapisanej karty oraz właściwości `suffix` i `type`. W `tpay_card_form.phtml` escapowany jest atrybut `data-rsa` i wszystkie tłumaczone etykiety.
   - Kogo dotyczy: motywów, które nadpisują którykolwiek z plików:
     - `component/payment/method/tpay.phtml`
     - `component/payment/method/tpay_card.phtml`
     - `component/payment/method/tpay_card_form.phtml`
     - `component/payment/method/tpay_generic.phtml`
     - `component/payment/method/tpay-csp-js.phtml`
     - `component/payment/validator/validate-tpay-card-data.phtml`
     - `button.phtml`
   - Przed:
     ```php
     <?= $group['name'] ?>
     ```
   - Po:
     ```php
     <?= $escaper->escapeHtml((string) ($group['name'] ?? '')) ?>
     ```
   - Co zrobić: porównaj każde nadpisanie w `app/design/frontend/<Vendor>/<motyw>/Tpay_HyvaCheckout/templates/` z nowym plikiem w module i zastosuj takie samo escapowanie. Nadpisanie przygotowane na podstawie 1.2.0 będzie wypisywać wartości bez escapowania, dopóki go nie zaktualizujesz. Nazwy klas CSS używanych w szablonach się nie zmieniły.

9. **`TpayCards::getPublicKey()` zwraca wyłącznie poprawny Base64.**
   - Co się zmieniło: `Tpay\Magento\Hyva\ViewModel\TpayCards::getPublicKey()` usuwa białe znaki z klucza RSA ustawionego w module bazowym i zwraca pusty ciąg, gdy wynik nie jest poprawnym Base64.
   - Kogo dotyczy: sklepów, w których klucz RSA kart w konfiguracji modułu bazowego nie jest ciągiem Base64.
   - Co zrobić: jeśli po aktualizacji atrybut `data-rsa` formularza karty jest pusty, popraw klucz RSA w konfiguracji modułu bazowego.

10. **Komponent `Tpay` bez danych kanałów.**
    - Co się zmieniło: gdy odczyt konfiguracji Tpay w konstruktorze `Tpay\Magento\Hyva\Payment\Method\Tpay` rzuci wyjątek, komponent ustawia teraz swoją konfigurację na pustą tablicę.
    - Co zrobić: nic, chyba że rozszerzasz tę klasę i polegasz na tym, że właściwość pozostawała nieustawiona.

11. **Wybrana metoda kartowa lub kanał zostaje w koszyku (Hyvä Checkout `1.3.12` i nowszy).**
    - Co się zmieniło: nowy plugin frontendowy `tpay-keep-payment-method-code` (`Tpay\Magento\Hyva\Plugin\KeepTpayPaymentMethodCode`) opakowuje `Hyva\Checkout\Magewire\Checkout\Payment\MethodList::updatedMethod()`. Od Hyvä Checkout `1.3.12` ta metoda zapisuje metodę płatności przez `PaymentMethodManagementInterface::set()`, gdzie moduł bazowy zamienia `Tpay_Magento2_Cards` i `generic-<numer>` na `Tpay_Magento2`. Dla tych dwóch rodzajów kodów plugin nie wywołuje oryginalnej metody. Sprawdza, czy kod jest na liście metod dostępnych dla koszyka (`PaymentMethodManagementInterface::getList()`), zapisuje go przez `PaymentMethodManagementInterface::set()`, przywraca wybrany kod na płatności koszyka, zapisuje koszyk i emituje zdarzenie Magewire `payment_method_selected`. Gdy metoda jest niedostępna albo Magento ją odrzuci, klient widzi komunikat „Something went wrong while saving your payment preferences.”, a wybrana zostaje poprzednia metoda. Każdy inny kod, także `Tpay_Magento2`, trafia do Hyvä bez zmian.
    - Kogo dotyczy: modułów z własnym pluginem na `MethodList::updatedMethod()` albo z preference, który zmienia tę metodę, oraz własnego kodu nasłuchującego `payment_method_selected`.
    - Co zrobić: dla `Tpay_Magento2_Cards` i `generic-<numer>` pluginy występujące w kolejności po tym pluginie oraz oryginalna metoda (także nadpisana w preference) nie są wywoływane. Jeśli Twój kod musi działać także dla tych metod, nadaj swojemu pluginowi `sortOrder`, dzięki któremu uruchomi się przed `tpay-keep-payment-method-code` (ten plugin nie ustawia `sortOrder`), albo przenieś logikę do zdarzenia `payment_method_selected`. Nie wyłączaj tego pluginu: bez niego klienci w Hyvä Checkout `1.3.12` lub nowszym nie mogą wybrać karty ani kanału.

12. **Usługa składania zamówienia zapamiętuje metodę wybraną w checkoucie.**
    - Co się zmieniło: przy składaniu zamówienia płatność jest importowana ponownie, a moduł bazowy zamienia metodę kartową i metody kanałów na `Tpay_Magento2`, więc w trakcie `sales_model_service_quote_submit_before` ani koszyk, ani płatność zamówienia nie odróżniają metody kartowej od przelewu. `Tpay\Magento\Hyva\Magewire\Payment\PlaceOrderServiceProvider::placeOrder()` zapisuje teraz metodę płatności koszyka w nowym współdzielonym obiekcie `Tpay\Magento\Hyva\Model\SelectedPaymentMethod` (tylko w pamięci, na czas bieżącego żądania), wywołuje metodę klasy nadrzędnej, a potem usuwa wpis. `CardDataToOrderPayment` bierze metodę z `SelectedPaymentMethod`, a metodę płatności zamówienia tylko wtedy, gdy nic tam nie zapisano. Konstruktor `PlaceOrderServiceProvider` przyjmuje dwa nowe argumenty: `Tpay\Magento\Hyva\Model\SelectedPaymentMethod $selectedPaymentMethod` i opcjonalny `?Hyva\Checkout\Model\Magewire\Payment\AbstractOrderData $orderData = null`, przekazywany do konstruktora klasy nadrzędnej. Konstruktor `CardDataToOrderPayment` również przyjmuje `SelectedPaymentMethod` jako ostatni argument.
    - Kogo dotyczy: klas, które rozszerzają `PlaceOrderServiceProvider` albo `CardDataToOrderPayment` i definiują własny konstruktor lub `placeOrder()`, oraz własnego kodu, który w trakcie składania zamówienia odróżnia płatność kartą od przelewu po metodzie płatności zamówienia.
    - Przed:
      ```php
      public function __construct(
          CartManagementInterface $cartManagement,
          TpayPayment $tpay,
      ) {
          parent::__construct($cartManagement, $tpay);
      }
      ```
    - Po:
      ```php
      public function __construct(
          CartManagementInterface $cartManagement,
          TpayPayment $tpay,
          SelectedPaymentMethod $selectedPaymentMethod,
          ?AbstractOrderData $orderData = null,
      ) {
          parent::__construct($cartManagement, $tpay, $selectedPaymentMethod, $orderData);
      }
      ```
    - Co zrobić: dodaj argumenty i przekaż je do klasy nadrzędnej. Jeśli nadpisujesz `placeOrder()`, wywołaj `parent::placeOrder()`. Żeby w trakcie składania zamówienia poznać metodę wybraną w checkoucie, odczytaj `SelectedPaymentMethod::get($quote->getId())` zamiast metody płatności zamówienia. Potem uruchom `bin/magento setup:di:compile`.

Po zmianach w kodzie uruchom `bin/magento setup:di:compile` i `bin/magento cache:flush`.

### Sprawdzenie aktualizacji

- [ ] `bin/magento module:status Tpay_HyvaCheckout` pokazuje moduł jako włączony.
- [ ] `bin/magento setup:di:compile` kończy się bez błędów.
- [ ] Checkout Hyvä pokazuje metody Tpay, a nazwy i logotypy grup banków wyglądają tak jak wcześniej.
- [ ] Testowa płatność przelewem przez wybraną grupę banków przekierowuje do Tpay, a zamówienie zmienia status po otrzymaniu powiadomienia.
- [ ] Testowa płatność BLIK kodem działa.
- [ ] Testowa płatność nową kartą działa: po wpisaniu kompletnych danych karty checkout pozwala złożyć zamówienie i następuje przekierowanie do dokończenia płatności.
- [ ] Przy niekompletnych danych karty zamówienia nie da się złożyć i pojawia się komunikat „No card data”.
- [ ] Jako zalogowany klient, przy włączonym zapisywaniu kart, zapłać z zaznaczonym „Save my card”, a potem rozpocznij drugie zamówienie i sprawdź, czy karta jest proponowana jako „Pay with saved card” z `****` i czterema ostatnimi cyframi oraz czy płatność nią działa.
- [ ] Wpisz nową kartę, przełącz się na inną metodę Tpay i złóż zamówienie: płatność idzie wybraną metodą, a nie kartą.
- [ ] Wybierz metodę kartową, a jeśli kanały Tpay są pokazywane jako osobne metody, także jeden z kanałów: wybór zostaje na wskazanej metodzie i nie wraca do głównej metody Tpay. Sprawdź to zwłaszcza w Hyvä Checkout `1.3.12` lub nowszym.
- [ ] W bazie danych pole `additional_information` płatności koszyka (`quote_payment`) i płatności zamówienia (`sales_order_payment`) dla testowego zamówienia kartą nie zawiera `card_data`.
- [ ] Zwrot z panelu administracyjnego działa jak dotąd (obsługuje go moduł bazowy).

### Wycofanie zmian

1. Włącz tryb konserwacji: `bin/magento maintenance:enable`.
2. Przywróć `composer.json` i `composer.lock` z kopii zapasowej i uruchom `composer install`. Możesz też uruchomić `composer require tpay-com/module-hyva-checkout:1.2.0 tpay/magento2:<poprzednia wersja> --with-all-dependencies`, gdzie `<poprzednia wersja>` to wersja modułu bazowego zapisana przed aktualizacją, i przywrócić poprzednie ograniczenia (na przykład `tpaycom/magento2basic`, jeśli go usunięto).
3. Przywróć poprzednie nadpisania w motywie i własny kod, jeśli były zmieniane.
4. Uruchom `bin/magento setup:upgrade`, `bin/magento setup:di:compile`, `bin/magento setup:static-content:deploy` (tryb produkcyjny) i `bin/magento cache:flush`.
5. Wyłącz tryb konserwacji: `bin/magento maintenance:disable`.

Dodatek nie zmienia bazy danych, więc z jego powodu nie trzeba jej przywracać. Uwagi dotyczące wycofania modułu bazowego znajdziesz w jego instrukcji aktualizacji. Klienci, którzy w trakcie wycofywania wpisywali kartę, muszą wpisać ją ponownie.

### Rozwiązywanie problemów

| Objaw | Przyczyna | Rozwiązanie |
| --- | --- | --- |
| `composer update` zostawia dodatek na `1.x` albo Composer nie może rozwiązać zależności przy instalacji `2.0.0` | `composer.json` nadal ma ograniczenie `1.x` dla dodatku, `2.x` dla `tpay/magento2` albo ograniczenie dla `tpaycom/magento2basic`. Nowe wersje major nie instalują się automatycznie. | Zmień ograniczenia tak jak w kroku 2 dla właścicieli sklepów (`tpay-com/module-hyva-checkout:^2.0`, `tpay/magento2:^3.0`, usuń `tpaycom/magento2basic`). |
| `bin/magento setup:di:compile` kończy się błędem dotyczącym `Tpay\Magento2\Service\CardDataStore` | Moduł bazowy jest starszy niż `3.0.0`. | Zaktualizuj moduł bazowy i skompiluj ponownie. |
| `setup:di:compile` albo checkout zgłasza błąd argumentów konstruktora w klasie rozszerzającej `Tpay`, `TpayCard` lub `TpayGeneric` | Twoja klasa ma własny konstruktor bez `CardDataSession`. | Dodaj argument tak jak w kroku 6 dla programistów i skompiluj ponownie. |
| Nowa karta jest wpisana poprawnie, ale nie da się złożyć zamówienia | Motyw nadpisuje `validate-tpay-card-data.phtml` i nadal odczytuje `component.get('token')`, którego już nie ma. | Zmień na `component.get('hasToken')` albo usuń nadpisanie. |
| Nowa karta jest wpisana, ale przy składaniu zamówienia pojawia się „No card data” | Motyw nadpisuje `tpay-csp-js.phtml` skryptem, który nie wysyła danych karty, albo wysyłana wartość nie jest ciągiem Base64 o długości do 2048 znaków. | Odtwórz nadpisanie na podstawie nowego szablonu. |
| Formularz karty niczego nie szyfruje, a `data-rsa` jest puste | Klucz RSA ustawiony w module bazowym nie jest poprawnym Base64, więc `getPublicKey()` zwraca pusty ciąg. | Popraw klucz RSA w konfiguracji modułu bazowego i wyczyść cache. |
| Karta zapisuje się z wystawcą `undefined` albo bez czterech ostatnich cyfr | Własny skrypt przekazuje `type` w innej postaci niż `tpay-<vendor>-icon` albo `suffix`, który nie ma czterech cyfr. | Przekazuj wartości w wymaganym formacie (krok 5 dla programistów). |
| Klient, który wpisał kartę przed aktualizacją albo na innym urządzeniu, jest ponownie proszony o dane karty | Dane karty są trzymane tylko w tej sesji checkoutu, w której je wpisano, i nie są odtwarzane z koszyka. | To oczekiwane zachowanie. Klient wpisuje kartę ponownie. |
| HTML umieszczony w tłumaczeniu albo w nazwie grupy banków wyświetla się jako tekst | Szablony escapują teraz te wartości. | Przenieś znaczniki do samego szablonu. |
| Klient nie może wybrać metody kartowej ani kanału Tpay: wybór wraca do głównej metody Tpay (Hyvä Checkout `1.3.12` lub nowszy) | Plugin `tpay-keep-payment-method-code` nie działa: wygenerowany kod jest nieaktualny albo własny moduł go wyłącza lub podmienia `MethodList::updatedMethod()` przed nim. | Uruchom `bin/magento setup:di:compile` i `bin/magento cache:flush` oraz sprawdź, czy `bin/magento dev:di:info "Hyva\Checkout\Magewire\Checkout\Payment\MethodList"` pokazuje ten plugin (krok 11 dla programistów). |
| Przy wyborze karty albo kanału Tpay pojawia się „Something went wrong while saving your payment preferences.” | Metoda nie jest dostępna dla tego koszyka albo Magento ją odrzuciło. | Sprawdź w konfiguracji modułu bazowego, czy metoda lub kanał są włączone i oferowane dla tego koszyka. |
