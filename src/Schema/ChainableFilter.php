<?php

namespace SMW\Schema;

/**
 * Every chainable filter must also have the following method, although this
 * interface does not declare it:
 *
 * @method array getLog()
 *
 * @license GPL-2.0-or-later
 * @since 3.2
 *
 * @author mwjames
 */
interface ChainableFilter extends SchemaFilter {

	/**
	 * Identifies the filter by name.
	 *
	 * @since 3.2
	 *
	 * @return string
	 */
	public function getName(): string;

	/**
	 * Inject a filter as a node to build a decision tree by chaining together
	 * different filters so that each "root" returns matches for next node to
	 * continue to restrict the match pool.
	 *
	 * @since 3.2
	 *
	 * @param SchemaFilter $nodeFilter
	 */
	public function setNodeFilter( SchemaFilter $nodeFilter );

}
