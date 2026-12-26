# Storefront document channels

Enable Product Attachments for the intended store view before checking these channels. Each list and download applies the current store, product, visitor group, publication window and revision policy. The shared product and CMS HTML contains a document link or placeholder. Document metadata arrives in a separate private response.

## Configurable products

The product page starts with the parent documents. A complete option selection on Luma or Hyvä requests the selected simple product's eligible documents. If the selected variant has no eligible documents, the list falls back to the eligible parent documents after applying exclusions for that variant. Changing the options refreshes the list and clearing one option returns to the parent.

The download URL carries the parent ID, current revision and, for a selection, the variant ID. The storefront validates that the variant belongs to the visible parent and is enabled for this store. A copied URL must still pass the policy when it is used.

The product page link works with JavaScript disabled and shows the parent list. For custom themes that replace the configurable form, connect the theme's selection control to the document slot as part of the theme integration. The shipped integration uses Luma's configurable dropdown and swatch renderers and the Hyvä `configurable-selection-changed` event. When the theme defers initialization, the module can also resolve a complete selection from the form and its product option index.

## Document center and CMS

The document center is available at `/kkattachments/document/center/` on each enabled store view. Enter the full SKU as it appears in the catalog. It returns eligible documents for that storefront product. A hidden or unavailable product, an unknown SKU and a product with no eligible documents all produce the same empty result.

In a CMS page or block, insert the **Product Documents by SKU** widget and enter the visible product's SKU. Use the **Product Documents** template. A widget can also be inserted with this directive.

```text
{{widget type="KramKit\ProductAttachments\Block\Product\DocumentsWidget" sku="EXAMPLE-17"}}
```

The widget retrieves its list when it comes into view. The link opens the same SKU search in the document center when scripts are unavailable. To make the center available in site navigation, add a link using the store's normal CMS or theme navigation.

## GraphQL metadata

Query the Magento `/graphql` endpoint with up to 100 positive product entity IDs. Results follow the input order and repeated IDs appear once. An unknown or unavailable product ID has an empty document list, as does a product with no documents visible to the visitor. Use Magento's `Store` header to select the store view and a Magento customer bearer token to retrieve metadata for that customer's current group. Requests without a customer token use guest access. With website-scoped customer accounts, the token must belong to a customer on the requested website.

```graphql
query ProductDocuments($ids: [Int!]!) {
  kramKitProductAttachments(product_ids: $ids) {
    product_id
    documents {
      attachment_id
      title
      description
      document_type
      revision_id
      revision_number
      file_name
      file_size
      mime_type
      valid_until
    }
  }
}
```

Pass variables such as `{"ids":[17,29]}`. The query batches metadata for visible products in the active store. Variant selection and file delivery are handled by the storefront routes. File downloads use the Magento storefront session and apply authorization at delivery time. The GraphQL query is marked noncacheable, including when it appears alongside a cacheable product query.

## Acceptance checks

Create a visible configurable parent with two enabled variants, one unrelated simple product, one guest document on the parent and one buyer-group document on the first variant. Use a second website with different assignments and store scope. Edit the IDs, SKU, base URL and cookie files in the examples below to match the test data.

```sh
curl -i "$store_url/kkattachments/document/index/?product_id=17&fragment=1"
curl -i -b "$buyer_cookies" "$store_url/kkattachments/document/index/?product_id=17&variant_id=29&fragment=1"
curl -i "$store_url/kkattachments/document/center/?sku=EXAMPLE-17"
curl -G -i -H 'Store: default' \
  --data-urlencode 'query={ kramKitProductAttachments(product_ids:[17,29]) { product_id documents { title revision_id } } }' \
  "$store_url/graphql"
```

- Switch between variants and clear a selection on Luma and Hyvä. Confirm that an eligible variant document replaces the parent list, fallback works for an empty variant, and late responses cannot restore a previous selection. Check both dropdowns and swatches.
- Check the fragment and its download URL as a guest, an authorized buyer and a different buyer group. Check a copied link against an unrelated product or a disabled variant and repeat after replacing the file. Use GET and HEAD to confirm that only a successful GET increments the revision count.
- Warm the product and CMS page cache before switching sessions and websites. View the raw HTML before scripts run, then scroll to the list. Confirm that shared HTML omits document titles, revision IDs and file URLs, and that product, widget and center results resolve the current visitor and store. Verify `Cache-Control` on lists and downloads through the configured cache proxy.
- Repeat the GraphQL query with a valid buyer token and in a different store view. Use both GET and POST and confirm a noncacheable response even when the same operation requests a cacheable Magento field. The result must match the policy for the current visitor and store. Compare SQL counts for one and many product IDs to check batching.
- Use keyboard navigation and a screen reader to search the center, choose a variant and download a file. Check the update announcement and ensure the no-script link works from both the product page and the CMS widget.
