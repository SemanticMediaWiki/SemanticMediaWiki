# Semantic MediaWiki 7.5.2

Released on December 23, 2026.

This is a [patch release](../RELEASE-POLICY.md). Thus, it contains only bug fixes, no new features, and no breaking changes.

Like SMW 7.5.0 and 7.5.1, this version is compatible with MediaWiki 1.43.4 up to 1.47.x and PHP 8.1 up to 8.5.
For more detailed information, see the [compatibility matrix](../COMPATIBILITY.md#compatibility).

## Bug fixes

* Fixed [rebuildLocalisationCache.php](https://www.mediawiki.org/wiki/Manual:RebuildLocalisationCache.php) failing with `Undefined constant "SMW_NS_PROPERTY"` on wiki farms where SMW is not enabled on every wiki ([#7294](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7294))
* Fixed the notice about incomplete setup tasks being shown to all visitors. Only users with the `smw-admin` right see it now ([#7292](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7292))
* Fixed redirect pages losing their redirect in SMW, or keeping old property values, after a failed update was retried or an update job ran ([#7288](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7288))
* Fixed queries by some properties, categories and values finding nothing after an upgrade from SMW older than 3.0 ([#7290](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7290))
* Fixed `Special:Browse` failing in Hebrew, and in other languages with an unusable translation of the inverse property label, on wikis that show inverse properties ([#7297](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7297))
* Fixed queries with ElasticStore ignoring a concept that has no definition, is circular or is nested too deeply, and so returning too many pages ([#7298](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7298))
* Fixed `Special:Statistics` and the `smwinfo` API counting redirects, deleted pages and pages without a definition as concepts. The number of concepts can drop after upgrading ([#7299](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7299))
* Fixed `#smwdoc` tables showing the default of `searchlabel` in another language than the rest of the table ([#7296](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7296))

## Upgrading

No need to run "update.php" or any other migration scripts if you are upgrading from SMW 7.5.0 or 7.5.1, with one
exception: if `rebuildLocalisationCache.php` failed on your wiki farm with the error above, run it again. If you are
upgrading from an older version, follow the [upgrade steps for SMW 7.5.0](RELEASE-NOTES-7.5.0.md#upgrading).

**Get the new version via Composer:**

* Step 1: if you are upgrading from SMW older than 7.0.0, ensure the SMW version in `composer.local.json` is `^7.5.2`
* Step 2: run composer in your MediaWiki directory: `composer update --no-dev --optimize-autoloader`

**Get the new version via Git:**

This is only for those who have installed SMW via Git.

* Step 1: do a `git pull` in the SemanticMediaWiki directory
* Step 2: run `composer update --no-dev --optimize-autoloader` in the MediaWiki directory
