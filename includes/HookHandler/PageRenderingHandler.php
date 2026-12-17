<?php
/**
 * WikiLambda handler for hooks which alter page rendering
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\HookHandler;

use MediaWiki\Config\Config;
use MediaWiki\Context\IContextSource;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractContentUtils;
use MediaWiki\Extension\WikiLambda\AbstractContent\AbstractWikiContent;
use MediaWiki\Extension\WikiLambda\Registry\ZLangRegistry;
use MediaWiki\Extension\WikiLambda\Registry\ZTypeRegistry;
use MediaWiki\Extension\WikiLambda\WikidataEntityLookup;
use MediaWiki\Extension\WikiLambda\WikiLambdaMode;
use MediaWiki\Extension\WikiLambda\ZObjectContent\ZObjectContent;
use MediaWiki\Extension\WikiLambda\ZObjectStore;
use MediaWiki\Extension\WikiLambda\ZObjectUtils;
use MediaWiki\Html\Html;
use MediaWiki\Language\Language;
use MediaWiki\Language\LanguageFactory;
use MediaWiki\Language\LanguageNameUtils;
use MediaWiki\Linker\LinkRenderer;
use MediaWiki\Linker\LinkTarget;
use MediaWiki\Output\OutputPage;
use MediaWiki\Page\Article;
use MediaWiki\Page\WikiPageFactory;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;
use MediaWiki\ResourceLoader\Context as ResourceLoaderContext;
use MediaWiki\Skin\Skin;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use Wikimedia\HtmlArmor\HtmlArmor;

class PageRenderingHandler implements
	\MediaWiki\Skin\Hook\SkinTemplateNavigation__UniversalHook,
	\MediaWiki\Hook\WebRequestPathInfoRouterHook,
	\MediaWiki\Output\Hook\BeforePageDisplayHook,
	\MediaWiki\Page\Hook\BeforeDisplayNoArticleTextHook,
	\MediaWiki\Parser\Hook\GetMagicVariableIDsHook,
	\MediaWiki\Parser\Hook\ParserFirstCallInitHook,
	\MediaWiki\Parser\Hook\ParserGetVariableValueSwitchHook,
	\MediaWiki\Specials\Hook\SpecialStatsAddExtraHook,
	\MediaWiki\Skin\Hook\SkinPageReadyConfigHook
{
	public function __construct(
		private readonly Config $config,
		private readonly Language $contentLanguage,
		private readonly LanguageNameUtils $languageNameUtils,
		private readonly LanguageFactory $languageFactory,
		private readonly ZObjectStore $zObjectStore,
		private readonly WikidataEntityLookup $entityLookup,
		private readonly WikiLambdaMode $mode,
		private readonly WikiPageFactory $wikiPageFactory,
	) {
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/SkinTemplateNavigation::Universal
	 *
	 * @inheritDoc
	 */
	public function onSkinTemplateNavigation__Universal( $skinTemplate, &$links ): void {
		// We only do this in repo or abstract mode
		if ( !$this->mode->isRepoOrAbstract() ) {
			return;
		}

		// Get current langugae from the Skin, which already returns the language set
		// by the Request Context, which prioritizes language settings like this:
		// * if there's presence of uselang, that takes priority
		// * if no language is specified by the url, falls to the user logged in language
		// * if nothing specified, falls back to the site content language
		$lang = $skinTemplate->getLanguage()->getCode();

		// In repo mode, where the ext.wikilambda.languageselector module loads: Add a language control,
		// for users to navigate to another language. It shows the current language, so that it has a
		// name before the module's Vue component replaces it.
		// TODO (T362235): Without Javascript the button does nothing; render the full Codex
		// component server-side instead.
		if ( $this->mode->isRepo() ) {
			$ourButton = [ 'wikifunctions-language' => [
				'button' => true,
				'id' => 'ext-wikilambda-language-selector',
				'text' => $this->languageNameUtils->getLanguageName( $lang ) ?: $lang,
				'icon' => 'language',
				'active' => false,
				'link-class' => [ 'wikifunctions-trigger' ],
				'href' => '#'
			] ];
			$links['user-interface-preferences'] = $ourButton + $links['user-interface-preferences'];
		}

		// The rest of this function is about rewriting skin links on ZObject or Abstract pages
		$targetTitle = $skinTemplate->getRelevantTitle();
		if ( !$targetTitle ) {
			// Nothing to do, exit.
			return;
		}

		// If the page is a Talk page of a ZObject or Abstract content
		// rewrite the view page with the canonical url
		if ( $targetTitle->isTalkPage() ) {
			$subjectPage = $targetTitle->getSubjectPage();

			if (
				$subjectPage->hasContentModel( CONTENT_MODEL_ZOBJECT ) ||
				$subjectPage->hasContentModel( CONTENT_MODEL_ABSTRACT )
			) {
				$subjectId = $subjectPage->getNamespaceKey( '' );

				if ( isset( $links['associated-pages' ] ) && isset( $links['associated-pages'][$subjectId] ) ) {
					$subjectPrefixedTitle = $subjectPage->getPrefixedDBkey();
					$subjectCanonicalViewLink = '/view/' . $lang . '/' . $subjectPrefixedTitle;
					$links['associated-pages'][$subjectId]['href'] = $subjectCanonicalViewLink;
				}
			}

			// Nothing else to do, exit.
			return;
		}

		// Determine the content model
		$isAbstractContent = $targetTitle->exists() &&
			$targetTitle->hasContentModel( CONTENT_MODEL_ABSTRACT );

		$isZObjectContent = $targetTitle->exists() &&
			$targetTitle->hasContentModel( CONTENT_MODEL_ZOBJECT );

		if ( !$isZObjectContent && !$isAbstractContent ) {
			// Nothing to do, exit.
			return;
		}

		// Don't show a "View source" link, it's meaningless for our content type
		unset( $links['views']['viewsource'] );

		// Don't show a "Variants" selector even though we're futzing with lang, we have our own control
		$links['variants'] = [];

		// Determine the page title based on the content model.
		// ZObject content uses, 'ZID', while Abstract uses 'Abstract_Wikipedia:QID'.
		$prefixedTitle = $targetTitle->getPrefixedDBkey();

		// (T360229) Build GET parameters using an array and append them with
		// `wfArrayToCgi` rather than hacking inline
		$langParams = [ 'uselang' => $lang ];

		// (T426241/T426296) Other hooks and skins may set an entry — or its href —
		// to null to disable a tab without removing it; rewriteHrefIfPresent() skips
		// those so we never pass null into appendOrReplaceQueryParams().
		$this->rewriteHrefIfPresent( $links, 'views', 'history', $langParams );
		$this->rewriteHrefIfPresent( $links, 'views', 'edit', $langParams );

		$isMain = $targetTitle->inNamespace( NS_MAIN );
		$pageKey = mb_strtolower( $prefixedTitle );

		// Rewrite the 'view' link to the canonical syntax: /view/<lang>/<title>:
		// * View link in the right navigation bar
		// * View link in the associated pages navigaton bar (if any)
		$viewPageKey = $isMain ? 'main' : explode( ':', $pageKey, 2 )[0];
		$canonicalViewLink = '/view/' . $lang . '/' . $prefixedTitle;

		// (T430558) Core only emits a 'view' tab inside its $userCanRead branch, so an existing
		// page can reach us without one. A bare nested assignment would auto-vivify a malformed
		// entry (href but no text/html), which Vector then rejects, so only rewrite it in place.
		if ( isset( $links['views']['view'] ) && is_array( $links['views']['view'] ) ) {
			$links['views']['view']['href'] = $canonicalViewLink;
		}
		if ( isset( $links['associated-pages' ] ) && isset( $links['associated-pages'][$viewPageKey] ) ) {
			$links['associated-pages'][$viewPageKey]['href'] = $canonicalViewLink;
		}

		// Append uselang to the 'talk' link (if its shape is sane; see comment above).
		$talkPageKey = $isMain ? 'talk' : $viewPageKey . '_talk';
		$this->rewriteHrefIfPresent( $links, 'associated-pages', $talkPageKey, $langParams );

		// (T442013) Let users who can create Abstract Articles start a new one as a copy of this one.
		// Users who cannot create them do not see the action.
		if (
			$isAbstractContent &&
			$this->mode->isAbstract() &&
			$skinTemplate->getAuthority()->isAllowed( 'wikilambda-abstract-create' )
		) {
			$links['actions']['wikilambda-abstract-clone'] = [
				'class' => '',
				'text' => $skinTemplate->msg( 'wikilambda-abstract-action-clone' )->text(),
				'href' => SpecialPage::getTitleFor( 'CreateAbstract' )->getLocalURL(
					[ 'clonefrom' => $prefixedTitle ] + $langParams
				),
			];
		}
	}

	/**
	 * Rewrite a navigation entry's href via appendOrReplaceQueryParams(), but only
	 * if the entry is a well-formed array containing a string href.
	 *
	 * Skins and other hooks can leave $links[$bucket][$key] (or its href) as null
	 * to disable a tab in place. Drilling into that without checking caused the
	 * production errors in T426241 / T426296.
	 *
	 * @param array &$links Mutated in place
	 * @param string $bucket Top-level bucket name, e.g. 'views' or 'associated-pages'
	 * @param string $key Entry key within the bucket, e.g. 'history', 'edit', 'talk'
	 * @param array $queryParams Query parameters to append/replace
	 */
	private function rewriteHrefIfPresent(
		array &$links, string $bucket, string $key, array $queryParams
	): void {
		if ( !isset( $links[$bucket] ) || !is_array( $links[$bucket] ) ) {
			return;
		}
		$bucketArr = $links[$bucket];
		if ( !isset( $bucketArr[$key] ) || !is_array( $bucketArr[$key] ) ) {
			return;
		}
		$entry = $bucketArr[$key];
		if ( !isset( $entry['href'] ) || !is_string( $entry['href'] ) ) {
			return;
		}

		$links[$bucket][$key]['href'] = $this->appendOrReplaceQueryParams(
			$entry['href'],
			$queryParams
		);
	}

	/**
	 * Given a url with or without query parameters, append or replace them with
	 * the given set of parameters and their new values and return the new url.
	 *
	 * E.g. given an url like title?action=edit&uselang=fr and the parameters
	 * [ uselang => es, foo => bar ], it appends foo and overwrites uselang,
	 * returning the url title?action=edit&uselang=es&foo=bar
	 *
	 * @param string $url
	 * @param array $queryParams
	 * @return string
	 */
	private function appendOrReplaceQueryParams( string $url, array $queryParams ): string {
		if ( str_contains( $url, '?' ) ) {
			[ $url, $queryString ] = explode( '?', $url, 2 );
			$query = wfCgiToArray( $queryString );
		} else {
			$query = [];
		}
		foreach ( $queryParams as $paramName => $paramValue ) {
			$query[ $paramName ] = $paramValue;
		}
		return wfAppendQuery( $url, $query );
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/HtmlPageLinkRendererEnd
	 *
	 * @param LinkRenderer $linkRenderer
	 * @param LinkTarget $linkTarget
	 * @param bool $isKnown
	 * @param string|HtmlArmor &$text
	 * @param string[] &$attribs
	 * @param string &$ret
	 * @return bool|void
	 */
	public function onHtmlPageLinkRendererEnd(
		$linkRenderer, $linkTarget, $isKnown, &$text, &$attribs, &$ret
	) {
		if ( !$this->mode->isRepoOrAbstract() ) {
			return;
		}

		// (T343483) We only do this work on special pages, like Special:Watchlist; we don't want to mess with the
		// wikitext content, partially because Parsoid-rendered HTML is incompatible with this hook.
		$context = RequestContext::getMain();
		if ( !$context->hasTitle() ) {
			return;
		}

		// Convert the slimline LinkTarget into a full-fat Title so we can ask deeper questions
		$targetTitle = Title::newFromLinkTarget( $linkTarget );

		// (T430174) Interwiki/external links (e.g. "d:Q199" to Wikidata) are never ours to rewrite.
		if ( $targetTitle->isExternal() ) {
			return;
		}

		$entityId = $targetTitle->getBaseText();

		if (
			// Do nothing if the target isn't one of ours
		!(
			// Is this a ZObject?
			(
				$targetTitle->inNamespace( NS_MAIN ) &&
				$targetTitle->hasContentModel( CONTENT_MODEL_ZOBJECT ) &&
				ZObjectUtils::isValidZObjectReference( $entityId )
			)
			// Is this an Abstract Article?
			|| (
				array_key_exists( $targetTitle->getNamespace(),
					$this->config->get( 'WikiLambdaAbstractNamespaces' ) ) &&
				$targetTitle->hasContentModel( CONTENT_MODEL_ABSTRACT ) &&
				AbstractContentUtils::isValidAbstractWikiTitle( $entityId )
			)
		)
		) {
			return;
		}

		$context = RequestContext::getMain();
		$currentPageContentLanguageCode = $context->getLanguage()->getCode();
		// (T357702) If we don't know the language code, fall back to Z1002/'en'
		if (
			// If we're in repo mode, is this a known ZLanguage?
			(
				// (T423515) LangRegistry can only be use in repo mode, as it relies on the ZObjectStore / DB
				$this->mode->isRepo() &&
				!ZLangRegistry::singleton()->isLanguageKnownGivenCode( $currentPageContentLanguageCode )
			) ||
			// If we're not, just use MediaWiki's language support check
			!$this->languageNameUtils->isSupportedLanguage( $currentPageContentLanguageCode )
		) {
			$currentPageContentLanguageCode = 'en';
		}

		// Re-write our path to include the content language ($attribs['href']) where appropriate
		// HACK (T358789): Our hook doesn't tell us properly that the target is an action, so we have to pull it from
		// the href — we could get $query from HtmlPageLinkRendererBefore, but then we don't have access to the href
		$queryPos = strpos( $attribs['href'], '?' );
		$query = $queryPos ? wfCgiToArray( substr( $attribs['href'], $queryPos + 1 ) ) : [];

		$action = $query['action'] ?? 'view';
		unset( $query['action'], $query['title'] );
		if ( $action !== 'view' ) {
			$path = '/wiki/' . $entityId;
			$query = array_merge( [ 'action' => $action, 'uselang' => $currentPageContentLanguageCode ], $query );
		} elseif ( !isset( $query[ 'diff'] ) && !isset( $query['oldid'] ) ) {
			if ( $targetTitle->getNamespace() !== NS_MAIN ) {
				$path = '/view/' . $currentPageContentLanguageCode . '/'
					. $targetTitle->getNsText() . ':' . $entityId;
			} else {
				$path = '/view/' . $currentPageContentLanguageCode . '/' . $entityId;
			}
		} else {
			$path = '/wiki/' . $entityId;
			$query = array_merge( [ 'uselang' => $currentPageContentLanguageCode ], $query );
		}

		// (T395219) Encode the values again, else the '+' of a rollback token becomes a space.
		$attribs['href'] = wfAppendQuery( $path, $query );

		// **After this point, the only changes we're making are to the label ($text)**

		// (T342212) Wrap our ZID in an LTR-enforced <span> so it works OK in RTL environments
		$bidiWrappedEntityId = '<span dir="ltr">' . $entityId . '</span>';

		// We don't re-write the label if the label is already set
		if ( $text !== null && $targetTitle->getFullText() !== HtmlArmor::getHtml( $text ) ) {
			return;
		}

		// Special handling for unknown (red) links; core's makeBrokenLink() already sets class="new"
		if ( !$isKnown && $text === $entityId ) {
			$text = new HtmlArmor( $bidiWrappedEntityId );
			return;
		}

		// An AW article can exist but have no content yet; treat it as a red link.
		// Unlike makeBrokenLink(), makeKnownLink() does not set class="new", so we add it here.
		$isEmptyAbstractPage = false;
		if ( $isKnown && $targetTitle->hasContentModel( CONTENT_MODEL_ABSTRACT ) ) {
			$wikiPage = $this->wikiPageFactory->newFromTitle( $targetTitle );
			$content = $wikiPage->getContent();
			if ( $content instanceof AbstractWikiContent ) {
				$isEmptyAbstractPage = $content->isEmpty();
			}
		}
		if ( $isEmptyAbstractPage && ( $text === $entityId ||
				( $text !== null && HtmlArmor::getHtml( $text ) === $targetTitle->getPrefixedText() ) ) ) {
			$text = new HtmlArmor( $bidiWrappedEntityId );
			$attribs['class'] = isset( $attribs['class'] )
				? $attribs['class'] . ' new'
				: 'new';
		}

		if ( $targetTitle->hasContentModel( CONTENT_MODEL_ABSTRACT ) ) {
			$label = $this->fetchAbstractModeLabel( $entityId, $currentPageContentLanguageCode );
		} elseif ( $targetTitle->hasContentModel( CONTENT_MODEL_ZOBJECT ) ) {
			$label = $this->fetchRepoModeLabel( $targetTitle, $context->getLanguage() );
		} else {
			// If neither mode is enabled, we shouldn't be here, but just in case, don't do anything
			return;
		}
		// If we've got got a label back for any reason, just fall back to the ZID or QID.
		if ( $label === null ) {
			return;
		}

		// Finally, set the label of the link to the *un*escaped user-supplied label, see
		// https://www.mediawiki.org/wiki/Manual:Hooks/HtmlPageLinkRendererEnd
		//
		// &$text: the contents that the <a> tag should have; either a *plain, unescaped string* or a HtmlArmor object.
		//
		$text = new HtmlArmor(
			htmlspecialchars( $label )
				. $context->msg( 'word-separator' )->escaped()
				. $context->msg( 'parentheses', [ $bidiWrappedEntityId ] )
		);
	}

	/**
	 * Uses both Repo/Abstract flag configuration and $1 matching
	 * to determine the route.
	 * * E.g. /view/en/Z111 and Repo enabled takes to Special:ViewObject/en/Z111
	 * * E.g. /view/en/Q222 and Abstract enabled takes to Special:ViewAbstract/en/Q222
	 * * E.g. /view/en/Namespace:Q222 and Abstract enabled takes to Special:ViewAbstract/en/Namespace:Q222
	 *
	 * @param array &$matches
	 * @param array $data
	 * @return bool
	 */
	private function matchRepoAndAbstractRoutes( array &$matches, array $data ): bool {
		$lang = $data[ '$2' ];
		$id = $data[ '$1' ];

		if (
			$this->mode->isRepo() &&
			ZObjectUtils::isValidZObjectReference( $id )
		) {
			$matches['title'] = "Special:ViewObject/$lang/$id";
			return true;
		}

		if (
			$this->mode->isAbstract() &&
			AbstractContentUtils::isValidAbstractWikiTitle( $id )
		) {
			$matches['title'] = "Special:ViewAbstract/$lang/$id";
			return true;
		}

		return false;
	}

	/**
	 * @inheritDoc
	 */
	public function onWebRequestPathInfoRouter( $router ) {
		$router->add(
			'/view/$2/$1',
			[ 'title' => false ],
			[ 'callback' => $this->matchRepoAndAbstractRoutes( ... ) ],
		);
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/BeforePageDisplay
	 *
	 * @param OutputPage $out
	 * @param Skin $skin
	 * @return void
	 */
	public function onBeforePageDisplay( $out, $skin ): void {
		// We only do the rest in repo mode
		// Note: Search client is registered via SkinPageReadyConfig hook, not here
		if ( !$this->mode->isRepo() ) {
			return;
		}

		// Save language name in global variables, needed for language selector module
		$userLang = $out->getLanguage();
		$userLangName = $this->languageNameUtils->getLanguageName( $userLang->getCode() );
		$out->addJsConfigVars( 'wgUserLanguageName', $userLangName );

		// Add language selector module to all pages
		$out->addModules( 'ext.wikilambda.languageselector' );

		// Add content module to all pages to enable references and image recovery on all pages
		$out->addModuleStyles( 'ext.wikilambda.content.styles' );
		$out->addModules( 'ext.wikilambda.content' );
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/BeforeDisplayNoArticleText
	 *
	 * @param Article $article
	 * @return bool
	 */
	public function onBeforeDisplayNoArticleText( $article ): bool {
		// We only do this in repo mode
		// TODO (T411705): Add this for AbstractContent pages too, once we have an edit page for them
		if ( !$this->mode->isRepo() ) {
			return true;
		}

		$title = $article->getTitle();
		$zid = $title->getBaseText();

		// ignore if the article is not a z object
		if (
			!$title->inNamespace( NS_MAIN )
			|| !ZObjectUtils::isValidZObjectReference( $zid )
		) {
			return true;
		}

		$context = $article->getContext();

		$this->showMissingObject( $context );

		return false;
	}

	/**
	 * T342965: Show a message on object pages that don't have a result.
	 * @param IContextSource $context
	 *
	 * @return void
	 */
	private function showMissingObject( $context ): void {
		$text = wfMessage( 'wikilambda-noobject' )->setContext( $context )->plain();

		$dir = $context->getLanguage()->getDir();
		$lang = $context->getLanguage()->getHtmlCode();

		$outputPage = $context->getOutput();
		$outputPage->addWikiTextAsInterface( Html::rawElement( 'div', [
			'class' => "noarticletext mw-content-$dir",
			'dir' => $dir,
			'lang' => $lang,
		], "\n$text\n" ) );
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/GetMagicVariableIDs
	 *
	 * @param string[] &$variableIDs
	 * @return void
	 */
	public function onGetMagicVariableIDs( &$variableIDs ): void {
		// We only do this in repo mode
		if ( !$this->mode->isRepo() ) {
			return;
		}

		$variableIDs[] = 'magic_count_all';
		$variableIDs[] = 'magic_count_functions';
		$variableIDs[] = 'magic_count_implementations';
		$variableIDs[] = 'magic_count_testers';
		$variableIDs[] = 'magic_count_types';
		$variableIDs[] = 'magic_count_languages';
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/ParserGetVariableValueSwitch
	 *
	 * @param Parser $parser
	 * @param array &$variableCache
	 * @param string $magicWordId
	 * @param ?string &$ret
	 * @param PPFrame|false $frame
	 * @return void
	 */
	public function onParserGetVariableValueSwitch( $parser, &$variableCache, $magicWordId, &$ret, $frame ) {
		// We only do this in repo mode
		if ( !$this->mode->isRepo() ) {
			return;
		}

		$matchedType = match ( $magicWordId ) {
			'magic_count_all' => ZTypeRegistry::Z_OBJECT,
			'magic_count_functions' => ZTypeRegistry::Z_FUNCTION,
			'magic_count_implementations' => ZTypeRegistry::Z_IMPLEMENTATION,
			'magic_count_testers' => ZTypeRegistry::Z_TESTER,
			'magic_count_types' => ZTypeRegistry::Z_TYPE,
			'magic_count_languages' => ZTypeRegistry::Z_LANGUAGE,
			default => null,
		};

		if ( $matchedType === null ) {
			// Unknown magic word, do nothing
			return;
		}

		$ret = $this->zObjectStore->getCountOfTypeInstances( $matchedType );

		// Speed-optimisation: cache the value for calls to the same variable in the same request
		$variableCache[$magicWordId] = $ret;
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/SpecialStatsAddExtra
	 *
	 * @param array &$extraStats
	 * @param IContextSource $context
	 */
	public function onSpecialStatsAddExtra( &$extraStats, $context ) {
		// We only do this in repo mode
		if ( !$this->mode->isRepo() ) {
			return;
		}

		$extraStats['wikilambda-statistics-header'] = [
			'wikilambda-statistics-label-allobjects' => $this->contentLanguage->formatNum(
				$this->zObjectStore->getCountOfTypeInstances( ZTypeRegistry::Z_OBJECT )
			),
			'wikilambda-statistics-label-types' => $this->contentLanguage->formatNum(
				$this->zObjectStore->getCountOfTypeInstances( ZTypeRegistry::Z_TYPE )
			),
			'wikilambda-statistics-label-languages' => $this->contentLanguage->formatNum(
				$this->zObjectStore->getCountOfTypeInstances( ZTypeRegistry::Z_LANGUAGE )
			),
			'wikilambda-statistics-label-functions' => $this->contentLanguage->formatNum(
				$this->zObjectStore->getCountOfTypeInstances( ZTypeRegistry::Z_FUNCTION )
			),
			'wikilambda-statistics-label-implementations' => $this->contentLanguage->formatNum(
				$this->zObjectStore->getCountOfTypeInstances( ZTypeRegistry::Z_IMPLEMENTATION )
			),
			'wikilambda-statistics-label-testers' => $this->contentLanguage->formatNum(
				$this->zObjectStore->getCountOfTypeInstances( ZTypeRegistry::Z_TESTER )
			),
		];
	}

	/** @inheritDoc */
	public function onParserFirstCallInit( $parser ) {
		// We only do this in repo mode
		if ( !$this->mode->isRepo() ) {
			return;
		}
		// Provide {{#wikifunctionlabel:Z1234|en}} that will render a link to the ZObject with its label
		$parser->setFunctionHook( 'wikifunctionlabel',
			$this->parserFunctionWikifunctionLabel( ... ) );
		$parser->setFunctionHook( 'wikifunctionlabeldesc',
			$this->parserFunctionWikifunctionLabelAndDescription( ... ) );
	}

	/**
	 * Renders the output of our repo-mode parser function to show the label of a ZObject.
	 *
	 * Example:
	 *   {{#wikifunctionlabel:Z1234|en}}
	 * ->
	 *   [[Z1234|English label of Z1234 (Z1234)]]
	 *
	 * @param Parser $parser
	 * @param string $zid ZID of the ZObject to link to, defaults to 'Z1'
	 * @param string $langCode Language code to use for the label, defaults to and will fall back to English
	 * @return string
	 */
	private function parserFunctionWikifunctionLabel( $parser, $zid = 'Z1', $langCode = 'en' ): string {
		return $this->renderParserFunctionWikifunction( $parser, $zid, $langCode, false );
	}

	/**
	 * Renders the output of our repo-mode parser function to show the label and description of a ZObject.
	 *
	 * Example:
	 *   {{#wikifunctionlabeldesc:Z1234|en}}
	 * ->
	 *   [[Z1234|English label of Z1234 (Z1234): English description of Z1234]]
	 *
	 * @param Parser $parser
	 * @param string $zid ZID of the ZObject to link to, defaults to 'Z1'
	 * @param string $langCode Language code to use for the label, defaults to and will fall back to English
	 * @return string
	 */
	private function parserFunctionWikifunctionLabelAndDescription( $parser, $zid = 'Z1', $langCode = 'en' ): string {
		return $this->renderParserFunctionWikifunction( $parser, $zid, $langCode, true );
	}

	/**
	 * Renders the output of our repo-mode parser functions
	 *
	 * @param Parser $parser
	 * @param string $zid ZID of the ZObject to link to, defaults to 'Z1'
	 * @param string $langCode Language code to use for the label, defaults to and will fall back to English
	 * @param bool $includeDescription Whether to include the description in the output
	 * @return string
	 */
	private function renderParserFunctionWikifunction(
		$parser, string $zid = 'Z1', string $langCode = 'en', bool $includeDescription = false
	): string {
		if ( !ZObjectUtils::isValidZObjectReference( $zid ) ) {
			// If the ZID is not valid, return just the supplied false-ZID as plain text, escaped.
			return htmlspecialchars( $zid );
		}

		// Start the response with a link to the ZObject.
		$output = '[[' . $zid . '|';

		$label = $this->zObjectStore->fetchZObjectLabel( $zid, $langCode, true );
		if ( $label === null ) {
			// If we don't have a label, we can't link to it, so just show the 'Unlabelled' ZID
			$label = $parser->msg( 'wikilambda-repoparserfunction-unlabelled' )->text();
		}
		$output .= wfEscapeWikiText( $label );

		$output .= $parser->msg( 'word-separator' )->text()
			. $parser->msg( 'parentheses' )->params(
				'<span dir="ltr" class="ext-wikilambda-inline-zid">' . $zid . '</span>'
			)->text();

		if ( $includeDescription ) {
			// This is an expensive operation; flag it as such.
			$parser->incrementExpensiveFunctionCount();

			$zobject = $this->zObjectStore->fetchZObject( $zid );

			if ( $zobject === null || !( $zobject instanceof ZObjectContent ) || !$zobject->isValid() ) {
				// If we can't load the ZObject, just return the label and ZID
				$description = $parser->msg( 'wikilambda-repoparserfunction-unknown' )->text();
			} else {
				$language = $this->languageFactory->getLanguage( $langCode );

				$description = $zobject->getZObject()->getDescription( $language, true );

				if ( !$description ) {
					// If we don't have a description, use the default one
					$description = $parser->msg( 'wikilambda-repoparserfunction-undescribed' )->text();
				}
			}

			$output .= $parser->msg( 'colon-separator' )->text()
				. '<span class="ext-wikilambda-inline-description">'
				. trim( strip_tags( $parser->recursiveTagParseFully( $description ) ) )
				. '</span>';

		}

		$output .= ']]';

		return $output;
	}

	/**
	 * Fetch the label for a Wikidata entity in abstract mode via the Wikidata API.
	 *
	 * @param string $entityId The Wikidata QID (e.g. Q715040)
	 * @param string $currentPageContentLanguageCode The language code to fetch the label in
	 * @return ?string The label, or null if not found
	 */
	private function fetchAbstractModeLabel( string $entityId, string $currentPageContentLanguageCode ): ?string {
		if ( !$this->mode->isAbstract() ) {
			return null;
		}

		return $this->entityLookup->resolveAbstractLabel( $entityId, $currentPageContentLanguageCode );
	}

	/**
	 * Fetch the label for a ZObject in repo mode via the ZObjectStore.
	 *
	 * @param Title $title The title of the target page
	 * @param Language $language The language to fetch the label in
	 * @return ?string The label, or null if not found
	 */
	private function fetchRepoModeLabel( Title $title, Language $language ): ?string {
		if ( !$this->mode->isRepo() ) {
			// (T423515) Don't do this on a non-repo, as it will explode the DB
			return null;
		}

		return ZObjectUtils::resolveZObjectLabel( $this->zObjectStore, $title, $language );
	}

	/**
	 * @see https://www.mediawiki.org/wiki/Manual:Hooks/SkinPageReadyConfig
	 *
	 * @param ResourceLoaderContext $context
	 * @param array &$config
	 * @return void
	 */
	public function onSkinPageReadyConfig( ResourceLoaderContext $context, array &$config ): void {
		// Register our custom search module for Vector 2022 typeahead search.
		// We only register search if WikiLambda is in repo or abstract mode.
		// This replaces the deprecated mw.config.get( 'wgVectorSearchClient' ) approach (T395641).
		// The client decides which underlying search implementation to use based on configuration.
		if ( $this->mode->isRepoOrAbstract() ) {
			$config['searchModule'] = 'ext.wikilambda.search';
		}
	}
}
