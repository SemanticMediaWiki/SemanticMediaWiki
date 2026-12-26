* Since: 3.0
* Description: Hook to process information about an entity where the clean-up has been finalized. The entity itself can
  remain when a page has it as a value or a query refers to it.
* Reference class: [`PropertyTableIdReferenceDisposer.php`][PropertyTableIdReferenceDisposer.php]

### Signature

```php
use MediaWiki\MediaWikiServices;
use SMW\Store;
use SMW\WikiPage;

MediaWikiServices::getInstance()->getHookContainer()->register( 'SMW::SQLStore::EntityReferenceCleanUpComplete', function( Store $store, $id, WikiPage $subject, $isRedirect ) {

	return true;
} );
```

## See also

- For a usage example, see the [`SemanticCite`](https://github.com/SemanticMediaWiki/SemanticCite) or [`SemanticExtraSpecialProperties`](https://github.com/SemanticMediaWiki/SemanticExtraSpecialProperties) extension

[PropertyTableIdReferenceDisposer.php]:https://github.com/SemanticMediaWiki/SemanticMediaWiki/blob/master/src/SQLStore/PropertyTableIdReferenceDisposer.php
