# Semantic MediaWiki 7.5.0

Released on December 21, 2026.

This is a [minor release](../RELEASE-POLICY.md). SMW now supports Parsoid, which MediaWiki 1.47 uses by default, and
reads and shows dates and namespace names in the wiki's language for many more languages. Wikis whose content language
is not English need some steps before and after upgrading; see [Upgrading](#upgrading). Some dates that SMW used to
store wrong now show an error, and some of the security fixes cut very large queries off with a warning.

This version is compatible with MediaWiki 1.43.4 up to 1.47.x and PHP 8.1 up to 8.5.
For more detailed information, see the [compatibility matrix](../COMPATIBILITY.md#compatibility).

## New features and enhancements

* SMW is now compatible with Parsoid, which MediaWiki 1.47 uses by default ([#7259](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7259))
* SMW namespaces have English canonical names on every wiki: `Property`, `Concept`, `smw/schema` and their talk namespaces. Pages still show the translated names, and links with either name keep working ([#7239](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7239))
* Languages without their own SMW translation, such as `gsw`, `bar`, `lb` and `nds`, get the namespace names, property and datatype names and date formats of a related language, here German, instead of English. In many of these languages, numeric dates such as `01/02/2020` are now read day first ([#7239](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7239), [#7241](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7241))
* In Portuguese (`pt` and `pt-br`), the datatype name "URI" now means URL, as in English, and "Anotação de URI" means Annotation URI ([#7238](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7238))
* SMW reads many more date formats: month names in the wiki's language, including their abbreviated and inflected forms, numbered months such as 11月, Japanese and Republic of China era years such as 平成31年 and 民國109年, ordinal days and words between a date's parts, such as French "1er novembre 2020" and Spanish "5 de noviembre de 2020", and BC and AD in the wiki's language or between a date's parts ([#7240](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7240), [#7243](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7243), [#7245](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7245), [#7246](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7246), [#7247](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7247), [#7248](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7248), [#7250](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7250))
* Dates are shown the way the wiki's language writes them, such as "2020年11月5日" in Chinese, Japanese and Korean and "68 v. Chr." in German ([#7243](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7243), [#7246](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7246))
* A date with a word SMW does not read where the month goes, such as "5 Novmber 2020", or with a second date, such as "1850 to 1860", now shows an error instead of being stored wrong ([#7249](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7249))
* The `#ISO`, `#ISO-P` and `#-` date formats, RDF export and SPARQL stores now write years before AD 1 and after 9999 correctly ([#7247](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7247))

## Security fixes

* Fixed a denial-of-service vulnerability where a very long query could keep the wiki busy. A query with more than 1,000 conditions is now cut off with a warning ([GHSA-wfh3-jq6q-369q](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-wfh3-jq6q-369q))
* Fixed a denial-of-service vulnerability where a query sorted by a long property chain, such as `sort=Has author.Has nationality`, could keep the wiki busy. A sort chain deeper than `$smwgQMaxDepth` is now left out with a warning ([GHSA-7vmp-vp6c-c32q](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-7vmp-vp6c-c32q))
* Fixed a denial-of-service vulnerability where a single API request could make SMW store a page's data or run a query thousands of times ([GHSA-qw2h-7xhq-mv97](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-qw2h-7xhq-mv97))
* Fixed a denial-of-service vulnerability where a search with many `has:` terms could keep the wiki busy, on wikis that use SMW's search ([GHSA-rwfx-wpxc-fv53](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-rwfx-wpxc-fv53))
* Fixed a denial-of-service vulnerability where a short query could expand thousands of concepts. Expansion now stops after 1,000 concepts with a warning ([GHSA-x239-2fm5-22m3](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-x239-2fm5-22m3))
* Fixed a missing authorization vulnerability where anyone could replace the data SMW stores for a page ([GHSA-jvgr-fxxr-hmxp](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-jvgr-fxxr-hmxp))
* Fixed a missing authorization vulnerability where editors could change a page's protection through a template the page uses, on wikis that set `$smwgEditProtectionRight`. An `Is edit protected` annotation now changes a page's protection only when a user with the right saves that page, and changing a page's protection on its Protect page is no longer undone by the annotation ([GHSA-92hc-9crr-rrm9](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-92hc-9crr-rrm9))
* Fixed a cross-site scripting (XSS) vulnerability where editors could add script to property pages through a property's allowed values ([GHSA-r4rx-xpx4-9rc3](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-r4rx-xpx4-9rc3))
* Fixed a cross-site scripting (XSS) vulnerability where editors could add script to `Special:Ask` results through values of Reference properties ([GHSA-fp3w-wfr9-5qw7](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-fp3w-wfr9-5qw7))
* Fixed a cross-site scripting (XSS) vulnerability where editors could add script to pages through values of Record and Reference properties ([GHSA-p8gc-vrvq-8v55](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-p8gc-vrvq-8v55))
* Fixed a cross-site scripting (XSS) vulnerability where editors could add script to pages through the slider of deferred queries ([GHSA-x622-gggg-93vv](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-x622-gggg-93vv))

## Bug fixes

* Fixed large queries running slowly, including counts such as `format=count` and search hit counts, printouts of property chains such as `?Has author.Has nationality`, and `Special:Ask` tables, and fixed long job runs filling memory ([#7212](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7212), [#7213](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7213), [#7217](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7217), [#7218](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7218), [#7219](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7219))
* Fixed `Special:Properties`, `Special:UnusedProperties`, `Special:WantedProperties` and SMW's figures on `Special:Statistics` not being cached. They are cached again, so they can be up to an hour old; `$smwgCacheUsage` sets this ([#7235](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7235))
* Fixed turning a page into a redirect, or moving a page onto an existing page, failing with a database error. On PostgreSQL this can still fail ([#7229](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7229))
* Fixed `#smwdoc` tables showing message keys, such as `⧼validator-type-string⧽`, instead of their texts ([#7255](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7255))
* Fixed database deadlocks, and error 1020 on MariaDB 11.6 and later, when `$smwgEnabledQueryDependencyLinksStore` is enabled ([#7256](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7256), [#7261](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7261))
* Fixed a page keeping its old property values when SMW failed to store them or the database commit failed. SMW now stores them again with an update job ([#7269](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7269), [#7273](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7273))
* Fixed SMW jobs being skipped or piling up in the job queue. After a property changed twice in quick succession, its pages could keep values stored under the old type or allowed values, and every `update.php` run added more copies of some jobs ([#7265](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7265), [#7271](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7271))
* Fixed change propagation stopping at a page whose namespace is no longer registered, and made it queue its update jobs faster ([#7264](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7264))
* Fixed queries for a concept also returning the members of a concept that redirects to it, after an import or an update job stored the redirect ([#7266](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7266))
* Fixed a concept's cache keeping the members of its old definition after the definition changed through a template. Saving a concept page now keeps its cache unless the definition changed; to refresh a stale cache, run `rebuildConceptCache` ([#7270](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7270))
* Fixed a page moved over an existing page losing its semantic data until its next edit or a data rebuild ([#7274](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7274))
* Fixed VisualEditor running out of memory on some pages on MediaWiki 1.44 and later when `$smwgParserFeatures` includes `unstrip` ([#7259](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7259))
* Fixed property names with a trailing underscore or repeated spaces or underscores, such as `[[Troncon_::abc]]`, being stored as a separate property. They now name the same property as the tidied name, as page names do, and values that don't fit its type show an error ([#7258](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7258))
* Fixed queries for a property whose type comes from an extension that is no longer installed, such as Maps, breaking the page and stopping `rebuildData`. They now show an error that names the type ([#7262](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7262))
* Fixed the property statistics being emptied on wikis with a SPARQL store ([#7242](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7242))

## For developers

* Added the hook handlers `ContentAlterParserOutput` and `GetDoubleUnderscoreIDs`, `MagicWordsFinder::getBehaviourSwitchIds()` and `ParserData::PARTS_ID`. `ParserAfterTidy`'s constructor takes a `NamespaceExaminer`, a `LoggerInterface` and a `PageCompleter`, and the `SMW::Parser::ParserAfterTidyPropertyAnnotationComplete` hook also runs for Parsoid output. Removed `SQLStore\Installer\ParserExaminer`, added in 7.4.1 ([#7259](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7259))
* Deprecated `ArticlePurge::CACHE_NAMESPACE`: a purge no longer leaves an entry under it, and an entry set there no longer makes SMW store the data of the next parse ([GHSA-jvgr-fxxr-hmxp](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-jvgr-fxxr-hmxp))
* `EditProtectionUpdater`'s constructor and `ServicesFactory::newEditProtectionUpdater()` require the user whose save may change the page's protection, as a `UserIdentity`; with `null`, no one may. They no longer fall back to the request's user ([GHSA-92hc-9crr-rrm9](https://github.com/SemanticMediaWiki/SemanticMediaWiki/security/advisories/GHSA-92hc-9crr-rrm9))
* Removed `LocalLanguage::getNamespaces()` and `LocalLanguage::getNamespaceAliases()`: use MediaWiki's `Language::getNamespaces()` and `Language::getNamespaceAliases()`, which now include the SMW namespaces ([#7239](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7239))
* Deprecated `LocalLanguage::getPropertyLabelList()`, `JsonContentsFileReader::skipCache()` and `JsonContentsFileReader::writeByLanguageCode()`, for removal in the next major release. `JsonContentsFileReader::readByLanguageCode()` no longer has a `$readFromFile` parameter ([#7244](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7244))
* `PropertyStatisticsRebuilder` and `MaintenanceFactory::newPropertyStatisticsRebuilder()` take an `SQLStore` instead of any store ([#7242](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7242))
* Extensions that change text through parser hooks during message parses no longer see the plain-text cells of `Special:Ask` tables ([#7219](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7219))
* SMW defers its updates through MediaWiki's `DeferredUpdates`. Deprecated `CallableUpdate`, `TransactionalCallableUpdate`, `ServicesFactory::newDeferredCallableUpdate()`, `ServicesFactory::newDeferredTransactionalCallableUpdate()`, `SQLStoreFactory::newDeferredCallableCachedListLookupUpdate()`, `DataUpdater::runUpdate()` (use `doUpdate()`), `PageUpdater::waitOnTransactionIdle()` (use `markAsPending()`) and `PageUpdater::setOrigin()`, which no longer has an effect ([#7273](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7273))
* Job classes extending `SMW\MediaWiki\Job` no longer get MediaWiki's root job deduplication; override `hasRootJobParams()` to keep it. Deprecated `SMW\MediaWiki\Job::newRootJobParams()` ([#7271](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7271))

## Upgrading

Before upgrading a wiki whose content language is not English:

* Update gadgets, bots and scripts that compare against a translated canonical namespace name, such as `Attribut`, to
  use the English name, such as `Property`.
* If the wiki, or any of its pages, uses one of the languages listed in
  [#7241](https://github.com/SemanticMediaWiki/SemanticMediaWiki/pull/7241), check that none of your properties has a
  name that is now built in, such as `Datum` on a `gsw` wiki. Such a property gives way to the built-in one.

After getting the new version as described below:

1. Run [update.php](https://www.mediawiki.org/wiki/Manual:Update.php).
2. If `$wgLocalisationCacheConf['manualRecache']` is set, run [rebuildLocalisationCache.php](https://www.mediawiki.org/wiki/Manual:RebuildLocalisationCache.php).
3. If the wiki's content language is not English, run [namespaceDupes.php](https://www.mediawiki.org/wiki/Manual:NamespaceDupes.php). If it lists pages that the new namespace
   names hide, such as `Attribut:X` on a Luxembourgish wiki, run `php maintenance/run.php namespaceDupes.php --fix`.
4. If your wiki uses `pt` or `pt-br` and its properties should keep their current type, run
   `php maintenance/run.php SemanticMediaWiki:keepPortugueseUriTypes`, check the properties it lists, then run it again
   with `--apply`. Change the type of the properties it lists as "Edit manually" by hand. Do this before step 5.
5. Run `php maintenance/run.php SemanticMediaWiki:rebuildData`, so that stored dates and annotations are read again.
   Wikis whose content language is not English need this, and so do wikis with pages in other languages, Date
   properties, a SPARQL store or property names with trailing or repeated underscores, wikis that ran MediaWiki 1.47
   with Parsoid, wikis where a property changed again before the job queue had updated its pages, and wikis where
   pages were moved over existing pages; if unsure, run it. Afterwards, `Special:ProcessingErrorList` lists the values
   that now give an error.
6. If the wiki caches concepts and has a concept that redirects to another concept, run
   `php maintenance/run.php SemanticMediaWiki:rebuildConceptCache --create`. If you rebuild concept caches on a schedule
   with `--update`, drop that option: it skips the caches that a change of a concept's definition now resets.
7. If the wiki changes the texts of `#smwdoc` tables with pages such as `MediaWiki:Validator-type-string`, move them to
   the `Smw-validator-` names, such as `MediaWiki:Smw-validator-type-string`.
8. If `LocalSettings.php` sets `$smwgEnabledDeferredUpdate`, remove it: it no longer has an effect.

**Get the new version via Composer:**

* Step 1: if you are upgrading from SMW older than 7.0.0, ensure the SMW version in `composer.local.json` is `^7.5.0`
* Step 2: run composer in your MediaWiki directory: `composer update --no-dev --optimize-autoloader`

**Get the new version via Git:**

This is only for those who have installed SMW via Git.

* Step 1: do a `git pull` in the SemanticMediaWiki directory
* Step 2: run `composer update --no-dev --optimize-autoloader` in the MediaWiki directory
