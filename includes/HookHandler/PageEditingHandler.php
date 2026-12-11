<?php

/**
 * WikiLambda handler for hooks which alter page editing
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\HookHandler;

use MediaWiki\Api\ApiMessage;
use MediaWiki\Config\Config;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractContentUtils;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContent;
use MediaWiki\Extension\WikiLambda\Authorization\ZObjectAuthorization;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\WikiLambdaMode;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContent;
use MediaWiki\Extension\WikiLambda\ZObjects\ZFunction;
use MediaWiki\Extension\WikiLambda\ZObjects\ZObject;
use MediaWiki\Extension\WikiLambda\ZObjects\ZTypedList;
use MediaWiki\Extension\WikiLambda\ZObjectStore;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\Linker\LinkTarget;
use MediaWiki\Revision\RenderedRevision;
use MediaWiki\Revision\RevisionLookup;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;
use MediaWiki\User\UserFactory;
use MediaWiki\User\UserIdentity;
use StatusValue;
use Wikimedia\Message\MessageSpecifier;
use Wikimedia\Rdbms\IDBAccessObject;

class PageEditingHandler implements
	\MediaWiki\Title\Hook\NamespaceIsMovableHook,
	\MediaWiki\Storage\Hook\MultiContentSaveHook,
	\MediaWiki\Permissions\Hook\GetUserPermissionsErrorsHook
{
	public function __construct(
		private readonly Config $config,
		private readonly ZObjectStore $zObjectStore,
		private readonly WikiLambdaMode $mode,
		private readonly RevisionLookup $revisionLookup,
		private readonly UserFactory $userFactory,
		private readonly ZObjectAuthorization $zObjectAuthorization
	) {
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/NamespaceIsMovable
	 * @inheritDoc
	 */
	public function onNamespaceIsMovable( $index, &$result ) {
		// For Repo Mode:
		if ( $this->mode->isRepo() ) {
			// If Repo Mode is enabled, NS_MAIN will always be ZObject content
			if ( $index === NS_MAIN ) {
				$result = false;
				// Over-ride any other extensions which might have other ideas
				return false;
			}
		}

		// For Abstract Mode:
		if ( $this->mode->isAbstract() ) {
			foreach ( $this->config->get( 'WikiLambdaAbstractNamespaces' ) as $configuredIndex ) {
				if ( $index === $configuredIndex ) {
					// NOTE: If we want to later support moving abstract content pages (e.g. draft-to-main), we'll
					// need to adjust this.
					$result = false;
					// Over-ride any other extensions which might have other ideas
					return false;
				}
			}
		}
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/MultiContentSave
	 * @inheritDoc
	 */
	public function onMultiContentSave( $renderedRevision, $user, $summary, $flags, $hookStatus ) {
		// Abstract Mode is enabled
		if ( $this->mode->isAbstract() ) {
			$linkTarget = $renderedRevision->getRevision()->getPageAsLinkTarget();

			$configuredNamespaces = array_keys( $this->config->get( 'WikiLambdaAbstractNamespaces' ) );

			// If namespace is one of the Abstract Namespaces, check for title and content type
			if ( in_array( $linkTarget->getNamespace(), $configuredNamespaces, true ) ) {
				return $this->abstractContentSave( $linkTarget, $renderedRevision, $hookStatus );
			}
			// Abstract Mode but not an Abstract namespace: not our content
		}

		// Repo Mode is enabled
		if ( $this->mode->isRepo() ) {
			$linkTarget = $renderedRevision->getRevision()->getPageAsLinkTarget();

			// If namespace is Main (ZObjects) check title, content type and validity:
			if ( $linkTarget->inNamespace( NS_MAIN ) ) {
				return $this->repoContentSave( $linkTarget, $renderedRevision, $user, $hookStatus );
			}
			// Repo Mode but not Main namespace: not our content
		}

		// Nothing for us to do
	}

	/**
	 * Given a page being saved on Repo Enabled mode and in the Main namespace,
	 * this method makes sure that:
	 * * the title is well formed (is a ZObject Id),
	 * * the content is of the right kind (ZObjectContent),
	 * * the content passes validation checks,
	 * * the user has the rights for the change,
	 * * an NLG Function or a call to one can be dispatched, and
	 * * the labels don't clash with existing ones
	 *
	 * @param LinkTarget $linkTarget
	 * @param RenderedRevision $renderedRevision
	 * @param UserIdentity $user
	 * @param StatusValue $hookStatus
	 * @return bool
	 */
	private function repoContentSave( $linkTarget, $renderedRevision, $user, $hookStatus ): bool {
		$zid = $linkTarget->getDBkey();
		if ( !ZObjectUtils::isValidZObjectReference( $zid ) ) {
			// Title not valid; exit with error
			$hookStatus->fatal( 'wikilambda-invalidzobjecttitle', $zid );
			return false;
		}

		$content = $renderedRevision->getRevision()->getSlots()->getContent( SlotRecord::MAIN );

		if ( !( $content instanceof ZObjectContent ) ) {
			// Not the right type of content; exit with error
			$hookStatus->fatal( 'wikilambda-invalidcontenttype' );
			return false;
		}

		if ( !$content->isValid() ) {
			// Repo content not valid; exit with error
			$hookStatus->fatal( 'wikilambda-invalidzobject' );
			return false;
		}

		// (T443036) Core can save without ZObjectStore, e.g. for an undo, so check the rights here too.
		$parentId = $renderedRevision->getRevision()->getParentId();
		$parentContent = $parentId
			? $this->revisionLookup->getRevisionById( $parentId, IDBAccessObject::READ_LATEST )?->getContent(
				SlotRecord::MAIN, RevisionRecord::RAW
			)
			: null;
		$authorizationStatus = $this->zObjectAuthorization->authorize(
			$parentContent instanceof ZObjectContent ? $parentContent : null,
			$content,
			$this->userFactory->newFromUserIdentity( $user ),
			Title::newFromLinkTarget( $linkTarget )
		);
		if ( !$authorizationStatus->isValid() ) {
			$hookStatus->fatal( 'badaccess-group0' );
			return false;
		}

		$canDispatch = match ( $content->getZType() ) {
			ZTypeRegistry::Z_NLG_FUNCTION => $this->checkNlgFunctionSignatures( $content, $hookStatus ),
			ZTypeRegistry::Z_IMPLEMENTATION => $this->checkCompositionUsesNoNlgFunction( $content, $hookStatus ),
			default => true,
		};
		if ( !$canDispatch ) {
			return false;
		}

		// (T260751) Ensure uniqueness of type / label / language triples on save.
		$newLabels = $content->getLabels()->getValueAsList();

		if ( $newLabels === [] ) {
			// Unlabelled; don't error.
			return true;
		}

		$clashes = $this->zObjectStore->findZObjectLabelConflicts(
			$zid,
			$content->getZType(),
			$newLabels
		);

		if ( $clashes === [] ) {
			// No clashes; success
			return true;
		}

		// Label clashes found; exit with error
		foreach ( $clashes as $language => $clash_zid ) {
			$hookStatus->fatal( 'wikilambda-labelclash', $clash_zid, $language );
		}
		return false;
	}

	/**
	 * Dispatch calls a Function of a Z81/NLG Function in its place, so the default and each
	 * option's Function must take the same argument types, in the same order, and return
	 * the same type.
	 * TODO (T448979): Also check the NLG Functions that use a Function when the Function is saved.
	 *
	 * @param ZObjectContent $content
	 * @param StatusValue $hookStatus
	 * @return bool
	 */
	private function checkNlgFunctionSignatures( ZObjectContent $content, StatusValue $hookStatus ): bool {
		$nlgFunction = $content->getInnerZObject();
		$functionZids = [ $nlgFunction->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_DEFAULT )->getZValue() ];
		$options = $nlgFunction->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_OPTIONS );
		'@phan-var ZTypedList $options';
		foreach ( $options->getAsArray() as $option ) {
			$functionZids[] = $option->getValueByKey( ZTypeRegistry::Z_NLG_OPTION_FUNCTION )->getZValue();
		}

		$arguments = $nlgFunction->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_ARGUMENTS );
		'@phan-var ZTypedList $arguments';
		$signature = self::getSignature(
			$arguments->getAsArray(),
			$nlgFunction->getValueByKey( ZTypeRegistry::Z_NLG_FUNCTION_RETURN_TYPE )
		);

		$matches = true;
		foreach ( array_unique( $functionZids ) as $functionZid ) {
			$function = $this->zObjectStore->fetchZObject( $functionZid );
			$innerFunction = $function ? $function->getInnerZObject() : null;
			if ( !( $innerFunction instanceof ZFunction ) || self::getSignature(
				$innerFunction->getArgumentDeclarations(),
				$innerFunction->getValueByKey( ZTypeRegistry::Z_FUNCTION_RETURN_TYPE )
			) !== $signature ) {
				$hookStatus->fatal( 'wikilambda-nlg-function-signature-mismatch', $functionZid );
				$matches = false;
			}
		}
		return $matches;
	}

	/**
	 * @param ZObject[] $arguments
	 * @param ZObject|null $returnType
	 * @return string The argument types in order, and the return type, serialised
	 */
	private static function getSignature( array $arguments, ?ZObject $returnType ): string {
		return json_encode( [
			array_map(
				static fn ( ZObject $argument ) =>
					$argument->getValueByKey( ZTypeRegistry::Z_ARGUMENTDECLARATION_TYPE )?->getSerialized(),
				$arguments
			),
			$returnType?->getSerialized()
		] );
	}

	/**
	 * The orchestrator runs the composition of an Implementation without WikiLambda, so it
	 * cannot dispatch a Z81/NLG Function in one, whether it is called or passed as a value.
	 *
	 * @param ZObjectContent $content
	 * @param StatusValue $hookStatus
	 * @return bool
	 */
	private function checkCompositionUsesNoNlgFunction( ZObjectContent $content, StatusValue $hookStatus ): bool {
		$composition = $content->getInnerZObject()->getValueByKey( ZTypeRegistry::Z_IMPLEMENTATION_COMPOSITION );
		$nlgFunctionZids = $composition ? $this->zObjectStore->fetchNlgFunctionZids() : [];
		if ( !$nlgFunctionZids ) {
			return true;
		}

		$usedNlgFunctionZids = array_intersect(
			ZObjectUtils::getRequiredZids( $composition->getSerialized() ),
			$nlgFunctionZids
		);
		foreach ( $usedNlgFunctionZids as $nlgFunctionZid ) {
			$hookStatus->fatal( 'wikilambda-nlg-function-in-composition', $nlgFunctionZid );
		}
		return !$usedNlgFunctionZids;
	}

	/**
	 * Given a page being saved on Abstract Enabled mode, and in an Abstract namespace,
	 * this method makes sure that:
	 * * the title is well formed (is a Wikidata Item Qid), and
	 * * the content is of the right kind (AbstractWikiContent).
	 *
	 * @param LinkTarget $linkTarget
	 * @param RenderedRevision $renderedRevision
	 * @param StatusValue $hookStatus
	 * @return bool
	 */
	private function abstractContentSave( $linkTarget, $renderedRevision, $hookStatus ): bool {
		$qid = $linkTarget->getDBkey();
		if ( !AbstractContentUtils::isValidWikidataItemReference( $qid ) ) {
			// Title not valid; exit with error
			$hookStatus->fatal( 'wikilambda-abstract-error-invalid-title', $qid );
			return false;
		}

		$content = $renderedRevision->getRevision()->getSlots()->getContent( SlotRecord::MAIN );

		if ( !( $content instanceof AbstractWikiContent ) ) {
			// Not the right type of content; exit with error
			$hookStatus->fatal( 'wikilambda-abstract-error-invalid-content' );
			return false;
		}

		// Initial checks passed for Abstract Content;
		// Final checks on AbstractWikiContent validity will be done later, when
		// PageUpdater::makeNewRevision calls ContentHandler::validateSave
		return true;
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/getUserPermissionsErrors
	 * @inheritDoc
	 */
	public function onGetUserPermissionsErrors( $title, $user, $action, &$result ) {
		// TODO (T362234): Is there a nicer way of getting 'all change actions'?
		$knownBlockedActions = [ 'create', 'edit', 'upload' ];
		if ( !in_array( $action, $knownBlockedActions, true ) ) {
			// Not an action we care about; nothing for us to do.
			return;
		}

		// Repo Mode is enabled
		if ( $this->mode->isRepo() ) {
			if ( $title->inNamespace( NS_MAIN ) ) {
				// Main namespace; check for errors in Repo content and exit
				return $this->getRepoUserPermissionsErrors( $title, $result );
			}
		}

		// Abstract Mode is enabled
		if ( $this->mode->isAbstract() ) {
			$configuredNamespaces = array_keys( $this->config->get( 'WikiLambdaAbstractNamespaces' ) );
			if ( in_array( $title->getNamespace(), $configuredNamespaces, true ) ) {
				// Abstract Wiki namespace; check for errors in Abstract content and exit
				return $this->getAbstractUserPermissionsErrors( $title, $result );
			}
		}

		// Nothing for us to do
	}

	/**
	 * For change actions over Repo content (Repo mode enabled, and Main namespace),
	 * check title validity.
	 *
	 * NOTE: We don't do per-user rights checks here; that's left to ZObjectAuthorization
	 *
	 * @param Title $title Title being checked against
	 * @param array|string|MessageSpecifier &$result User permissions error to add.
	 * @return bool|void True or no return value to continue or false to abort
	 */
	private function getRepoUserPermissionsErrors( $title, &$result ) {
		$zid = $title->getDBkey();

		if ( !ZObjectUtils::isValidZObjectReference( $zid ) ) {
			// ZObject content, but title is not a valid Zid; return error
			$result = ApiMessage::create(
				wfMessage( 'wikilambda-invalidzobjecttitle', $zid ),
				'wikilambda-invalidzobjecttitle'
			);
			return false;
		}

		return true;
	}

	/**
	 * For change actions over Abstract content (Abstract mode enabled, and Abstract namespace),
	 * check title validity.
	 *
	 * @param Title $title Title being checked against
	 * @param array|string|MessageSpecifier &$result User permissions error to add.
	 * @return bool|void True or no return value to continue or false to abort
	 */
	private function getAbstractUserPermissionsErrors( $title, &$result ) {
		$qid = $title->getDBkey();

		if ( !AbstractContentUtils::isValidWikidataItemReference( $qid ) ) {
			// Abstract Wiki content, but title is not a Wikidata Item Id; return error
			$result = ApiMessage::create( wfMessage( 'wikilambda-abstract-error-invalid-title', $qid ) );
			return false;
		}

		return true;
	}

}
