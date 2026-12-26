# Post-purchase documents

Choose the purchase-only access mode for an approved product document that customers should receive after payment. Assign it to the relevant ordered products, select its store views and customer groups, and set the intended publication dates. Include the guest group if guest buyers should be eligible. Enable Product Documents in the intended stores.

## Orders and refunds

- The module records the eligible file revision and title for each Magento sales item when the order is first saved. Existing orders keep their snapshots when a file is replaced. A reorder is a new order and captures the revisions eligible at that time. Orders placed before installation or while the store switch was off have no snapshots from that period.
- In **My Account → My Orders → View Order**, an eligible signed-in customer sees **Order documents**. Access is checked against the order owner, the originating store view and the customer’s current group. If accounts are shared per website, the customer must still belong to the order’s website.
- Access starts once Magento persists a paid invoice for the line and the order is Processing or Complete. For a nonzero order, some recorded payment must remain after refunds. A zero-total order also needs a paid invoice. For a configurable product, documents assigned to the parent or the selected child are captured once on the paid parent line. A child exclusion blocks that document on this selection. Other components have their own invoice and quantity checks. Verify any payment integration that handles capture, chargebacks or refunds outside Magento.
- A partial invoice releases documents for the quantities it covers. A partial credit memo preserves access while a paid, uncanceled quantity remains. Fully refunding that quantity, refunding the entire order payment, canceling the order or moving it into payment review stops delivery. The module reads the saved order, invoice and line quantities on each request.
- Withdrawal of the captured revision, archiving the document, changing store or group scope, reaching the end of its publication window or disabling Product Documents can prevent further delivery. Old copies already saved by buyers remain with them.

## Include a link in native sales emails

Create custom **New Invoice** and **New Invoice for Guest** templates under **Marketing → Communications → Email Templates**. If you also want a link when an order confirmation is generated after payment, create custom **New Order** and **New Order for Guest** templates. Add this conditional to each template.

```html
{{depend kramkit_order_documents_url}}
<p><a href="{{var kramkit_order_documents_url|escape}}">{{trans "View order documents"}}</a></p>
{{/depend}}
```

Choose the templates under **Stores → Configuration → Sales → Sales Emails** for each intended store view. Magento uses its normal email send options and schedule. Use invoice emails for payments recorded after the order confirmation. Verify any integration that replaces Magento’s native template-variable events. [Magento sales email settings](https://experienceleague.adobe.com/en/docs/commerce-admin/config/sales/sales-emails)

- Set a fixed HTTPS **Secure Base URL** and enable **Use Secure URLs on Storefront** in each store view. The module omits links if the generated URL uses a different origin. Account links take buyers to the regular order view and require sign-in.
- A guest link expires 30 minutes after Magento prepares the email. The link is bound to the order, originating store and recipient address. Anyone who receives a forwarded link can use it within that period while the purchase remains eligible. Guest links are omitted for emails configured with copy recipients. A merchant can send the invoice again through Magento to provide a fresh link.
- Keep the `kkattachments/order/` routes out of shared caches and remove their query strings from proxy, application and analytics logs. Disable email click tracking for the guest link. Its query string carries access to the eligible documents. The guest list uses a standalone, script-free page and responses use private, no-store headers.

## Verify on a test store

With two accounts, a guest buyer and two store views, test a paid and an unpaid invoice, a partial invoice, two paid installments, a partial credit memo, a full line refund, a whole-order refund and cancellation. Try both types of download from another account, another order and another store. Replace and then withdraw the original revision, and compare the first order with a reorder. Confirm that warm-cache requests never disclose document titles or bytes between buyers.

Use a local mail sink to verify the rendered invoice emails from immediate sending and from asynchronous sending through Magento cron. For an order in a secondary store view, verify that each link opens the originating store, including when Magento is configured without store codes in URL paths. Open a guest link before and after expiry. Test **Bcc** and **Separate Email** and confirm that the guest access link is absent from both the buyer's message and any copies.
