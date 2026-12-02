<?php

/**
 * WikiLambda integration test suite for RepoHooks::registerExtension
 *
 * Asserts that the WikiLambda user rights, group permissions, and rate limits
 * are only registered when their respective feature-mode flag is enabled, so
 * client-only wikis (e.g. Wikipedia) don't expose unused Wikifunctions groups
 * on Special:ListGroupRights, and Abstract-client wikis don't expose the
 * Abstract authoring rights. (T407066)
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\Tests\Integration\HookHandler;

use MediaWiki\Extension\WikiLambda\HookHandler\RepoHooks;
use MediaWikiIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\WikiLambda\HookHandler\RepoHooks::registerExtension
 */
class RepoHooksRegisterExtensionTest extends MediaWikiIntegrationTestCase {

	/**
	 * A repo-mode-only right granted to a logged-in user; if registerExtension
	 * fired its repo branch, this should appear in $wgAvailableRights and in
	 * the 'user' group permission map.
	 */
	private const REPO_USER_RIGHT = 'wikilambda-create-function';

	/**
	 * A repo-mode-only group that should appear in $wgGroupPermissions, in the
	 * sysop AddGroups/RemoveGroups lists, and in $wgPrivilegedGroups.
	 */
	private const REPO_PRIVILEGED_GROUP = 'functioneer';

	/**
	 * An abstract-mode-only right granted to a logged-in user.
	 */
	private const ABSTRACT_USER_RIGHT = 'wikilambda-abstract-create';

	/**
	 * An abstract-mode-only right granted to autoconfirmed users, with its own rate
	 * limit and in no OAuth grant: asking for fragments with the latest data. (T442772)
	 */
	private const ABSTRACT_FRESH_RESULT_RIGHT = 'wikilambda-abstract-request-fresh-result';

	/**
	 * An abstract-client-mode-only right granted to sysops: gates the opt-in action that
	 * chooses which local articles render from Abstract Wikipedia content. (T422697)
	 */
	private const ABSTRACT_CLIENT_RIGHT = 'wikilambda-abstract-optin';

	/**
	 * The new, repo-mode-only OAuth grant group; should appear in $wgGrantPermissions,
	 * $wgGrantPermissionGroups, and $wgGrantRiskGroups only when repo mode is enabled. (T423542)
	 */
	private const SPECIAL_GRANT_GROUP = 'wikilambda-specialedit';

	/**
	 * Establish a known-empty baseline for every global registerExtension may
	 * touch, plus the two mode flags it reads. setMwGlobals auto-restores in
	 * tearDown so each test runs in isolation regardless of the bootstrap state.
	 *
	 * @param bool $enableRepoMode
	 * @param bool $enableAbstractMode
	 * @param bool $enableAbstractClientMode
	 * @param array $groupPermissionOverrides Initial $wgGroupPermissions to use as a baseline
	 */
	private function primeGlobals(
		bool $enableRepoMode,
		bool $enableAbstractMode,
		bool $enableAbstractClientMode,
		array $groupPermissionOverrides = []
	): void {
		$this->setMwGlobals( [
			'wgWikiLambdaEnableRepoMode' => $enableRepoMode,
			'wgWikiLambdaEnableAbstractMode' => $enableAbstractMode,
			'wgWikiLambdaEnableAbstractClientMode' => $enableAbstractClientMode,
			'wgWikiLambdaEnableClientMode' => false,
			'wgWikiLambdaEnableOAuthCentralMode' => false,
			'wgVisualEditorPluginModules' => [],
			'wgNamespaceContentModels' => [],
			'wgNamespaceProtection' => [],
			'wgNonincludableNamespaces' => [],
			'wgAvailableRights' => [],
			'wgGroupPermissions' => $groupPermissionOverrides,
			'wgRateLimits' => [],
			'wgAddGroups' => [],
			'wgRemoveGroups' => [],
			'wgPrivilegedGroups' => [],
			'wgGrantPermissions' => [],
			'wgGrantPermissionGroups' => [],
			'wgGrantRiskGroups' => [],
		] );
	}

	public static function provideModeCombinations(): array {
		return [
			// Wikifunctions: hosts the Functions repo, and may also host Abstract Wikipedia content.
			'Wikifunctions repo (repo on, abstract on)' => [
				'enableRepoMode' => true,
				'enableAbstractMode' => true,
				'enableAbstractClientMode' => false,
				'expectRepoModeRights' => true,
				'expectAbstractModeRights' => true,
				'expectAbstractClientModeRights' => false,
			],
			// Hypothetical Functions-only repo with no abstract content.
			'Functions-only repo (repo on, abstract off)' => [
				'enableRepoMode' => true,
				'enableAbstractMode' => false,
				'enableAbstractClientMode' => false,
				'expectRepoModeRights' => true,
				'expectAbstractModeRights' => false,
				'expectAbstractClientModeRights' => false,
			],
			// Abstract-content authoring wiki that calls a remote Wikifunctions repo.
			'Abstract repo only (repo off, abstract on)' => [
				'enableRepoMode' => false,
				'enableAbstractMode' => true,
				'enableAbstractClientMode' => false,
				'expectRepoModeRights' => false,
				'expectAbstractModeRights' => true,
				'expectAbstractClientModeRights' => false,
			],
			// Wikipedia consuming Abstract Wikipedia content into its local articles: only the
			// abstract-client opt-in right should appear, gated independently of the other modes.
			'Abstract client (only client on)' => [
				'enableRepoMode' => false,
				'enableAbstractMode' => false,
				'enableAbstractClientMode' => true,
				'expectRepoModeRights' => false,
				'expectAbstractModeRights' => false,
				'expectAbstractClientModeRights' => true,
			],
			// Pure client wiki (e.g. test.wikipedia.org with WikiLambda installed for {{#function:…}}).
			'Pure client (repo off, abstract off)' => [
				'enableRepoMode' => false,
				'enableAbstractMode' => false,
				'enableAbstractClientMode' => false,
				'expectRepoModeRights' => false,
				'expectAbstractModeRights' => false,
				'expectAbstractClientModeRights' => false,
			],
		];
	}

	/**
	 * @dataProvider provideModeCombinations
	 */
	public function testRegisterExtensionGatesRightsByMode(
		bool $enableRepoMode,
		bool $enableAbstractMode,
		bool $enableAbstractClientMode,
		bool $expectRepoModeRights,
		bool $expectAbstractModeRights,
		bool $expectAbstractClientModeRights
	): void {
		$this->primeGlobals( $enableRepoMode, $enableAbstractMode, $enableAbstractClientMode );

		RepoHooks::registerExtension();

		global $wgAvailableRights, $wgGroupPermissions, $wgPrivilegedGroups,
			$wgAddGroups, $wgRemoveGroups, $wgRateLimits,
			$wgGrantPermissions, $wgGrantPermissionGroups, $wgGrantRiskGroups;

		if ( $expectRepoModeRights ) {
			$this->assertContains(
				self::REPO_USER_RIGHT, $wgAvailableRights,
				'Repo-mode rights must be in $wgAvailableRights when repo mode is enabled'
			);
			$this->assertSame(
				true,
				$wgGroupPermissions['user'][self::REPO_USER_RIGHT] ?? null,
				"'user' must be granted the repo-mode right when repo mode is enabled"
			);
			$this->assertArrayHasKey( self::REPO_PRIVILEGED_GROUP, $wgGroupPermissions );
			$this->assertContains( self::REPO_PRIVILEGED_GROUP, $wgPrivilegedGroups );
			$this->assertContains(
				self::REPO_PRIVILEGED_GROUP, $wgAddGroups['sysop'] ?? [],
				"Sysop should be able to grant the privileged group when repo mode is enabled"
			);
			$this->assertContains( self::REPO_PRIVILEGED_GROUP, $wgRemoveGroups['sysop'] ?? [] );
			$this->assertArrayHasKey(
				'wikilambda-execute', $wgRateLimits,
				'Repo-mode rate limits must be registered when repo mode is enabled'
			);
			// OAuth grants: 'basic' runs functions, 'editpage' covers normal editing, and the
			// new 'wikilambda-specialedit' group exists with its category and risk flags. (T423542)
			$this->assertSame(
				true, $wgGrantPermissions['basic']['wikifunctions-run'] ?? null,
				"The 'basic' OAuth grant must allow running functions when repo mode is enabled"
			);
			$this->assertSame(
				true, $wgGrantPermissions['editpage'][self::REPO_USER_RIGHT] ?? null,
				"The 'editpage' OAuth grant must include repo editing rights when repo mode is enabled"
			);
			$this->assertArrayHasKey(
				self::SPECIAL_GRANT_GROUP, $wgGrantPermissions,
				'The higher-impact OAuth grant group must exist when repo mode is enabled'
			);
			$this->assertSame(
				'page-interaction', $wgGrantPermissionGroups[self::SPECIAL_GRANT_GROUP] ?? null
			);
			$this->assertSame(
				'vandalism', $wgGrantRiskGroups[self::SPECIAL_GRANT_GROUP] ?? null
			);
		} else {
			$this->assertNotContains(
				self::REPO_USER_RIGHT, $wgAvailableRights,
				'Repo-mode rights must NOT leak into client-only wikis (T407066)'
			);
			$this->assertArrayNotHasKey( self::REPO_PRIVILEGED_GROUP, $wgGroupPermissions );
			$this->assertNotContains( self::REPO_PRIVILEGED_GROUP, $wgPrivilegedGroups );
			$this->assertNotContains( self::REPO_PRIVILEGED_GROUP, $wgAddGroups['sysop'] ?? [] );
			$this->assertNotContains( self::REPO_PRIVILEGED_GROUP, $wgRemoveGroups['sysop'] ?? [] );
			$this->assertArrayNotHasKey( 'wikilambda-execute', $wgRateLimits );
			// The repo-mode OAuth grants must not leak onto client-only wikis. (T423542)
			$this->assertArrayNotHasKey( 'wikifunctions-run', $wgGrantPermissions['basic'] ?? [] );
			$this->assertArrayNotHasKey( self::REPO_USER_RIGHT, $wgGrantPermissions['editpage'] ?? [] );
			$this->assertArrayNotHasKey( self::SPECIAL_GRANT_GROUP, $wgGrantPermissions );
			$this->assertArrayNotHasKey( self::SPECIAL_GRANT_GROUP, $wgGrantPermissionGroups );
			$this->assertArrayNotHasKey( self::SPECIAL_GRANT_GROUP, $wgGrantRiskGroups );
		}

		if ( $expectAbstractModeRights ) {
			$this->assertContains(
				self::ABSTRACT_USER_RIGHT, $wgAvailableRights,
				'Abstract-mode rights must be in $wgAvailableRights when abstract mode is enabled'
			);
			$this->assertSame(
				true, $wgGroupPermissions['user'][self::ABSTRACT_USER_RIGHT] ?? null,
				"'user' must be granted the abstract-mode right when abstract mode is enabled"
			);
			// The abstract-authoring rights also hang off the core 'editpage' OAuth grant. (T423542)
			$this->assertSame(
				true, $wgGrantPermissions['editpage'][self::ABSTRACT_USER_RIGHT] ?? null,
				"The 'editpage' OAuth grant must include abstract-authoring rights when abstract mode is enabled"
			);
			// Fresh results: autoconfirmed only, rate-limited, and in no OAuth grant. (T442772)
			$this->assertContains( self::ABSTRACT_FRESH_RESULT_RIGHT, $wgAvailableRights );
			$this->assertSame(
				true, $wgGroupPermissions['autoconfirmed'][self::ABSTRACT_FRESH_RESULT_RIGHT] ?? null,
				"'autoconfirmed' must be granted the fresh-result right when abstract mode is enabled"
			);
			$this->assertSame(
				false, $wgGroupPermissions['*'][self::ABSTRACT_FRESH_RESULT_RIGHT] ?? null,
				"Everyone else must be explicitly denied the fresh-result right"
			);
			$this->assertArrayNotHasKey(
				self::ABSTRACT_FRESH_RESULT_RIGHT, $wgGroupPermissions['user'] ?? [],
				"'user' must not be granted the fresh-result right; only 'autoconfirmed' is"
			);
			$this->assertSame(
				[ 'user' => [ 2, 60 ] ], $wgRateLimits[self::ABSTRACT_FRESH_RESULT_RIGHT] ?? null,
				'The fresh-result right must be rate-limited when abstract mode is enabled'
			);
			foreach ( $wgGrantPermissions as $grant => $rights ) {
				$this->assertArrayNotHasKey(
					self::ABSTRACT_FRESH_RESULT_RIGHT, $rights,
					"The fresh-result right must not be in the '$grant' OAuth grant"
				);
			}
		} else {
			$this->assertNotContains(
				self::ABSTRACT_USER_RIGHT, $wgAvailableRights,
				'Abstract-mode rights must NOT leak into abstract-client wikis (T407066)'
			);
			$this->assertArrayNotHasKey(
				self::ABSTRACT_USER_RIGHT, $wgGrantPermissions['editpage'] ?? []
			);
			$this->assertNotContains( self::ABSTRACT_FRESH_RESULT_RIGHT, $wgAvailableRights );
			$this->assertArrayNotHasKey( self::ABSTRACT_FRESH_RESULT_RIGHT, $wgRateLimits );
		}

		if ( $expectAbstractClientModeRights ) {
			$this->assertContains(
				self::ABSTRACT_CLIENT_RIGHT, $wgAvailableRights,
				'Abstract-client-mode rights must be in $wgAvailableRights when abstract-client mode is enabled'
			);
			$this->assertSame(
				true, $wgGroupPermissions['sysop'][self::ABSTRACT_CLIENT_RIGHT] ?? null,
				"'sysop' must be granted the opt-in right when abstract-client mode is enabled"
			);
			// The opt-in right manages site config, not page editing, so it stays out of OAuth grants.
			$this->assertArrayNotHasKey(
				self::ABSTRACT_CLIENT_RIGHT, $wgGrantPermissions['editpage'] ?? []
			);
		} else {
			$this->assertNotContains(
				self::ABSTRACT_CLIENT_RIGHT, $wgAvailableRights,
				'Abstract-client-mode rights must NOT leak into wikis without abstract-client mode (T407066)'
			);
		}
	}

	/**
	 * The OAuth central wiki (Meta in production) must know WikiLambda's grants, so that
	 * clients can be registered with them, but gets none of the rights or groups. (T446801)
	 *
	 * @covers \MediaWiki\Extension\WikiLambda\HookHandler\RepoHooks::registerOAuthCentralModeConfig
	 */
	public function testRegisterExtensionRegistersOnlyGrantsOnOAuthCentralWiki(): void {
		$this->primeGlobals( false, false, false );
		$this->setMwGlobals( 'wgWikiLambdaEnableOAuthCentralMode', true );

		RepoHooks::registerExtension();

		global $wgAvailableRights, $wgGroupPermissions, $wgRateLimits, $wgNamespaceContentModels,
			$wgAddGroups, $wgRemoveGroups, $wgPrivilegedGroups,
			$wgGrantPermissions, $wgGrantPermissionGroups, $wgGrantRiskGroups;

		$this->assertSame( true, $wgGrantPermissions['basic']['wikifunctions-run'] ?? null );
		$this->assertSame( true, $wgGrantPermissions['editpage'][self::REPO_USER_RIGHT] ?? null );
		$this->assertSame( true, $wgGrantPermissions['editpage'][self::ABSTRACT_USER_RIGHT] ?? null );
		$this->assertArrayHasKey( self::SPECIAL_GRANT_GROUP, $wgGrantPermissions );
		$this->assertSame( 'page-interaction', $wgGrantPermissionGroups[self::SPECIAL_GRANT_GROUP] ?? null );
		$this->assertSame( 'vandalism', $wgGrantRiskGroups[self::SPECIAL_GRANT_GROUP] ?? null );

		$this->assertSame( [], $wgAvailableRights );
		$this->assertSame( [], $wgGroupPermissions );
		$this->assertSame( [], $wgRateLimits );
		$this->assertSame( [], $wgNamespaceContentModels );
		$this->assertSame( [], $wgAddGroups );
		$this->assertSame( [], $wgRemoveGroups );
		$this->assertSame( [], $wgPrivilegedGroups );
	}

	public static function provideVisualEditorPluginModule(): array {
		return [
			'Client mode on' => [ true, [ 'ext.wikilambda.visualeditor' ] ],
			// Abstract-client-only wikis (e.g. igwiki) do not register the module.
			'Client mode off' => [ false, [] ],
		];
	}

	/**
	 * @dataProvider provideVisualEditorPluginModule
	 */
	public function testRegisterExtensionGatesVisualEditorPluginByClientMode(
		bool $enableClientMode,
		array $expectedPluginModules
	): void {
		$this->primeGlobals( false, false, true );
		$this->setMwGlobals( 'wgWikiLambdaEnableClientMode', $enableClientMode );

		RepoHooks::registerExtension();
		RepoHooks::registerExtension();

		global $wgVisualEditorPluginModules;
		$this->assertSame( $expectedPluginModules, $wgVisualEditorPluginModules );
	}

	/**
	 * Re-firing registerExtension (as setUpAsRepoMode() does for repo-mode integration
	 * tests) must not duplicate entries in indexed lists or change permission maps.
	 */
	public function testRegisterExtensionIsIdempotent(): void {
		$this->primeGlobals( true, true, true );

		RepoHooks::registerExtension();

		global $wgAvailableRights, $wgGroupPermissions, $wgPrivilegedGroups,
			$wgAddGroups, $wgRemoveGroups, $wgNonincludableNamespaces, $wgRateLimits,
			$wgGrantPermissions, $wgGrantPermissionGroups, $wgGrantRiskGroups;
		$snapshot = [
			'wgAvailableRights' => $wgAvailableRights,
			'wgGroupPermissions' => $wgGroupPermissions,
			'wgPrivilegedGroups' => $wgPrivilegedGroups,
			'wgAddGroups' => $wgAddGroups,
			'wgRemoveGroups' => $wgRemoveGroups,
			'wgNonincludableNamespaces' => $wgNonincludableNamespaces,
			'wgRateLimits' => $wgRateLimits,
			'wgGrantPermissions' => $wgGrantPermissions,
			'wgGrantPermissionGroups' => $wgGrantPermissionGroups,
			'wgGrantRiskGroups' => $wgGrantRiskGroups,
		];

		RepoHooks::registerExtension();

		$this->assertSame( $snapshot['wgAvailableRights'], $wgAvailableRights );
		$this->assertSame( $snapshot['wgGroupPermissions'], $wgGroupPermissions );
		$this->assertSame( $snapshot['wgPrivilegedGroups'], $wgPrivilegedGroups );
		$this->assertSame( $snapshot['wgAddGroups'], $wgAddGroups );
		$this->assertSame( $snapshot['wgRemoveGroups'], $wgRemoveGroups );
		$this->assertSame( $snapshot['wgNonincludableNamespaces'], $wgNonincludableNamespaces );
		$this->assertSame( $snapshot['wgRateLimits'], $wgRateLimits );
		$this->assertSame( $snapshot['wgGrantPermissions'], $wgGrantPermissions );
		$this->assertSame( $snapshot['wgGrantPermissionGroups'], $wgGrantPermissionGroups );
		$this->assertSame( $snapshot['wgGrantRiskGroups'], $wgGrantRiskGroups );
	}

	/**
	 * If LocalSettings.php (or any earlier registration pass) has set a more
	 * restrictive permission, our default must NOT override it. This mirrors the
	 * merge semantics MediaWiki's ExtensionProcessor applies to extension.json
	 * GroupPermissions declarations.
	 */
	public function testRegisterExtensionPreservesLocalSettingsPermissionOverrides(): void {
		$this->primeGlobals( true, false, false, [
			'user' => [ self::REPO_USER_RIGHT => false ],
		] );

		RepoHooks::registerExtension();

		global $wgGroupPermissions;
		$this->assertFalse(
			$wgGroupPermissions['user'][self::REPO_USER_RIGHT],
			'Pre-existing permission set to false must win over our default true'
		);
	}
}
