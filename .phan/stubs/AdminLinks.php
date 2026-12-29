<?php

/**
 * The parts of the Admin Links extension that SMW uses.
 */
class ALTree {
	public function getSection( string $section_header ): ?ALSection {
	}

	public function addSection( ALSection $section, ?string $next_section_header = null ): void {
	}
}

class ALSection {
	public function __construct( string $header ) {
	}

	public function addRow( ALRow $row, ?string $next_row_name = null ): void {
	}
}

class ALRow {
	public function __construct( string $name ) {
	}

	public function addItem( ALItem $item, ?string $next_item_label = null ): void {
	}
}

class ALItem {
	public static function newFromSpecialPage( string $page_name ): self {
	}

	public static function newFromExternalLink( string $url, string $label ): self {
	}
}
