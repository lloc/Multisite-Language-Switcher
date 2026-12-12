<?php

namespace lloc\Msls\ContentImport\Importers;

use lloc\Msls\ContentImport\Importers\Terms\ShallowDuplicating;

class TermsImporters extends ImportersBaseFactory {

	const TYPE = 'terms';

	/**
	 * @var array<string, class-string<Importer>>
	 */
	protected array $importers_map = array(
		ShallowDuplicating::TYPE => ShallowDuplicating::class,
	);

	/**
	 * Returns the label of the content type this factory imports.
	 *
	 * @return string
	 */
	protected function name(): string {
		return __( 'Taxonomy Terms', 'multisite-language-switcher' );
	}
}
