# Release notes

## 1.0.0-rc.2 — 2026-12-26

Public release candidate for staging and merchant acceptance.

Local candidate for Magento Open Source 2.4.9. See the [verification report](docs/Verification.md) for tested configurations and open acceptance checks.

- Kept quarantine effective across identical revisions when a catalog manager edits a document during a scan. Each affected document records the decision and invalidates stale forms.
- Rechecked private storage permissions in long-running workers. Rejected malformed scan replies and made scan limit failures retryable.
- Generated order and invoice links in the originating store view, including queued sales emails.
- Named standalone document blocks for PHP 8.5 compatibility with layout plugins.
- Improved focus handling, selection updates and status messages when changing configurable options on Luma and Hyvä.

**Upgrade from RC1** — No schema change. Redeploy frontend assets, clean page and block caches, restart long-running workers and check the [scanner settings](README.md#scan-files-with-clamav). Verify each store's email links and selected-variant documents before reopening access.

## 1.0.0-rc.1 — 2026-12-26

Local candidate for preproduction acceptance on Magento Open Source 2.4.9.

- Added file approval, independent reviewer permissions, change history, translations, controlled fallback and access previews.
- Integrated optional local ClamAV scanning and quarantine. Extended the audit to cover every current file scope and effective assignments.
- Added a product editor picker, category and attribute rules, explicit exclusions, CSV preview and atomic sync, rollback and SKU diagnostics.
- Added selected-variant documents on Luma and Hyvä, a document center, a CMS widget and batched GraphQL metadata.
- Added purchased revision snapshots, payment and refund checks, account delivery and expiring guest links for native sales emails.

**Upgrade notice** — Alpha files need approval before delivery. Existing orders receive no retroactive entitlement. Back up the database and private files together. Review [installation and migration](README.md) before enabling the module.

## 0.1.0-alpha.1 — 2026-12-26

First local preview for Magento Open Source.

- Manage shared product documents with explicit SKUs, store views, customer groups and inclusive UTC publication dates.
- Keep file revisions and request counts. Replace or restore a file without reusing an older revision URL.
- Serve eligible files from a private directory with integrity checks and a cache-safe product page.
- Check expiry, missing assignments and current file integrity through a read-only CLI audit.

The storefront starts disabled. See the [installation and operating guide](README.md) for supported formats, storage requirements and limits.
