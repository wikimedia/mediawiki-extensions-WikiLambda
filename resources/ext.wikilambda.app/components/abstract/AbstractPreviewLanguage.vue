<!--
	WikiLambda Vue component to select the language of the generated text of an
	Abstract Content page.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<wl-z-object-selector
		class="ext-wikilambda-app-abstract-preview-language"
		:selected-zid="previewLanguageZid"
		:exclude-zids="excludedLanguageZids"
		:type="naturalLanguageType"
		@select-item="onPreviewLanguageSelect"
	></wl-z-object-selector>
</template>

<script>
const { computed, defineComponent } = require( 'vue' );

const Constants = require( '../../Constants.js' );
const useEventLog = require( '../../composables/useEventLog.js' );
const useMainStore = require( '../../store/index.js' );

// Base components
const ZObjectSelector = require( '../base/ZObjectSelector.vue' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-preview-language',
	components: {
		'wl-z-object-selector': ZObjectSelector
	},
	setup() {
		const store = useMainStore();
		const { submitInteraction } = useEventLog();

		const previewLanguageZid = computed( () => store.getPreviewLanguageZid );

		// The selected language is not an option
		const excludedLanguageZids = computed( () => [ store.getPreviewLanguageZid ] );

		/**
		 * @param {string} zid
		 */
		function onPreviewLanguageSelect( zid ) {
			store.fetchZids( { zids: [ zid ] } );
			store.setPreviewLanguageZid( zid );
			submitInteraction( 'preview', store.getInteractionData, 'language_selected' );
		}

		return {
			excludedLanguageZids,
			naturalLanguageType: Constants.Z_NATURAL_LANGUAGE,
			onPreviewLanguageSelect,
			previewLanguageZid
		};
	}
} );
</script>
