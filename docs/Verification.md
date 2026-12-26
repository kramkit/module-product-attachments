# Verification report

**1.0.0-rc.2** · 26 December 2026 · Local acceptance

## Candidate checks

The isolated store used Magento Open Source 2.4.9, MySQL 8.4.8, PHP 8.4.18 and 8.5.3. Luma and Hyvä Default 1.5.7 ran on separate websites. The checkout used synthetic orders, offline payment and credit memos. A local mail sink captured all outgoing test messages.

| Check | Result |
| --- | --- |
| Automated tests | 66 tests and 633 assertions passed on each PHP runtime. Both parsed 89 PHP files and templates, validated 19 Magento XML documents and satisfied all 25 Composer requirements. |
| Code and deployment | Strict Composer validation, JavaScript syntax, PHPStan level 4 on application classes and Magento coding standard checks at error severity passed. Dependency compilation completed. Both deployed document scripts matched the source. |
| File reviews | A second database connection edited a title while a simulated detection was in flight. Both matching revisions were quarantined, both change histories and version counters advanced and the new title was preserved. A clean result cannot overwrite a later edit. |
| Storage and scanner | A separate process changed private directory permissions during a worker's lifetime. The next read was denied. ClamAV 1.5.5 with signed databases (main 63, daily 28222, bytecode 339) accepted two PNGs and rejected an oversized stream. Nine clean PDF decisions persisted through the Magento review service. Unit tests covered malformed replies and reported scan limits. |
| Sales emails | Magento generated 12 MIME messages across synchronous invoices, queued invoice processing, Bcc, separate copies and order confirmation. Guest links used the order store and were suppressed when copies were enabled. The registered buyer received a regular account link. |
| Order access | Links extracted from mail delivered the expected PDF over local HTTPS. Plain HTTP guest requests and signed-out account access failed. Full offline credit memos stopped new links and returned 404 on saved downloads for the guest and the signed-in owner. |
| Storefront | On both themes at 375 and 1,280 pixels, keyboard input selected the expected variant, clearing returned to the parent and the live status changed each time. Accessibility trees exposed headings, labelled search and download links. The sampled link contrast was 9.03:1. Product links opened parent documents without JavaScript. |
| CMS widgets | Both themes rendered the correct SKU documents with scripting enabled. With scripting disabled, Tab and Enter opened the document center with the expected SKU and files. The other website returned an empty result for an unavailable SKU. |
| Package | Offline Composer resolution selected the candidate and Magento 2.4.9 in a set of 556 packages on each PHP runtime. The ZIP passed content, manifest, license, reference and byte comparisons. |
| Audit | The audit flagged a deliberately withdrawn active file. After archiving the test document the full integrity audit reported zero findings. |

## Earlier integration evidence

These additional scenarios passed on RC1, the previous candidate, on the PHP 8.4 reference installation. They are recorded separately from the RC2 runs above.

| Check | Result |
| --- | --- |
| Installation and upgrade | A schema with no module tables gained all ten and returned a clean empty audit. A pre-existing alpha document and its bytes survived the schema change. The revision required explicit approval. |
| Admin | An authenticated manager saved 500 exact SKUs. A stale replacement was rejected. The product editor linked and removed an existing document by ID. A view-only account could inspect the editor and received HTTP 403 on save, decision and restore requests. |
| Review and delivery | A reviewer could inspect an approved PDF and a clean pending PDF privately. Unscanned review was blocked in required-scan mode. Replacement left the earlier revision active until approval. Restoring and approving created a new URL for the original bytes. The old URL still returned 404. |
| File formats | The validator accepted flattened PDFs with 1, 4 and 25 pages generated using the Magento installation's PDF library. PDF and PNG downloads matched the uploaded bytes. Unit fixtures cover JPEG, malformed files and disallowed content. |
| Scanner | ClamAV 1.5.5 received bytes through a local Unix socket. A harmless custom test signature quarantined matching current and historical files and blocked re-upload. A clean replacement restored access. This exercised the protocol and policy with controlled signatures. |
| Assignments | An unknown SKU prevented a write. A category preview matched 1,224 products after an explicit exclusion. First apply changed one document, replay changed zero, and rollback restored the two original product IDs and removed rule matches. |
| Storefront | A store-specific Unicode title appeared on Luma while another website used the default. An unrelated child and a product from another website were denied. Browser checks selected and cleared variants on both themes and observed the expected parent, child and parent documents in sequence. |
| Cache | Varnish 7.6.5 with Magento-generated VCL served product and widget pages from cache without document titles. Private lists, the center, downloads and a mixed GraphQL query remained uncached. A copied file URL stopped working through the proxy after a policy change. |
| Identity | Guest and authenticated GraphQL requests through Varnish returned different results. Changing the buyer's group removed access for the active storefront session and the existing customer token. A private URL returned 404 without the required audience. A HEAD then a GET counted once. |
| Sales | The sales checks passed on both PHP runtimes, including partial payment, refund, ownership, guest, cancellation, reorder, withdrawal and configurable child exclusions. Two orders saved through the repository produced one snapshot each. The invoice template event produced a secure URL for each. Account and guest pages served the original PDF over local HTTPS. Full refunds invalidated both links and suppressed new email URLs. |
| Recovery | A paired restore into a separate database and file directory matched all ten module tables, all eleven revision sizes and SHA-256 digests, and owner-only directory and file permissions. The final audit reported zero findings. |

## Production-mode benchmark

An isolated Apple M2 host with 16 GB of memory ran Magento in production mode. The catalog included 100,000 additional products, 2,001 additional documents, one million direct assignments and a live category rule. Each product used five warmups followed by 100 serial calls to `StorefrontDocuments::forProduct` in one PHP process. Both measurements used the populated database. Peak memory is the per-call increment measured by PHP.

| Eligible documents | Median | p95 | Maximum | SQL queries per call | p95 peak memory increment |
| --- | ---: | ---: | ---: | ---: | ---: |
| 2 | 2.475 ms | 3.613 ms | 4.387 ms | 3 | 51,664 bytes |
| 20, including a rule match | 3.754 ms | 5.066 ms | 10.451 ms | 3 | 91,888 bytes |

The 20-document service call met the 150 ms warm p95 target. For 100 serial loopback HTTP requests per runtime after five warmups, the same 20-document list took 58.0 ms p95 on PHP 8.4 and 75.8 ms p95 on PHP 8.5.

Eight concurrent clients shared two PHP-FPM pools. Each of three runs included 60 lists, 60 byte-checked downloads and 60 denials each for purchase-only, wrong-group and withdrawn documents. All 900 responses matched the expected result and included `no-store`. Throughput ranged from 63.4 to 72.5 requests per second. List HTTP p95 was 176.8, 194.9 and 205.0 ms across the three runs. These local numbers exclude browser rendering and internet latency. Recheck concurrent throughput and tail latency under the merchant's own distribution of products, file sizes, rules and cache hits.

## Repeat before deployment

Use a disposable store, a separate database, synthetic orders and an isolated mail sink. Install from the package using the [installation instructions](../README.md). For an installation in `app/code`, run the following from the Magento root.

```sh
vendor/bin/phpunit --no-configuration --do-not-cache-result \
    --bootstrap dev/tests/unit/framework/bootstrap.php \
    app/code/KramKit/ProductAttachments/Test/Unit
vendor/bin/phpcs --standard=Magento2 --extensions=php,phtml -n \
    app/code/KramKit/ProductAttachments
node --check app/code/KramKit/ProductAttachments/view/frontend/web/js/documents.js
php bin/magento setup:db:status
php bin/magento kramkit:attachments:audit --verify-files
```

1. Verify the switch starts off. Upload a document while disabled. Approve it, enable a single view, then test a second view and a second group. Confirm both the private list and direct file deny unintended access. Set yesterday, today and tomorrow as UTC boundaries.
2. Apply and reverse the [assignment example](Assignments.md) with fixture IDs. Compare exact coverage, an explicitly excluded child, a recently removed category match and a newly indexed match. Test a conflicting edit before rollback.
3. Publish a translation and check both fallback policies. Quarantine or withdraw it and verify the default cannot leak through. Corrupt a disposable file without changing its size. Expect 404 and an integrity finding. Restore the test bytes.
4. Follow the [channel checks](Channels.md) and [order scenarios](Orders.md). Inspect both uncached and warmed pages across websites. Use the real customer sharing policy, proxy and HTTPS base URL. Ensure email copies suppress guest URLs.
5. Recover a paired backup and run the audit again. Rollback must retain all referenced bytes, including previous purchases.

## Stable release gate

The supported reference is the PHP 8.4 installation above. PHP 8.5 coverage includes tests, syntax, dependency checks, HTTP lists, guest downloads and access denials. Evaluate other versions, Adobe Commerce, third-party catalog permissions and custom themes independently.

Stable promotion is pending. Record the candidate version, archive SHA-256, environment and outcome for each remaining check.

1. Obtain merchant acceptance with representative files, the intended storage and scanner configuration, production checkout integration, controlled invoice recipients, refunds and deployment traffic. Confirm a paired restore on that topology.
2. Have a screen-reader user check headings, variant changes, empty and error announcements, center search and order email links. Verify that focus remains usable after the document list is replaced. Browser accessibility trees and keyboard automation alone do not establish conformance.
3. Under the publisher's release workflow, verify public installation of the accepted prerelease, the package identity and update integration. Review any code differences before promoting to 1.0.0. Verify the final tag, distribution, dependency resolution and catalog after publication.
