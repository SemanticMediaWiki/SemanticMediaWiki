<?php

namespace Elasticsearch;

/**
 * The parts of the optional elasticsearch/elasticsearch library that SMW uses.
 *
 * @method mixed bulk( array $params = [] )
 * @method mixed cat()
 * @method mixed count( array $params = [] )
 * @method mixed delete( array $params )
 * @method mixed exists( array $params )
 * @method mixed explain( array $params )
 * @method mixed get( array $params )
 * @method mixed index( array $params )
 * @method mixed indices()
 * @method mixed info( array $params = [] )
 * @method mixed ingest()
 * @method mixed mget( array $params )
 * @method mixed nodes()
 * @method mixed ping( array $params = [] )
 * @method mixed search( array $params = [] )
 * @method mixed update( array $params )
 */
class Client {
}

class ClientBuilder {
	public static function fromConfig( array $config, bool $quiet = false ): Client {
	}

	public static function singleHandler() {
	}
}
