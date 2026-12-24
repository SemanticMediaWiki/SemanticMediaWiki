<?php

namespace SMW;

/**
 * @license GPL-2.0-or-later
 * @since 3.0
 *
 * @author mwjames
 */
class Enum {

	/**
	 * Option that allows to suspend the page purge
	 */
	const OPT_SUSPEND_PURGE = 'smw.opt.suspend.purge';

	/**
	 * The keys of the properties whose changes the cached rendering of the page cannot show, so that their changes alone
	 * leave it in the cache
	 *
	 * @since 7.5.3
	 */
	const OPT_UNSHOWN_PROPERTIES = 'smw.opt.unshown.properties';

	/**
	 * Indicates to purge an associated parser cache
	 */
	const PURGE_ASSOC_PARSERCACHE = 'smw.purge.assoc.parsercache';

	/**
	 * Indicates whether to proceed with the cache warming or not
	 */
	const SUSPEND_CACHE_WARMUP = 'smw.suspend.cache.warmup';

	/**
	 * Indicates whether the operation expects a forced update or not.
	 */
	const FORCED_UPDATE = 'smw/forced_update';
}
