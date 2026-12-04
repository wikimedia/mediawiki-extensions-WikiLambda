<?php

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\HookHandler;

use MediaWiki\Content\JsonContent;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiRemovalReasonStore;
use MediaWiki\Extension\WikiLambda\Tests\Integration\WikiLambdaAbstractClientIntegrationTestCase;
use MediaWiki\Logging\DatabaseLogEntry;
use MediaWiki\MainConfigNames;
use MediaWiki\Registration\ExtensionRegistry;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * @covers \MediaWiki\Extension\WikiLambda\HookHandler\CommunityConfigurationHooks
 * @group Database
 */
class CommunityConfigurationHooksTest extends WikiLambdaAbstractClientIntegrationTestCase {

	private const TITLE = 'MediaWiki:AbstractWikiOptedInArticles.json';

	protected function setUp(): void {
		parent::setUp();

		// CommunityConfiguration is required
		if ( !ExtensionRegistry::getInstance()->isLoaded( 'CommunityConfiguration' ) ) {
			$this->markTestSkipped( 'CommunityConfiguration extension is not loaded' );
		}
		$this->setUpAsAbstractClientMode();
	}

	public function testLogOptinAction(): void {
		$user = $this->getTestUser()->getUser();

		$oldData = [ 'OptedInArticles' => [] ];
		$newData = [ 'OptedInArticles' => [ [ 'title' => [ 'Douglas Adams' ], 'qid' => 'Q42', ] ] ];

		// Store old version:
		$this->editPage( self::TITLE, new JsonContent( json_encode( $oldData ) ), '', NS_MAIN, $user );
		// Store updated version to get the diff:
		$this->editPage( self::TITLE, new JsonContent( json_encode( $newData ) ), '', NS_MAIN, $user );

		// Check the log
		$dbr = $this->getDb();
		$rows = $dbr->newSelectQueryBuilder()
			->select( [ 'log_type', 'log_action', 'log_namespace', 'log_title', 'log_params' ] )
			->from( 'logging' )
			->where( [ 'log_type' => 'abstractwiki' ] )
			->fetchResultSet();

		// Only one entry logged
		$this->assertSame( 1, $rows->numRows() );

		$row = $rows->fetchObject();
		$this->assertSame( 'Douglas_Adams', $row->log_title );
		$this->assertSame( 'optin', $row->log_action );

		$params = unserialize( $row->log_params );
		$this->assertSame( 'Q42', $params['4::qid'] );
		$this->assertSame( '', $params['5::redirect'] );
	}

	public function testLogOptoutAction(): void {
		$user = $this->getTestUser()->getUser();

		// Initial setup
		$oldData = [ 'OptedInArticles' => [ [ 'title' => [ 'Douglas Adams' ], 'qid' => 'Q42' ] ] ];
		$this->editPage( self::TITLE, new JsonContent( json_encode( $oldData ) ), '', NS_MAIN, $user );

		$this->truncateTable( 'logging' );

		// Test edit
		$newData = [ 'OptedInArticles' => [] ];
		$this->editPage( self::TITLE, new JsonContent( json_encode( $newData ) ), '', NS_MAIN, $user );

		$rows = $this->getDb()->newSelectQueryBuilder()
			->select( [ 'log_type', 'log_action', 'log_namespace', 'log_title', 'log_params' ] )
			->from( 'logging' )
			->where( [ 'log_type' => 'abstractwiki' ] )
			->fetchResultSet();

		// Only one entry logged
		$this->assertSame( 1, $rows->numRows() );

		$row = $rows->fetchObject();
		$this->assertSame( 'Douglas_Adams', $row->log_title );
		$this->assertSame( 'optout', $row->log_action );

		$params = unserialize( $row->log_params );
		$this->assertSame( 'Q42', $params['4::qid'] );
	}

	public function testLogOptoutAction_withReasons(): void {
		$user = $this->getTestUser()->getUser();
		$removalReasonStore = new AbstractWikiRemovalReasonStore( new HashBagOStuff() );
		$this->setService( 'AbstractWikiRemovalReasonStore', $removalReasonStore );

		$oldData = [ 'OptedInArticles' => [
			[ 'title' => [ 'Douglas Adams', 'Douglas Noël Adams' ], 'qid' => 'Q42' ],
			[ 'title' => [ 'Paris' ], 'qid' => 'Q90' ],
		] ];
		$this->editPage( self::TITLE, new JsonContent( json_encode( $oldData ) ), '', NS_MAIN, $user );
		$this->truncateTable( 'logging' );

		$removalReasonStore->setReasons(
			$user, [ 'Douglas Adams', 'Douglas Noël Adams' ], [ 'inaccurate', 'other' ], 'Wrong birth date'
		);
		$newData = [ 'OptedInArticles' => [] ];
		$this->editPage( self::TITLE, new JsonContent( json_encode( $newData ) ), '', NS_MAIN, $user );

		$rows = DatabaseLogEntry::newSelectQueryBuilder( $this->getDb() )
			->where( [ 'log_type' => 'abstractwiki' ] )
			->orderBy( 'log_title' )
			->fetchResultSet();
		$logged = [];
		foreach ( $rows as $row ) {
			$logEntry = DatabaseLogEntry::newFromRow( $row );
			$logged[ $logEntry->getTarget()->getDBkey() ] = [
				$logEntry->getParameters()['6:array:reasons'] ?? null,
				$logEntry->getComment(),
			];
		}

		// Each title of the article gets the reasons; an article without them gets none.
		$this->assertSame( [
			'Douglas_Adams' => [ [ 'inaccurate', 'other' ], 'Wrong birth date' ],
			'Douglas_Noël_Adams' => [ [ 'inaccurate', 'other' ], 'Wrong birth date' ],
			'Paris' => [ null, '' ],
		], $logged );
		$this->assertSame( [], $removalReasonStore->takeReasons( $user ), 'The save takes the reasons' );
	}

	public function testLogOptinAction_redirect(): void {
		$user = $this->getTestUser()->getUser();

		// Initial setup
		$oldData = [ 'OptedInArticles' => [ [ 'title' => [ 'Douglas Adams' ], 'qid' => 'Q42' ] ] ];
		$this->editPage( self::TITLE, new JsonContent( json_encode( $oldData ) ), '', NS_MAIN, $user );

		$this->truncateTable( 'logging' );

		// Test edit
		$newData = [ 'OptedInArticles' => [ [
			'title' => [ 'Douglas Adams', 'Douglas Noël Adams' ],
			'qid' => 'Q42'
		] ] ];
		$this->editPage( self::TITLE, new JsonContent( json_encode( $newData ) ), '', NS_MAIN, $user );

		$rows = $this->getDb()->newSelectQueryBuilder()
			->select( [ 'log_type', 'log_action', 'log_namespace', 'log_title', 'log_params' ] )
			->from( 'logging' )
			->where( [ 'log_type' => 'abstractwiki' ] )
			->fetchResultSet();

		// Only one entry logged
		$this->assertSame( 1, $rows->numRows() );

		$row = $rows->fetchObject();
		$this->assertSame( 'Douglas_Noël_Adams', $row->log_title );
		$this->assertSame( 'optin', $row->log_action );

		$params = unserialize( $row->log_params );
		$this->assertSame( 'Q42', $params['4::qid'] );
		$this->assertSame( 'Douglas Adams', $params['5::redirect'] );
	}

	public function testIgnoresSameNameOutsideMediaWikiNamespace(): void {
		$this->overrideConfigValue( MainConfigNames::NamespaceContentModels, [ NS_PROJECT => CONTENT_MODEL_JSON ] );
		$data = [ 'OptedInArticles' => [ [ 'title' => [ 'Douglas Adams' ], 'qid' => 'Q42' ] ] ];
		$this->editPage(
			'Project:AbstractWikiOptedInArticles.json', new JsonContent( json_encode( $data ) ),
			'', NS_MAIN, $this->getTestUser()->getUser()
		);

		$this->newSelectQueryBuilder()
			->select( 'log_id' )
			->from( 'logging' )
			->where( [ 'log_type' => 'abstractwiki' ] )
			->assertEmptyResult();
	}
}
