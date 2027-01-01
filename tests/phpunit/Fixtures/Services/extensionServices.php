<?php

use SMW\DataItems\Blob;
use SMW\Services\ServicesFactory;

return [
	'ExtensionService' => static fn ( ServicesFactory $servicesFactory ) => new Blob( 'Foo' ),
];
