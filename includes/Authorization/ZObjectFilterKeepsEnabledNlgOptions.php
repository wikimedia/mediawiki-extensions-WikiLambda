<?php
/**
 * WikiLambda ZObject Authorization Filter: Keeps Enabled NLG Options
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Authorization;

use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContent;
use MediaWiki\Extension\WikiLambda\ZObjects\ZTypedList;
use MediaWiki\Title\Title;

class ZObjectFilterKeepsEnabledNlgOptions implements ZObjectFilter {

	/**
	 * ZObject filter that checks whether an edit of a Z81/NLG Function keeps its enabled
	 * options, in the same order. If so, the edit does not change which Function a call
	 * selects; it only adds, changes or removes disabled options.
	 *
	 * @param ZObjectContent $fromContent
	 * @param ZObjectContent $toContent
	 * @param Title $title
	 * @param array $args
	 * @return bool
	 */
	public static function pass( $fromContent, $toContent, $title, $args = [] ): bool {
		return self::getEnabledOptions( $fromContent ) === self::getEnabledOptions( $toContent );
	}

	/**
	 * @param ZObjectContent $content
	 * @return string[] The enabled options, serialised
	 */
	private static function getEnabledOptions( ZObjectContent $content ): array {
		$options = $content->getInnerZObject()->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_OPTIONS );
		if ( !( $options instanceof ZTypedList ) ) {
			return [];
		}
		$enabledOptions = [];
		foreach ( $options->getAsArray() as $option ) {
			if ( $option->getValueByKey( ZTypeRegistry::Z_NLG_OPTION_ENABLED )?->getZValue()
				=== ZTypeRegistry::Z_BOOLEAN_TRUE
			) {
				$enabledOptions[] = json_encode( $option->getSerialized() );
			}
		}
		return $enabledOptions;
	}
}
