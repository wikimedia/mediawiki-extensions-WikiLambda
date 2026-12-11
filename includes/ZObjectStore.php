<?php
/**
 * WikiLambda Data Access Object service
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda;

use Exception;
use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Content\ContentSerializationException;
use MediaWiki\Content\IContentHandlerFactory;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\WikiLambda\Cache\MemcachedWrapper;
use MediaWiki\Extension\WikiLambda\Registry\ZErrorTypeRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContent;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContentHandler;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectPage;
use MediaWiki\Extension\WikiLambda\ZObjects\ZPersistentObject;
use MediaWiki\Extension\WikiLambda\ZObjects\ZReference;
use MediaWiki\Extension\WikiLambda\ZObjects\ZResponseEnvelope;
use MediaWiki\Extension\WikiLambda\ZObjects\ZTypedList;
use MediaWiki\Json\FormatJson;
use MediaWiki\Language\MessageLocalizer;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use MediaWiki\Page\WikiPage;
use MediaWiki\Page\WikiPageFactory;
use MediaWiki\Permissions\Authority;
use MediaWiki\RecentChanges\RecentChange;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Revision\RevisionStore;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Storage\EditResult;
use MediaWiki\Storage\PageUpdater;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleArrayFromResult;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\User;
use MediaWiki\User\UserGroupManager;
use Psr\Log\LoggerInterface;
use Wikimedia\Rdbms\FakeResultWrapper;
use Wikimedia\Rdbms\IConnectionProvider;
use Wikimedia\Rdbms\IDBAccessObject;
use Wikimedia\Rdbms\IExpression;
use Wikimedia\Rdbms\IReadableDatabase;
use Wikimedia\Rdbms\IResultWrapper;
use Wikimedia\Rdbms\LikeValue;
use Wikimedia\Rdbms\SelectQueryBuilder;
use Wikimedia\Rdbms\Subquery;

class ZObjectStore {

	private MemcachedWrapper $zObjectCache;

	// NOTE: This constant hard-codes user-provided content as starting from 'Z10000'. Now that the
	// wiki has launched, change it will have unpredicatable effects.
	private const PREDEFINED_TOP_LIMIT = 'Z9999';

	public const ZOBJECT_CACHE_KEY_PREFIX = 'WikiLambdaObjectStorage';
	private const NLG_FUNCTION_ZIDS_CACHE_KEY_PREFIX = 'WikiLambdaNlgFunctionZids';
	public const TESTER_RESULT_CACHE_WRITE_INSERTED = 'inserted';
	public const TESTER_RESULT_CACHE_WRITE_STALE = 'stale';
	public const TESTER_RESULT_CACHE_WRITE_FAILED = 'failed';

	/**
	 * @param IConnectionProvider $dbProvider
	 * @param TitleFactory $titleFactory
	 * @param WikiPageFactory $wikiPageFactory
	 * @param RevisionStore $revisionStore
	 * @param IContentHandlerFactory $contentHandlerFactory
	 * @param UserGroupManager $userGroupManager
	 * @param LoggerInterface $logger
	 */
	public function __construct(
		private readonly IConnectionProvider $dbProvider,
		private readonly TitleFactory $titleFactory,
		private readonly WikiPageFactory $wikiPageFactory,
		private readonly RevisionStore $revisionStore,
		private readonly IContentHandlerFactory $contentHandlerFactory,
		private readonly UserGroupManager $userGroupManager,
		private readonly LoggerInterface $logger
	) {
		// Non-injected items
		$this->zObjectCache = WikiLambdaServices::getMemcachedWrapper();
	}

	/**
	 * Find next available ZID in the database to create a new ZObject
	 *
	 * @return string Next available ZID
	 */
	public function getNextAvailableZid(): string {
		// Intentionally use DB_PRIMARY as we need the latest data here.
		$dbr = $this->dbProvider->getPrimaryDatabase();

		$conditions = [
			'page_namespace' => NS_MAIN,
			'LENGTH( page_title ) > 5',
			$dbr->expr( 'page_title', IExpression::LIKE, new LikeValue( 'Z', $dbr->anyString() ) )
		];

		// First try, get zid of highest page_id, skipping predefined
		$latestZid = $dbr->newSelectQueryBuilder()
			->select( 'page_title' )
			->from( 'page' )
			->where( $conditions )
			->orderBy( 'page_id', SelectQueryBuilder::SORT_DESC )
			->caller( __METHOD__ )
			->fetchField();

		if ( $latestZid === false ) {
			$latestZid = self::PREDEFINED_TOP_LIMIT;
		}
		$targetZid = 'Z' . ( max( intval( substr( $latestZid, 1 ) ) + 1, 10000 ) );

		// Check if target zid already exists, just in case of general zid disarray
		// where the latest non-predefined zid is not the highest one
		$exists = $dbr->newSelectQueryBuilder()
			->select( 'COUNT(*)' )
			->from( 'page' )
			->where( $conditions )
			->andWhere( [ 'page_title' => $targetZid ] )
			->caller( __METHOD__ )
			->fetchField();

		// If Zid after latest added is available, return
		if ( !$exists ) {
			return $targetZid;
		}

		// If Zid after latest is not available, find Zid after highest one
		// NOTE: this operation is much more expensive, so we should only
		// perform it in the exceptional case that latestZid fails.
		$highestZid = $dbr->newSelectQueryBuilder()
			->select( 'page_title' )
			->from( 'page' )
			->where( $conditions )
			->orderBy( 'CAST(SUBSTR(page_title, 2) AS INTEGER)', SelectQueryBuilder::SORT_DESC )
			->caller( __METHOD__ )
			->fetchField();

		if ( $highestZid === false ) {
			$highestZid = self::PREDEFINED_TOP_LIMIT;
		}

		$this->logger->warning(
			__METHOD__ . ' at first got "{targetZid}" — exists; slower query gets: "Z{highestZid}".',
			[ 'targetZid' => $targetZid, 'highestZid' => $highestZid ]
		);

		$targetZid = 'Z' . ( max( intval( substr( $highestZid, 1 ) ) + 1, 10000 ) );

		return $targetZid;
	}

	/**
	 * Load a page revision from a given revision ID number.
	 * Returns null if no such revision can be found.
	 *
	 * @param int $id Revision ID of this revision
	 * @return RevisionRecord|null
	 */
	public function getRevisionById( int $id ): ?RevisionRecord {
		$revisionRecord = $this->revisionStore->getRevisionById( $id );
		return $revisionRecord;
	}

	/**
	 * Fetch the ZObject given its title and return it wrapped in a ZObjectContent object
	 *
	 * When a performer is supplied the content is read for that user's audience,
	 * so a RevisionDelete'd or suppressed revision they may not see yields false;
	 * internal/system callers pass no performer and read raw.
	 *
	 * TODO: Once the security fix is deployed, make the visibility audience
	 * explicit — an $audience parameter mirroring RevisionRecord::getContent(),
	 * so the ~22 internal/system callers state RAW deliberately — rather than
	 * inferring it from whether a performer is passed. Deferred to keep this
	 * patch minimal; do it under regular code review.
	 *
	 * @param Title $title The ZObject to fetch
	 * @param int|null $requestedRevision The revision ID of the page to fetch. If unset, the latest is returned.
	 * @param Authority|null $performer User to check deletion/suppression visibility for, if any
	 * @return ZObjectContent|bool Found ZObject
	 */
	public function fetchZObjectByTitle( Title $title, ?int $requestedRevision = null, ?Authority $performer = null ) {
		if ( $requestedRevision ) {
			$revision = $this->revisionStore->getRevisionByTitle( $title, $requestedRevision, 0 );
		} else {
			$revision = $this->revisionStore->getKnownLatestRevision( $title );
		}

		if ( !$revision ) {
			// Return false: We should not throw exceptions that trigger more fetches (ZErrorException)
			return false;
		}

		// NOTE: Hard-coding use of MAIN slot; if we're going the MCR route, we may wish to change this (or not).
		// Honour deletion/suppression for a specific user; null-fail if they may not see it.
		$audience = $performer ? RevisionRecord::FOR_THIS_USER : RevisionRecord::RAW;
		return $revision->getContent( SlotRecord::MAIN, $audience, $performer ) ?? false;
	}

	/**
	 * Get the current ZPersistentObject of a given ZID, from the cache if available
	 *
	 * @param string $zid
	 * @return ZObjectContent|bool Cached or persisted ZObject, false if not found or invalid
	 */
	public function fetchZObject( string $zid ) {
		$cacheKey = $this->zObjectCache->makeKey( self::ZOBJECT_CACHE_KEY_PREFIX, $zid );
		$cachedObject = $this->zObjectCache->get( $cacheKey );

		if ( $cachedObject ) {
			$cachedContent = ZObjectContentHandler::makeContent( $cachedObject, null, CONTENT_MODEL_ZOBJECT );
			if ( $cachedContent->isValid() ) {
				return $cachedContent;
			}
			// Something went wrong;
			// the object stored in the cache is not valid, delete from cache and go on
			$this->zObjectCache->delete( $cacheKey );
		}

		// Cache miss somehow; let's re-fetch the object, and stash it in the cache.

		$title = Title::newFromText( $zid );
		if ( !$title ) {
			// Return false: We should not throw exceptions that trigger more fetches (ZErrorException)
			return false;
		}

		$zObjectContent = $this->fetchZObjectByTitle( $title );
		if ( !$zObjectContent || !$zObjectContent->isValid() ) {
			// Return false: We should not throw exceptions that trigger more fetches (ZErrorException)
			return false;
		}

		$this->zObjectCache->set(
			$cacheKey,
			$zObjectContent->getText(),
			$this->zObjectCache::TTL_MONTH
		);

		return $zObjectContent;
	}

	/**
	 * Returns an array of ZPersistentObjects fetched from the DB given an array of their Zids
	 *
	 * Note that this will only fetch the latest revision of a ZObject; if you want a specific
	 * revision, you need to use ZObjectStore::fetchZObjectByTitle() instead.
	 *
	 * @param string[] $zids
	 * @return ZPersistentObject[]
	 */
	public function fetchBatchZObjects( $zids ): array {
		$dbr = $this->dbProvider->getReplicaDatabase();
		$query = WikiPage::getQueryInfo();

		$res = $dbr->newSelectQueryBuilder()
			->select( $query['fields'] )
			->from( 'page' )
			->where( [
				'page_namespace' => NS_MAIN,
				'page_title' => $zids
			] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$titleArray = new TitleArrayFromResult( $res );

		$dataArray = [];
		foreach ( $titleArray as $title ) {
			// TODO (T300521): Handle error from fetchZObjectByTitle
			$content = $this->fetchZObjectByTitle( $title );
			if ( $content->isValid() ) {
				$dataArray[ $title->getBaseText() ] = $content->getZObject();
			}
		}
		return $dataArray;
	}

	/**
	 * Push a given Object into the Database, without validation.
	 *
	 * @param string $zid
	 * @param string $data
	 * @param string $summary
	 * @return bool True if a new revision was created; false on a null edit (no change)
	 * @throws Exception
	 */
	public function pushZObject( string $zid, string $data, string $summary ) {
		$title = $this->titleFactory->newFromText( $zid, NS_MAIN );
		// Error: Failed creating title due to invalid format
		if ( !$title ) {
			throw new ZErrorException(
				ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_INVALID_TITLE,
					[ 'title' => $zid ]
				)
			);
		}

		$page = $this->wikiPageFactory->newFromTitle( $title );
		$flags = $title->exists() ? EDIT_UPDATE : EDIT_NEW;

		// Create system user:
		$creatingUserName = wfMessage( 'wikilambda-systemuser' )->inLanguage( 'en' )->text();
		$user = User::newSystemUser( $creatingUserName, [ 'steal' => true ] );
		$this->userGroupManager->addUserToGroup( $user, 'sysop' );
		$this->userGroupManager->addUserToGroup( $user, 'functionmaintainer' );
		$this->userGroupManager->addUserToGroup( $user, 'functioneer' );
		$this->userGroupManager->addUserToGroup( $user, 'wikifunctions-staff' );

		try {
			$content = ZObjectContentHandler::makeContent( $data, $title );
		} catch ( ZErrorException $e ) {
			// Error: Make content will only fail if JSON is invalid
			$this->logger->warning(
				__METHOD__ . ' triggered an error on creating content for page "{zid}"',
				[ 'zid' => $zid, 'exception' => $e ]
			);
			throw $e;
		}

		$pageUpdater = $this->preparePageUpdater( $page, $user, $content, $flags );

		try {
			$pageUpdater->saveRevision(
				CommentStoreComment::newUnsavedComment( trim( $summary ) ),
				$flags
			);
		} catch ( Exception $e ) {
			// Error: Database or MediaWiki exception
			$this->logger->warning(
				__METHOD__ . ' triggered an error on publish for page "{zid}"',
				[ 'zid' => $zid, 'exception' => $e ]
			);
			throw $e;
		}

		$status = $pageUpdater->getStatus();

		// Error: Other saveRevision related errors
		if ( !$status->isOK() ) {
			$statusMessage = $status->getMessage();
			$this->logger->info(
				__METHOD__ . ' got a non-OK Status on publish, for page "{zid}"',
				[ 'zid' => $zid, 'responseStatus' => var_export( $statusMessage, true ) ]
			);
			throw new ZErrorException(
				ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
					[ 'message' => (string)$statusMessage ]
				)
			);
		}

		return $status->wasRevisionCreated();
	}

	/**
	 * Check if the content is the same as the undo of revisions $undo back to $undoAfter.
	 *
	 * @param Title $title
	 * @param ZObjectContent $content
	 * @param int $undo
	 * @param int $undoAfter
	 * @return bool
	 */
	private function isUndoContent( Title $title, ZObjectContent $content, int $undo, int $undoAfter ): bool {
		$undoStatus = UIUtils::getUndoContent(
			$title, $undo, $undoAfter, $this->revisionStore, $this->contentHandlerFactory
		);
		if ( !$undoStatus->isGood() ) {
			return false;
		}
		$undoContent = $undoStatus->getValue();
		'@phan-var ZObjectContent $undoContent';

		// The editor can serialise the same object differently, so compare the canonical forms.
		return FormatJson::encode( ZObjectUtils::canonicalize( $undoContent->getObject() ) ) ===
			FormatJson::encode( ZObjectUtils::canonicalize( $content->getObject() ) );
	}

	/**
	 * Creates and prepares a PageUpdater for saving a ZObject revision.
	 *
	 * @param WikiPage $page
	 * @param User $user
	 * @param ZObjectContent $content
	 * @param int &$flags
	 * @return PageUpdater
	 */
	private function preparePageUpdater(
		WikiPage $page,
		User $user,
		ZObjectContent $content,
		int &$flags
	): PageUpdater {
		if ( ( $flags & EDIT_MINOR ) && !$user->isAllowed( 'minoredit' ) ) {
			$flags &= ~EDIT_MINOR;
		}

		$pageUpdater = $page->newPageUpdater( $user );
		$pageUpdater->setContent( SlotRecord::MAIN, $content );

		$mainConfig = MediaWikiServices::getInstance()->getMainConfig();
		$needsPatrol = $mainConfig->get( MainConfigNames::UseRCPatrol ) ||
			( $mainConfig->get( MainConfigNames::UseNPPatrol ) && !$page->exists() );
		if ( $needsPatrol && $user->authorizeWrite( 'autopatrol', $page->getTitle() ) ) {
			$pageUpdater->setRcPatrolStatus( RecentChange::PRC_AUTOPATROLLED );
		}

		return $pageUpdater;
	}

	/**
	 * Create a new ZObject, with a newly assigned ZID, and store it in the Database
	 *
	 * @param MessageLocalizer $context The context of the action operation, for localisation of messages
	 * @param string $data
	 * @param string $summary
	 * @param User $user
	 * @return ZObjectPage
	 */
	public function createNewZObject( MessageLocalizer $context, string $data, string $summary, User $user ) {
		// Find all placeholder ZIDs and ZKeys and replace those with the next available ZID
		$zid = $this->getNextAvailableZid();
		$zObjectString = ZObjectUtils::replaceNullReferencePlaceholder( $data, $zid );

		return $this->updateZObject( $context, $zid, $zObjectString, $summary, $user, EDIT_NEW );
	}

	/**
	 * Create or update a ZObject it in the Database
	 *
	 * @param MessageLocalizer $context The context of the action operation, for localisation of messages
	 * @param string $zid The ZID of the page to create/update, e.g. 'Z12345'
	 * @param string $data The ZObject's JSON to store, in string form, i.e. "{ Z1K1: "Z2", Z2K1: … }"
	 * @param string $summary An edit summary to display in the page's history, Recent Changes, watchlists, etc.
	 * @param User $user The user making the edit.
	 * @param int $flags Either EDIT_UPDATE (default) if editing or EDIT_NEW if creating a page
	 * @param int|null $baseRevId The revision ID that the edit is based on. If set, and the page
	 *  has a different latest revision, the edit fails with an edit conflict error.
	 * @param int $undo The newest revision that the edit undoes, if any
	 * @param int $undoAfter The revision that the edit restores, if any. If the edit is the same as
	 *  the undo of $undo back to $undoAfter, it is marked as an undo.
	 * @return ZObjectPage
	 */
	public function updateZObject(
		MessageLocalizer $context, string $zid, string $data, string $summary, User $user, int $flags = EDIT_UPDATE,
		?int $baseRevId = null, int $undo = 0, int $undoAfter = 0
	) {
		$title = $this->titleFactory->newFromText( $zid, NS_MAIN );

		// ERROR: Title is empty or invalid
		if ( !( $title instanceof Title ) ) {
			$error = ZErrorFactory::createZErrorInstance(
				ZErrorTypeRegistry::Z_ERROR_INVALID_TITLE,
				[ 'title' => $zid ]
			);
			return ZObjectPage::newFatal( $error );
		}

		// If edit flag or title did not exist, we are creating a new object
		$creating = ( $flags === EDIT_NEW ) || !( $title->exists() );

		try {
			$content = ZObjectContentHandler::makeContent( $data, $title );
		} catch ( ZErrorException $e ) {
			$this->logger->info(
				__METHOD__ . ': makeContent threw ZErrorException for {zid}: {message}',
				[ 'zid' => $zid, 'message' => $e->getMessage(), 'exception' => $e ]
			);
			return ZObjectPage::newFatal( $e->getZError() );
		} catch ( ContentSerializationException $mwe ) {
			$this->logger->info(
				__METHOD__ . ': makeContent threw ContentSerializationException for {zid}: {message}',
				[ 'zid' => $zid, 'message' => $mwe->getMessage() ]
			);
			return ZObjectPage::newFatal(
				// We can't cleanly recover the inner ZErrorException (if indeed it was even thrown by us), so
				// for now just pass this down as a Z500, perhaps with the ErrorType as the message.
				ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
					[ 'message' => $mwe->getMessage() ]
				)
			);
		}

		// Error: ZObject validation errors.
		if ( !( $content->isValid() ) ) {
			return ZObjectPage::newFatal( $content->getErrors() );
		}

		// Validate that $zid and zObject[Z2K1] are the same
		$zObjectId = $content->getZid();

		if ( $zObjectId !== $zid ) {
			$error = ZErrorFactory::createZErrorInstance(
				ZErrorTypeRegistry::Z_ERROR_UNMATCHING_ZID,
				[
					'zid' => $zObjectId,
					'title' => $zid
				]
			);
			return ZObjectPage::newFatal( $error );
		}

		$ztype = $content->getZType();

		// Stop from creating and editing any types form DISALLOWED_ROOT_ZOBJECT
		if ( in_array( $ztype, ZTypeRegistry::DISALLOWED_ROOT_ZOBJECTS ) ) {
			$error = ZErrorFactory::createZErrorInstance(
				ZErrorTypeRegistry::Z_ERROR_DISALLOWED_ROOT_ZOBJECT,
				[ 'data' => $content->getZType() ]
			);
			return ZObjectPage::newFatal( $error );
		}

		// Find the label conflicts.
		$labels = $content->getLabels()->getValueAsList();
		$clashes = $this->findZObjectLabelConflicts( $zid, $ztype, $labels );

		if ( count( $clashes ) > 0 ) {
			$error = ZErrorFactory::createLabelClashZErrors( $clashes );
			return ZObjectPage::newFatal( $error );
		}

		$page = $this->wikiPageFactory->newFromTitle( $title );

		// Error: The page changed after the edit's base revision (edit conflict).
		// Read the page from the primary DB. The save below uses this same state as the
		// parent revision, thus a concurrent edit after this check also fails.
		if ( !$creating && $baseRevId !== null ) {
			$page->loadPageData( IDBAccessObject::READ_LATEST );
			if ( $page->getLatest() !== $baseRevId ) {
				$error = ZErrorFactory::createZErrorInstance(
					ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
					[ 'message' => $context->msg( 'wikilambda-edit-conflict-error-message' )->text() ]
				);
				return ZObjectPage::newFatal( $error );
			}
		}

		// Use ZObjectAuthorization service to check that the user has the required permissions
		// while creating or editing an object
		$fromContent = null;
		if ( !$creating ) {
			$currentRevision = $this->revisionStore->getKnownLatestRevision( $title );
			$fromContent = $currentRevision->getSlots()->getContent( SlotRecord::MAIN );
			'@phan-var ZObjectContent $fromContent';

			// (T341199) A change to the signature of a function makes its implementations and
			// testers incorrect, so disconnect them. Do this before the authorization check:
			// the user must also have the rights to disconnect them.
			if ( $this->isFunctionSignatureChange( $fromContent, $content ) ) {
				$content = $this->disconnectFunctionObjects( $content );
			}
		}
		$authorizationService = WikiLambdaServices::getZObjectAuthorization();
		$status = $authorizationService->authorize( $fromContent, $content, $user, $title );

		// Return AuthorizationStatus->error if authorization service failed
		if ( !$status->isValid() ) {
			return ZObjectPage::newFatal( $status->getErrors() );
		}

		// Run ZObjectContent field validation
		try {
			$content->validateFields( $context );
		} catch ( ZErrorException $e ) {
			return ZObjectPage::newFatal( $e->getZError() );
		}

		// (T335713) Like core, mark only an unchanged undo as an undo, so that users cannot tag other edits.
		$isUndo = $undo > 0 && $undoAfter > 0 && $this->isUndoContent( $title, $content, $undo, $undoAfter );

		$pageUpdater = $this->preparePageUpdater( $page, $user, $content, $flags );

		if ( $isUndo ) {
			$pageUpdater->setCause( PageUpdater::CAUSE_UNDO );
			$pageUpdater->markAsRevert( EditResult::REVERT_UNDO, $undo, $undoAfter );
			$pageUpdater->setOriginalRevisionId( $undoAfter );
		}

		// We prepare the content to be saved
		try {
			$pageUpdater->saveRevision(
				CommentStoreComment::newUnsavedComment( trim( $summary ) ),
				$flags
			);
		} catch ( Exception $e ) {
			// Error: Database or a deeper MediaWiki error, e.g. a general editing rate limit

			$this->logger->warning(
				__METHOD__ . ' triggered an error on publish, e.g. rate limited, for page "{zid}"',
				[ 'zid' => $zid, 'exception' => $e ]
			);

			if ( $e instanceof ZErrorException ) {
				// TODO (T362236): Add the rendering language as a parameter, don't default to English
				$errorMessage = $e->getZError()->getMessage( 'en' );
			} else {
				$errorMessage = $e->getMessage();
			}

			$error = ZErrorFactory::createZErrorInstance(
				ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
				[ 'message' => $errorMessage ]
			);
			return ZObjectPage::newFatal( $error );
		}

		$status = $pageUpdater->getStatus();

		if ( !$status->isOK() ) {

			// TODO (T362246): Dependency-inject
			$statusFormatter = MediaWikiServices::getInstance()->getFormatterFactory()
				->getStatusFormatter( $context );

			// Error: Other saveRevision related errors

			$this->logger->info(
				__METHOD__ . ' got a non-OK Status on publish, for page "{zid}"',
				[ 'zid' => $zid, 'responseStatus' => var_export( $status, true ) ]
			);

			$error = ZErrorFactory::createZErrorInstance(
				ZErrorTypeRegistry::Z_ERROR_UNKNOWN,
				[ 'message' => $statusFormatter->getMessage( $status )->plain() ]
			);
			return ZObjectPage::newFatal( $error );
		}

		// Success: return WikiPage
		return ZObjectPage::newSuccess( $page );
	}

	/**
	 * Returns whether an edit changes the signature of a function: the number of
	 * inputs, the key or type of an input, or the output type.
	 *
	 * @param ZObjectContent $fromContent The latest revision of the object
	 * @param ZObjectContent $toContent The edited object
	 * @return bool
	 */
	private function isFunctionSignatureChange( ZObjectContent $fromContent, ZObjectContent $toContent ): bool {
		if (
			!$fromContent->isValid() ||
			$fromContent->getZType() !== ZTypeRegistry::Z_FUNCTION ||
			$toContent->getZType() !== ZTypeRegistry::Z_FUNCTION
		) {
			return false;
		}

		$fromObject = ZObjectUtils::canonicalize( $fromContent->getObject() );
		$toObject = ZObjectUtils::canonicalize( $toContent->getObject() );
		'@phan-var \stdClass $fromObject';
		'@phan-var \stdClass $toObject';
		$fromFunction = $fromObject->{ ZTypeRegistry::Z_PERSISTENTOBJECT_VALUE };
		$toFunction = $toObject->{ ZTypeRegistry::Z_PERSISTENTOBJECT_VALUE };

		if ( !ZObjectUtils::isTypeEqualTo(
			$fromFunction->{ ZTypeRegistry::Z_FUNCTION_RETURN_TYPE },
			$toFunction->{ ZTypeRegistry::Z_FUNCTION_RETURN_TYPE }
		) ) {
			return true;
		}

		// The first item of a canonical list is the type of its items
		$fromInputs = array_slice( $fromFunction->{ ZTypeRegistry::Z_FUNCTION_ARGUMENTS }, 1 );
		$toInputs = array_slice( $toFunction->{ ZTypeRegistry::Z_FUNCTION_ARGUMENTS }, 1 );
		if ( count( $fromInputs ) !== count( $toInputs ) ) {
			return true;
		}
		foreach ( $fromInputs as $index => $fromInput ) {
			$toInput = $toInputs[ $index ];
			if (
				$fromInput->{ ZTypeRegistry::Z_ARGUMENTDECLARATION_ID } !==
					$toInput->{ ZTypeRegistry::Z_ARGUMENTDECLARATION_ID } ||
				!ZObjectUtils::isTypeEqualTo(
					$fromInput->{ ZTypeRegistry::Z_ARGUMENTDECLARATION_TYPE },
					$toInput->{ ZTypeRegistry::Z_ARGUMENTDECLARATION_TYPE }
				)
			) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the function with empty lists of testers and implementations.
	 * If the lists are already empty, returns the same content.
	 *
	 * @param ZObjectContent $content A valid function
	 * @return ZObjectContent
	 */
	private function disconnectFunctionObjects( ZObjectContent $content ): ZObjectContent {
		// Canonicalize makes a copy, thus this does not change $content
		$object = ZObjectUtils::canonicalize( $content->getObject() );
		'@phan-var \stdClass $object';
		$function = $object->{ ZTypeRegistry::Z_PERSISTENTOBJECT_VALUE };

		$emptyLists = [
			ZTypeRegistry::Z_FUNCTION_TESTERS => [ ZTypeRegistry::Z_TESTER ],
			ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS => [ ZTypeRegistry::Z_IMPLEMENTATION ],
		];
		$changed = false;
		foreach ( $emptyLists as $key => $emptyList ) {
			if ( ( $function->$key ?? $emptyList ) !== $emptyList ) {
				$function->$key = $emptyList;
				$changed = true;
			}
		}

		if ( !$changed ) {
			return $content;
		}
		return new ZObjectContent( FormatJson::encode( $object, true, FormatJson::UTF8_OK ) );
	}

	/**
	 * Create or update a ZObject it in the Database as a System User
	 *
	 * @param MessageLocalizer $context The context of the action operation, for localisation of messages
	 * @param string $zid
	 * @param string $data
	 * @param string $summary
	 * @param int $flags
	 * @return ZObjectPage
	 */
	public function updateZObjectAsSystemUser(
		MessageLocalizer $context, string $zid, string $data, string $summary, int $flags = EDIT_UPDATE
	) {
		$creatingUserName = wfMessage( 'wikilambda-systemuser' )->inLanguage( 'en' )->text();
		// System user must belong to all privileged groups in order to
		// perform all zobject creation and editing actions:
		$user = User::newSystemUser( $creatingUserName, [ 'steal' => true ] );
		$this->userGroupManager->addUserToGroup( $user, 'sysop' );
		$this->userGroupManager->addUserToGroup( $user, 'functionmaintainer' );
		$this->userGroupManager->addUserToGroup( $user, 'functioneer' );
		$this->userGroupManager->addUserToGroup( $user, 'wikifunctions-staff' );
		// Make sure the edit will be marked as a bot edit
		$flags |= EDIT_FORCE_BOT;
		return $this->updateZObject( $context, $zid, $data, $summary, $user, $flags );
	}

	/**
	 * Delete the labels from the wikilambda_zobject_labels database that correspond
	 * to the given ZID.
	 *
	 * @param string $zid
	 */
	public function deleteZObjectLabelsByZid( string $zid ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$dbw->newDeleteQueryBuilder()
			->deleteFrom( 'wikilambda_zobject_labels' )
			->where( [ 'wlzl_zobject_zid' => $zid ] )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Delete the label conflicts from the wikilambda_zobject_label_conflicts database
	 * that correspond to the given ZID.
	 *
	 * @param string $zid
	 */
	public function deleteZObjectLabelConflictsByZid( string $zid ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$dbw->newDeleteQueryBuilder()
			->deleteFrom( 'wikilambda_zobject_label_conflicts' )
			->where(
				$dbw->expr( 'wlzlc_existing_zid', '=', $zid )
					->or( 'wlzlc_conflicting_zid', '=', $zid )
			)
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Query the wikilambda_zobject_labels database for primary labels that have
	 * the same combination of language code and value for a different ZID
	 * than the given in the parameters. These will be considered conflicting labels.
	 *
	 * @param string $zid
	 * @param string $ztype
	 * @param array<string,string> $labels Array of labels, where the key is the language code and the value
	 * is the string representation of the label in that language
	 * @return array Conflicts found in the wikilambda_zobject_labels database
	 */
	public function findZObjectLabelConflicts( $zid, $ztype, $labels ): array {
		$dbr = $this->dbProvider->getReplicaDatabase();

		// remove labels with an undefined value
		$labels = array_filter(
			$labels, static function ( $value ) {
				return $value !== "";
			} );

		if ( $labels === [] ) {
			return [];
		}

		$labelConflictConditions = [];
		foreach ( $labels as $language => $value ) {
			$labelConflictConditions[] = $dbr->andExpr( [
				'wlzl_language' => $language,
				'wlzl_label' => $value,
				'wlzl_label_primary' => true
			] );
		}

		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzl_zobject_zid', 'wlzl_language' ] )
			->from( 'wikilambda_zobject_labels' )
			->where( [
				$dbr->expr( 'wlzl_zobject_zid', '!=', $zid ),
				// TODO (T357552): Check against type, once we properly implement that.
				// 'wlzl_type' => $ztype,
				$dbr->orExpr( $labelConflictConditions )
			] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$conflicts = [];
		foreach ( $res as $row ) {
			// TODO (T362247): What if more than one conflicts with us on each language?
			$conflicts[ $row->wlzl_language ] = $row->wlzl_zobject_zid;
		}

		return $conflicts;
	}

	/**
	 * Insert labels into the wikilambda_zobject_labels database for a given ZID and Type
	 *
	 * @param string $zid
	 * @param string $ztype
	 * @param array $labels Array of labels, where the key is the language code and the value
	 * is the string representation of the label in that language
	 * @param string|null $returnType
	 */
	public function insertZObjectLabels( $zid, $ztype, $labels, $returnType = null ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$updates = [];
		foreach ( $labels as $language => $value ) {
			$updates[] = [
				'wlzl_zobject_zid' => $zid,
				'wlzl_language' => $language,
				'wlzl_type' => $ztype,
				'wlzl_label' => $value,
				'wlzl_label_normalised' => ZObjectUtils::comparableString( $value ),
				'wlzl_label_primary' => true,
				'wlzl_return_type' => $returnType
			];
		}

		// Exit early if there are no updates to make.
		if ( count( $updates ) === 0 ) {
			return;
		}

		$dbw->newInsertQueryBuilder()
			->insertInto( 'wikilambda_zobject_labels' )
			->rows( $updates )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Insert language code into the wikilambda_zlanguages database for a given ZID
	 *
	 * @param string $zid
	 * @param string $languageCode
	 */
	public function insertZLanguageToLanguagesCache( string $zid, string $languageCode ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$dbw->newInsertQueryBuilder()
			->insertInto( 'wikilambda_zlanguages' )
			->row( [ 'wlzlangs_zid' => $zid, 'wlzlangs_language' => $languageCode ] )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Insert label conflicts into the wikilambda_zobject_label_conflicts database for a given ZID
	 *
	 * @param string $zid
	 * @param array $conflicts Array of labels, where the key is the language code and the value
	 * is the other ZID for which this label is repeated
	 */
	public function insertZObjectLabelConflicts( $zid, $conflicts ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$updates = [];
		foreach ( $conflicts as $language => $existingZid ) {
			$updates[] = [
				'wlzlc_existing_zid' => $existingZid,
				'wlzlc_conflicting_zid' => $zid,
				'wlzlc_language' => $language,
			];
		}

		// Exit early if there are no updates to make.
		if ( count( $updates ) === 0 ) {
			return;
		}

		$dbw->newInsertQueryBuilder()
			->insertInto( 'wikilambda_zobject_label_conflicts' )
			->rows( $updates )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Insert alias (secondary labels) into the wikilambda_zobject_labels database for a given ZID and Type
	 *
	 * @param string $zid
	 * @param string $ztype
	 * @param array $aliases Set of labels, where the key is the language code
	 * and the value is an array of strings
	 * @param string|null $returnType
	 */
	public function insertZObjectAliases( $zid, $ztype, $aliases, $returnType = null ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$updates = [];
		foreach ( $aliases as $language => $stringset ) {
			foreach ( $stringset as $value ) {
				$updates[] = [
					'wlzl_zobject_zid' => $zid,
					'wlzl_language' => $language,
					'wlzl_type' => $ztype,
					'wlzl_label' => $value,
					'wlzl_label_normalised' => ZObjectUtils::comparableString( $value ),
					'wlzl_label_primary' => false,
					'wlzl_return_type' => $returnType
				];
			}
		}

		if ( count( $updates ) === 0 ) {
			return;
		}

		$dbw->newInsertQueryBuilder()
			->insertInto( 'wikilambda_zobject_labels' )
			->rows( $updates )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Reconcile the rows in wikilambda_zobject_labels for a given ZID with the desired
	 * set of primary labels and aliases, writing only the differences.
	 *
	 * Existing rows whose content tuple matches a desired row are preserved (their
	 * wlzl_id is re-used); unmatched existing rows are deleted by id; desired rows
	 * with no match are inserted. When the desired set is identical to the existing
	 * set, no writes are issued at all. (T300522)
	 *
	 * Eventually we could replace this with a simpler upsert(), but that would need a
	 * DB schema change.
	 *
	 * @param string $zid
	 * @param string $ztype
	 * @param array<string,string> $primaryLabels Labels keyed by language code
	 * @param array<string,string[]> $aliases Aliases keyed by language code, with a list of strings each
	 * @param string|null $returnType
	 */
	public function synchroniseZObjectLabels(
		string $zid,
		string $ztype,
		array $primaryLabels,
		array $aliases,
		?string $returnType = null
	): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		// Build the desired row payloads from primary labels and aliases.
		$desiredRows = [];
		foreach ( $primaryLabels as $language => $value ) {
			$desiredRows[] = [
				'wlzl_zobject_zid' => $zid,
				'wlzl_language' => $language,
				'wlzl_type' => $ztype,
				'wlzl_label' => $value,
				'wlzl_label_normalised' => ZObjectUtils::comparableString( $value ),
				'wlzl_label_primary' => true,
				'wlzl_return_type' => $returnType,
			];
		}
		foreach ( $aliases as $language => $stringset ) {
			foreach ( $stringset as $value ) {
				$desiredRows[] = [
					'wlzl_zobject_zid' => $zid,
					'wlzl_language' => $language,
					'wlzl_type' => $ztype,
					'wlzl_label' => $value,
					'wlzl_label_normalised' => ZObjectUtils::comparableString( $value ),
					'wlzl_label_primary' => false,
					'wlzl_return_type' => $returnType,
				];
			}
		}

		// Read existing rows from the primary DB: replica lag could otherwise
		// produce spurious inserts (existing row not yet visible) or deletes.
		$existingRows = $dbw->newSelectQueryBuilder()
			->select( [
				'wlzl_id',
				'wlzl_language',
				'wlzl_type',
				'wlzl_label',
				'wlzl_label_primary',
				'wlzl_return_type',
			] )
			->from( 'wikilambda_zobject_labels' )
			->where( [ 'wlzl_zobject_zid' => $zid ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		// Bucket existing rows by their content tuple so each desired row can
		// claim one matching existing row (preserving its wlzl_id).
		$existingByKey = [];
		foreach ( $existingRows as $row ) {
			$key = self::makeLabelRowKey(
				$row->wlzl_language,
				$row->wlzl_type,
				$row->wlzl_label,
				(bool)$row->wlzl_label_primary,
				$row->wlzl_return_type
			);
			$existingByKey[$key][] = (int)$row->wlzl_id;
		}

		$toInsert = [];
		foreach ( $desiredRows as $row ) {
			$key = self::makeLabelRowKey(
				$row['wlzl_language'],
				$row['wlzl_type'],
				$row['wlzl_label'],
				$row['wlzl_label_primary'],
				$row['wlzl_return_type']
			);
			if ( !empty( $existingByKey[$key] ) ) {
				array_shift( $existingByKey[$key] );
			} else {
				$toInsert[] = $row;
			}
		}

		$toDeleteIds = [];
		foreach ( $existingByKey as $ids ) {
			foreach ( $ids as $id ) {
				$toDeleteIds[] = $id;
			}
		}

		if ( $toDeleteIds !== [] ) {
			$dbw->newDeleteQueryBuilder()
				->deleteFrom( 'wikilambda_zobject_labels' )
				->where( [ 'wlzl_id' => $toDeleteIds ] )
				->caller( __METHOD__ )->execute();
		}

		if ( $toInsert !== [] ) {
			$dbw->newInsertQueryBuilder()
				->insertInto( 'wikilambda_zobject_labels' )
				->rows( $toInsert )
				->caller( __METHOD__ )->execute();
		}
	}

	/**
	 * Reconcile the rows in wikilambda_zobject_label_conflicts touching the given ZID
	 * with the desired set of conflicts, writing only the differences. (T300522)
	 *
	 * The scope mirrors deleteZObjectLabelConflictsByZid: rows where the ZID appears
	 * as either side of the conflict. Desired rows are those where this ZID is the
	 * conflicting (incoming) side.
	 *
	 * @param string $zid
	 * @param array<string,string> $conflicts Map of language code to existing ZID that owns the label
	 */
	public function synchroniseZObjectLabelConflicts( string $zid, array $conflicts ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$desiredRows = [];
		foreach ( $conflicts as $language => $existingZid ) {
			$desiredRows[] = [
				'wlzlc_existing_zid' => $existingZid,
				'wlzlc_conflicting_zid' => $zid,
				'wlzlc_language' => $language,
			];
		}

		$existingRows = $dbw->newSelectQueryBuilder()
			->select( [
				'wlzlc_id',
				'wlzlc_existing_zid',
				'wlzlc_conflicting_zid',
				'wlzlc_language',
			] )
			->from( 'wikilambda_zobject_label_conflicts' )
			->where(
				$dbw->expr( 'wlzlc_existing_zid', '=', $zid )
					->or( 'wlzlc_conflicting_zid', '=', $zid )
			)
			->caller( __METHOD__ )
			->fetchResultSet();

		$existingByKey = [];
		foreach ( $existingRows as $row ) {
			$key = self::makeConflictRowKey(
				$row->wlzlc_existing_zid,
				$row->wlzlc_conflicting_zid,
				$row->wlzlc_language
			);
			$existingByKey[$key][] = (int)$row->wlzlc_id;
		}

		$toInsert = [];
		foreach ( $desiredRows as $row ) {
			$key = self::makeConflictRowKey(
				$row['wlzlc_existing_zid'],
				$row['wlzlc_conflicting_zid'],
				$row['wlzlc_language']
			);
			if ( !empty( $existingByKey[$key] ) ) {
				array_shift( $existingByKey[$key] );
			} else {
				$toInsert[] = $row;
			}
		}

		$toDeleteIds = [];
		foreach ( $existingByKey as $ids ) {
			foreach ( $ids as $id ) {
				$toDeleteIds[] = $id;
			}
		}

		if ( $toDeleteIds !== [] ) {
			$dbw->newDeleteQueryBuilder()
				->deleteFrom( 'wikilambda_zobject_label_conflicts' )
				->where( [ 'wlzlc_id' => $toDeleteIds ] )
				->caller( __METHOD__ )->execute();
		}

		if ( $toInsert !== [] ) {
			$dbw->newInsertQueryBuilder()
				->insertInto( 'wikilambda_zobject_label_conflicts' )
				->rows( $toInsert )
				->caller( __METHOD__ )->execute();
		}
	}

	/**
	 * Build a content-tuple key for a wikilambda_zobject_labels row, used to
	 * detect rows that should be preserved across a label update.
	 *
	 * @param string $language
	 * @param string $type
	 * @param string $label
	 * @param bool $isPrimary
	 * @param string|null $returnType
	 * @return string
	 */
	private static function makeLabelRowKey(
		string $language,
		string $type,
		string $label,
		bool $isPrimary,
		?string $returnType
	): string {
		// \x1f (Unit Separator) is non-printable and cannot occur in any of these columns.
		return implode( "\x1f", [
			$language,
			$type,
			$label,
			$isPrimary ? '1' : '0',
			$returnType ?? '',
		] );
	}

	/**
	 * Build a content-tuple key for a wikilambda_zobject_label_conflicts row.
	 *
	 * @param string $existingZid
	 * @param string $conflictingZid
	 * @param string $language
	 * @return string
	 */
	private static function makeConflictRowKey(
		string $existingZid,
		string $conflictingZid,
		string $language
	): string {
		return implode( "\x1f", [ $existingZid, $conflictingZid, $language ] );
	}

	/**
	 * Gets from the secondary database a list of all Zids belonging to a given type
	 *
	 * @param string $ztype
	 * @return string[]
	 */
	public function fetchZidsOfType( $ztype ): array {
		return $this->selectZidsOfType( $this->dbProvider->getReplicaDatabase(), $ztype );
	}

	/**
	 * @param IReadableDatabase $db
	 * @param string $ztype
	 * @return string[]
	 */
	private function selectZidsOfType( IReadableDatabase $db, string $ztype ): array {
		return $db->newSelectQueryBuilder()
			->select( 'wlzl_zobject_zid' )
			->distinct()
			->from( 'wikilambda_zobject_labels' )
			->where( [
				'wlzl_type' => $ztype
			] )
			->orderBy( 'wlzl_zobject_zid', SelectQueryBuilder::SORT_ASC )
			->caller( __METHOD__ )
			->fetchFieldValues();
	}

	/**
	 * Get the ZIDs of all Z81/NLG Functions. Each function call checks against this list
	 * before the call cache, so it comes from the object cache when possible.
	 *
	 * @return string[]
	 */
	public function fetchNlgFunctionZids(): array {
		$cachedZids = $this->zObjectCache->get( $this->makeNlgFunctionZidsCacheKey() );
		if ( is_array( $cachedZids ) ) {
			return $cachedZids;
		}
		$zids = $this->fetchZidsOfType( ZTypeRegistry::Z_NLG_FUNCTION );
		// A replica can lag, and this set can overwrite a refresh, so keep the list only briefly.
		$this->zObjectCache->set(
			$this->makeNlgFunctionZidsCacheKey(), $zids, 5 * $this->zObjectCache::TTL_MINUTE
		);
		return $zids;
	}

	/**
	 * Re-cache the list of Z81/NLG Function ZIDs after a Z81 is saved. This reads the
	 * primary database, so that replication lag cannot cache a list without the new ZID.
	 * A ZID that stays in the list after its object changes is harmless; dispatch skips it.
	 */
	public function refreshNlgFunctionZids(): void {
		$zids = $this->selectZidsOfType(
			$this->dbProvider->getPrimaryDatabase(), ZTypeRegistry::Z_NLG_FUNCTION
		);
		$this->zObjectCache->set( $this->makeNlgFunctionZidsCacheKey(), $zids, $this->zObjectCache::TTL_DAY );
	}

	private function makeNlgFunctionZidsCacheKey(): string {
		return $this->zObjectCache->makeKey( self::NLG_FUNCTION_ZIDS_CACHE_KEY_PREFIX, 'all' );
	}

	/**
	 * Gets from the secondary database the number of all Zids belonging to a given type
	 *
	 * @param string $ztype
	 * @return int
	 */
	public function getCountOfTypeInstances( string $ztype ): int {
		// Special case for all ZObjects
		if ( $ztype === ZTypeRegistry::Z_OBJECT ) {
			return count( $this->fetchAllZids() );
		}
		return count( $this->fetchZidsOfType( $ztype ) );
	}

	/**
	 * Get a list of all Zids persisted in the database
	 *
	 * @return string[] All persisted Zids
	 */
	public function fetchAllZids(): array {
		$dbr = $this->dbProvider->getReplicaDatabase();
		$zids = $dbr->newSelectQueryBuilder()
			->select( 'page_title' )
			->from( 'page' )
			->where( [
				'page_namespace' => NS_MAIN
			] )
			->caller( __METHOD__ )
			->fetchFieldValues();
		return array_filter( $zids, ZObjectUtils::isValidZObjectReference( ... ) );
	}

	/**
	 * Gets from the secondary database a list of all natural language ZIDs,
	 * mapping from BCP47 (or MediaWiki) language code to ZID (one zid can map
	 * to multiple BCP47 codes)
	 *
	 * @return array<string,string>
	 */
	public function fetchAllZLanguageObjects(): array {
		$dbr = $this->dbProvider->getReplicaDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzlangs_zid', 'wlzlangs_language' ] )
			->distinct()
			->from( 'wikilambda_zlanguages' )
			->orderBy( 'wlzlangs_zid', SelectQueryBuilder::SORT_ASC )
			->caller( __METHOD__ )
			->fetchResultSet();

		$languages = [];
		foreach ( $res as $row ) {
			$languages[ $row->wlzlangs_language ] = $row->wlzlangs_zid;
		}
		return $languages;
	}

	/**
	 * Gets from the secondary database a list of all supported natural
	 * BCP47 (or MediaWiki) language codes.
	 *
	 * @return array<string>
	 */
	public function fetchAllZLanguageCodes(): array {
		return array_keys( $this->fetchAllZLanguageObjects() );
	}

	/**
	 * Gets from the secondary database the matching BCP47 (or MediaWiki) language code(s)
	 * for a given ZID
	 *
	 * @param string $zid The ZID of the matching ZLanguage object for which to search.
	 * @return string[] Any BCP47 (or MediaWiki) language code(s) if found; unordered.
	 */
	public function findCodesFromZLanguage( string $zid ): array {
		$dbr = $this->dbProvider->getReplicaDatabase();
		return $dbr->newSelectQueryBuilder()
			->select( 'wlzlangs_language' )
			->from( 'wikilambda_zlanguages' )
			->where( [ 'wlzlangs_zid' => $zid ], )
			->caller( __METHOD__ )
			->fetchFieldValues();
	}

	/**
	 * Fetch all ZLanguages stored in the language cache table, and
	 * for each one, return its zid, its language code, and its label
	 * in the user language or the closest available fallback.
	 *
	 * @param string $userLang - User language BCP47 code
	 * @return IResultWrapper
	 */
	public function fetchAllZLanguagesWithLabels( $userLang ) {
		$dbr = $this->dbProvider->getReplicaDatabase();

		// TODO (T362246): Dependency-inject
		$zLangRegistry = ZLangRegistry::singleton();
		$languageFallback = MediaWikiServices::getInstance()->getLanguageFallback();
		$languages = $zLangRegistry->getListOfFallbackLanguageZids( $languageFallback, $userLang );

		// Returns table with unique zids and the most preferred primary label
		$subquery = $this->getPreferredLabelsQuery( $languages )->getSQL();
		return $dbr->newSelectQueryBuilder()
			->select( [ 'wlzl_zobject_zid', 'wlzl_label', 'wlzlangs_language' ] )
			->rawTables( [ 'preferred_labels' => new Subquery( $subquery ) ] )
			->join( 'wikilambda_zlanguages', null, [ 'wlzl_zobject_zid = wlzlangs_zid' ] )
			->orderBy( 'wlzl_label', SelectQueryBuilder::SORT_ASC )
			->caller( __METHOD__ )
			->fetchResultSet();
	}

	/**
	 * Fetch all ZTypes that have persisted instances, with their
	 * label in the user language or the closest available fallback.
	 *
	 * @param string $userLang - User language BCP47 code
	 * @param bool $includeZ1 - Whether to include Z1/ZObject in the results
	 * @return IResultWrapper
	 */
	public function fetchAllInstancedTypesWithLabels( string $userLang, bool $includeZ1 = false ) {
		$dbr = $this->dbProvider->getReplicaDatabase();

		// TODO (T362246): Dependency-inject
		// Returns table with unique zids and the most preferred primary label
		$zLangRegistry = ZLangRegistry::singleton();
		$languageFallback = MediaWikiServices::getInstance()->getLanguageFallback();
		$languages = $zLangRegistry->getListOfFallbackLanguageZids( $languageFallback, $userLang );
		$subquery = $this->getPreferredLabelsQuery( $languages )->getSQL();

		// Fetch only those types that have instances
		$zids = $this->fetchAllInstancedTypes();

		// If Z1 should be included, add it to the list of ZIDs
		if ( $includeZ1 ) {
			$zids[] = 'Z1';
		}

		// If there are no Types with instances (e.g. in CI), just return a fake empty result.
		if ( $zids === [] ) {
			return new FakeResultWrapper( $zids );
		}

		return $dbr->newSelectQueryBuilder()
			->select( [ 'wlzl_zobject_zid', 'wlzl_label' ] )
			->rawTables( [ 'preferred_labels' => new Subquery( $subquery ) ] )
			->where( [ 'wlzl_zobject_zid' => $zids ] )
			->orderBy( 'wlzl_label', SelectQueryBuilder::SORT_ASC )
			->caller( __METHOD__ )
			->fetchResultSet();
	}

	/**
	 * Returns a list of distinct type Zids that have persisted instances.
	 *
	 * @return string[]
	 */
	public function fetchAllInstancedTypes(): array {
		$dbr = $this->dbProvider->getReplicaDatabase();

		return $dbr->newSelectQueryBuilder()
			->select( [ 'wlzl_type' ] )
			->distinct()
			->from( 'wikilambda_zobject_labels' )
			->caller( __METHOD__ )
			->fetchFieldValues();
	}

	/**
	 * Generates a query to get the return types for all stored functions
	 * and function calls.
	 *
	 * @return SelectQueryBuilder
	 */
	public function getReturnTypeQuery() {
		$dbr = $this->dbProvider->getReplicaDatabase();

		$caseReturnTypes = 'CASE '
			. 'WHEN a.wlzo_main_type =' . $dbr->addQuotes( 'Z7' ) . ' THEN a.wlzo_related_zobject '
			. 'WHEN a.wlzo_main_type =' . $dbr->addQuotes( 'Z8' ) . ' THEN a.wlzo_main_zid '
			. 'END';

		$joinConditions = [
			'rt.wlzo_key' => 'Z8K2',
			'rt.wlzo_main_zid = ' . $caseReturnTypes
		];

		$filterConditions = $dbr->orExpr( [
			$dbr->andExpr( [ 'a.wlzo_main_type' => 'Z7' ] ),
			$dbr->andExpr( [
				'a.wlzo_main_type' => 'Z8',
				'a.wlzo_key' => 'Z8K2'
			] )
		] );

		$returnTypeQueryBuilder = $dbr->newSelectQueryBuilder()
			->select( [
				'a.wlzo_main_zid',
				'a.wlzo_main_type',
				'return_type' => 'rt.wlzo_related_zobject'
			] )
			->from( 'wikilambda_zobject_join', 'a' )
			->leftJoin( 'wikilambda_zobject_join', 'rt', $joinConditions )
			->where( $filterConditions );

		return $returnTypeQueryBuilder;
	}

	/**
	 * Generates a query that filters to the preferred label in the
	 * labels table, depending on the user's language fallback chain
	 * passed as parameter.
	 *
	 * @param string[] $languageChain List of language zids in order of preference
	 * @param string|null $type Optional type zid to restrict the query to; callers
	 *   that only want objects of one type should pass it here rather than filter
	 *   the returned query, so that only that type's rows are ranked (T430853)
	 * @return SelectQueryBuilder
	 */
	public function getPreferredLabelsQuery( $languageChain, ?string $type = null ) {
		$dbr = $this->dbProvider->getReplicaDatabase();

		// Build the CASE expression to assign each label row a language preference
		// index: the position of its language in the fallback chain if it is that
		// language's primary label, otherwise a shared worst index.
		$caseParts = [];
		foreach ( $languageChain as $index => $langZid ) {
			$caseParts[] = "WHEN l1.wlzl_language = " .
				$dbr->addQuotes( $langZid ) . " AND l1.wlzl_label_primary = " .
				$dbr->addQuotes( true ) . " THEN " . ( $index + 1 );
		}
		$caseExpr = "CASE " . implode( " ", $caseParts ) . " ELSE " . ( count( $languageChain ) + 1 ) . " END";

		// Rank each label row within its zid and keep only the single best one.
		// The tiebreakers after the preference index make the choice deterministic
		// even when no fallback-chain language has a primary label (in which case
		// every row shares the ELSE index): prefer a primary label, then the
		// earliest language, then the row id (wlzl_id, the table's PK). Without
		// this a zid with no preferred label was emitted once per label (T430847).
		$rankExpr = "ROW_NUMBER() OVER ( PARTITION BY l1.wlzl_zobject_zid ORDER BY " .
			"$caseExpr, l1.wlzl_label_primary DESC, l1.wlzl_language, l1.wlzl_id )";

		$rankedQuery = $dbr->newSelectQueryBuilder()
			->select( [ 'l1.wlzl_id', 'row_num' => $rankExpr ] )
			->from( 'wikilambda_zobject_labels', 'l1' );

		// Restricting by type before ranking cannot change any per-zid winner:
		// a zid has exactly one wlzl_type across all of its label rows, so the
		// filter keeps all-or-none of each partition. Applying it here rather
		// than on the outer query prunes the window sort to one type's rows.
		if ( $type !== null ) {
			$rankedQuery->where( [ 'l1.wlzl_type' => $type ] );
		}

		// Subquery yielding exactly one winning label row id per zid
		$prefQuery = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzl_id' ] )
			->rawTables( [ 'ranked' => new Subquery( $rankedQuery->getSQL() ) ] )
			->where( [ 'row_num' => 1 ] );

		$pageJoinConditions = [
			'p.page_title = l1.wlzl_zobject_zid',
			'p.page_namespace = ' . NS_MAIN
		];

		// Create query to select the preferred label for each zid
		// - Inner join on the winning label row id to keep one row per zid
		// - Join with zobject entries in the page table to order objects by creation date
		$queryBuilder = $dbr->newSelectQueryBuilder()
			->select( [
				'p.page_id',
				'l1.wlzl_zobject_zid',
				'l1.wlzl_label',
				'l1.wlzl_language',
				'l1.wlzl_type',
				'l1.wlzl_label_normalised',
				'l1.wlzl_label_primary',
				'l1.wlzl_return_type'
			] )
			->from( 'wikilambda_zobject_labels', 'l1' )
			->join( $prefQuery, 'pref', 'l1.wlzl_id = pref.wlzl_id' )
			->leftJoin( 'page', 'p', $pageJoinConditions );

		// Semantically redundant with the ranked-subquery filter above (the
		// join on the winning wlzl_id already restricts rows to this type),
		// but restated here so the optimiser can prune this scan too rather
		// than reading and sorting every label row.
		if ( $type !== null ) {
			$queryBuilder->where( [ 'l1.wlzl_type' => $type ] );
		}

		return $queryBuilder;
	}

	/**
	 * Create OR aggregated LIKE statements for the whole (trimmed) substring, and
	 * for each large token (>2 chars) from the searchTerm.
	 * The search term is tokenized by splitting by whitespace characters.
	 *
	 * @param string $searchColumn
	 * @param string $searchTerm
	 * @return IExpression|null
	 */
	private function getStringMatchCondition( $searchColumn, $searchTerm ) {
		$dbr = $this->dbProvider->getReplicaDatabase();
		$tokens = preg_split( '/\s+/', trim( $searchTerm ), -1, PREG_SPLIT_NO_EMPTY );

		// Return null if there are no string match conditions
		if ( count( $tokens ) === 0 ) {
			return null;
		}

		$conditions = [];

		// Add condition for whole substring (trimmed)
		$conditions[] = $dbr->expr(
			$searchColumn,
			IExpression::LIKE,
			new LikeValue( $dbr->anyString(), trim( $searchTerm ), $dbr->anyString() )
		);

		// Add additional conditions for largest tokens
		foreach ( $tokens as $token ) {
			if ( strlen( $token ) > 2 ) {
				// NOTE: length this is not a good method to determine stop words and is not
				// applicable to all languages, but the whole substring is already part of the
				// search and this method effective to filter out most of the bad matches.
				$conditions[] = $dbr->expr(
					$searchColumn,
					IExpression::LIKE,
					new LikeValue( $dbr->anyString(), $token, $dbr->anyString() )
				);
			}
		}

		// Use OR to aggregate results
		return $dbr->orExpr( $conditions );
	}

	/**
	 * Search functions that match a series of conditions:
	 * * are running functions (they must have connected implementations)
	 * * have a label that partially matches the given searchTerm, and
	 * * either have fully renderable inputs and outputs (to be used by WP integration)
	 * * or have the specified input and output types
	 *
	 * @param string $searchTerm Term to search in the label database
	 * @param string[] $languages List of language Zids to filter by
	 * @param bool $renderable Whether to only filter through functions with renderable IOs
	 * @param string[] $inputTypes List of input types to match the functions
	 * @param string|null $outputType List of output type to match the functions
	 * @return IResultWrapper
	 */
	public function searchFunctions(
		$searchTerm,
		$languages,
		$renderable = false,
		$inputTypes = [],
		$outputType = null
	) {
		$dbr = $this->dbProvider->getReplicaDatabase();

		// Subquery: Available function zids
		// * if renderable is true, set conditions to only renderable types
		// * else, set conditions to inputTypes and outputType
		// If no function filtering is required, $functionsQuery will be null
		$functionsQuery = $renderable ?
			$this->functionsByRenderableIOQuery() :
			$this->functionsByIOTypesQuery( $inputTypes, $outputType );

		// Subquery: Preferred labels for all functions
		// * Only rank and return labels of functions
		// * Only return necessary fields
		$preferredLabelsQuery = $this->getPreferredLabelsQuery( $languages, ZTypeRegistry::Z_FUNCTION );
		$preferredLabelsQuery
			->clearFields()
			->fields( [ 'p.page_id', 'l1.wlzl_zobject_zid', 'l1.wlzl_label', 'l1.wlzl_language' ] );

		// String match condition: match tokenized searchTerm substrings (if any)
		$searchTerm = ZObjectUtils::comparableString( $searchTerm );
		$searchColumn = ZObjectUtils::isValidZObjectReference( $searchTerm ) ?
			'wlzl_zobject_zid' : 'wlzl_label_normalised';

		// Create main query builder
		$queryBuilder = $dbr->newSelectQueryBuilder()
			->select( [
				'page_id',
				'lb.wlzl_zobject_zid',
				'wlzl_type',
				'wlzl_return_type',
				'lb.wlzl_language',
				'lb.wlzl_label',
				'wlzl_label_primary',
				'wlzl_id',
				'preferred_label' => 'pl.wlzl_label',
				'preferred_language' => 'pl.wlzl_language'
			] )
			->from( 'wikilambda_zobject_labels', 'lb' )
			// Inner join with preferred labels Subquery
			->join( $preferredLabelsQuery, 'pl', 'lb.wlzl_zobject_zid = pl.wlzl_zobject_zid' )
			->where( [ 'wlzl_type' => 'Z8' ] );

		// If searchTerm is not empty, add string match conditions
		$stringMatchCondition = $this->getStringMatchCondition( $searchColumn, $searchTerm );
		if ( $stringMatchCondition ) {
			$queryBuilder->andWhere( $stringMatchCondition );
		}

		// If functionsQuery is not null, Left join and filter by wlzo_main_zid IS NOT NULL condition
		if ( $functionsQuery ) {
			$queryBuilder
				->leftJoin( $functionsQuery, 'fn', 'lb.wlzl_zobject_zid = fn.wlzo_main_zid' )
				->andWhere( 'fn.wlzo_main_zid IS NOT NULL' );
		}

		// Return result set:
		return $queryBuilder
			->caller( __METHOD__ )
			->fetchResultSet();
	}

	/**
	 * Generates a query that returns a table with all the existing
	 * test objects, their function, and their status:
	 * * is_connected: whether the test is connected to the function
	 * * is_passing: whether the test is passing against all the
	 *   function's connected implementations
	 *
	 * @return string
	 */
	public function getTestStatusQuery(): string {
		$dbr = $this->dbProvider->getReplicaDatabase();

		$connQueryBuilder = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzo_related_zobject' ] )
			->from( 'wikilambda_zobject_join' )
			->where( [ 'wlzo_key' => ZTypeRegistry::Z_FUNCTION_TESTERS ] );

		$resultsQueryBuilder = $dbr->newSelectQueryBuilder()
			->select( [ 'wlztr_ztester_zid', 'wlztr_pass' ] )
			->from( 'wikilambda_ztester_results' )
			->join( 'wikilambda_zobject_join', 'c2', 'c2.wlzo_related_zobject = wlztr_zimplementation_zid' );

		$queryBuilder = $dbr->newSelectQueryBuilder()
			->select( [
				'test_zid' => 'wlzf_ref_zid',
				'function_zid' => 'wlzf_zfunction_zid',
				'is_passing' => 'MIN( wlztr_pass )',
				'is_connected' => 'CASE WHEN wlzo_related_zobject IS NOT NULL THEN 1 ELSE 0 END',
				'all_tests' => 'COUNT(*) OVER( PARTITION BY wlzf_zfunction_zid )'
			] )
			->from( 'wikilambda_zobject_function_join' )
			->leftJoin( $connQueryBuilder, 'c1', 'c1.wlzo_related_zobject = wlzf_ref_zid' )
			->leftJoin( $resultsQueryBuilder, 'r1', 'r1.wlztr_ztester_zid = wlzf_ref_zid' )
			->where( [ 'wlzf_type' => ZTypeRegistry::Z_TESTER ] )
			->groupBy( [ 'wlzf_ref_zid', 'wlzf_zfunction_zid' ] );

		return $queryBuilder->getSQL();
	}

	/**
	 * Given a function zid and its latest revision id returns a table
	 * with the status of all the tests of its connected tests against
	 * its connected implementations, and a flag reflecting whether the
	 * test result is already stored in the tests results table.
	 *
	 * @return array
	 */
	public function getTestStatusForLatestRevisions( string $functionZid, int $functionRevision ): array {
		$dbr = $this->dbProvider->getPrimaryDatabase();

		$queryBuilder = $dbr->newSelectQueryBuilder()
			->select( [
				'implementation_zid' => 'imp.wlzo_related_zobject',
				'implementation_revision' => 'imp_page.page_latest',
				'tester_zid' => 'tst.wlzo_related_zobject',
				'tester_revision' => 'tst_page.page_latest',
				'has_result' => 'wlztr_id IS NOT NULL',
				'passed' => 'wlztr_pass',
				'result' => 'wlztr_returnobject'
			] )
			// get connected implementations for function zid
			->from( 'wikilambda_zobject_join', 'imp' )
			// pair each connected implementation fo every connected test
			->join( 'wikilambda_zobject_join', 'tst', [
				'tst.wlzo_main_zid = imp.wlzo_main_zid',
				'tst.wlzo_key' => ZTypeRegistry::Z_FUNCTION_TESTERS,
			] )
			// get the latest revision for each implementation from page table
			->join( 'page', 'imp_page', [
				'imp_page.page_title = imp.wlzo_related_zobject',
				'imp_page.page_namespace' => 0,
			] )
			// get the latst revision for each test from page table
			->join( 'page', 'tst_page', [
				'tst_page.page_title = tst.wlzo_related_zobject',
				'tst_page.page_namespace' => 0,
			] )
			// check the test results for the pairs in their latest revisions
			->leftJoin( 'wikilambda_ztester_results', null, [
				'wlztr_zfunction_zid' => $functionZid,
				'wlztr_zfunction_revision' => $functionRevision,
				'wlztr_zimplementation_zid = imp.wlzo_related_zobject',
				'wlztr_zimplementation_revision = imp_page.page_latest',
				'wlztr_ztester_zid = tst.wlzo_related_zobject',
				'wlztr_ztester_revision = tst_page.page_latest',
			] )
			->where( [
				'imp.wlzo_main_zid' => $functionZid,
				'imp.wlzo_key' => ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS,
			] );

		$rows = $queryBuilder
			->caller( __METHOD__ )
			->fetchResultSet();

		$results = [];
		foreach ( $rows as $row ) {
			$results[] = [
				'implementationZid' => $row->implementation_zid,
				'implementationRevision' => (int)$row->implementation_revision,
				'testZid' => $row->tester_zid,
				'testRevision' => (int)$row->tester_revision,
				'hasResult' => (bool)$row->has_result,
				'passed' => (bool)$row->passed,
				'result' => $row->result
			];
		}
		return $results;
	}

	/**
	 * Gets from the secondary database the ZID of a given BCP47 (or MediaWiki) language code
	 *
	 * @param string $code The BCP47 (or MediaWiki) language code for which to search
	 * @return ?string The ZID of the matching ZLanguage object, or null if not found.
	 */
	public function findZLanguageFromCode( string $code ): ?string {
		return $this->findZLanguagesFromCodes( [ $code ] )[$code] ?? null;
	}

	/**
	 * Gets from the secondary database the ZIDs for a set of BCP47 (or MediaWiki) language
	 * codes in a single query. Only codes that are found appear in the returned map.
	 *
	 * @param string[] $codes The BCP47 (or MediaWiki) language codes for which to search
	 * @return array<string,string> Map of code => ZID for all codes that were found.
	 */
	public function findZLanguagesFromCodes( array $codes ): array {
		$dbr = $this->dbProvider->getReplicaDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzlangs_zid', 'wlzlangs_language' ] )
			->from( 'wikilambda_zlanguages' )
			->where( [ 'wlzlangs_language' => $codes ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$map = [];
		foreach ( $res as $row ) {
			$map[ (string)$row->wlzlangs_language ] = (string)$row->wlzlangs_zid;
		}
		return $map;
	}

	/**
	 * Search labels in the secondary database, filtering by language Zids, type or label string.
	 *
	 * @param string $searchTerm Term to search in the label database
	 * @param bool $exact Whether to search by exact match
	 * @param string[] $languages List of language Zids to filter by
	 * @param string[] $types List of type Zids to filter by; will be aggregated with OR
	 * @param string[] $returnTypes List of return type Zids to filter by; will be aggregated with OR
	 * @param string|null $continue Id to start. If null, start from the first result.
	 * @param int|null $limit Maximum number of results to return.
	 * @return IResultWrapper
	 */
	public function searchZObjectLabels(
		$searchTerm,
		$exact = false,
		$languages = [],
		$types = [],
		$returnTypes = [],
		$continue = null,
		$limit = null
	) {
		$dbr = $this->dbProvider->getReplicaDatabase();
		$conditions = [];

		// Set language filter if any
		if ( count( $languages ) > 0 ) {
			$conditions['wlzl_language'] = $languages;
		}

		// Set type conditions
		if ( count( $types ) > 0 ) {
			$conditions[ 'wlzl_type' ] = $types;
		}

		// Set minimum id bound if we are continuing a paged result
		if ( $continue !== null ) {
			$conditions[] = $dbr->expr( 'wlzl_id', '>=', $continue );
		}

		// Set search term and search column
		if ( ZObjectUtils::isValidZObjectReference( $searchTerm ) ) {
			$searchColumn = 'wlzl_zobject_zid';
		} elseif ( $exact ) {
			$searchColumn = 'wlzl_label';
		} else {
			$searchColumn = 'wlzl_label_normalised';
			$searchTerm = ZObjectUtils::comparableString( $searchTerm );
		}

		// If searchTerm is not empty, add string match conditions
		$stringMatchCondition = $this->getStringMatchCondition( $searchColumn, $searchTerm );
		if ( $stringMatchCondition ) {
			$conditions[] = $stringMatchCondition;
		}

		// Create query builder
		$queryBuilder = $dbr->newSelectQueryBuilder()
			->select( [
				'wlzl_zobject_zid',
				'wlzl_type',
				'wlzl_language',
				'wlzl_label',
				'wlzl_label_normalised',
				'wlzl_label_primary',
				'wlzl_id'
			] )
			->from( 'wikilambda_zobject_labels' )
			->where( $conditions )
			->orderBy( 'wlzl_id', SelectQueryBuilder::SORT_ASC )
			->orderBy( 'wlzl_label_primary', SelectQueryBuilder::SORT_DESC );

		// Set return type leftJoin and field if return_types is present in the filters
		if ( count( $returnTypes ) > 0 ) {
			// To support filtering by return type (including compound types like Z881(Zxxx)),
			// we must join a subquery (aliased as 'ret') that provides the return_type for each ZObject.
			// This join must be present before any filter referencing ret.return_type, otherwise the SQL
			// will fail with 'Unknown column'.
			//
			// MediaWiki's database abstraction layer does NOT allow SQL expressions (like CASE ... END)
			// as column names in WHERE clauses, for security and SQL injection protection. Therefore,
			// we cannot use a conditional column for fallback logic directly in the filter.
			//
			// Instead, we implement fallback logic using an OR of four conditions for each returnType:
			//   1. ret.return_type = $rt (exact match on joined return type)
			//   2. ret.return_type LIKE $rt( (compound type match on joined return type)
			//   3. ret.return_type IS NULL AND wlzl_type = $rt (fallback to base type if join is missing)
			//   4. ret.return_type IS NULL AND wlzl_type LIKE $rt( (fallback to compound base type)
			//
			// All filter conditions are built as IExpression objects for compatibility with MediaWiki's DB layer.
			// This approach ensures both direct and fallback return type matching in a safe, DB-compatible way.
			$returnTypeQueryBuilder = $this->getReturnTypeQuery();
			$queryBuilder->leftJoin( $returnTypeQueryBuilder, 'ret', 'wlzl_zobject_zid = ret.wlzo_main_zid' );

			$returnTypeOrExprs = [];
			foreach ( $returnTypes as $rt ) {
				$returnTypeOrExprs[] = $dbr->orExpr( [
					$dbr->expr( 'ret.return_type', '=', $rt ),
					$dbr->expr( 'ret.return_type', IExpression::LIKE, new LikeValue( $rt . '(', $dbr->anyString() ) ),
					$dbr->andExpr( [
						$dbr->expr( 'ret.return_type', '=', null ),
						$dbr->expr( 'wlzl_type', '=', $rt )
					] ),
					$dbr->andExpr( [
						$dbr->expr( 'ret.return_type', '=', null ),
						$dbr->expr( 'wlzl_type', IExpression::LIKE, new LikeValue( $rt . '(', $dbr->anyString() ) )
					] )
				] );
			}
			if ( count( $returnTypeOrExprs ) === 1 ) {
				$queryBuilder->andWhere( $returnTypeOrExprs[0] );
			} else {
				$queryBuilder->andWhere( $dbr->orExpr( $returnTypeOrExprs ) );
			}
		}

		// Set limit if not null
		if ( $limit ) {
			$queryBuilder->limit( $limit );
		}

		return $queryBuilder
			->caller( __METHOD__ )
			->fetchResultSet();
	}

	/**
	 * Fetch labels in the secondary database for a batch of objects by ZID,
	 * in a given language.
	 *
	 * @param string[] $zids
	 * @param string $languageCode Code of the language in which to fetch labels
	 * @param bool $fallback Whether to only match in the given language, or use
	 *   the language fallback chain (default behaviour).
	 * @return array<string,?string> Map of ZID => best matching label or null
	 */
	public function fetchZObjectLabels( array $zids, $languageCode, $fallback = true ): array {
		// Initialize result array with null values for each ZID
		$result = array_fill_keys( $zids, null );

		// Get language registry
		$zLangRegistry = ZLangRegistry::singleton();

		// Provided language code is not known, so fall back to English.
		$languageCode = $zLangRegistry->isLanguageKnownGivenCode( $languageCode ) ? $languageCode : 'en';
		$languageZid = $zLangRegistry->getLanguageZidFromCode( $languageCode );

		// Set language filter
		$languages = [ $languageZid ];
		if ( $fallback ) {
			// TODO (T362246): Dependency-inject
			$languageFallback = MediaWikiServices::getInstance()->getLanguageFallback();
			$languages = $zLangRegistry->getListOfFallbackLanguageZids( $languageFallback, $languageCode );
		}

		$dbr = $this->dbProvider->getReplicaDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzl_zobject_zid', 'wlzl_language', 'wlzl_label' ] )
			->from( 'wikilambda_zobject_labels' )
			->where( [
				'wlzl_zobject_zid' => $zids,
				'wlzl_language' => $languages,
				// We only want primary labels, not aliases
				'wlzl_label_primary' => '1',
			] )
			->orderBy( 'wlzl_id', SelectQueryBuilder::SORT_ASC )
			->caller( __METHOD__ )
			->fetchResultSet();

		// First pass: bucket DB rows as [ zobjectZid => [ languageZid => label ] ].
		// This lets us apply fallback preference order in a second pass.
		$labelsByZid = [];
		foreach ( $res as $row ) {
			$zid = $row->wlzl_zobject_zid;
			if ( !array_key_exists( $zid, $labelsByZid ) ) {
				$labelsByZid[$zid] = [];
			}
			$labelsByZid[$zid][ $row->wlzl_language ] = $row->wlzl_label;
		}

		// Second pass: for each requested ZID, pick the first label available in
		// the caller's language-preference order (requested lang -> fallbacks).
		foreach ( $zids as $zid ) {
			if ( !array_key_exists( $zid, $labelsByZid ) ) {
				continue;
			}
			foreach ( $languages as $languageZidInOrder ) {
				if ( array_key_exists( $languageZidInOrder, $labelsByZid[$zid] ) ) {
					$result[$zid] = $labelsByZid[$zid][ $languageZidInOrder ];
					break;
				}
			}
		}

		return $result;
	}

	/**
	 * Fetch the label in the secondary database for a given object by Zid, in a given language.
	 * Returns null if no labels are found in the given language or any other language in that
	 * language's fallback chain, including English (Z1002). If the language code given is not
	 * recognised, this will fall back to returning the English label, if available.
	 *
	 * @param string $zid Term to search in the label database
	 * @param string $languageCode Code of the language in which to fetch the label
	 * @param bool $fallback Whether to only match in the given language, or use
	 *   the language fallback change (default behaviour).
	 * @return string|null
	 */
	public function fetchZObjectLabel( $zid, $languageCode, $fallback = true ) {
		$dbr = $this->dbProvider->getReplicaDatabase();

		$conditions = [	'wlzl_zobject_zid' => $zid ];

		$zLangRegistry = ZLangRegistry::singleton();

		// Provided language code is not known, so fall back to English.
		$languageCode = $zLangRegistry->isLanguageKnownGivenCode( $languageCode ) ? $languageCode : 'en';
		$languageZid = $zLangRegistry->getLanguageZidFromCode( $languageCode );

		// Set language filter
		$languages = [ $languageZid ];
		if ( $fallback ) {
			// TODO (T362246): Dependency-inject
			$languageFallback = MediaWikiServices::getInstance()->getLanguageFallback();
			$languages = $zLangRegistry->getListOfFallbackLanguageZids( $languageFallback, $languageCode );
		}
		$conditions[ 'wlzl_language' ] = $languages;

		// We only want primary labels, not aliases
		$conditions[ 'wlzl_label_primary' ] = '1';

		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzl_language', 'wlzl_label' ] )
			->from( 'wikilambda_zobject_labels' )
			->where( $conditions )
			->orderBy( 'wlzl_id', SelectQueryBuilder::SORT_ASC )
			// Hard-coded performance limit just in case there's a very long / circular language fallback chain.
			->limit( 5 )
			->caller( __METHOD__ )
			->fetchResultSet();

		// No hits at all; allow callers to give a fallback message or trigger a DB fetch if they want.
		if ( $res->numRows() === 0 ) {
			return null;
		}

		// Collapse labels into a simple array
		$labels = [];
		foreach ( $res as $row ) {
			$labels[$row->wlzl_language] = $row->wlzl_label;
		}

		// Walk the labels in order of the language chain, so that language preference is preserved
		foreach ( $languages as $index => $languageZid ) {
			if ( array_key_exists( $languageZid, $labels ) ) {
				return $labels[ $languageZid ];
			}
		}

		// Somehow we've reached this point without a hit? Oh well.
		return null;
	}

	/**
	 * Get the return type of a given Function Zid or null if not available
	 *
	 * @param string $zid
	 * @return string|null
	 */
	public function fetchZFunctionReturnType( $zid ): ?string {
		$dbr = $this->dbProvider->getReplicaDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzl_return_type' ] )
			->from( 'wikilambda_zobject_labels' )
			->where( [
				'wlzl_zobject_zid' => $zid,
				'wlzl_type' => array_keys( ZTypeRegistry::CALLABLE_TYPE_KEYS ),
			] )
			->limit( 1 )
			->caller( __METHOD__ )
			->fetchField();

		return $res ? (string)$res : null;
	}

	/**
	 * Search implementations in the secondary database, return the first one
	 * This function is primarily used for the example API request
	 *
	 * @return string
	 */
	public function findFirstZImplementationFunction(): string {
		$dbr = $this->dbProvider->getReplicaDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzf_zfunction_zid' ] )
			->from( 'wikilambda_zobject_function_join' )
			->where( [
				'wlzf_type' => ZTypeRegistry::Z_IMPLEMENTATION,
			] )
			->limit( 1 )
			->caller( __METHOD__ )
			->fetchField();

		return $res ? (string)$res : '';
	}

	/**
	 * Converts findReferencedZObjectsByZFunctionId into a list of zids
	 *
	 * @param string $zid the ZID of the ZFunction
	 * @param string $type the type of the ZFunction reference
	 * @return string[] All ZIDs of referenced ZObjects associated to the ZFunction
	 */
	public function findReferencedZObjectsByZFunctionIdAsList(
		$zid,
		$type
	): array {
		$res = $this->findReferencedZObjectsByZFunctionId( $zid, $type );
		$zids = [];
		foreach ( $res as $row ) {
			$zids[] = $row->wlzf_ref_zid;
		}

		return $zids;
	}

	/**
	 * Search implementations in the secondary database and return all matching a given ZID
	 *
	 * @param string $zid the ZID of the ZFunction
	 * @param string $type the type of the ZFunction reference
	 * @param string|null $continue Id to start. If null (the default), start from the first result.
	 * @param int|null $limit Maximum number of results to return. Defaults to 10
	 * @return IResultWrapper
	 */
	public function findReferencedZObjectsByZFunctionId(
			$zid,
			$type,
			$continue = null,
			$limit = 10
		) {
		$dbr = $this->dbProvider->getReplicaDatabase();

		$conditions = [
			'wlzf_zfunction_zid' => $zid,
			'wlzf_type' => $type
		];

		// Set minimum id bound if we are continuing a paged result
		if ( $continue !== null ) {
			$conditions[] = $dbr->expr( 'wlzf_id', '>=', $continue );
		}
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzf_ref_zid', 'wlzf_id' ] )
			->from( 'wikilambda_zobject_function_join' )
			->where( $conditions )
			->orderBy( 'wlzf_id', SelectQueryBuilder::SORT_ASC )
			->limit( $limit )
			->caller( __METHOD__ )
			->fetchResultSet();

		return $res;
	}

	/**
	 * Add a record to the database for a given ZObject ID and ZFunction ID
	 *
	 * @param string $refId the ZObject ref ID
	 * @param string $zFunctionId the ZFunction ID
	 * @param string $type the type of the ZFunction reference
	 * @return void|bool
	 */
	public function insertZFunctionReference( $refId, $zFunctionId, $type ) {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$dbw->newInsertQueryBuilder()
			->insertInto( 'wikilambda_zobject_function_join' )
			->rows( [
				[
					'wlzf_ref_zid' => $refId,
					'wlzf_zfunction_zid' => $zFunctionId,
					'wlzf_type' => $type
				]
			] )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Remove a given ZObject ref from the secondary database
	 *
	 * @param string $refId the ZObject ID
	 * @return void
	 */
	public function deleteZFunctionReference( $refId ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$dbw->newDeleteQueryBuilder()
			->deleteFrom( 'wikilambda_zobject_function_join' )
			->where( [ 'wlzf_ref_zid' => $refId ] )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Reconcile the wikilambda_zobject_function_join row for a given referring ZID
	 * with the desired function reference, writing only the actual difference.
	 *
	 * The table holds at most one row per wlzf_ref_zid by application invariant:
	 * implementations and testers each point to a single parent function. When
	 * $expectedFunctionZid is null the ZObject no longer references a function
	 * (e.g. its type changed away from Z14/Z20) and any existing row is removed.
	 * When the existing row already matches the desired tuple, no writes are
	 * issued and the wlzf_id is preserved. (T362248)
	 *
	 * @param string $refId Referring ZObject's ZID
	 * @param string|null $expectedFunctionZid Target function ZID, or null if no reference is wanted
	 * @param string|null $expectedType Referring ZObject's type (Z14 or Z20), or null with $expectedFunctionZid
	 */
	public function synchroniseZFunctionReference(
		string $refId,
		?string $expectedFunctionZid,
		?string $expectedType
	): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$existingRows = $dbw->newSelectQueryBuilder()
			->select( [ 'wlzf_id', 'wlzf_zfunction_zid', 'wlzf_type' ] )
			->from( 'wikilambda_zobject_function_join' )
			->where( [ 'wlzf_ref_zid' => $refId ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$existing = [];
		foreach ( $existingRows as $row ) {
			$existing[] = $row;
		}

		$hasDesired = ( $expectedFunctionZid !== null && $expectedType !== null );

		// Defensive: if a prior bug left multiple rows for this refId, fall back
		// to delete-then-insert to restore the one-row invariant.
		if ( count( $existing ) > 1 ) {
			$dbw->newDeleteQueryBuilder()
				->deleteFrom( 'wikilambda_zobject_function_join' )
				->where( [ 'wlzf_ref_zid' => $refId ] )
				->caller( __METHOD__ )->execute();
			if ( $hasDesired ) {
				$this->insertZFunctionReference( $refId, $expectedFunctionZid, $expectedType );
			}
			return;
		}

		if ( $existing === [] ) {
			if ( $hasDesired ) {
				$this->insertZFunctionReference( $refId, $expectedFunctionZid, $expectedType );
			}
			return;
		}

		$row = $existing[0];

		if ( !$hasDesired ) {
			$dbw->newDeleteQueryBuilder()
				->deleteFrom( 'wikilambda_zobject_function_join' )
				->where( [ 'wlzf_id' => (int)$row->wlzf_id ] )
				->caller( __METHOD__ )->execute();
			return;
		}

		if (
			$row->wlzf_zfunction_zid === $expectedFunctionZid
			&& $row->wlzf_type === $expectedType
		) {
			// No change — preserve wlzf_id.
			return;
		}

		$dbw->newUpdateQueryBuilder()
			->update( 'wikilambda_zobject_function_join' )
			->set( [
				'wlzf_zfunction_zid' => $expectedFunctionZid,
				'wlzf_type' => $expectedType,
			] )
			->where( [ 'wlzf_id' => (int)$row->wlzf_id ] )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * For the given main ZObject and key, return the related ZObjects.
	 *
	 * Related ZObjects may be ZIDs or string encodings of
	 * compound ZObjects, such as "Z881(Z6)" for typed list of strings.
	 *
	 * @param string $mainZid ZID of the main ZObject
	 * @param string $key ZID of the key that indicates the relationship
	 * @return string[]
	 */
	public function findRelatedZObjectsByKeyAsList( $mainZid, $key ): array {
		$res = $this->findRelatedZObjectsByKey( $mainZid, $key );
		$related = [];

		foreach ( $res as $row ) {
			$related[] = $row->wlzo_related_zobject;
		}
		return $related;
	}

	/**
	 * For the given main ZObject and key, return the related ZObjects.
	 *
	 * Related ZObjects may be ZIDs or string encodings of
	 * compound ZObjects, such as "Z881(Z6)" for typed list of strings.
	 *
	 * @param string $mainZid ZID of the main ZObject
	 * @param string $key ZID of the key that indicates the relationship
	 * @param string|null $continue Id to start. If null (the default), start from the first result.
	 * @param int|null $limit Maximum number of results to return. Defaults to 10
	 * @return IResultWrapper
	 */
	public function findRelatedZObjectsByKey( $mainZid, $key, $continue = null, $limit = 10 ) {
		$dbr = $this->dbProvider->getReplicaDatabase();

		$conditions = [
			'wlzo_main_zid' => $mainZid,
			'wlzo_key' => $key
		];

		// Set minimum id bound if we are continuing a paged result
		if ( $continue !== null ) {
			$conditions[] = $dbr->expr( 'wlzo_id', '>=', $continue );
		}
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'wlzo_related_zobject', 'wlzo_id' ] )
			->from( 'wikilambda_zobject_join' )
			->where( $conditions )
			->orderBy( 'wlzo_id', SelectQueryBuilder::SORT_ASC )
			->limit( $limit )
			->caller( __METHOD__ )
			->fetchResultSet();

		return $res;
	}

	/**
	 * For the given related ZObject and key, return the main ZObjects (e.g. functions) that reference it.
	 *
	 * @param string $relatedZid ZID of the related ZObject (e.g. implementation or tester)
	 * @param string $key ZID of the key that indicates the relationship (e.g. Z8K4 or Z8K3)
	 * @return string[] List of main ZIDs (e.g. function ZIDs) that reference the related ZObject via the key
	 */
	public function findFunctionsReferencingZObjectByKey( $relatedZid, $key ): array {
		$dbr = $this->dbProvider->getReplicaDatabase();

		$conditions = [
			'wlzo_related_zobject' => $relatedZid,
			'wlzo_key' => $key
		];
		return $dbr->newSelectQueryBuilder()
			->select( 'wlzo_main_zid' )
			->from( 'wikilambda_zobject_join' )
			->where( $conditions )
			->caller( __METHOD__ )
			->fetchFieldValues();
	}

	/**
	 * Find all function Zids for which all their input and output types can
	 * be converted from and to strings.
	 * This means that:
	 *
	 * * all their input types are either:
	 * ** in PARSEABLE_INPUT_TYPES (Z6/String, Z60/Language, Wikidata types), or
	 * ** enums, or
	 * ** have a parser function, and
	 *
	 * * their output type is either:
	 * ** in RENDERABLE_OUTPUT_TYPES (Z6/String, Z89/HTML Fragment), or
	 * ** have a renderer function.
	 *
	 * @return string[]
	 */
	public function findFunctionsByRenderableIO(): array {
		return $this->functionsByRenderableIOQuery()
			->caller( __METHOD__ )
			->fetchFieldValues();
	}

	/**
	 * Returns a Query that returns all the function Zids for which:
	 * * all their inputs are of parseable type, and
	 * * their output type is renderable.
	 *
	 * We understand that:
	 *
	 * * input types are parseable if they are:
	 * ** in PARSEABLE_INPUT_TYPES (Z6/String, Z60/Language, Wikidata types), or
	 * ** enums, or
	 * ** have a parser function, and
	 *
	 * * output types are renderable if they are:
	 * ** in RENDERABLE_OUTPUT_TYPES (Z6/String, Z89/HTML Fragment), or
	 * ** have a renderer function.
	 *
	 * @return SelectQueryBuilder
	 */
	private function functionsByRenderableIOQuery() {
		$dbr = $this->dbProvider->getReplicaDatabase();

		// Subquery: Functions with input and output types that are renderable
		$functionJoinsSQL = $this->getRenderableIOQuery()->getSQL();

		$outputRenderableCond = $dbr->conditional( [ 'wlzo_key' => 'Z8K2', 'renderable' => 1 ], '1', 'NULL' );
		$inputRenderableCond = $dbr->conditional( [ 'wlzo_key' => 'Z8K1', 'renderable' => 1 ], '1', 'NULL' );
		$inputCond = $dbr->conditional( [ 'wlzo_key' => 'Z8K1' ], '1', 'NULL' );

		// Aggregate conditions:
		// * there's one renderable output
		// * the number of inputs is the same as the number of renderable inputs
		$aggregateConditions = [
			'COUNT(' . $outputRenderableCond . ') = 1',
			'COUNT(' . $inputCond . ') = COUNT(' . $inputRenderableCond . ')'
		];

		$functionsQuery = $dbr->newSelectQueryBuilder()
			->select( 'wlzo_main_zid' )
			->from( new Subquery( $functionJoinsSQL ), 'fj' )
			->where( [ 'wlzo_main_type' => 'Z8' ] )
			->groupBy( 'wlzo_main_zid' )
			->having( $aggregateConditions );

		return $functionsQuery;
	}

	/**
	 * Returns a Query that returns the wikilambda_zobject_join table
	 * with an additional column named "renderable", which holds a
	 * boolean (1/0) value:
	 *
	 * * For every output row (wlzo_key=Z8K2), renderable is true if:
	 * ** output type is in RENDERABLE_OUTPUT_TYPES (Z6/String, Z89/HTML Fragment), or
	 * ** output type has a renderer function
	 *
	 * * For every input row (wlzo_key=Z8K1), renderable is true if:
	 * ** input type is in RENDERABLE_INPUT_TYPES (Z6/String, Wikidata types), or
	 * ** input type is an enum, or
	 * ** input type has a parser function
	 *
	 * @return SelectQueryBuilder
	 */
	private function getRenderableIOQuery() {
		$dbr = $this->dbProvider->getReplicaDatabase();

		$renderableOrExpr = [
			// Input has parser
			$dbr->expr( 'it.wlzo_id', '!=', null ),
			// Output has renderer
			$dbr->expr( 'ot.wlzo_id', '!=', null ),
			// Input is enum
			$dbr->expr( 'ite.wlzo_main_type', '!=', null ),
		];

		// Add renderable input types
		foreach ( ZTypeRegistry::PARSEABLE_INPUT_TYPES as $type ) {
			$renderableOrExpr[] = $dbr->andExpr(
				[ 'f.wlzo_key' => 'Z8K1', 'f.wlzo_related_zobject' => $type ]
			);
		}

		 // Add renderable output types
		foreach ( ZTypeRegistry::RENDERABLE_OUTPUT_TYPES as $type ) {
			$renderableOrExpr[] = $dbr->andExpr(
				[ 'f.wlzo_key' => 'Z8K2', 'f.wlzo_related_zobject' => $type ]
			);
		}

		// Case statement conditions for the renderable column
		$renderableCase = $dbr->conditional(
			$dbr->orExpr( $renderableOrExpr ),
			'1',
			'0'
		);

		// Left Join with same table to see if input type has parser
		$inputParserConditions = [
			'f.wlzo_related_zobject = it.wlzo_main_zid',
			'f.wlzo_key' => 'Z8K1',
			'it.wlzo_key' => 'Z4K6'
		];

		// Left Join with same table to see if output type has renderer
		$outputRendererConditions = [
			'f.wlzo_related_zobject = ot.wlzo_main_zid',
			'f.wlzo_key' => 'Z8K2',
			'ot.wlzo_key' => 'Z4K5'
		];

		// Left Join with subquery that finds types with enums
		$enumsQueryBuilder = $dbr->newSelectQueryBuilder()
			->select( 'wlzo_main_type' )
			->distinct()
			->from( 'wikilambda_zobject_join' )
			->where( [ 'wlzo_key' => 'instanceofenum' ] );
		$inputEnumConditions = [
			'f.wlzo_related_zobject = ite.wlzo_main_type',
			'f.wlzo_key' => 'Z8K1'
		];

		// Unique implementation table subquery to only include running functions
		$runningFunctionQueryBuilder = $dbr->newSelectQueryBuilder()
			->select( 'wlzo_main_zid' )
			->distinct()
			->from( 'wikilambda_zobject_join' )
			->where( [ 'wlzo_key' => 'Z8K4' ] );
		$runningFunctionConditions = [ 'f.wlzo_main_zid = imp.wlzo_main_zid' ];

		// Build main query
		$renderableIOQuery = $dbr->newSelectQueryBuilder()
			->select( [
				'f.wlzo_id',
				'f.wlzo_main_zid',
				'f.wlzo_main_type',
				'f.wlzo_key',
				'f.wlzo_related_zobject',
				'f.wlzo_related_type',
				'renderable' => $renderableCase
			] )
			->from( 'wikilambda_zobject_join', 'f' )
			->leftJoin( 'wikilambda_zobject_join', 'it', $inputParserConditions )
			->leftJoin( 'wikilambda_zobject_join', 'ot', $outputRendererConditions )
			->leftJoin( $enumsQueryBuilder, 'ite', $inputEnumConditions )
			->join( $runningFunctionQueryBuilder, 'imp', $runningFunctionConditions );

		return $renderableIOQuery;
	}

	/**
	 * Find all functions Zids using at least the given number of each given input type, and using
	 * the given output type, if specified. Each result value is the ZID of one such function.
	 *
	 * Each specified type (in $inputTypes or $outputType) may be a ZID or a string encoding of a
	 * compound type (as made by ZObjectUtils::makeTypeFingerprint, such as "Z881(Z6)" for typed
	 * list of strings). Each number in $inputTypes must be an integer >= 1.  (Any number < 1
	 * is treated as if it were 1.)
	 *
	 * Example: for $inputTypes = ["Z881(Z1)" => 2, "Z8" => 1] and $outputType = "Z40"
	 * the result will include "Z889", the list element equality function, and any other
	 * functions that have at least 2 input arguments of type "Z881(Z1)", at least 1 input argument
	 * of type "Z8", and output of type "Z40".
	 *
	 * There must be at least one type mentioned, either in $inputTypes or $outputType;
	 * otherwise an empty array is returned.
	 *
	 * Internally, this method executes the query built by functionsByIOTypesQuery, which
	 * can be independently used to build subqueries for other purposes.
	 *
	 * @param array $inputTypes array of (type => minimum number of uses)
	 * @param string|null $outputType
	 * @return string[]
	 */
	public function findFunctionsByIOTypes( $inputTypes, $outputType = null ): array {
		$queryBuilder = $this->functionsByIOTypesQuery( $inputTypes, $outputType );
		return $queryBuilder === null ? [] :
			$queryBuilder
				->caller( __METHOD__ )
				->fetchFieldValues();
	}

	/**
	 * Returns a query that looks into the wikilambda_zobject_join table to return
	 * all the functions whose input and output types match the given conditions.
	 *
	 * If no inputs or output types are specified, returns null. This way the
	 * caller can decide whether to icorporate this subquery or avoid it if
	 * no filters need to be applied.
	 *
	 * @param array $inputTypes array of (type => minimum number of uses)
	 * @param string|null $outputType
	 * @return SelectQueryBuilder|null
	 */
	private function functionsByIOTypesQuery( $inputTypes, $outputType = null ) {
		$dbr = $this->dbProvider->getReplicaDatabase();

		// Select one type/count (and key) for the first query;
		// leave the other type/count pairs in $remainingTypes.
		if ( $outputType ) {
			$firstKey = 'Z8K2';
			$firstType = $outputType;
			$firstCount = 1;
			$remainingTypes = $inputTypes;
		} elseif ( count( $inputTypes ) > 0 ) {
			$firstKey = 'Z8K1';
			$firstType = array_key_first( $inputTypes );
			$firstCount = reset( $inputTypes );
			$remainingTypes = array_slice( $inputTypes, 1 );
		} else {
			// Return null if there's no inputs or outputs to filter by
			return null;
		}

		$query = $this->newIOTypeQuery( $dbr, $firstKey, $firstType, $firstCount );
		foreach ( $remainingTypes as $type => $count ) {
			$subQuery = $this->newIOTypeQuery( $dbr, 'Z8K1', $type, $count );
			$query = $dbr->newSelectQueryBuilder()
				->select( [ 'wlzo_main_zid' => 'q1.wlzo_main_zid' ] )
				->from( $query, 'q1' )
				->join( $subQuery, 'q2', 'q1.wlzo_main_zid = q2.wlzo_main_zid' );
		}

		return $query;
	}

	/**
	 * Returns a query that finds functions in wikilambda_zobject_join having at least
	 * $count rows with the given $key and $type, for use by functionsByIOTypesQuery().
	 *
	 * @param IReadableDatabase $dbr
	 * @param string $key
	 * @param string $type
	 * @param int $count
	 * @return SelectQueryBuilder
	 */
	private function newIOTypeQuery( $dbr, $key, $type, $count ) {
		// Match all related objects that are equals the given type,
		// or the related obejcts that contain the substring "type("
		// to include also generic types such as Z881(Z1), etc.
		$conditions = $dbr->andExpr( [
			$dbr->expr( 'wlzo_key', '=', $key ),
			$dbr->orExpr( [
				$dbr->expr( 'wlzo_related_zobject', '=', $type ),
				$dbr->expr( 'wlzo_related_zobject', IExpression::LIKE, new LikeValue( $type . '(', $dbr->anyString() ) )
			] )
		] );

		$query = $dbr->newSelectQueryBuilder()
				->select( [ 'wlzo_main_zid' ] )
				->from( 'wikilambda_zobject_join' )
				->where( $conditions );

		if ( $count > 1 ) {
			$query
				->groupBy( [ 'wlzo_main_zid' ] )
				->having( [ 'COUNT(*) >= ' . $count ] );
		} else {
			$query->distinct();
		}
		return $query;
	}

	/**
	 * Add a batch of rows to the database describing the relation between
	 * a main ZObject and a related one, given by the connecting key.
	 *
	 * Example: [ 'Z401', 'Z8', 'Z8K2', 'Z881(Z6)', 'Z4' ]
	 * Indicates that the main object (Z401) of type function (Z8) has an output
	 * type (Z8K2) with value typed list of strings (Z881(Z6)) and type type (Z4)
	 *
	 * @param array $relatedZObjects Array of rows to insert into the table.
	 *   Each row must be an object with the non-empty properties zid, type, key,
	 *   related_zid and related_type
	 * @return void
	 */
	public function insertRelatedZObjects( $relatedZObjects ): void {
		$rows = [];
		foreach ( $relatedZObjects as $zobject ) {
			$rows[] = [
				'wlzo_main_zid' => $zobject->zid,
				'wlzo_main_type' => $zobject->type,
				'wlzo_key' => $zobject->key,
				'wlzo_related_zobject' => $zobject->related_zid,
				'wlzo_related_type' => $zobject->related_type
			];
		}

		$dbw = $this->dbProvider->getPrimaryDatabase();
		$dbw->newInsertQueryBuilder()
			->insertInto( 'wikilambda_zobject_join' )
			->rows( $rows )
			->caller( __METHOD__ )
			->execute();
	}

	/**
	 * Delete all rows matching all of the non-null input values
	 *
	 * @param ?string $mainZid ZID of the main ZObject
	 * @param ?string $mainType ZID of the type of the main ZObject
	 * @param ?string $key ZID of a key indicating the relation between main and related ZObjects
	 * @param ?string $relatedZObject The related ZObject
	 * @param ?string $relatedType ZID of the type of the related ZObject
	 * @return void
	 */
	public function deleteRelatedZObjects(
		?string $mainZid,
		?string $mainType = null,
		?string $key = null,
		?string $relatedZObject = null,
		?string $relatedType = null
	): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();
		$conditions = [];
		if ( $mainZid !== null ) {
			$conditions['wlzo_main_zid'] = $mainZid;
		}
		if ( $mainType !== null ) {
			$conditions['wlzo_main_type'] = $mainType;
		}
		if ( $key !== null ) {
			$conditions['wlzo_key'] = $key;
		}
		if ( $relatedZObject !== null ) {
			$conditions['wlzo_related_zobject'] = $relatedZObject;
		}
		if ( $relatedType !== null ) {
			$conditions['wlzo_related_type'] = $relatedType;
		}

		$dbw->newDeleteQueryBuilder()
			->deleteFrom( 'wikilambda_zobject_join' )
			->where( $conditions )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Reconcile the rows in wikilambda_zobject_join that match a given scope filter
	 * with the desired set of relations, writing only the actual difference.
	 *
	 * Existing rows whose content tuple matches a desired row are preserved (their
	 * wlzo_id is reused); unmatched existing rows are deleted by id; desired rows
	 * with no match are inserted. When the desired set is identical to the
	 * existing-in-scope set, no writes are issued at all.
	 *
	 * The $existingFilter constrains "which existing rows count as in-scope" — the
	 * same shape of column => value pair that deleteRelatedZObjects() accepts.
	 * Typical scopes are ['wlzo_main_zid' => $zid] (the standard case for almost
	 * every ZObject save) and ['wlzo_main_type' => $typeZid, 'wlzo_key' => …]
	 * (used by Z_TYPE saves to manage the rows for their enum instances).
	 *
	 * @param array<string,string> $existingFilter Column => value pairs constraining the existing rows considered
	 * @param iterable<\stdClass> $desiredRows Iterable of objects with zid/type/key/related_zid/related_type
	 */
	public function synchroniseRelatedZObjects( array $existingFilter, iterable $desiredRows ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$desiredPayloads = [];
		foreach ( $desiredRows as $row ) {
			$desiredPayloads[] = [
				'wlzo_main_zid' => $row->zid,
				'wlzo_main_type' => $row->type,
				'wlzo_key' => $row->key,
				'wlzo_related_zobject' => $row->related_zid,
				'wlzo_related_type' => $row->related_type,
			];
		}

		// If the filter is empty we'd treat the entire table as in-scope, which
		// is never what a caller wants here and could corrupt unrelated rows.
		if ( $existingFilter === [] ) {
			throw new \InvalidArgumentException(
				'synchroniseRelatedZObjects requires a non-empty $existingFilter'
			);
		}

		$existingRows = $dbw->newSelectQueryBuilder()
			->select( [
				'wlzo_id',
				'wlzo_main_zid',
				'wlzo_main_type',
				'wlzo_key',
				'wlzo_related_zobject',
				'wlzo_related_type',
			] )
			->from( 'wikilambda_zobject_join' )
			->where( $existingFilter )
			->caller( __METHOD__ )
			->fetchResultSet();

		$existingByKey = [];
		foreach ( $existingRows as $row ) {
			$key = self::makeRelatedRowKey(
				$row->wlzo_main_zid,
				$row->wlzo_main_type,
				$row->wlzo_key,
				$row->wlzo_related_zobject,
				$row->wlzo_related_type
			);
			$existingByKey[$key][] = (int)$row->wlzo_id;
		}

		$toInsert = [];
		foreach ( $desiredPayloads as $payload ) {
			$key = self::makeRelatedRowKey(
				$payload['wlzo_main_zid'],
				$payload['wlzo_main_type'],
				$payload['wlzo_key'],
				$payload['wlzo_related_zobject'],
				$payload['wlzo_related_type']
			);
			if ( !empty( $existingByKey[$key] ) ) {
				array_shift( $existingByKey[$key] );
			} else {
				$toInsert[] = $payload;
			}
		}

		$toDeleteIds = [];
		foreach ( $existingByKey as $ids ) {
			foreach ( $ids as $id ) {
				$toDeleteIds[] = $id;
			}
		}

		if ( $toDeleteIds !== [] ) {
			$dbw->newDeleteQueryBuilder()
				->deleteFrom( 'wikilambda_zobject_join' )
				->where( [ 'wlzo_id' => $toDeleteIds ] )
				->caller( __METHOD__ )->execute();
		}

		if ( $toInsert !== [] ) {
			$dbw->newInsertQueryBuilder()
				->insertInto( 'wikilambda_zobject_join' )
				->rows( $toInsert )
				->caller( __METHOD__ )->execute();
		}
	}

	/**
	 * Build a content-tuple key for a wikilambda_zobject_join row, used to
	 * detect rows that should be preserved across a related-objects sync.
	 *
	 * @param string $mainZid
	 * @param string $mainType
	 * @param string $key
	 * @param string $relatedZObject
	 * @param string $relatedType
	 * @return string
	 */
	private static function makeRelatedRowKey(
		string $mainZid,
		string $mainType,
		string $key,
		string $relatedZObject,
		string $relatedType
	): string {
		return implode( "\x1f", [ $mainZid, $mainType, $key, $relatedZObject, $relatedType ] );
	}

	/**
	 * Search test run results in the secondary tester results table; the latest result (highest
	 * database ID) will be used.
	 *
	 * @param ?string $functionZID The ZID of the ZFunction
	 * @param ?int $functionRevision The revision ID of the ZFunction
	 * @param ?string $implementationZID The ZID of the ZImplementation
	 * @param ?int $implementationRevision The revision ID of the ZImplementation
	 * @param ?string $testerZID The ZID of the ZTester
	 * @param ?int $testerRevision The revision ID of the ZTester
	 * @return ?ZResponseEnvelope
	 */
	public function findZTesterResult(
		?string $functionZID,
		?int $functionRevision,
		?string $implementationZID,
		?int $implementationRevision,
		?string $testerZID,
		?int $testerRevision
	) {
		// A replica is sufficient. On a miss from lag, the caller gets the result from the
		// orchestrator memcached entries, which the job wrote before this table.
		$dbr = $this->dbProvider->getReplicaDatabase();

		$purgeableResults = [];
		$conditions = [];
		if ( $functionZID !== null ) {
			$conditions['wlztr_zfunction_zid'] = $functionZID;
			$purgeableResults[] = $functionZID;
		}
		if ( $functionRevision !== null ) {
			$conditions['wlztr_zfunction_revision'] = $functionRevision;
		}
		if ( $implementationZID !== null ) {
			$conditions['wlztr_zimplementation_zid'] = $implementationZID;
			$purgeableResults[] = $implementationZID;
		}
		if ( $implementationRevision !== null ) {
			$conditions['wlztr_zimplementation_revision'] = $implementationRevision;
		}
		if ( $testerZID !== null ) {
			$conditions['wlztr_ztester_zid'] = $testerZID;
			$purgeableResults[] = $testerZID;
		}
		if ( $testerRevision !== null ) {
			$conditions['wlztr_ztester_revision'] = $testerRevision;
		}

		$res = $dbr->newSelectQueryBuilder()
			->select( [
				'wlztr_id',
				'wlztr_zfunction_zid', 'wlztr_zfunction_revision',
				'wlztr_zimplementation_zid', 'wlztr_zimplementation_revision',
				'wlztr_ztester_zid', 'wlztr_ztester_revision',
				'wlztr_pass',
				'wlztr_returnobject'
			] )
			->from( 'wikilambda_ztester_results' )
			->where( $conditions )
			->orderBy( 'wlztr_id', SelectQueryBuilder::SORT_DESC )
			->limit( 1 )
			->caller( __METHOD__ )
			->fetchResultSet();

		if ( $res->numRows() === 0 ) {
			return null;
		}

		$result = $res->fetchRow();
		try {
			$responseObjectString = $result['wlztr_returnobject'];
			$responseObject = ZObjectFactory::create( json_decode( $responseObjectString ) );
			if ( $responseObject instanceof ZResponseEnvelope ) {
				return $responseObject;
			}

			// Something's got mis-inserted, somehow
			$this->logger->error(
				__METHOD__ . ' retrieved a non-ZResponseEnvelope',
				[ 'responseObject' => $responseObjectString ]
			);
		} catch ( ZErrorException $ze ) {
			// Something's gone wrong in the ZObjectFactory creation
			$this->logger->warning(
				__METHOD__ . ' threw from ZObjectFactory; deleting: {message}',
				// Limit length to 10 KiB, to avoid jsonTruncated errors in production
				[ 'message' => $ze->getZErrorMessage(), 'exception' => substr( var_export( $ze, true ), 0, 10240 ) ]
			);

			$dbw = $this->dbProvider->getPrimaryDatabase();
			$dbw->newDeleteQueryBuilder()
				->deleteFrom( 'wikilambda_ztester_results' )
				->where( $conditions )
				->caller( __METHOD__ )->execute();
		} catch ( Exception $e ) {
			// Something's gone differently wrong, somehow
			$this->logger->error(
				__METHOD__ . ' threw a non-ZErrorException somehow: {message}',
				// Limit length to 10 KiB, to avoid jsonTruncated errors in production
				[ 'message' => $e->getMessage(), 'exception' => substr( var_export( $e, true ), 0, 10240 ) ]
			);
		}

		return null;
	}

	/**
	 * Cache a test run result in the secondary tester results table
	 *
	 * @param string $functionZID The ZID of the ZFunction
	 * @param int $functionRevision The revision ID of the ZFunction
	 * @param string $implementationZID The ZID of the ZImplementation
	 * @param int $implementationRevision The revision ID of the ZImplementation
	 * @param string $testerZID The ZID of the ZTester
	 * @param int $testerRevision The revision ID of the ZTester
	 * @param bool $testerResult Whether the test run passed (true) or failed (false)
	 * @param string $testerResponse The test run response JSON object
	 * @return string One of self::TESTER_RESULT_CACHE_WRITE_* constants
	 */
	public function insertZTesterResult(
		string $functionZID,
		int $functionRevision,
		string $implementationZID,
		int $implementationRevision,
		string $testerZID,
		int $testerRevision,
		bool $testerResult,
		string $testerResponse
	): string {
		// Check if the revision tuple is current
		if ( !$this->isLatestRevisionTuple(
			$functionZID,
			$functionRevision,
			$implementationZID,
			$implementationRevision,
			$testerZID,
			$testerRevision
		) ) {
			return self::TESTER_RESULT_CACHE_WRITE_STALE;
		}
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$dbw->newInsertQueryBuilder()
			->insertInto( 'wikilambda_ztester_results' )
			->row( [
				'wlztr_zfunction_zid' => $functionZID,
				'wlztr_zfunction_revision' => $functionRevision,
				'wlztr_zimplementation_zid' => $implementationZID,
				'wlztr_zimplementation_revision' => $implementationRevision,
				'wlztr_ztester_zid' => $testerZID,
				'wlztr_ztester_revision' => $testerRevision,
				'wlztr_pass' => $testerResult,
				'wlztr_returnobject' => $testerResponse,
			] )
			->onDuplicateKeyUpdate()
			->uniqueIndexFields( [
				'wlztr_zfunction_revision',
				'wlztr_zimplementation_revision',
				'wlztr_ztester_revision'
			] )
			->set( [
				'wlztr_pass' => $testerResult,
				'wlztr_returnobject' => $testerResponse,
			] )
			->caller( __METHOD__ )->execute();

		return $dbw->affectedRows() > 0 ?
			self::TESTER_RESULT_CACHE_WRITE_INSERTED :
			self::TESTER_RESULT_CACHE_WRITE_FAILED;
	}

	/**
	 * Returns whether the supplied revision tuple is still current.
	 *
	 * If a referenced ZID cannot currently be resolved to a latest revision, we treat it as current
	 * to preserve existing behavior for synthetic/non-existent fixtures.
	 *
	 * @param string $functionZID
	 * @param int $functionRevision
	 * @param string $implementationZID
	 * @param int $implementationRevision
	 * @param string $testerZID
	 * @param int $testerRevision
	 * @return bool
	 */
	private function isLatestRevisionTuple(
		string $functionZID,
		int $functionRevision,
		string $implementationZID,
		int $implementationRevision,
		string $testerZID,
		int $testerRevision
	): bool {
		return $this->isLatestRevision( $functionZID, $functionRevision ) &&
			$this->isLatestRevision( $implementationZID, $implementationRevision ) &&
			$this->isLatestRevision( $testerZID, $testerRevision );
	}

	/**
	 * Returns whether the supplied revision matches the current latest revision for this ZID.
	 *
	 * @param string $zid
	 * @param int $revision
	 * @return bool
	 */
	private function isLatestRevision( string $zid, int $revision ): bool {
		$dbr = $this->dbProvider->getReplicaDatabase();
		// We intentionally read from replica to keep normal read/write topology.
		// Residual risk: during replica lag, a delayed stale job may still look current.
		$latestRevision = $dbr->newSelectQueryBuilder()
			->select( 'page_latest' )
			->from( 'page' )
			->where( [
				'page_namespace' => NS_MAIN,
				'page_title' => $zid,
			] )
			->caller( __METHOD__ )
			->fetchField();

		// Preserve prior behavior when there is no known latest revision for this ZID.
		if ( $latestRevision === false ) {
			return true;
		}

		return (int)$latestRevision === $revision;
	}

	/**
	 * Remove a given ZFunction's results from the secondary tester results table.
	 *
	 * @param string $refId the ZID of the ZFunction whose results you wish to delete
	 * @param int|null $keepRevision a revision of the ZFunction whose results to keep, if any
	 * @return void
	 */
	public function deleteZFunctionFromZTesterResultsCache( string $refId, ?int $keepRevision = null ): void {
		$this->deleteFromZTesterResultsCache( 'wlztr_zfunction', $refId, $keepRevision );
	}

	/**
	 * Remove a given ZImplementation's results from the secondary tester results table.
	 *
	 * @param string $refId the ZID of the ZImplementation whose results you wish to delete
	 * @param int|null $keepRevision a revision of the ZImplementation whose results to keep, if any
	 * @return void
	 */
	public function deleteZImplementationFromZTesterResultsCache( string $refId, ?int $keepRevision = null ): void {
		$this->deleteFromZTesterResultsCache( 'wlztr_zimplementation', $refId, $keepRevision );
	}

	/**
	 * Remove a given ZTester's results from the secondary tester results table.
	 *
	 * @param string $refId the ZID of the ZTester whose results you wish to delete
	 * @param int|null $keepRevision a revision of the ZTester whose results to keep, if any
	 * @return void
	 */
	public function deleteZTesterFromZTesterResultsCache( string $refId, ?int $keepRevision = null ): void {
		$this->deleteFromZTesterResultsCache( 'wlztr_ztester', $refId, $keepRevision );
	}

	/**
	 * Remove the tester results that use a given Function, Implementation or Tester,
	 * except the results for the revision to keep.
	 *
	 * @param string $columnPrefix 'wlztr_zfunction', 'wlztr_zimplementation' or 'wlztr_ztester'
	 * @param string $refId
	 * @param int|null $keepRevision
	 */
	private function deleteFromZTesterResultsCache( string $columnPrefix, string $refId, ?int $keepRevision ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$conditions = [ "{$columnPrefix}_zid" => $refId ];
		if ( $keepRevision !== null ) {
			$conditions[] = $dbw->expr( "{$columnPrefix}_revision", '!=', $keepRevision );
		}

		$dbw->newDeleteQueryBuilder()
			->deleteFrom( 'wikilambda_ztester_results' )
			->where( $conditions )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Remove a given ZNaturalLanguage's entry from the secondary languages table.
	 *
	 * @param string $zid the ZID of the ZNaturalLanguage you wish to delete
	 * @return void
	 */
	public function deleteZLanguageFromLanguagesCache( string $zid ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$dbw->newDeleteQueryBuilder()
			->deleteFrom( 'wikilambda_zlanguages' )
			->where( [ 'wlzlangs_zid' => $zid ] )
			->caller( __METHOD__ )->execute();
	}

	/**
	 * Reconcile the wikilambda_zlanguages rows for a given ZID with the desired
	 * set of BCP47 language codes, writing only the actual difference.
	 *
	 * Existing rows whose language code matches a desired code are preserved
	 * (their wlzlangs_id is reused); unmatched existing rows are deleted by id;
	 * desired codes with no match are inserted. When the desired set is identical
	 * to the existing set, no writes are issued at all.
	 *
	 * Callers can pass an empty $languageCodes to assert that no row should exist
	 * for the ZID — useful for the every-save path where non-Z60 ZObjects pass [].
	 *
	 * @param string $zid
	 * @param string[] $languageCodes BCP47 language codes the ZID should map to
	 */
	public function synchroniseZLanguageCodes( string $zid, array $languageCodes ): void {
		$dbw = $this->dbProvider->getPrimaryDatabase();

		$existingRows = $dbw->newSelectQueryBuilder()
			->select( [ 'wlzlangs_id', 'wlzlangs_language' ] )
			->from( 'wikilambda_zlanguages' )
			->where( [ 'wlzlangs_zid' => $zid ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$existingByCode = [];
		foreach ( $existingRows as $row ) {
			$existingByCode[ $row->wlzlangs_language ][] = (int)$row->wlzlangs_id;
		}

		$toInsert = [];
		foreach ( $languageCodes as $code ) {
			if ( !empty( $existingByCode[ $code ] ) ) {
				array_shift( $existingByCode[ $code ] );
			} else {
				$toInsert[] = [
					'wlzlangs_zid' => $zid,
					'wlzlangs_language' => $code,
				];
			}
		}

		$toDeleteIds = [];
		foreach ( $existingByCode as $ids ) {
			foreach ( $ids as $id ) {
				$toDeleteIds[] = $id;
			}
		}

		if ( $toDeleteIds !== [] ) {
			$dbw->newDeleteQueryBuilder()
				->deleteFrom( 'wikilambda_zlanguages' )
				->where( [ 'wlzlangs_id' => $toDeleteIds ] )
				->caller( __METHOD__ )->execute();
		}

		if ( $toInsert !== [] ) {
			$dbw->newInsertQueryBuilder()
				->insertInto( 'wikilambda_zlanguages' )
				->rows( $toInsert )
				->caller( __METHOD__ )->execute();
		}
	}

	/**
	 * Remove a reference to an implementation or tester from a function, if needed.
	 *
	 * Find the functions that list $zid in Z8K4/Implementations or in Z8K3/Testers,
	 * and remove $zid from these lists.
	 *
	 * The search uses the wikilambda_zobject_join table, and not the content of $zid.
	 * When a page is deleted, the deletion updates run after the page row is removed,
	 * so the content of $zid is possibly not available.
	 *
	 * @param string $zid
	 */
	public function removeFunctionReferenceIfImplementationOrTester( string $zid ): void {
		$functionReferenceKeys = [
			ZTypeRegistry::Z_FUNCTION_IMPLEMENTATIONS => ZTypeRegistry::Z_IMPLEMENTATION,
			ZTypeRegistry::Z_FUNCTION_TESTERS => ZTypeRegistry::Z_TESTER
		];
		foreach ( $functionReferenceKeys as $key => $type ) {
			$functionZids = $this->findFunctionsReferencingZObjectByKey( $zid, $key );
			foreach ( $functionZids as $functionZid ) {
				$this->removeReferenceFromFunction( $functionZid, $key, $type, $zid );
			}
		}
	}

	/**
	 * Remove the reference to the deleted implementation or tester from the function's list.
	 *
	 * This method updates the function to remove a reference to a deleted implementation or tester,
	 * and saves the updated function with an appropriate summary message.
	 *
	 * @param string $functionZid The ZID of the function referencing the implementation or tester
	 * @param string $key The key (Z8K4 for implementation, Z8K3 for tester)
	 * @param string $type The type of the removed object (Z14 for implementation, Z20 for tester)
	 * @param string $zid The ZID of the implementation or tester being removed
	 * @return void
	 */
	public function removeReferenceFromFunction( string $functionZid, string $key, string $type, string $zid ): void {
		$deletionSummaries = [
			ZTypeRegistry::Z_IMPLEMENTATION => 'wikilambda-deleted-implementations-summary',
			ZTypeRegistry::Z_TESTER => 'wikilambda-deleted-testers-summary',
		];
		$title = Title::newFromText( $functionZid );
		$content = $this->fetchZObjectByTitle( $title );
		if ( !$content || !$content->isValid() ) {
			return;
		}
		$zobject = $content->getZObject();
		$innerZObject = $zobject->getInnerZObject();
		$refListObj = $innerZObject->getValueByKey( $key );
		if ( !$refListObj instanceof ZTypedList ) {
			return;
		}
		// Filter out the reference to the deleted implementation or tester
		$refList = array_values(
			array_filter(
				$refListObj->getAsArray(),
				static function ( $item ) use ( $zid ) {
					return !( $item instanceof ZReference ) || $item->getZValue() !== $zid;
				}
			)
		);
		// Update the function's list and save
		$innerZObject->setValueByKey(
			$key,
			new ZTypedList(
				ZTypedList::buildType( new ZReference( $type ) ),
				$refList
			)
		);
		// Get the appropriate summary message for the removal
		$summary = wfMessage( 'wikilambda-deleted-unknown-summary', $zid, $type )
			->inLanguage( 'en' )
			->text();

		if ( isset( $deletionSummaries[ $type ] ) ) {
			$summary = wfMessage( $deletionSummaries[ $type ], $zid )
				->inLanguage( 'en' )
				->text();
		} else {
			// Error: type is not valid, nothing we can do except log
			$this->logger->warning(
				__METHOD__ . ' called with invalid type {type} for ZID {zid}',
				[ 'zid' => $zid, 'type' => $type ]
			);
		}
		// Update the ZObject in the store
		$this->updateZObjectAsSystemUser(
			RequestContext::getMain(),
			$functionZid,
			$zobject->__toString(),
			$summary
		);
	}
}
