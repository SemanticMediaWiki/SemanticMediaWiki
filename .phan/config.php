<?php
$config = require __DIR__ . '/../vendor/mediawiki/mediawiki-phan-config/src/config.php';

$config['minimum_target_php_version'] = '8.1';

$config['suppress_issue_types'] = array_merge(
	$config['suppress_issue_types'],
	[
		// Both local and global vendor directories have to be analysed
		'PhanRedefinedClassReference',
		'PhanRedefinedExtendedClass',
		'PhanRedefinedInheritedInterface',
		'PhanRedefinedUsedTrait',
	]
);

$config['plugins'][] = __DIR__ . '/plugins/UndeclaredMethodPlugin.php';

if ( is_dir( 'vendor' ) ) {
	$config['directory_list'][] = 'vendor';
	$config['exclude_analysis_directory_list'][] = 'vendor';
}

return $config;
