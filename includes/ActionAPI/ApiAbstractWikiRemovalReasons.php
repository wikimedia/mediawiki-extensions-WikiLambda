<?php
/**
 * WikiLambda Abstract Wiki removal reasons API
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\ActionAPI;

use MediaWiki\Api\ApiBase;
use MediaWiki\Api\ApiMain;
use MediaWiki\CommentStore\CommentStore;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRemovalReasonStore;
use MediaWiki\Extension\WikiLambda\HttpStatus;
use MediaWiki\Extension\WikiLambda\WikiLambdaMode;
use MediaWiki\Title\TitleFactory;
use Wikimedia\ParamValidator\ParamValidator;
use Wikimedia\ParamValidator\TypeDef\StringDef;

/**
 * Keeps the reasons why the user removes an article in the opted-in articles form, so that
 * the save of the form can log them.
 */
class ApiAbstractWikiRemovalReasons extends ApiBase {

	public function __construct(
		ApiMain $mainModule,
		string $moduleName,
		private readonly WikiLambdaMode $mode,
		private readonly AbstractWikiRemovalReasonStore $removalReasonStore,
		private readonly TitleFactory $titleFactory
	) {
		parent::__construct( $mainModule, $moduleName );
	}

	/**
	 * @see ApiBase::execute()
	 * @inheritDoc
	 */
	public function execute() {
		if ( !$this->mode->isAbstractClient() ) {
			$this->dieWithError(
				[ 'apierror-abstractwiki_removal_reasons-not-enabled' ],
				null, null, HttpStatus::NOT_IMPLEMENTED
			);
		}

		// Only a user who can save the list can give reasons for a save of it.
		$this->checkTitleUserPermissions(
			$this->titleFactory->makeTitle( NS_MEDIAWIKI, 'AbstractWikiOptedInArticles.json' ),
			'edit'
		);

		$params = $this->extractRequestParams();
		$this->removalReasonStore->setReasons(
			$this->getUser(),
			$params[ 'titles' ],
			$params[ 'reasons' ],
			$params[ 'other' ]
		);
		$this->getResult()->addValue( null, $this->getModuleName(), [ 'success' => true ] );
	}

	/**
	 * @see ApiBase::isInternal()
	 * @inheritDoc
	 * @codeCoverageIgnore
	 */
	public function isInternal() {
		return true;
	}

	/**
	 * @see ApiBase::mustBePosted()
	 * @inheritDoc
	 */
	public function mustBePosted() {
		return true;
	}

	/**
	 * @see ApiBase::isWriteMode()
	 * @inheritDoc
	 */
	public function isWriteMode() {
		return true;
	}

	/**
	 * @see ApiBase::needsToken()
	 * @inheritDoc
	 */
	public function needsToken() {
		return 'csrf';
	}

	/**
	 * @see ApiBase::getAllowedParams()
	 * @inheritDoc
	 */
	protected function getAllowedParams(): array {
		return [
			'titles' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_ISMULTI => true,
				ParamValidator::PARAM_REQUIRED => true,
			],
			'reasons' => [
				ParamValidator::PARAM_TYPE => AbstractWikiRemovalReasonStore::REASONS,
				ParamValidator::PARAM_ISMULTI => true,
				ParamValidator::PARAM_REQUIRED => true,
			],
			'other' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
				// The text becomes the comment of the log entry.
				StringDef::PARAM_MAX_CHARS => CommentStore::COMMENT_CHARACTER_LIMIT,
			],
		];
	}

	/**
	 * @see ApiBase::getExamplesMessages()
	 * @inheritDoc
	 */
	protected function getExamplesMessages(): array {
		return [
			'action=abstractwiki_removal_reasons&titles=Douglas%20Adams&reasons=inaccurate|other'
				. '&other=Wrong%20birth%20date&token=123ABC'
				=> 'apihelp-abstractwiki_removal_reasons-example',
		];
	}
}
