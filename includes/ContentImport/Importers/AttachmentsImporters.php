<?php

namespace lloc\Msls\ContentImport\Importers;

use lloc\Msls\ContentImport\Importers\Attachments\Linking;

class AttachmentsImporters extends ImportersBaseFactory {

	const TYPE = 'attachments';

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
		return __( 'Image Attachments', 'multisite-language-switcher' );
	}
}
