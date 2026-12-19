## SMW::Parser::ParserAfterTidyPropertyAnnotationComplete

* Since: 3.2
* Description: Provides a method to add additional `PropertyAnnotator` after the default annotators have run on a parsed page
* Reference class: [`PageCompleter.php`][PageCompleter.php]

### Signature

```php
use MediaWiki\MediaWikiServices;

MediaWikiServices::getInstance()->getHookContainer()->register( 'SMW::Parser::ParserAfterTidyPropertyAnnotationComplete', function( $propertyAnnotator, $parserOutput ) {

	$fooAnnotator = new FooAnnotator(
		$propertyAnnotator
	);

	$fooAnnotator->addAnnotation();

	return true;
} );
```

[PageCompleter.php]:https://github.com/SemanticMediaWiki/SemanticMediaWiki/blob/master/src/MediaWiki/PageCompleter.php
