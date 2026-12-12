<?php

namespace lloc\Msls\ContentImport\Importers;

use lloc\Msls\ContentImport\Importers\PostThumbnail\Linking;

class PostThumbnailImporters extends ImportersBaseFactory {

	const TYPE = 'post-thumbnail';

	/**
	 * @var array<string, class-string<Importer>>
	 */
	protected array $importers_map = array(
		Linking::TYPE => Linking::class,
	);

	/**
	 * Returns the label of the content type this factory imports.
	 *
	 * @return string
	 */
	protected function name(): string {
		return __( 'Featured Image', 'multisite-language-switcher' );
	}
}
