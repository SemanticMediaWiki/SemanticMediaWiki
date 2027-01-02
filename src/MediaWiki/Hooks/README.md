[Hooks][hooks] are so-called event handlers that allow custom code to be executed. Semantic MediaWiki (SMW) uses several of those hooks to enable specific process logic to be integrated with MediaWiki. SMW currently uses the following hooks:

#### ArticlePurge
ArticlePurge is executed during a manual purge action of an article and, depending on `$smwgAutoRefreshOnPurge`, updates the page's stored data from its own revision. A web request that purges only that page also renders it into the parser cache before responding, for the reload that follows, and the store update purges that rendering only when the page's queries can show the change.

#### BeforePageDisplay
BeforePageDisplay allows last minute changes to the output page and is being used to render a ExportRDF link into each individual article.

#### InternalParseBeforeLinks
InternalParseBeforeLinks is used to process and expand text content, and in case of SMW it is used to identify and resolve the property annotation syntax ([[link::syntax]]), returning a modified content component and storing annotations within the ParserOutput object.

#### LinksUpdate
LinksUpdate is called at the start of LinksUpdate and hands a copy of the page's data to the refresh of a page purged in the same request, which then needs no parse of its own.

#### LinksUpdateComplete
LinksUpdateComplete is called at the end of LinksUpdate and is being used to initiate a store update for data that were held by the ParserOutput object, unless the refresh of a page purged in the same request has stored them. A null edit of a wikitext page stores its data again although that of the revision is stored already. When MediaWiki cached the rendering in the same request, as after an edit, the update purges it only when its queries can show the change.

#### ParserCacheSaveComplete
ParserCacheSaveComplete is called after a ParserOutput was saved to the parser cache and, like LinksUpdate, hands a copy of the page's data to the refresh of a page purged in the same request.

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
