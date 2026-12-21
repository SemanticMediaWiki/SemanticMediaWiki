[Hooks][hooks] are so-called event handlers that allow custom code to be executed. Semantic MediaWiki (SMW) uses several of those hooks to enable specific process logic to be integrated with MediaWiki. SMW currently uses the following hooks:

#### ArticlePurge
ArticlePurge is executed during a manual purge action of an article and, depending on `$smwgAutoRefreshOnPurge`, updates the page's stored data from its own revision.

#### BeforePageDisplay
BeforePageDisplay allows last minute changes to the output page and is being used to render a ExportRDF link into each individual article.

#### InternalParseBeforeLinks
InternalParseBeforeLinks is used to process and expand text content, and in case of SMW it is used to identify and resolve the property annotation syntax ([[link::syntax]]), returning a modified content component and storing annotations within the ParserOutput object.

#### LinksUpdateComplete
LinksUpdateComplete is called at the end of LinksUpdate and is being used to initiate a store update for data that were held by the ParserOutput object.

#### PageSaveComplete
PageSaveComplete is called after a page is saved, null edits included, and records who saved the revision, so that only the store update of that save may change the page's protection from an `Is edit protected` annotation.

#### RevisionFromEditComplete
RevisionFromEditComplete called when a new revision was inserted due to an edit and used to update the ParserOuput with the latests special property annotation.

#### ParserAfterTidy
ParserAfterTidy is used to re-introduce content and update base annotations (e.g. special properties, categories etc.).

#### SpecialStatsAddExtra
SpecialStatsAddExtra is used to add additional statistic being shown at Special:Statistics.

#### SkinAfterContent
Extend the display with content from the Factbox.

#### OutputPageParserOutput
Rendering the Factbox and updating the FactboxCache.

#### PageMoveComplete
Update the Store after an article has been deleted.

#### ResourceLoaderGetConfigVars

#### GetPreferences

#### SkinTemplateNavigation::Universal

[hooks]: https://www.mediawiki.org/wiki/Hooks "Manual:Hooks"
