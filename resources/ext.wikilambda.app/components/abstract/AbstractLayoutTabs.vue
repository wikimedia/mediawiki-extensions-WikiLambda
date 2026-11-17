<!--
	WikiLambda Vue component for the layout of an abstract article on narrow
	screens: the fragments and the generated text in two tabs.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<div ref="rootRef" class="ext-wikilambda-app-abstract-layout-tabs">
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
				></wl-abstract-content>
			</cdx-tab>
			<cdx-tab
				:name="tabs.PREVIEW"
				:label="i18n( 'wikilambda-abstract-preview-in-language' ).text()"
			>
				<wl-abstract-preview
					class="ext-wikilambda-app-abstract-layout-tabs__panel"
					hide-title
				></wl-abstract-preview>
			</cdx-tab>
		</cdx-tabs>
	</div>
</template>

<script>
const { defineComponent, inject, nextTick, ref } = require( 'vue' );

// Abstract components
const AbstractContent = require( './AbstractContent.vue' );
const AbstractPreview = require( './AbstractPreview.vue' );
// Codex components
const { CdxTab, CdxTabs } = require( '../../../codex.js' );

const TABS = {
	CONTENT: 'content',
	PREVIEW: 'preview'
};

module.exports = exports = defineComponent( {
	name: 'wl-abstract-layout-tabs',
	components: {
		'wl-abstract-content': AbstractContent,
		'wl-abstract-preview': AbstractPreview,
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

		const activeTab = ref( props.edit ? TABS.CONTENT : TABS.PREVIEW );

		// The tabs stay at the top of the screen and the page scrolls, so
		// each tab keeps its own scroll position
		const rootRef = ref( null );
		const scrollPositions = {};

		/**
		 * Show a tab at its last scroll position. A tab that was not open
		 * before starts at the top of the tabs.
		 *
		 * @param {string} tab
		 */
		function selectTab( tab ) {
			if ( tab === activeTab.value ) {
				return;
			}
			scrollPositions[ activeTab.value ] = window.scrollY;
			activeTab.value = tab;
			nextTick( () => {
				const tabsTop = rootRef.value.getBoundingClientRect().top + window.scrollY;
				const top = tab in scrollPositions ?
					scrollPositions[ tab ] :
					Math.min( window.scrollY, tabsTop );
				window.scrollTo( 0, top );
			} );
		}

		return {
			activeTab,
			i18n,
			rootRef,
			selectTab,
			tabs: TABS
		};
	}
} );
</script>

<style lang="less">
@import '../../ext.wikilambda.app.variables.less';

.ext-wikilambda-app-abstract-layout-tabs {
	// The tab bar stays at the top of the screen, from edge to edge
	.ext-wikilambda-app-abstract-layout-tabs__tabs.cdx-tabs > .cdx-tabs__header {
		position: sticky;
		top: 0;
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

	// The tab panel is the box, so the widget in it has no border of its own
	.ext-wikilambda-app-abstract-layout-tabs__panel {
		border: 0;
		border-radius: 0;
		padding: @spacing-75 0 0;

		// A control that gets the focus must not stay under the tab bar
		a,
		button,
		input,
		select,
		textarea,
		[ tabindex ] {
			scroll-margin-top: ( @min-size-interactive-touch + @spacing-50 );
		}
	}
}
</style>
