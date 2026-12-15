<?php

/**
 * WikiLambda extension 'repo-mode' hooks
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\HookHandler;

use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Config\ConfigException;
use MediaWiki\Deferred\DeferredUpdates;
use MediaWiki\Extension\WikiLambda\ActionAPI\ApiFunctionCall;
use MediaWiki\Extension\WikiLambda\InitialContentSnapshot;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\WikiLambdaServices;
use MediaWiki\Extension\WikiLambda\ZErrorException;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContentHandler;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectSecondaryDataUpdate;
use MediaWiki\Installer\DatabaseUpdater;
use MediaWiki\MediaWikiServices;
use MediaWiki\RecentChanges\RecentChange;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use Wikimedia\Services\NoSuchServiceException;

class RepoHooks implements
	\MediaWiki\Installer\Hook\LoadExtensionSchemaUpdatesHook,
	\MediaWiki\Hook\MediaWikiServicesHook
	{

	public static function registerExtension() {
		// We define the content models regardless of if 'repo mode' or 'abstract mode' are enabled
		require_once __DIR__ . '/../defines.php';

		// Can't use MediaWikiServices or config objects yet, so use globals
		global $wgWikiLambdaEnableRepoMode, $wgWikiLambdaEnableClientMode, $wgWikiLambdaEnableAbstractMode,
			$wgWikiLambdaEnableAbstractClientMode, $wgWikiLambdaEnableOAuthCentralMode;

		if ( $wgWikiLambdaEnableRepoMode ) {
			self::registerRepoModeConfig();
		}

		if ( $wgWikiLambdaEnableClientMode ) {
			self::registerClientModeConfig();
		}

		if ( $wgWikiLambdaEnableAbstractMode ) {
			self::registerAbstractModeConfig();
		}

		if ( $wgWikiLambdaEnableAbstractClientMode ) {
			self::registerAbstractClientModeConfig();
		}

		if ( $wgWikiLambdaEnableOAuthCentralMode ) {
			self::registerOAuthCentralModeConfig();
		}
	}

	/**
	 * Configure namespaces, user rights, groups, rate limits, and OAuth grants that exist
	 * only on a Wikifunctions-style repo wiki (the grants also on the OAuth central wiki).
	 * Doing this from the registerExtension callback (rather than statically in extension.json)
	 * keeps them off Special:ListGroupRights and Special:ListGrants on client-only wikis such as
	 * Wikipedia. (T407066, T423542)
	 *
	 * Safe to call repeatedly: the merges are duplicate-free so tests that re-fire
	 * the callback via setUpAsRepoMode() converge on the same state.
	 */
	private static function registerRepoModeConfig(): void {
		// Register the namespace as using content our content model
		global $wgNamespaceContentModels;
		$wgNamespaceContentModels[ NS_MAIN ] = CONTENT_MODEL_ZOBJECT;

		// Ensure that the namespace is protected with the right permissions
		global $wgNamespaceProtection;
		$wgNamespaceProtection[ NS_MAIN ] = [ 'wikilambda-edit', 'wikilambda-create' ];

		// (T267232) Prevent ZObject pages from being transcluded; sadly this isn't available as
		// an extension.json attribute as of yet.
		global $wgNonincludableNamespaces;
		if ( !in_array( NS_MAIN, $wgNonincludableNamespaces, true ) ) {
			$wgNonincludableNamespaces[] = NS_MAIN;
		}

		$availableRights = [
			'wikilambda-add-nlg-option',
			'wikilambda-bypass-cache',
			'wikilambda-connect-implementation',
			'wikilambda-connect-tester',
			'wikilambda-create',
			'wikilambda-create-arbitrary-zid',
			'wikilambda-create-boolean',
			'wikilambda-create-converter',
			'wikilambda-create-enum-value',
			'wikilambda-create-function',
			'wikilambda-create-function-call',
			'wikilambda-create-generic-enum',
			'wikilambda-create-implementation',
			'wikilambda-create-language',
			'wikilambda-create-nlg-function',
			'wikilambda-create-predefined',
			'wikilambda-create-programming',
			'wikilambda-create-tester',
			'wikilambda-create-type',
			'wikilambda-create-typed-list',
			'wikilambda-create-unit',
			'wikilambda-disconnect-implementation',
			'wikilambda-disconnect-tester',
			'wikilambda-edit',
			'wikilambda-edit-argument-label',
			'wikilambda-edit-attached-implementation',
			'wikilambda-edit-attached-tester',
			'wikilambda-edit-boolean',
			'wikilambda-edit-function-attached-implementation',
			'wikilambda-edit-function-attached-tester',
			'wikilambda-edit-builtin-function',
			'wikilambda-edit-connected-converter',
			'wikilambda-edit-converter',
			'wikilambda-edit-enum-value',
			'wikilambda-edit-error-key-label',
			'wikilambda-edit-function-call',
			'wikilambda-edit-generic-enum-type',
			'wikilambda-edit-generic-enum-item',
			'wikilambda-edit-generic-enum-id',
			'wikilambda-edit-implementation',
			'wikilambda-edit-key-label',
			'wikilambda-edit-language',
			'wikilambda-edit-nlg-function',
			'wikilambda-edit-object-alias',
			'wikilambda-edit-object-description',
			'wikilambda-edit-object-label',
			'wikilambda-edit-object-type',
			'wikilambda-edit-predefined',
			'wikilambda-edit-programming',
			'wikilambda-edit-running-function',
			'wikilambda-edit-running-function-definition',
			'wikilambda-edit-tester',
			'wikilambda-edit-type',
			'wikilambda-edit-typed-list',
			'wikilambda-edit-unit',
			'wikilambda-edit-user-function',
			'wikilambda-execute',
			'wikilambda-execute-unsaved-code',
			'wikilambda-request-fresh-result',
			'wikifunctions-run',
		];

		// '*'-group entries set to false are explicit denials we keep recorded so a
		// downstream wiki adding the right to '*' doesn't accidentally re-grant it.
		// 'functioneer' and 'functionmaintainer' inherit 'user' rights via the implicit
		// 'user' group membership in User::getEffectiveGroups(), so they only list deltas.
		$groupPermissions = [
			'*' => [
				'wikilambda-bypass-cache' => false,
				'wikilambda-create-function-call' => false,
				'wikilambda-edit-function-call' => false,
				'wikilambda-execute' => true,
				'wikifunctions-run' => true,
			],
			'user' => [
				'wikilambda-execute-unsaved-code' => true,
				'wikilambda-add-nlg-option' => true,
				'wikilambda-create' => true,
				'wikilambda-create-converter' => true,
				'wikilambda-create-function' => true,
				'wikilambda-create-implementation' => true,
				'wikilambda-create-tester' => true,
				'wikilambda-edit' => true,
				'wikilambda-edit-argument-label' => true,
				'wikilambda-edit-converter' => true,
				'wikilambda-edit-error-key-label' => true,
				'wikilambda-edit-implementation' => true,
				'wikilambda-edit-key-label' => true,
				'wikilambda-edit-object-alias' => true,
				'wikilambda-edit-object-description' => true,
				'wikilambda-edit-object-label' => true,
				'wikilambda-edit-tester' => true,
				'wikilambda-edit-user-function' => true,
			],
			'autoconfirmed' => [
				'wikilambda-request-fresh-result' => true,
			],
			'functioneer' => [
				'wikilambda-connect-implementation' => true,
				'wikilambda-connect-tester' => true,
				'wikilambda-create-generic-enum' => true,
				'wikilambda-create-type' => true,
				'wikilambda-create-typed-list' => true,
				'wikilambda-disconnect-implementation' => true,
				'wikilambda-disconnect-tester' => true,
				'wikilambda-edit-attached-implementation' => true,
				'wikilambda-edit-attached-tester' => true,
				'wikilambda-edit-generic-enum-item' => true,
				'wikilambda-edit-running-function' => true,
				'wikilambda-edit-typed-list' => true,
			],
			'functionmaintainer' => [
				'wikilambda-create-arbitrary-zid' => true,
				'wikilambda-create-boolean' => true,
				'wikilambda-create-enum-value' => true,
				'wikilambda-create-language' => true,
				'wikilambda-create-predefined' => true,
				'wikilambda-create-programming' => true,
				'wikilambda-create-unit' => true,
				'wikilambda-edit-boolean' => true,
				'wikilambda-edit-builtin-function' => true,
				'wikilambda-edit-connected-converter' => true,
				'wikilambda-edit-enum-value' => true,
				'wikilambda-edit-generic-enum-id' => true,
				'wikilambda-edit-generic-enum-type' => true,
				'wikilambda-edit-language' => true,
				'wikilambda-edit-object-type' => true,
				'wikilambda-edit-predefined' => true,
				'wikilambda-edit-programming' => true,
				'wikilambda-edit-running-function-definition' => true,
				'wikilambda-edit-type' => true,
				'wikilambda-edit-unit' => true,
				'wikilambda-edit-function-attached-implementation' => true,
				'wikilambda-edit-function-attached-tester' => true,
			],
		];

		// A group bucket must name an *explicit* group. RateLimiter::limit() matches
		// against UserGroupManager::getUserGroups(), which reads the user_groups table, so the
		// implicit groups from getUserImplicitGroups(), such as 'autoconfirmed', aren't used here.
		$rateLimits = [
			'wikilambda-execute' => [
				// Functioneers can make 50 calls per minute
				'functioneer' => [ 50, 60 ],
				// Regular (logged-in) users can make 20 calls per minute
				'user' => [ 20, 60 ],
				// Brand new users and temporary accounts can only make 5 calls per minute
				'newbie' => [ 5, 60 ],
				// Logged-out users have no account to count against. Count them by address,
				// and by /24 or /64 block so that one operator cannot rotate through addresses.
				'ip' => [ 5, 60 ],
				'subnet' => [ 20, 60 ],
			],
			// Set requests for fresh results to lower rate limits, due to the impact these
			// requests might have in the network requests between the orchestrator and Wikidata
			'wikilambda-request-fresh-result' => [
				// Function maintainers can make 10 fresh calls per minute
				'functionmaintainer' => [ 10, 60 ],
				// Functioneers can make 5 fresh calls per minute
				'functioneer' => [ 5, 60 ],
				// Everyone else holding the right can make 2 fresh calls per minute
				'user' => [ 2, 60 ],
			],
			// One limit shared by all the calls that Abstract Wikipedia makes for logged-out readers
			ApiFunctionCall::ABSTRACT_ANON_RATE_LIMIT_ACTION => [
				'anon' => [ 120, 60 ],
			],
		];

		// 'sysop' can promote/demote 'functioneer'; 'bureaucrat' the same for 'functionmaintainer'.
		$groupChangeRights = [
			'sysop' => 'functioneer',
			'bureaucrat' => 'functionmaintainer',
		];

		self::applyRegisteredConfig(
			$availableRights, $groupPermissions, $rateLimits, $groupChangeRights
		);

		self::registerRepoModeGrants();
	}

	/**
	 * Register the OAuth grants for repo-mode rights. Also called on the OAuth central wiki,
	 * see registerOAuthCentralModeConfig().
	 *
	 * Safe to call repeatedly.
	 */
	private static function registerRepoModeGrants(): void {
		// OAuth grants. 'basic' and 'editpage' are core grant groups we extend; 'wikilambda-
		// specialedit' is a new grant group, flagged 'page-interaction'/'vandalism' below so bot
		// operators see that the rights it can assign carry real risk. Note that users can't grant
		// a bot rights they don't hold themselves, so assigning the special group won't let a
		// non-Functioneer's tool connect or disconnect Implementations. The maintainer- and
		// staff-only rights are deliberately left out of every grant group for now.
		$grantPermissions = [
			// Always granted: run Functions (including unsaved code) and embedded Wikifunctions.
			'basic' => [
				'wikilambda-execute' => true,
				'wikilambda-execute-unsaved-code' => true,
				'wikifunctions-run' => true,
			],
			// Normal page editing: creating tests, adding labels, and similar everyday edits.
			// Matches the repo-mode 'user' group permissions above. (The abstract-authoring
			// rights also live on 'editpage', but are added by registerAbstractModeGrants().)
			'editpage' => [
				'wikilambda-execute-unsaved-code' => true,
				'wikilambda-add-nlg-option' => true,
				'wikilambda-create' => true,
				'wikilambda-create-converter' => true,
				'wikilambda-create-function' => true,
				'wikilambda-create-implementation' => true,
				'wikilambda-create-tester' => true,
				'wikilambda-edit' => true,
				'wikilambda-edit-argument-label' => true,
				'wikilambda-edit-converter' => true,
				'wikilambda-edit-error-key-label' => true,
				'wikilambda-edit-implementation' => true,
				'wikilambda-edit-key-label' => true,
				'wikilambda-edit-object-alias' => true,
				'wikilambda-edit-object-description' => true,
				'wikilambda-edit-object-label' => true,
				'wikilambda-edit-tester' => true,
				'wikilambda-edit-user-function' => true,
			],
			// Higher-impact edits: (dis)connecting implementations and testers, editing attached
			// implementations and testers, and creating types, generic enums and typed lists.
			'wikilambda-specialedit' => [
				'wikilambda-connect-implementation' => true,
				'wikilambda-connect-tester' => true,
				'wikilambda-create-generic-enum' => true,
				'wikilambda-create-type' => true,
				'wikilambda-create-typed-list' => true,
				'wikilambda-disconnect-implementation' => true,
				'wikilambda-disconnect-tester' => true,
				'wikilambda-edit-attached-implementation' => true,
				'wikilambda-edit-attached-tester' => true,
				'wikilambda-edit-generic-enum-item' => true,
				'wikilambda-edit-running-function' => true,
				'wikilambda-edit-typed-list' => true,
			],
		];

		self::applyGrantConfig(
			$grantPermissions,
			[ 'wikilambda-specialedit' => 'page-interaction' ],
			[ 'wikilambda-specialedit' => 'vandalism' ]
		);
	}

	/**
	 * Configure the user rights and group permissions needed for Abstract Wikipedia
	 * content authoring. Gated separately from repo-mode rights so an abstract-mode
	 * wiki that is not a Wikifunctions repo still gets these. (T407066)
	 *
	 * Safe to call repeatedly.
	 */
	private static function registerAbstractModeConfig(): void {
		$availableRights = [
			'wikilambda-abstract-create',
			'wikilambda-abstract-edit',
			'wikilambda-abstract-request-fresh-result',
			'wikilambda-abstract-run-unsaved-fragment',
		];

		$groupPermissions = [
			'*' => [
				'wikilambda-abstract-create' => false,
				'wikilambda-abstract-edit' => false,
				'wikilambda-abstract-request-fresh-result' => false,
				'wikilambda-abstract-run-unsaved-fragment' => false,
			],
			'user' => [
				'wikilambda-abstract-create' => true,
				'wikilambda-abstract-edit' => true,
				'wikilambda-abstract-run-unsaved-fragment' => true,
			],
			// Asking for a fragment to be rendered again with the latest data costs work on
			// Wikifunctions and Wikidata, so only established accounts may do it, as on
			// Wikifunctions with wikilambda-request-fresh-result. (T442772)
			'autoconfirmed' => [
				'wikilambda-abstract-request-fresh-result' => true,
			],
		];

		// A rate-limit bucket must name an explicit group, and 'autoconfirmed' is implicit
		// (see registerRepoModeConfig()), so the 'user' bucket covers every account with the right.
		$rateLimits = [
			'wikilambda-abstract-request-fresh-result' => [
				// Two fresh results per minute, as for most users on Wikifunctions
				'user' => [ 2, 60 ],
			],
		];

		self::applyRegisteredConfig( $availableRights, $groupPermissions, $rateLimits, [] );

		self::registerAbstractModeGrants();
	}

	/**
	 * Register the OAuth grants for abstract-mode rights. Also called on the OAuth central wiki,
	 * see registerOAuthCentralModeConfig().
	 *
	 * Safe to call repeatedly.
	 */
	private static function registerAbstractModeGrants(): void {
		// The abstract-authoring rights are also reachable through the core 'editpage' OAuth grant.
		// Registered here (not in registerRepoModeGrants) so they only appear on Special:ListGrants
		// where abstract mode or OAuth central mode is enabled. (T423542)
		// wikilambda-abstract-request-fresh-result is deliberately in no grant: tools should not
		// trigger fresh results without a decision to allow it. (T442772)
		self::applyGrantConfig(
			[
				'editpage' => [
					'wikilambda-abstract-create' => true,
					'wikilambda-abstract-edit' => true,
					'wikilambda-abstract-run-unsaved-fragment' => true,
				],
			],
			[],
			[]
		);
	}

	/**
	 * Add the VisualEditor plugin only where ClientHooks registers its module. Some VE
	 * loaders (e.g. ContentTranslation) fail on a plugin module that is not registered.
	 */
	private static function registerClientModeConfig(): void {
		global $wgVisualEditorPluginModules;
		$module = 'ext.wikilambda.visualeditor';
		if ( !in_array( $module, $wgVisualEditorPluginModules ?? [], true ) ) {
			$wgVisualEditorPluginModules[] = $module;
		}
	}

	/**
	 * Configure the user right that gates the Abstract Wikipedia opt-in action: choosing which
	 * local articles render from Abstract Wikipedia content in the absence of a local article.
	 * Gated on abstract-client mode, as that's where the opt-in list lives (managed through the
	 * AbstractWikiOptedInArticles CommunityConfiguration provider). (T422697)
	 *
	 * Granted to 'sysop' by default — the assignment every WMF wiki is expected to start with —
	 * but registered as a first-class right so communities can reassign it through the standard
	 * $wgGroupPermissions / $wgRevokePermissions mechanisms with no code change on our side. Pairs
	 * with the staff- and maintainer-only rights in being deliberately kept out of every OAuth
	 * grant group: it manages site configuration, not everyday page editing.
	 *
	 * Safe to call repeatedly.
	 */
	private static function registerAbstractClientModeConfig(): void {
		$availableRights = [
			'wikilambda-abstract-optin',
		];

		// '*' => false is an explicit denial we keep on record, matching registerRepoModeConfig().
		$groupPermissions = [
			'*' => [
				'wikilambda-abstract-optin' => false,
			],
			'sysop' => [
				'wikilambda-abstract-optin' => true,
			],
		];

		self::applyRegisteredConfig( $availableRights, $groupPermissions, [], [] );
	}

	/**
	 * Register WikiLambda's OAuth grants, but none of the rights, groups or rate limits, on the
	 * wiki where OAuth clients are registered (Meta in production). Registration there accepts
	 * only the grants that it knows, while the rights apply on the wikis that receive the
	 * requests. (T446801)
	 *
	 * Safe to call repeatedly.
	 */
	private static function registerOAuthCentralModeConfig(): void {
		self::registerRepoModeGrants();
		self::registerAbstractModeGrants();
	}

	/**
	 * Idempotent merge of WikiLambda's permission-shaped globals.
	 *
	 * Indexed arrays ($wgAvailableRights, $wgPrivilegedGroups, $wgAddGroups[<admin>],
	 * $wgRemoveGroups[<admin>]) are appended only with entries not already present.
	 * Associative permission maps ($wgGroupPermissions[<group>], $wgRateLimits[<right>])
	 * are merged using the '+' operator so values from LocalSettings.php (or any earlier
	 * registration pass) win over our defaults — matching the merge semantics that
	 * MediaWiki's ExtensionProcessor applies when these are declared in extension.json.
	 *
	 * @param string[] $availableRights
	 * @param array<string,array<string,bool>> $groupPermissions
	 * @param array<string,array<string,int[]>> $rateLimits Per-entity-type [count, period] entries per user right
	 * @param array<string,string> $groupChangeRights Map of administrator group => target group
	 */
	private static function applyRegisteredConfig(
		array $availableRights,
		array $groupPermissions,
		array $rateLimits,
		array $groupChangeRights
	): void {
		global $wgAvailableRights, $wgImplicitRights, $wgGroupPermissions, $wgRateLimits,
			$wgAddGroups, $wgRemoveGroups, $wgPrivilegedGroups;

		$wgAvailableRights = array_values( array_unique(
			array_merge( $wgAvailableRights, $availableRights )
		) );

		foreach ( $groupPermissions as $group => $perms ) {
			$wgGroupPermissions[$group] = ( $wgGroupPermissions[$group] ?? [] ) + $perms;
		}

		if ( $rateLimits ) {
			foreach ( $rateLimits as $action => $limits ) {
				$wgRateLimits[$action] = ( $wgRateLimits[$action] ?? [] ) + $limits;
			}

			// As ExtensionProcessor does for extension.json, make a limited action that is not a right implicit
			$wgImplicitRights = array_values( array_unique( array_merge(
				$wgImplicitRights, array_diff( array_keys( $rateLimits ), $wgAvailableRights )
			) ) );
		}

		foreach ( $groupChangeRights as $admin => $target ) {
			foreach ( [ &$wgAddGroups, &$wgRemoveGroups ] as &$bucket ) {
				$bucket[$admin] ??= [];
				if ( !in_array( $target, $bucket[$admin], true ) ) {
					$bucket[$admin][] = $target;
				}
			}
			unset( $bucket );

			if ( !in_array( $target, $wgPrivilegedGroups, true ) ) {
				$wgPrivilegedGroups[] = $target;
			}
		}
	}

	/**
	 * Idempotent merge of WikiLambda's OAuth grant declarations.
	 *
	 * Mirrors applyRegisteredConfig()'s semantics: grant→right maps ($wgGrantPermissions[<grant>])
	 * are merged with the '+' operator so values from LocalSettings.php (or an earlier pass) win
	 * over our defaults, and the flat grant→category / grant→risk maps are only filled in for keys
	 * we haven't already declared. Kept out of extension.json so WikiLambda's rights stay off
	 * Special:ListGrants on client-only wikis where the underlying rights aren't registered. (T423542)
	 *
	 * @param array<string,array<string,bool>> $grantPermissions Map of grant group => [ right => true ]
	 * @param array<string,string> $grantPermissionGroups Map of (new) grant group => category
	 * @param array<string,string> $grantRiskGroups Map of (new) grant group => risk level
	 */
	private static function applyGrantConfig(
		array $grantPermissions,
		array $grantPermissionGroups,
		array $grantRiskGroups
	): void {
		global $wgGrantPermissions, $wgGrantPermissionGroups, $wgGrantRiskGroups;

		foreach ( $grantPermissions as $grant => $rights ) {
			$wgGrantPermissions[$grant] = ( $wgGrantPermissions[$grant] ?? [] ) + $rights;
		}

		$wgGrantPermissionGroups += $grantPermissionGroups;
		$wgGrantRiskGroups += $grantRiskGroups;
	}

	/**
	 * We do this here because registerExtension() is called too early to use i18n messages.
	 *
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/MediaWikiServices
	 *
	 * @param MediaWikiServices $services MediaWikiServices instance
	 */
	public function onMediaWikiServices( $services ) {
		$config = $services->getMainConfig();
		// Read the flag directly (not via WikiLambdaMode): this hook fires during
		// service-container construction, so we use the passed-in $services rather
		// than re-entering MediaWikiServices::getInstance() to resolve a service.
		if ( !$config->get( 'WikiLambdaEnableAbstractMode' ) ) {
			// Nothing for us to do.
			return;
		}

		$abstractNamespaceConfig = $config->get( 'WikiLambdaAbstractNamespaces' );

		// We support multiple abstract namespaces, so loop through; initial deployment will only be for one.
		foreach ( $abstractNamespaceConfig as $namespaceID => $nsdata ) {

			// We only need to do the below steps if we're in dev-mode, and not occupying the main namespace
			// (T420617) HACK: Ignore all NSes lower than 10, not just NS_MAIN, whilst we fix prod config.
			if ( $namespaceID > 10 ) {
				$namespaceEnglishName = $nsdata[0];

				// Register the namespace at all (plus its talk)
				global $wgExtraNamespaces;
				$wgExtraNamespaces[ $namespaceID ] = $namespaceEnglishName;
				$wgExtraNamespaces[ $namespaceID + 1 ] = $namespaceEnglishName . '_talk';

				// Register the namespace as including content
				global $wgContentNamespaces;
				$wgContentNamespaces[] = $namespaceID;
			}

			// Register the namespace as using content our content model
			global $wgNamespaceContentModels;
			$wgNamespaceContentModels[ $namespaceID ] = CONTENT_MODEL_ABSTRACT;

			// Ensure that the namespace is protected with the right permissions
			global $wgNamespaceProtection;
			$wgNamespaceProtection[ $namespaceID ] = [ 'wikilambda-abstract-edit', 'wikilambda-abstract-create' ];

			// Set that our namespace cannot be transcluded
			global $wgNonincludableNamespaces;
			$wgNonincludableNamespaces[] = $namespaceID;
		}
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/LoadExtensionSchemaUpdates
	 *
	 * @param DatabaseUpdater $updater DatabaseUpdater subclass
	 */
	public function onLoadExtensionSchemaUpdates( $updater ) {
		$db = $updater->getDB();
		$type = $db->getType();
		$dir = __DIR__ . '/../../sql';

		if ( !in_array( $type, [ 'mysql', 'sqlite', 'postgres' ] ) ) {
			wfWarn( "Database type '$type' is not supported by the WikiLambda extension." );
			return;
		}

		$config = MediaWikiServices::getInstance()->getMainConfig();

		// Drop the legacy per-wiki client usage table; usage is now tracked in the shared
		// cross-wiki wikifunctions_usage table (T390557). (::has() first, as we'll likely be
		// in pre-extension registry mode.)
		if ( $config->has( 'WikiLambdaEnableClientMode' ) && $config->get( 'WikiLambdaEnableClientMode' ) ) {
			$updater->dropExtensionTable( 'wikifunctionsclient_usage' );
		}

		// Insert the shared cross-wiki Function-usage table, if needed.
		// Written by client wikis (pages using {{#function:}}) and by the abstract wiki
		// (Abstract articles calling Functions), and read by the repo (to display that
		// usage), so it is created whenever any of those modes is on.
		// Virtual domain must be defined for the 'virtual-wikifunctions-usage' key:
		//
		// Locally, use the same DB with:
		// $wgVirtualDomainsMapping['virtual-wikifunctions-usage'] = [
		// 	'db' => false
		// ];
		//
		// In production, use the x1 shared DB with:
		// $wgVirtualDomainsMapping['virtual-wikifunctions-usage'] = [
		//   'cluster' => 'extension1',
		//   'db' => 'wikishared'
		// ];
		if (
			( $config->has( 'WikiLambdaEnableClientMode' ) && $config->get( 'WikiLambdaEnableClientMode' ) ) ||
			( $config->has( 'WikiLambdaEnableRepoMode' ) && $config->get( 'WikiLambdaEnableRepoMode' ) ) ||
			( $config->has( 'WikiLambdaEnableAbstractMode' ) && $config->get( 'WikiLambdaEnableAbstractMode' ) )
		) {
			// Domain name is kept canonical in WikifunctionsUsageStore::USAGE_VIRTUAL_DOMAIN;
			// inlined here as a literal so this schema-installation step stands alone.
			// Create the normalised (wiki, namespace) dimension table first, as
			// wikifunctions_usage references it by wfu_wiki_id.
			$updater->addExtensionUpdateOnVirtualDomain( [
				'virtual-wikifunctions-usage',
				'addTable',
				'wikifunctions_usage_wikis',
				"$dir/$type/table-wikifunctions_usage_wikis.sql",
				true
			] );
			$updater->addExtensionUpdateOnVirtualDomain( [
				'virtual-wikifunctions-usage',
				'addTable',
				'wikifunctions_usage',
				"$dir/$type/table-wikifunctions_usage.sql",
				true
			] );
		}

		// Insert the shared cross-wiki Abstract Wikipedia integrations table, if needed.
		// Written by abstract client wikis, and read by the abstract wiki. Virtual domain
		// must be defined for the 'virtual-abstractwiki' key, as for 'virtual-wikifunctions-usage'.
		if (
			(
				$config->has( 'WikiLambdaEnableAbstractClientMode' ) &&
				$config->get( 'WikiLambdaEnableAbstractClientMode' )
			) ||
			( $config->has( 'WikiLambdaEnableAbstractMode' ) && $config->get( 'WikiLambdaEnableAbstractMode' ) )
		) {
			$updater->addExtensionUpdateOnVirtualDomain( [
				'virtual-abstractwiki',
				'addTable',
				'abstractwiki_integrations',
				"$dir/$type/table-abstractwiki_integrations.sql",
				true
			] );
		}

		// Insert the shared Abstract Wikipedia render status table, if needed.
		// Only the abstract wiki writes it, from the article store update script.
		if ( $config->has( 'WikiLambdaEnableAbstractMode' ) && $config->get( 'WikiLambdaEnableAbstractMode' ) ) {
			$updater->addExtensionUpdateOnVirtualDomain( [
				'virtual-abstractwiki',
				'addTable',
				'abstractwiki_render_status',
				"$dir/$type/table-abstractwiki_render_status.sql",
				true
			] );
		}

		// Insert the tables for repo-mode, if needed (Wikifunctions.org and development machines only)
		if ( $config->has( 'WikiLambdaEnableRepoMode' ) && $config->get( 'WikiLambdaEnableRepoMode' ) ) {
			$repoTables = [
				'zobject_labels',
				'zobject_label_conflicts',
				'zobject_function_join',
				'ztester_results',
				'zlanguages',
				'zobject_join'
			];

			foreach ( $repoTables as $table ) {
				$updater->addExtensionTable( 'wikilambda_' . $table, "$dir/$type/table-$table.sql" );
			}

			// Database updates:
			// (T285368) Add primary label field to labels table
			$updater->addExtensionField(
				'wikilambda_zobject_labels',
				'wlzl_label_primary',
				"$dir/$type/patch-add-primary-label-field.sql"
			);

			// (T262089) Add return type field to labels table
			$updater->addExtensionField(
				'wikilambda_zobject_labels',
				'wlzl_return_type',
				"$dir/$type/patch-add-return-type-field.sql"
			);

			$updater->addExtensionUpdate( [ [ self::class, 'maybeRestoreInitialContent' ] ] );
			$updater->addExtensionUpdate( [ [ self::class, 'createInitialContent' ] ] );
			$updater->addExtensionUpdate( [ [ self::class, 'initializeZObjectJoinTable' ] ] );
		}
	}

	/**
	 * Return path of data definition JSON files.
	 *
	 * @return string
	 */
	protected static function getDataPath() {
		return dirname( __DIR__ ) . '/../function-schemata/data/definitions/';
	}

	/**
	 * Enumerate the built-in ZObject definition filenames (e.g. "Z2.json") shipped in the
	 * function-schemata data directory, naturally sorted so that dependencies such as Z2
	 * (Persistent Object) sort ahead of higher-numbered objects.
	 *
	 * @return string[] List of "Z<n>.json" filenames, natsorted
	 */
	protected static function getInitialContentFilenames(): array {
		$listing = array_filter(
			scandir( static::getDataPath() ),
			static function ( $key ) {
				return (bool)preg_match( '/^Z\d+\.json$/', $key );
			}
		);

		// Naturally sort, so Z2/Persistent Object gets created before others
		natsort( $listing );

		return $listing;
	}

	/**
	 * Ensure the ZObject content model is registered, injecting it if necessary. Both the snapshot
	 * restore and the per-object createInitialContent() path create/import ZObject-model revisions,
	 * and update.php can run before the model is otherwise defined.
	 */
	private static function ensureZObjectContentModelDefined(): void {
		$contentHandler = MediaWikiServices::getInstance()->getContentHandlerFactory();
		if ( !$contentHandler->isDefinedModel( CONTENT_MODEL_ZOBJECT ) ) {
			if ( method_exists( $contentHandler, 'defineContentHandler' ) ) {
				// @phan-suppress-next-line PhanUndeclaredMethod this apparently phan doesn't take the hint above
				$contentHandler->defineContentHandler( CONTENT_MODEL_ZOBJECT, ZObjectContentHandler::class );
			} else {
				throw new ConfigException( 'WikiLambda content model is not registered and we cannot inject it.' );
			}
		}
	}

	/**
	 * Installer/Updater callback that, on a fresh repo-mode install with a valid committed snapshot
	 * bundle, restores the built-in ZObject pages and their secondary tables from the bundle instead
	 * of leaving createInitialContent() to replay the ~1,500 per-object edits. Records the snapshot
	 * marker on success so createInitialContent()/initializeZObjectJoinTable() no-op in the same run.
	 *
	 * Safe on an existing wiki: it never restores when initial content is already present, and any
	 * missing/invalid/mismatched bundle simply leaves the slow path to run.
	 *
	 * @param DatabaseUpdater $updater
	 */
	public static function maybeRestoreInitialContent( DatabaseUpdater $updater ) {
		// Ensure the extension is set up (namespace is defined) even when running update.php outside MW.
		self::registerExtension();

		if ( !WikiLambdaServices::getMode()->isRepo() ) {
			return;
		}

		if ( $updater->updateRowExists( InitialContentSnapshot::MARKER ) ) {
			return;
		}

		$db = $updater->getDB();
		$fname = __METHOD__;

		// Only restore on a genuinely fresh install: if any initial content is already present, this
		// is an existing (or partially-installed) wiki, so leave createInitialContent() to handle it
		// and never re-import over live content. The labels table is created earlier in this run.
		if ( !$db->tableExists( 'wikilambda_zobject_labels', $fname ) ) {
			return;
		}
		$hasContent = $db->newSelectQueryBuilder()
			->select( '1' )
			->from( 'wikilambda_zobject_labels' )
			->limit( 1 )
			->caller( $fname )
			->fetchField();
		if ( $hasContent ) {
			return;
		}

		// The bundle's revisions use the ZObject content model, so ensure it's registered before
		// importing (mirrors createInitialContent(); update.php may run before it's otherwise defined).
		self::ensureZObjectContentModelDefined();

		$restored = InitialContentSnapshot::restore(
			$db,
			InitialContentSnapshot::DEFAULT_DIR,
			static fn ( $m ) => $updater->output( "...$m\n" )
		);
		if ( $restored ) {
			// Use insertUpdateRow() so DatabaseUpdater's own state records the marker, letting the
			// createInitialContent()/initializeZObjectJoinTable() guards see it in this same run.
			$updater->insertUpdateRow( InitialContentSnapshot::MARKER );
		}
	}

	/**
	 * Installer/Updater callback to create the initial "system" ZObjects on any installation. This
	 * is a callback so that it runs after the tables have been created/updated.
	 *
	 * @param DatabaseUpdater $updater
	 * @param bool $overwrite If true, overwrites the content, else skips if present
	 */
	public static function createInitialContent( DatabaseUpdater $updater, $overwrite = false ) {
		// Ensure that the extension is set up (namespace is defined) even when running in update.php outside of MW.
		self::registerExtension();

		if ( !WikiLambdaServices::getMode()->isRepo() ) {
			// Nothing for us to do.
			return;
		}

		// If the initial content was restored from a snapshot bundle, the pages and their
		// secondary tables are already in place; skip the ~1,500-object edit-and-purge loop.
		if ( $updater->updateRowExists( InitialContentSnapshot::MARKER ) ) {
			$updater->output( "...WikiLambda initial content already restored from snapshot; skipping.\n" );
			return;
		}

		self::ensureZObjectContentModelDefined();

		// Note: Hard-coding the English version for messages as this can run without a Context and so no language set.
		$creatingUserName = wfMessage( 'wikilambda-systemuser' )->inLanguage( 'en' )->text();
		$creatingUser = User::newSystemUser( $creatingUserName, [ 'steal' => true ] );
		// We use wikilambda-bootstrapupdatingeditsummary in maintenance scripts when updating.
		$creatingComment = wfMessage( 'wikilambda-bootstrapcreationeditsummary' )->inLanguage( 'en' )->text();

		if ( !$creatingUser ) {
			// Something went wrong, give up.
			return;
		}

		// The save hook checks the rights to create each built-in object.
		$userGroupManager = MediaWikiServices::getInstance()->getUserGroupManager();
		foreach ( [ 'sysop', 'functionmaintainer', 'functioneer', 'wikifunctions-staff' ] as $group ) {
			$userGroupManager->addUserToGroup( $creatingUser, $group );
		}

		$initialDataToLoadPath = static::getDataPath();

		$dependenciesFile = file_get_contents( $initialDataToLoadPath . 'dependencies.json' );
		if ( $dependenciesFile === false ) {
			throw new ConfigException(
				'Could not load dependencies file from function-schemata sub-repository of the WikiLambda extension.'
					. ' Have you initiated & fetched it? Try `git submodule update --init --recursive`.'
			);
		}
		$dependencies = json_decode( $dependenciesFile, true );

		$initialDataToLoadListing = static::getInitialContentFilenames();

		$inserted = [];
		foreach ( $initialDataToLoadListing as $filename ) {
			static::insertContentObject(
				$updater,
				$filename,
				$dependencies,
				$creatingUser,
				$creatingComment,
				$overwrite,
				$inserted
			);
		}
	}

	/**
	 * Inserts into the database the ZObject found in a given filename of the data directory. First checks
	 * whether the ZObject has any dependencies, according to the dependencies.json manifest file, and if so,
	 * inserts all the dependencies before trying the current ZObject.
	 *
	 * Runs in a static context and so can't be part of the normal code in ZObjectStore.
	 *
	 * @param DatabaseUpdater $updater
	 * @param string $filename
	 * @param array $dependencies
	 * @param User $user
	 * @param string $comment
	 * @param bool $overwrite
	 * @param string[] &$inserted
	 * @param string[] $track
	 * @return bool Has successfully inserted the content object
	 */
	protected static function insertContentObject(
		$updater, $filename, $dependencies, $user, $comment, $overwrite = false, &$inserted = [], $track = []
	) {
		$initialDataToLoadPath = static::getDataPath();
		$updateRowName = "create WikiLambda initial content - $filename";

		$langReg = ZLangRegistry::singleton();
		$typeReg = ZTypeRegistry::singleton();

		// Check dependencies
		$zid = substr( $filename, 0, -5 );

		if ( array_key_exists( $zid, $dependencies ) ) {
			$deps = $dependencies[ $zid ];
			foreach ( $deps as $dep ) {
				if (
					// Avoid circular dependencies
					!in_array( $dep, $track )
					&& !$langReg->isZidCached( $dep )
					&& !$typeReg->isZidCached( $dep )
				) {
					// Call recursively till all dependencies have been added
					$success = self::insertContentObject(
						$updater,
						"$dep.json",
						$dependencies,
						$user,
						$comment,
						$overwrite,
						$inserted,
						array_merge( $track, (array)$dep )
					);
					// If any of the dependencies fail, we desist on the current insertion
					if ( !$success ) {
						return false;
					}
				}
			}
		}

		$zid = substr( $filename, 0, -5 );
		$title = Title::newFromText( $zid, NS_MAIN );
		$services = MediaWikiServices::getInstance();
		$page = $services->getWikiPageFactory()->newFromTitle( $title );

		// If we don't want to overwrite the ZObjects, and if Zid has already been inserted,
		// just purge the page to update secondary data and return true
		if (
			( $overwrite && in_array( $zid, $inserted ) ) ||
			( !$overwrite && $updater->updateRowExists( $updateRowName ) )
		) {
			$page->doPurge();
			return true;
		}

		$data = file_get_contents( $initialDataToLoadPath . $filename );
		if ( !$data ) {
			// something went wrong, give up.
			$updater->output( "\t❌ Unable to load file contents for {$title->getPrefixedText()}.\n" );
			return false;
		}

		try {
			$content = ZObjectContentHandler::makeContent( $data, $title );
		} catch ( ZErrorException ) {
			$updater->output( "\t❌ Unable to make a ZObject for {$title->getPrefixedText()}.\n" );
			return false;
		}

		static::ensureZObjectStoreIsPresent( $services );

		$pageUpdater = $page->newPageUpdater( $user );
		$pageUpdater->setContent( SlotRecord::MAIN, $content );
		$pageUpdater->setRcPatrolStatus( RecentChange::PRC_PATROLLED );

		$pageUpdater->saveRevision(
			CommentStoreComment::newUnsavedComment( $comment ?? '' ),
			EDIT_AUTOSUMMARY | EDIT_NEW
		);

		if ( $pageUpdater->wasSuccessful() ) {
			$inserted[] = $zid;
			$updater->insertUpdateRow( $updateRowName );
			if ( !defined( 'MW_PHPUNIT_TEST' ) ) {
				// Don't log this during unit testing, quibble thinks it means we're broken.
				$updater->output( "\tSuccessfully created {$title->getPrefixedText()}.\n" );
			}
		} else {
			$firstError = $pageUpdater->getStatus()->getErrors()[0];
			$error = wfMessage( $firstError[ 'message' ], $firstError[ 'params' ] )->text();
			$updater->output( "\t❌ Unable to make a page for {$title->getPrefixedText()}: $error\n" );
		}

		return $pageUpdater->wasSuccessful();
	}

	/**
	 * Installer/Updater callback to ensure that wikilambda_zobject_join has been populated for all
	 * existing functions (Z8s). This is a callback so that it runs after the tables have been
	 * created/updated.  This function can be removed when we are confident that all WikiLambda
	 * installations have a fully populated wikilambda_zobject_join table.
	 *
	 * @param DatabaseUpdater $updater
	 */
	public static function initializeZObjectJoinTable( DatabaseUpdater $updater ) {
		// A snapshot restore already populated wikilambda_zobject_join, so there's nothing to do.
		if ( $updater->updateRowExists( InitialContentSnapshot::MARKER ) ) {
			return;
		}

		$updateKey = 'Initialized wikilambda_zobject_join for Z8s';

		if ( !$updater->updateRowExists( $updateKey ) ) {
			static::updateSecondaryTables( $updater, 'Z8' );
			$updater->insertUpdateRow( $updateKey );
		} else {
			$updater->output( "...wikilambda_zobject_join table already initialized\n" );
		}
	}

	/**
	 * Ensures that secondary DB tables have been populated for ZObjects of the given zType.  For
	 * each such ZObject, a new instance of ZObjectSecondaryDataUpdate is created and added to
	 * DeferredUpdates.
	 *
	 * N.B. This function assumes that wikilambda_zobject_labels is fully populated; it calls
	 * fetchZidsOfType to get a list of ZObjects of the given zType.
	 *
	 * Note there is a WikiLambda maintenance script (updateSecondaryTables.php) that provides
	 * similar functionality (and with some code that duplicates what's here, which could not
	 * easily be avoided).
	 *
	 * @param DatabaseUpdater $updater
	 * @param string $zType The type of ZObject for which to do updates.
	 * @param bool $verbose If true, print the ZID of each ZObject for which updating is done
	 * (default = false)
	 * @param bool $dryRun If true, do nothing, just print the output statements
	 * (default = false)
	 */
	public static function updateSecondaryTables(
		$updater,
		$zType,
		$verbose = false,
		$dryRun = false
	) {
		$services = MediaWikiServices::getInstance();

		$config = $services->getMainConfig();
		if ( !WikiLambdaServices::getMode()->isRepo() ) {
			// Nothing for us to do.
			return;
		}

		static::ensureZObjectStoreIsPresent( $services );
		$zObjectStore = WikiLambdaServices::getZObjectStore();
		$zObjectCache = WikiLambdaServices::getMemcachedWrapper();
		$handler = new ZObjectContentHandler( CONTENT_MODEL_ZOBJECT, $config, $zObjectStore, $zObjectCache );

		$targets = $zObjectStore->fetchZidsOfType( $zType );

		if ( count( $targets ) === 0 ) {
			if ( !defined( 'MW_PHPUNIT_TEST' ) ) {
				// Don't output during unit testing; causes the test to be labeled as risky.
				$updater->output( "No ZObjects of type " . $zType . " for which secondary tables need updating\n" );
			}
			return;
		}

		if ( !defined( 'MW_PHPUNIT_TEST' ) ) {
			// Don't output during unit testing; causes the test to be labeled as risky.
			if ( $dryRun ) {
				$updater->output( "Would have updated" );
			} else {
				$updater->output( "Updating" );
			}
			$updater->output( " secondary tables for " . count( $targets ) . " ZObjects of type " .
				$zType . "\n" );
		}

		$offset = 0;
		$queryLimit = 10;
		do {
			$contents = $zObjectStore->fetchBatchZObjects( array_slice( $targets, $offset,
				$queryLimit ) );
			$offset += $queryLimit;

			foreach ( $contents as $zid => $persistentObject ) {
				if ( $verbose ) {
					$updater->output( "  $zid" );
				}
				if ( $dryRun ) {
					continue;
				}
				$title = Title::newFromText( $zid, NS_MAIN );
				$data = json_encode( $persistentObject->getSerialized() );
				$content = $handler::makeContent( $data, $title );
				$update = new ZObjectSecondaryDataUpdate(
					$title,
					$content,
					$zObjectStore,
					$zObjectCache,
					// Not trying to update the orchestrator cache here, as we're in a maintenance script
					null
				);
				DeferredUpdates::addUpdate( $update );
			}
			if ( $verbose ) {
				$updater->output( "\n" );
			}

		} while ( count( $targets ) - $offset > 0 );
	}

	/**
	 * Checks for the existence of WikiLambdaZObjectStore in $services, and creates it
	 * if needed.
	 *
	 * @param MediaWikiServices $services
	 */
	private static function ensureZObjectStoreIsPresent( $services ) {
		// If we're in the installer, it won't have registered our extension's services yet.
		try {
			$services->get( 'WikiLambdaZObjectStore' );
		} catch ( NoSuchServiceException ) {
			$zObjectStore = WikiLambdaServices::buildZObjectStore( $services );
			$services->defineService(
				'WikiLambdaZObjectStore',
				static function () use ( $zObjectStore ) {
					return $zObjectStore;
				}
			);
		}

		try {
			$services->get( 'WikiLambdaMemcachedWrapper' );
		} catch ( NoSuchServiceException ) {
			$memcachedWrapper = WikiLambdaServices::buildMemcachedWrapper( $services );
			$services->defineService(
				'WikiLambdaMemcachedWrapper',
				static function () use ( $memcachedWrapper ) {
					return $memcachedWrapper;
				}
			);
		}
	}
}
