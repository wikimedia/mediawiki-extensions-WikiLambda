<?php
/**
 * WikiLambda hooks to tag the Abstract Articles that start as a copy of another article.
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\HookHandler;

use MediaWiki\Api\ApiBase;
use MediaWiki\Api\ApiEditPage;
use MediaWiki\Api\Hook\APIGetAllowedParamsHook;
use MediaWiki\ChangeTags\Hook\ChangeTagsListActiveHook;
use MediaWiki\ChangeTags\Hook\ListDefinedTagsHook;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\WikiLambda\WikiLambdaMode;
use MediaWiki\RecentChanges\Hook\RecentChange_saveHook;
use MediaWiki\RecentChanges\RecentChange;
use MediaWiki\Title\Title;
use Wikimedia\ParamValidator\ParamValidator;

/**
 * (T442013) When the Abstract editor publishes a new article that is a copy of another
 * article, it gives the copied article in the 'abstractwikiclonefrom' parameter of
 * action=edit. The edit that creates the article then gets the abstractwiki-copy tag,
 * so that copies can be found with the tag filter. The edit summary names the copied article.
 */
class AbstractCopyTagHooks implements
	APIGetAllowedParamsHook,
	ChangeTagsListActiveHook,
	ListDefinedTagsHook,
	RecentChange_saveHook
{

	public const PARAM_CLONE_FROM = 'abstractwikiclonefrom';

	public const TAG = 'abstractwiki-copy';

	public function __construct(
		private readonly WikiLambdaMode $mode
	) {
	}

	/**
	 * Add the 'abstractwikiclonefrom' parameter to action=edit.
	 *
	 * @param ApiBase $module
	 * @param array &$params
	 * @param int $flags
	 */
	public function onAPIGetAllowedParams( $module, &$params, $flags ) {
		if ( !( $module instanceof ApiEditPage ) || !$this->mode->isAbstract() ) {
			return;
		}
		$params[ self::PARAM_CLONE_FROM ] = [
			ParamValidator::PARAM_TYPE => 'title',
			ApiBase::PARAM_HELP_MSG => 'apihelp-edit-param-abstractwikiclonefrom',
		];
	}

	/**
	 * @param string[] &$tags
	 */
	public function onListDefinedTags( &$tags ) {
		$this->addTag( $tags );
	}

	/**
	 * @param string[] &$tags
	 */
	public function onChangeTagsListActive( &$tags ) {
		$this->addTag( $tags );
	}

	/**
	 * Copies are only made on the abstract wiki, so only it has the tag.
	 *
	 * @param string[] &$tags
	 */
	private function addTag( array &$tags ): void {
		if ( $this->mode->isAbstract() ) {
			$tags[] = self::TAG;
		}
	}

	/**
	 * Tag the edit that creates a new Abstract Article as a copy of another Abstract Article.
	 *
	 * @param RecentChange $recentChange
	 */
	public function onRecentChange_save( $recentChange ) {
		if ( !$this->mode->isAbstract() || $recentChange->getAttribute( 'rc_source' ) !== RecentChange::SRC_NEW ) {
			return;
		}

		// Like VisualEditor and DiscussionTools, read the edit request, which this hook does not get
		$rawSourceTitle = RequestContext::getMain()->getRequest()->getText( self::PARAM_CLONE_FROM );
		if ( $rawSourceTitle === '' ) {
			return;
		}

		$targetTitle = Title::castFromPageReference( $recentChange->getPage() );
		$sourceTitle = Title::newFromText( $rawSourceTitle );
		if (
			!$targetTitle || !$sourceTitle ||
			$targetTitle->getContentModel() !== CONTENT_MODEL_ABSTRACT ||
			$sourceTitle->equals( $targetTitle ) ||
			!$sourceTitle->exists() ||
			$sourceTitle->getContentModel() !== CONTENT_MODEL_ABSTRACT
		) {
			return;
		}

		$recentChange->addTags( self::TAG );
	}
}
