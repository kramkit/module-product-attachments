# Document assignments

An attachment can be assigned directly to a SKU or through a rule. An explicit SKU exclusion takes precedence over either source. Document eligibility also depends on publication, file review, scan policy, store view, customer group and the delivery mode.

## Link an existing document from a product

Open an existing product in **Catalog → Products** and expand **Product Attachments**. Search by title or enter a document ID such as `#42`. Select a document and click **Link document**. The picker shows up to 25 eligible results after filtering direct links and exclusions. The panel marks direct links, rule matches and exclusions. **Remove direct link** removes that source. The document can still be assigned by a matching rule. Save any pending product edits before using the panel.

The panel is visible with both product edit and attachment view permissions. Changing a link also requires attachment management permission. Links are shared across store views. To add files, configure customer access or approve revisions, open the attachment in the library.

## Preview and sync a CSV

Upload the document in the attachment library first. Copy its attachment ID and current document version. Use one UTF-8 line per document, with a maximum of 100 data lines per file. This example assigns document 42 to two exact SKUs and to products directly assigned to category 18 that have the global yes/no attribute `certified` set to yes. It explicitly excludes `SKU-B`.

```csv
external_id,attachment_id,lock_version,skus,excluded_skus,rules
certificate-2026,42,3,"[""SKU-A"",""SKU-B""]","[""SKU-B""]","[{""category_id"":18,""attribute_code"":""certified"",""option_id"":1}]"
```

| Field | Accepted value |
| --- | --- |
| `external_id` | Stable lowercase key, 1–80 characters. Start with an ASCII letter or digit. The remaining characters may also include `.`, `_`, `:` and `-`. The first successful sync binds it to this document. |
| `attachment_id` | ID of an existing attachment in the library. Each document and external ID may appear once per file. |
| `lock_version` | Current document version for a change. Replaying the same desired state makes no new data changes and accepts the original version. |
| `skus` | JSON string list of direct SKUs, with exact case and up to 500 entries. |
| `excluded_skus` | JSON string list of explicitly excluded SKUs, with exact case and up to 500 entries. |
| `rules` | JSON list of up to 20 rules. Each rule specifies `category_id`, `attribute_code` with `option_id`, or both. |

Use `[]` to clear a list. Keep at least one direct SKU or rule. Each row supplies the full desired set of direct assignments, exclusions and rules for the document. Sync does not accept file paths, review decisions or publication fields.

Run the preview first. Each proposed row returns the matched product count and up to 20 matching SKUs. It also lists each requested exclusion and whether it overlaps a direct or rule match. Preview counts cover assignments across the catalog. Use the coverage command for store or group eligibility.

```bash
bin/magento kramkit:attachments:assignments:sync assignments.csv
bin/magento kramkit:attachments:assignments:sync assignments.csv --apply
```

Review any errors by CSV line number. An apply with any invalid row writes no changes. Save the returned `run_id` to reverse a successful batch. Preview and apply the reversal using that ID.

```bash
bin/magento kramkit:attachments:assignments:sync --rollback RUN_ID
bin/magento kramkit:attachments:assignments:sync --rollback RUN_ID --apply
```

Rollback restores the complete previous assignment state and evaluates the restored rules against the current catalog. A newer attachment edit, deleted product required for restoration or conflicting external key blocks the whole reversal. Review coverage after applying or reversing a change.

Orders already saved keep their captured purchase-only revisions after assignment rollback. To stop delivery of a captured revision granted while a faulty assignment was active, withdraw the affected revision in the attachment library. Withdrawal stops delivery of that revision for every order that captured it.

## Rules and catalog changes

A rule with two conditions requires both to match. Multiple rules on a document match if any one rule matches. Category rules use direct membership in the named category. Include additional category IDs in separate rules to cover their directly assigned products. Attribute rules use global, integer-backed standard select attributes with Magento option IDs, or yes/no attributes with values 0 and 1. Rules match persisted default-scope attribute values.

Saving changed rules rebuilds their matches in the same transaction. Magento cron refreshes catalog changes every 15 minutes. A product can lose eligibility immediately when a category membership or matching attribute changes. Newly matching products become eligible after reindexing.

```bash
bin/magento kramkit:attachments:assignments:reindex
bin/magento kramkit:attachments:assignments:reindex --attachment-id 42
```

## Check coverage and catalog access by SKU

Supply an active Magento store view ID and customer group ID. Group 0 represents guests. Repeat `--sku` to check up to 100 SKUs. The command reports direct links, indexed matches and exclusions for each exact SKU. It explains publication denials using the current UTC date and checks product eligibility for its own catalog page. An attachment with no match or exclusion is absent from that SKU's result. Use the configurable product page to verify documents inherited when selecting a variant.

```bash
bin/magento kramkit:attachments:assignments:coverage --sku SKU-A --sku SKU-B --store-id 1 --group-id 0
```
