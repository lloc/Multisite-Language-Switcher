<?php

namespace lloc\Msls\ContentImport\Importers;

use lloc\Msls\ContentImport\Importers\PostFields\Duplicating;

class PostFieldsImporters extends ImportersBaseFactory {

	const TYPE = 'post-fields';

	/**
	 * @var array<string, class-string<Importer>>
	 */
	protected array $importers_map = array(
		Duplicating::TYPE => Duplicating::class,
	);

	/**
	 * Returns the label of the content type this factory imports.
	 *
	 * @return string
	 */
	protected function name(): string {
		return __( 'Post Fields', 'multisite-language-switcher' );
	}
}
