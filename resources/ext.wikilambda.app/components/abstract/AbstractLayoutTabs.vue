<!--
	WikiLambda Vue component for the layout of an abstract article on narrow
	screens: the fragments and the generated text in two tabs.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<div
		ref="rootRef"
		class="ext-wikilambda-app-abstract-layout-tabs"
		:class="{ 'ext-wikilambda-app-abstract-layout-tabs--reordering': isReordering }"
	>
		<!-- The language applies to the generated text in both tabs -->
		<div ref="toolbarRef" class="ext-wikilambda-app-abstract-layout-tabs__toolbar">
			<wl-abstract-preview-language
				class="ext-wikilambda-app-abstract-layout-tabs__language"
			></wl-abstract-preview-language>
			<wl-abstract-publish v-if="edit"></wl-abstract-publish>
		</div>
		<cdx-tabs
			class="ext-wikilambda-app-abstract-layout-tabs__tabs"
			:active="activeTab"
			@update:active="selectTab"
		>
			<cdx-tab
				:name="tabs.CONTENT"
				:label="i18n( 'wikilambda-abstract-content-object' ).text()"
			>
				<wl-abstract-content
					class="ext-wikilambda-app-abstract-layout-tabs__panel"
					:edit="edit"
					hide-title
					hide-publish
				></wl-abstract-content>
			</cdx-tab>
			<cdx-tab
				:name="tabs.PREVIEW"
				:label="i18n( 'wikilambda-abstract-preview-in-language' ).text()"
			>
				<wl-abstract-preview
					class="ext-wikilambda-app-abstract-layout-tabs__panel"
					hide-title
					hide-language
				></wl-abstract-preview>
			</cdx-tab>
		</cdx-tabs>
	</div>
</template>

<script>
const { computed, defineComponent, inject, nextTick, ref } = require( 'vue' );

const Constants = require( '../../Constants.js' );
const useFragmentLocator = require( '../../composables/useFragmentLocator.js' );
const useMainStore = require( '../../store/index.js' );

// Abstract components
const AbstractContent = require( './AbstractContent.vue' );
const AbstractPreview = require( './AbstractPreview.vue' );
const AbstractPreviewLanguage = require( './AbstractPreviewLanguage.vue' );
const AbstractPublish = require( './AbstractPublish.vue' );
// Codex components
const { CdxTab, CdxTabs } = require( '../../../codex.js' );

// Each tab shows one column
const TABS = Constants.ABSTRACT_COLUMNS;

module.exports = exports = defineComponent( {
	name: 'wl-abstract-layout-tabs',
	components: {
		'wl-abstract-content': AbstractContent,
		'wl-abstract-preview': AbstractPreview,
		'wl-abstract-preview-language': AbstractPreviewLanguage,
		'wl-abstract-publish': AbstractPublish,
		'cdx-tab': CdxTab,
		'cdx-tabs': CdxTabs
	},
	props: {
		edit: {
			type: Boolean,
			required: true
		}
	},
	setup( props ) {
		const i18n = inject( 'i18n' );
		const store = useMainStore();

		const rootRef = ref( null );
		const toolbarRef = ref( null );
		const activeTab = ref( props.edit ? TABS.CONTENT : TABS.PREVIEW );

		// In reorder mode, the heading of the section stays at the top of the
		// screen in place of the toolbar and the tab bar
		const isReordering = computed( () => !!store.getReorderingSection );

		// The tab bar stays at the top of the screen and the page scrolls. So,
		// for each tab, keep where the user left it: the scroll position and
		// the selected fragment.
		const scrollPositions = {};
		const selectedFragmentOnLeave = {};

		/**
		 * Scroll the page to show the element in the middle of the screen. An
		 * element that is too tall shows its top, under the toolbar and the tab
		 * bar. An element with no height shows nothing, so the page stays.
		 *
		 * The generated text of a fragment is an inline element, and a floated
		 * image in it does not give it a height. So measure what the element
		 * holds, not the element.
		 *
		 * @param {HTMLElement} element
		 */
		function showElement( element ) {
			const range = document.createRange();
			range.selectNodeContents( element );
			const rect = range.getBoundingClientRect();
			if ( rect.height === 0 ) {
				return;
			}
			const tabBar = rootRef.value.querySelector( '.cdx-tabs__header' );
			const barsHeight = toolbarRef.value.offsetHeight + ( tabBar ? tabBar.offsetHeight : 0 );
			const space = Math.max( barsHeight, ( window.innerHeight - rect.height ) / 2 );
			window.scrollTo( 0, window.scrollY + rect.top - space );
		}

		const { locateFragment } = useFragmentLocator( showElement );

		/**
		 * Scroll the page to where the user left the tab. A tab that was not
		 * open before starts at the top of the tabs.
		 *
		 * @param {string} tab
		 */
		function restoreScrollPosition( tab ) {
			const tabsTop = rootRef.value.getBoundingClientRect().top + window.scrollY;
			const top = tab in scrollPositions ?
				scrollPositions[ tab ] :
				Math.min( window.scrollY, tabsTop );
			window.scrollTo( 0, top );
		}

		/**
		 * Show a tab where the user left it. When the user selected another
		 * fragment since then, in the other tab, show that fragment instead.
		 *
		 * @param {string} tab
		 */
		function selectTab( tab ) {
			if ( tab === activeTab.value ) {
				return;
			}
			scrollPositions[ activeTab.value ] = window.scrollY;
			selectedFragmentOnLeave[ activeTab.value ] = store.getSelectedFragment;
			activeTab.value = tab;

			// The tab must show before the page can scroll in it
			nextTick( () => {
				restoreScrollPosition( tab );
				const selectedFragment = store.getSelectedFragment;
				if ( selectedFragment && selectedFragment !== selectedFragmentOnLeave[ tab ] ) {
					locateFragment( tab, selectedFragment );
				}
			} );
		}

		return {
			activeTab,
			i18n,
			isReordering,
			rootRef,
			toolbarRef,
			selectTab,
			tabs: TABS
		};
	}
} );
</script>

<style lang="less">
@import '../../ext.wikilambda.app.variables.less';

.ext-wikilambda-app-abstract-layout-tabs {
	// The tab bar stays at the top of the screen, from edge to edge, under
	// the toolbar
	.ext-wikilambda-app-abstract-layout-tabs__tabs.cdx-tabs > .cdx-tabs__header {
		position: sticky;
		top: @wl-abstract-toolbar-height;
		z-index: @z-index-sticky;
		margin: 0;
		background-color: @background-color-base;
	}

	// Touch size: one line of text, as high as a touch target
	.ext-wikilambda-app-abstract-layout-tabs__tabs .cdx-tabs__list__item {
		padding-top: 0;
		padding-bottom: 0;
		line-height: @min-size-interactive-touch;
	}

	// The toolbar also stays at the top of the screen, so that the user can
	// publish from any position. It is above the tab bar, so that the menu
	// of the language selector opens over the tabs.
	.ext-wikilambda-app-abstract-layout-tabs__toolbar {
		position: sticky;
		top: 0;
		z-index: ( @z-index-sticky + 1 );
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: @spacing-50;
		height: @wl-abstract-toolbar-height;
		background-color: @background-color-base;
	}

	// The input has its usual width, but gets narrower on a small screen.
	// Its minimum width would push it over the gap to the button.
	.ext-wikilambda-app-abstract-layout-tabs__language {
		min-width: 0;

		.cdx-text-input {
			width: @size-1600;
			min-width: 0;
			max-width: 100%;
		}
	}

	// The tab panel is the box, so the widget in it has no border of its own
	.ext-wikilambda-app-abstract-layout-tabs__panel {
		border: 0;
		border-radius: 0;
		padding: @spacing-75 0 0;

		// A control that gets the focus must not stay under the toolbar and
		// the tab bar
		a,
		button,
		input,
		select,
		textarea,
		[ tabindex ] {
			scroll-margin-top: ( @wl-abstract-sticky-bars-height + @spacing-50 );
		}
	}

	// In reorder mode, the language, the publish button and the tabs do not
	// apply, so they scroll away with the page. The toolbar keeps its layer,
	// so that the menu of the language selector opens over the heading of
	// the section.
	&--reordering {
		.ext-wikilambda-app-abstract-layout-tabs__toolbar {
			position: relative;
		}

		.ext-wikilambda-app-abstract-layout-tabs__tabs.cdx-tabs > .cdx-tabs__header {
			position: static;
		}

		// The tabs show their scroll buttons when a tab is not fully in the
		// viewport, also when the tab bar scrolls off the screen. The two
		// tabs fit, so they do not need the buttons.
		.cdx-tabs__prev-scroller,
		.cdx-tabs__next-scroller {
			display: none;
		}

		.ext-wikilambda-app-abstract-layout-tabs__panel {
			a,
			button,
			input,
			select,
			textarea,
			[ tabindex ] {
				scroll-margin-top: ( @wl-abstract-reorder-heading-height + @spacing-50 );
			}
		}
	}
}
</style>
