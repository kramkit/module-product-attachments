# KramKit Product Attachments

**1.0.0-rc.2 · Release candidate · Magento Open Source · MIT**

Manage manuals, certificates, specifications and warranties in one library. Assign each document to individual SKUs or a catalog rule, choose the audience, and publish an approved revision for each language. A paid-order document can follow the version a customer bought while newer shoppers receive an updated file.

## Install the candidate

Install the exact prerelease from the Magento project root on staging. Configure Adobe Commerce Marketplace repository access if the project still needs to resolve Magento dependencies.

```sh
composer require kramkit/module-product-attachments:1.0.0-rc.2
```

Then follow the setup and validation steps below. Keep one module installation per store.

The reference installation uses Magento Open Source 2.4.9, PHP 8.4 and MySQL 8.4. See [verification and support scope](docs/Verification.md) for tested configurations. This release candidate is available for staging.

1. Serve Magento from `pub/`. Make `var/kramkit_product_attachments/` private, persistent and writable by the Magento filesystem owner. Keep it across releases, cache cleanup and backups. The web server and CLI need the same filesystem identity. Multiple nodes need the same private files. Native local storage is the only driver.
2. Check [Composer requirements](composer.json), including fileinfo, GD with JPEG and PNG support, intl and mbstring. Size PHP and proxy upload limits for a 10 MiB file plus multipart overhead. Configure the [optional scanner](#scan-files-with-clamav) before publishing files.
3. Extract the archive directly into `app/code/KramKit/ProductAttachments/` on a test store. Run the following from the Magento root with its filesystem owner.

```sh
php bin/magento module:enable KramKit_ProductAttachments
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f en_US
php bin/magento cache:clean config layout block_html full_page
```

Run Magento cron for assignment refreshes. Keep the storefront feature off until the library, audience, cache policy and download behavior have been checked. For stores upgrading from the alpha, follow [the migration procedure](#upgrade-and-recover).

## Publish a manual

1. Under **System → Permissions → User Roles**, assign **View Product Attachments** for library access. **Manage Product Attachments** enables editing, assignment, restore and configuration. **Review and Withdraw Product Documents** permits review downloads, approval, rescans and withdrawal. Check inherited permissions. These are global library roles. Use separate users when your process requires independent review.
2. Under **Catalog → Product Attachments → Add Attachment**, enter the title, description and type. Leave **Product page** selected for catalog access. Choose **Paid order only** for [invoice-based delivery](docs/Orders.md). The latter requires an eligible order and never appears in the public list.
3. Upload the default file. Paste up to 500 exact, case-sensitive SKUs, one per line. Unknown SKUs reject the save. Product links use IDs and survive SKU renames. For more products, use [rules, exclusions, CSV sync and coverage](docs/Assignments.md).
4. Select store views and customer groups. **An empty selection includes every current and future member of that scope.** Group 0 means guests. Enter optional inclusive UTC dates and set the document active. Smaller sort values appear first. Save.
5. In **Revision History**, check the file details and SHA-256. Use **Rescan** first if the scanner is configured and the file has no clean verdict. Use **Download for review** on a trusted review workstation. Choose **Approve** to publish that revision for its file scope. A new upload stays pending until approved.
6. Add translated files one at a time. Select a store under **File language by store view**, supply its title and optional description, upload and approve. Choose whether stores without a translation may use the approved default. Withdrawing or quarantining a published translation blocks fallback for that scope until another revision is approved.
7. Under **Stores → Configuration → Catalog → Product Attachments**, enable **Enable Product Documents** in the intended store views and refresh the page cache. Use **Preview document access** to inspect the saved audience and dates. Confirm product visibility and payment eligibility separately.

Use the [storefront guide](docs/Channels.md) for configurable options, the document center, CMS widgets and GraphQL. Preserve private response headers. Bypass shared caches on all `kkattachments/` routes. Keep guest-link query strings out of logs and analytics. Guest email delivery requires HTTPS and the [sales template instructions](docs/Orders.md).

## Replace, restore and withdraw

- Search by title, file name or SKU. Metadata and audience edits take effect on save, even when a replacement is still pending. The approved file remains available until another revision is approved in its scope. A stale form cannot overwrite a newer change.
- **Restore** submits a previously approved historical file as a new pending revision with the earlier file scope and localized metadata. After approval the new revision gets a different catalog URL. Current assignments, dates and audience remain in place.
- **Withdraw** blocks that revision, including its historical order entitlements. Disable the document to suspend all revisions. Scope changes and deactivation are reversible. A previously downloaded copy cannot be recalled.
- The editor shows the last 100 changes with UTC timestamps and the admin ID or command-line origin. Counts measure authorized shopper GET requests after integrity verification. HEAD, review downloads and denials do not increment them.

## Scan files with ClamAV

Set the deployment-specific entry below in the array returned by `app/etc/env.php`. Use the absolute path to a local clamd Unix socket accessible to the Magento user.

```php
'kramkit_attachments' => [
    'clamd_socket' => '/run/clamav/clamd.ctl',
],
```

Maintain current scanner signatures. Set `StreamMaxLength` and `MaxFileSize` to cover at least 10 MiB, allow additional space in `MaxScanSize` for extracted content and enable `AlertExceedsMax yes` so supported limit hits are reported. Check the [clamd configuration reference](https://github.com/Cisco-Talos/clamav/blob/clamav-1.5.5/etc/clamd.conf.sample) for your version. Apply the change to every node, reload long-running processes and test the scanner before enabling access.

Configuring the socket immediately requires a recorded clean verdict, including for previous order revisions. Rescan existing files in the revision history. Approval scans the exact stored bytes again. An unavailable scanner, invalid reply or reported scan limit stops the action. Correct the cause and retry. A failed rescan leaves the existing verdict unchanged. Withdraw a file to stop access while investigating.

Downloads rely on the recorded verdict and verify the stored bytes. A detection quarantines matching content across the library, even during a metadata edit, and blocks uploading the same bytes again. Quarantine persists when the scanner configuration is removed.

Omitting the setting allows manual approval of unscanned files. Use trusted sources. File format screening and SHA-256 integrity verification cannot establish that a file is harmless. Supported inputs are static JPEG and PNG images up to 8 megapixels and flattened PDFs with a classic cross-reference table, up to 10 MiB per file. Forms, annotations, embedded content, encryption, object streams and some signed or optimized PDFs can prevent import. Test representative documents before migration.

## Audit and operate

```sh
php bin/magento kramkit:attachments:audit --days=30 --verify-files
```

The read-only audit prints JSON lines for active documents and a final summary. It reports expired or expiring documents, missing assignments, missing publication, blocked revisions and optional file integrity failures. Counts include effective SKU assignments before storefront visibility filtering. The window covers today plus 0–3650 days in UTC. Exit codes are 0 for clean, 1 for findings and 2 for invalid input or an incomplete audit. Schedule the audit separately from the assignment cron. Review pending submissions and retained purchase revisions separately.

## Upgrade and recover

1. Suspend storefront delivery and writes. Back up Magento data, including all `kramkit_attachment*` tables and the private directory at the same point in time. Back up deployment configuration securely. Keep the original module code and database snapshot together.
2. Replace the code and run the installation commands. **Alpha revisions migrate as pending.** Review and approve only the intended revision per scope before reopening. An existing alpha revision retains its ID. No historical orders are backfilled.
3. Check permissions, run the audit, inspect a translated file and verify a copied link as a different audience. Test order access if applicable. Re-enable the feature and clear affected page caches.
4. For rollback, restore the paired database, files and matching code while writes are suspended. Rebuild dependencies and static assets, check stored hashes and repeat access checks before reopening. The library retains historical revisions. Do not delete files by age or run schema removal as a rollback procedure.

See the [verification report](docs/Verification.md) and [release notes](CHANGELOG.md).
