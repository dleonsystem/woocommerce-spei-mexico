=== Lion Systems Bank Transfers for SPEI ===
Contributors: dleon55
Tags: spei, clabe, transferencia bancaria, bank transfer, comprobante de pago
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept SPEI transfers to your Mexican CLABE with no gateway fees. Customers report the tracking key; the Pro add-on confirms SPEI with Banxico's CEP.

== Description ==

WooCommerce ships with "Direct bank transfer", but it is designed around IBAN and SWIFT. In Mexico people pay by **SPEI to an 18-digit CLABE**. This plugin adds a payment method built for that flow.

**What you need:** a store in Mexican pesos (MXN), your 18-digit CLABE and the account holder's name. Setup takes about 2 minutes (see Installation).

**For your customers**

* Clear payment details on the order received page and in the order email: bank, beneficiary, CLABE, exact amount and payment concept.
* A "Copy" button next to each value, so customers paste it into their banking app without typos.
* Payment concept and numeric reference based on the order number, so you can match every deposit.
* An "I already paid" form where the customer enters the SPEI tracking key (clave de rastreo).

**For your store**

* Validates your CLABE check digit when you save it, so you never publish a mistyped account.
* Orders stay "On hold" and stock is reserved.
* Unpaid orders are cancelled automatically after the hours you choose (48 by default), releasing stock.
* If the customer already reported a payment, the order is not cancelled and you get an email. If you do not confirm it within the hours you choose (72 by default; 0 = never), the order is cancelled and stock is released.
* An order screen box with everything you need to verify the transfer in Banxico's CEP (Comprobante Electrónico de Pago).
* Compatible with the Cart and Checkout blocks and with High-Performance Order Storage (HPOS).
* No gateway account, no per-transaction fees, and no data sent to third parties.

The method is only offered at checkout when the store currency is Mexican pesos (MXN).

**Lion Systems SPEI Pro: match deposits with your orders (optional paid add-on)**

Everything above is free and stays free. The separate Pro add-on marks the paid orders for you, from the first payment, in three ways:

* Bank statement: upload the movements file (CSV) you download from your online banking. An order on hold is marked as paid when a deposit has its exact amount and its order number in the description, or its unique-cents amount. Doubtful deposits are left for you to review.
* Banxico's CEP, one payment: upload the CEP receipt (XML) of the transfer.
* Banxico's CEP, many payments: it builds the file with up to 500 reported payments for Banxico's batch lookup, and you upload the ZIP that Banxico returns.

With CEP receipts, an order is only marked as paid when the receipt matches the tracking key, date, CLABE, amount and order number. The rest stay on hold with a note. It never logs into your bank or into Banxico for you.

The Pro add-on is sold separately ($690 MXN + VAT per store per year) at [lionsystems.com.mx](https://www.lionsystems.com.mx/plugins/spei-woocommerce?utm_source=wporg&utm_medium=readme&utm_campaign=spei-pro). This free plugin never limits features or shows ads to push it.

Built by [Lion Systems](https://www.lionsystems.com.mx/), Mexico. This is an independent plugin: it is not affiliated with, endorsed or sponsored by Banco de México (SPEI, CEP) or by WooCommerce / Automattic.

== Installation ==

1. Install and activate the plugin.
2. Check that your store currency is Mexican peso (MXN) in WooCommerce → Settings → General. SPEI is only offered in MXN.
3. Go to WooCommerce → Settings → Payments → SPEI transfer → Manage.
4. Enter the beneficiary and your CLABE. The bank is detected from the CLABE, and the check digit is validated when you save.
5. Tick "Enable", choose how many hours customers have to pay (48 by default) and save.
6. Place a test order from a private browser window: you should see SPEI at checkout and your CLABE on the order received page.

== Frequently Asked Questions ==

= I enabled SPEI but my customers do not see it at checkout. Why? =

SPEI is only shown when three things are true: the store currency is Mexican peso (MXN), the CLABE is saved and valid, and the beneficiary name is filled in. Check them in WooCommerce → Settings → General (currency) and WooCommerce → Settings → Payments → SPEI transfer, save, and place a test order from a private browser window.

= Does it confirm payments automatically? =

The free plugin does not connect to your bank: the customer reports the tracking key and you verify the transfer in Banxico's CEP with one click from the order, then change the order to "Processing".

The optional Pro add-on marks the paid orders for you: you upload your bank's movements file (CSV) or Banxico's CEP receipts (one XML, or the ZIP of a batch of up to 500 payments), and every order whose deposit or receipt matches is marked as paid. With CEP receipts it checks the tracking key, date, CLABE, amount and order number. It never logs into your bank or into Banxico for you.

= Can it reconcile deposits with my bank statement? =

Not in this free plugin: it gives you what you need to recognise each deposit (the order number as payment concept and the optional unique cents). The optional Lion Systems SPEI Pro add-on reads the movements file (CSV) from your online banking and marks as paid the orders on hold whose deposit has the exact amount and the order number, or the unique-cents amount. It does not connect to your bank.

= Can I verify many payments at once? =

Not in this free plugin: here you verify each transfer in the CEP from its order. The optional Lion Systems SPEI Pro add-on verifies up to 500 reported payments per file with Banxico's batch CEP lookup and marks the matching orders as paid.

= Can you set it up for me? =

Yes, if you prefer not to do it yourself. Lion Systems offers an optional paid setup service, "SPEI ready in 48 hours": installation, your CLABE configuration, an end-to-end test with a real transfer, a recorded training video for whoever handles payments, and the first year of the Pro add-on. It costs $2,900 MXN + VAT, one-time. Details at [lionsystems.com.mx](https://www.lionsystems.com.mx/plugins/spei-woocommerce?utm_source=wporg&utm_medium=readme&utm_campaign=spei-listo-48h). The plugin works the same without it.

= Can I use my card or account number instead of the CLABE? =

No. The plugin asks for your 18-digit interbank CLABE and checks its control digit when you save it, so you never publish a mistyped account. You can find your CLABE in your bank statement or banking app. If you leave the bank name empty, the plugin takes it from the first digits of the CLABE.

= The customer sent me a screenshot of the receipt. Is that enough? =

A screenshot can be edited. The safe way is to verify the transfer in Banxico's CEP (Comprobante Electrónico de Pago). The customer types the tracking key in the "I already paid" form, and the order screen shows a box with everything the CEP asks for. If Banxico issues the receipt with your CLABE and the right amount, the money has arrived.

= How do I know which deposit belongs to which order? =

Each order has its own payment concept ("Order" plus the order number) and the exact amount. If the order number has up to 7 digits, it is also used as the numeric reference. Customers copy them with one click, so in your bank statement you look for the concept or the reference. When the customer reports the payment, the tracking key is saved in the order.

= Can I change the 48 hours? What if the customer pays on a weekend? =

Yes. In the settings you choose from 0 to 720 hours; with 0, orders are never cancelled automatically. Meanwhile the order stays "On hold" and stock is reserved. If the customer reports the tracking key before the deadline, the order is not cancelled at that deadline and you get an email; you then have the "Hours to confirm a reported payment" (72 by default, 0 = never cancel) to verify it and mark it as paid. Dates and deadlines use central Mexico time, the time SPEI runs on. A sale paid on a weekend is not lost, even if you check it on Monday.

= My customers forget to type the payment concept. How do I know which deposit is which? =

Turn on "Unique cents" in the SPEI transfer settings. Each order on hold gets a discount of 1 to 99 cents, so its amount is unique (for example $1,249.63 instead of $1,250.00) and the deposit in your bank statement points to a single order. The customer pays a few cents less, never more.

= What happens if a customer pays after the order was cancelled? =

The order stays cancelled and the stock is released. You can reactivate it by changing its status manually.

= Are there fees? =

No. Money goes straight to your account by SPEI. Only your bank's own fees apply, if any.

= Does it store customer banking data? =

Only the tracking key, the transfer date and the bank name the customer types. It never asks for account or card numbers.

= Does it use external services? =

No. The plugin only shows a link to Banxico's public CEP page (https://www.banxico.org.mx/cep/) in the order screen, which the store owner can open manually. No data is sent automatically.

== External services ==

This plugin does not connect to any external service by itself and sends no data to third parties.

It only displays a link to Banco de México's public CEP (Comprobante Electrónico de Pago) page, https://www.banxico.org.mx/cep/, in the order screen and in the payment-report email sent to the store. The store owner may open it manually to verify an SPEI transfer; whatever they type there is sent by their own browser to Banco de México (https://www.banxico.org.mx/), under that site's own terms and privacy notice.

== Screenshots ==

1. Checkout with the SPEI transfer method (store in Spanish).
2. Payment details with copy buttons on the order received page.
3. "I already paid" form where the customer enters the SPEI tracking key.
4. Order screen box with everything needed to verify the transfer in Banxico's CEP.
5. Settings with CLABE check-digit validation.
6. Payment details on a phone: customers copy the CLABE and concept into their banking app.
7. Email the store receives when a customer reports a payment, with the tracking key and the CEP link.
8. Order notes after an automatic cancellation: the unpaid order is cancelled and stock is released.

== Changelog ==

= 0.2.9 =
* Settings and order screen: the note about the optional Pro add-on describes what it does today (bank statement and CEP receipts, from the first payment). It is still shown only when Pro is not installed.
* Readme: updated description of the Pro add-on and a new FAQ about reconciling deposits with the bank statement.

= 0.2.8 =
* New: optional "Unique cents" setting. Each SPEI order gets a discount of 1 to 99 cents so no two orders on hold have the same amount. You can then recognise each deposit in your bank statement by its exact amount, even if the customer did not type the payment concept. The customer always pays a few cents less, never more. Off by default.

= 0.2.7 =
* Fix: the "payment reported" email now goes to the recipient of WooCommerce's "New order" email (or the site admin email) instead of the "From" address, which is often a no-reply mailbox. Developers can change it with the `tsmx_destinatario_aviso_pago` filter.
* Fix: if the customer's session expired, the order key does not match, the order is no longer on hold or another account placed it, the customer now sees an error asking to send the notice again instead of a silent failure.
* New: "Hours to confirm a reported payment" setting (72 by default; 0 = never). An order whose payment was reported but not confirmed by the store in that time is cancelled automatically with an order note, so a fake tracking key no longer reserves stock forever. Payments reported before this version are never cancelled at once: if their original payment deadline has not passed yet, the confirmation period starts counting at that deadline.
* Fix: transfer date, date limit and deadlines use central Mexico time (America/Mexico_City) even if the site timezone is UTC.
* Accessibility: "Copy" buttons are at least 44 × 44 px, say what they copy ("Copy CLABE"…) and announce whether the copy worked.
* Settings: the CLABE error says whether it does not have 18 digits or the check digit is wrong.
* Each order keeps the CLABE, bank and beneficiary shown to the customer at checkout, so changing your CLABE later does not change the details of orders already placed.
* Fix: with orders stored as posts (no HPOS), the reused tracking key warning only looked at the 5 most recent SPEI orders; it now searches all of them.
* Tested with WordPress 7.2.

= 0.2.6 =
* New: customers can correct their payment notice (tracking key, date or bank) while the order is still on hold, up to 3 times. The store gets an order note and an email with the previous and the new tracking key.
* The reused tracking key warning is re-checked after a correction.

= 0.2.5 =
* Setup: the method cannot be turned on from WooCommerce → Settings → Payments until the CLABE and beneficiary are filled in and the store uses Mexican pesos. WooCommerce now shows "Action needed" and opens the SPEI settings instead of showing an active method that customers never see.
* Setup: the SPEI settings page says what is missing (CLABE, beneficiary or currency), and the getting-started notice warns when the store currency is not MXN, with a link to change it.
* Order screen: when a customer reports a payment, the SPEI box mentions the optional Pro add-on for checking many payments at once (only if Pro is not installed).
* Fix: a negative number of hours to pay is saved as 0 instead of being turned into a positive number.
* Readme: what you need, installation in 6 steps with a test order, and a FAQ for when SPEI does not appear at checkout.

= 0.2.4 =
* New: if a customer reports a tracking key that was already reported in another SPEI order, the store sees a warning in the order note, the order screen and the payment-reported email (it may be a reused receipt). The customer is not told about other orders.
* New: after 5 paid SPEI orders, store managers see a one-time notice on the WooCommerce orders and settings screens asking for a review on WordPress.org. It can be closed for good and sends no data.

= 0.2.3 =
* Admin: a dismissible "getting started" notice reminds you to add your CLABE and enable the method while SPEI is not ready to take payments (only for store managers, only on the Plugins, Dashboard and Orders screens, only with MXN).
* Settings: link to the optional "SPEI ready in 48 hours" setup service.

= 0.2.2 =
* Readme: four new FAQs (CLABE, payment receipts, matching deposits to orders, automatic cancellation) and three new screenshots (phone, payment-reported email, automatic cancellation notes). No code changes.

= 0.2.1 =
* Readme: describes the optional Lion Systems SPEI Pro add-on (batch verification in Banxico's CEP) and adds a FAQ about verifying many payments.

= 0.2.0 =
* Renamed to "Lion Systems Bank Transfers for SPEI" (slug and text domain: lion-systems-bank-transfers-for-spei).
* Translations are no longer bundled; they are provided by translate.wordpress.org.
* Plugin settings, orders and scheduled cancellations are kept: option names and order data did not change.

= 0.1.1 =
* Settings: short note about Lion Systems SPEI Pro (only when it is not installed).

= 0.1.0 =
* First release: SPEI payment method with validated CLABE, copyable instructions, automatic cancellation, tracking-key payment reports and Banxico CEP verification box.
