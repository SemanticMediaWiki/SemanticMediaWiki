# Semantic MediaWiki 7.5.1

Released on December 21, 2026.

This is a [patch release](../RELEASE-POLICY.md). Thus, it contains only bug fixes, no new features, and no breaking changes.

Like SMW 7.5.0, this version is compatible with MediaWiki 1.43.4 up to 1.47.x and PHP 8.1 up to 8.5.
For more detailed information, see the [compatibility matrix](../COMPATIBILITY.md#compatibility).

## Bug fixes

* Fixed pages showing outdated labels, descriptions or query results after the preferred label, description or parent of a property they use, or the parent of a category they are in, changed ([#7279](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7279))
* Fixed pages losing their semantic data when another extension blocks their deletion, and pages deleted with `Special:Nuke` still appearing in query results ([#7281](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7281))
* Fixed new pages sometimes ending up without semantic data on wikis with replica databases ([#7284](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7284))
* Fixed dates after the year 9999 breaking pages that query them or show them in a custom format, stopping `rebuildData.php`, or being shown as another year ([#7285](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7285))
* Fixed API purges with `forcelinkupdate` running slowly ([#7286](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7286))
* Fixed `rebuildData.php` and `removeDuplicateEntities.php` causing pages with queries to keep showing outdated results, on wikis that enable `$smwgEnabledQueryDependencyLinksStore` ([#7287](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7287))

## For developers

* SMW removes a page's data on MediaWiki's `PageDeleteComplete` hook instead of `ArticleDelete`, so handlers of the hooks that run before it still find the data. Deprecated `SMW\MediaWiki\Hooks\ArticleDelete::onArticleDelete()` ([#7281](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7281))

## Upgrading

No need to run "update.php" or any other migration scripts if you are upgrading from SMW 7.5.0. If you are upgrading
from an older version, follow the [upgrade steps for SMW 7.5.0](RELEASE-NOTES-7.5.0.md#upgrading).

**Get the new version via Composer:**

* Step 1: if you are upgrading from SMW older than 7.0.0, ensure the SMW version in `composer.local.json` is `^7.5.1`
* Step 2: run composer in your MediaWiki directory: `composer update --no-dev --optimize-autoloader`

**Get the new version via Git:**

This is only for those who have installed SMW via Git.

* Step 1: do a `git pull` in the SemanticMediaWiki directory
* Step 2: run `composer update --no-dev --optimize-autoloader` in the MediaWiki directory
