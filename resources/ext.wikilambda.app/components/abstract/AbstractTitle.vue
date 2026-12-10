<!--
	WikiLambda Vue root component to render the Abstract View

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<wl-widget-base class="ext-wikilambda-app-abstract-title" :no-overrides="true">
		<template #header>
			{{ i18n( 'wikilambda-abstract-special-create' ).text() }}
		</template>
		<template #main>
			<!-- (T442013) The new article is a copy of an existing one -->
			<wl-abstract-clone-create-notice></wl-abstract-clone-create-notice>
			<cdx-field>
				<template #label>
					{{ i18n( 'wikilambda-abstract-special-create-item-label' ).text() }}
				</template>
				<div class="ext-wikilambda-app-abstract-title__field">
					<wl-wikidata-entity-selector
						:entity-id="itemId"
						:entity-label="itemLabel"
						:type="itemType"
						@select-wikidata-entity="selectItemId"
					></wl-wikidata-entity-selector>
					<cdx-progress-indicator
						v-if="isLoading"
						class="ext-wikilambda-app-abstract-title__loading">
						{{ i18n( 'wikilambda-loading' ).text() }}
					</cdx-progress-indicator>
				</div>
			</cdx-field>

			<!-- Item selected to an already created page -->
			<cdx-message
				v-if="itemId && !canCreateNewPage && !isLoading"
				class="ext-wikilambda-app-abstract-title__notice"
				type="warning"
			>
				{{ i18n( 'wikilambda-abstract-special-create-existing' ).text() }}
				<p><a :href="itemPageUrl">{{ itemLabel }} {{ i18n( 'parentheses', [ itemId ] ).text() }}</a></p>
			</cdx-message>
			<cdx-button
				class="ext-wikilambda-app-abstract-title__button"
				action="progressive"
				weight="primary"
				:disabled="!canCreateNewPage"
				@click="createAbstractForQid"
			>
				{{ i18n( 'wikilambda-abstract-special-create-createbutton-label' ).text() }}
			</cdx-button>
		</template>
	</wl-widget-base>
</template>

<script>
const { computed, defineComponent, inject, ref, watch } = require( 'vue' );

const Constants = require( '../../Constants.js' );
const useEventLog = require( '../../composables/useEventLog.js' );
const useMainStore = require( '../../store/index.js' );
const { fetchPageInfo } = require( '../../utils/apiUtils.js' );
const { buildAbstractWikiTitle } = require( '../../utils/urlUtils.js' );

// Abstract components
const AbstractCloneCreateNotice = require( './AbstractCloneCreateNotice.vue' );
// Base components
const WidgetBase = require( '../base/WidgetBase.vue' );
// Wikidata components
const WikidataEntitySelector = require( '../types/wikidata/EntitySelector.vue' );
// Codex components
const { CdxButton, CdxField, CdxMessage, CdxProgressIndicator } = require( '../../../codex.js' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-title',
	components: {
		'wl-abstract-clone-create-notice': AbstractCloneCreateNotice,
		'wl-widget-base': WidgetBase,
		'wl-wikidata-entity-selector': WikidataEntitySelector,
		'cdx-button': CdxButton,
		'cdx-field': CdxField,
		'cdx-message': CdxMessage,
		'cdx-progress-indicator': CdxProgressIndicator
	},
	setup() {
		const i18n = inject( 'i18n' );

		// Use main store
		const store = useMainStore();
		const { submitInteraction } = useEventLog();

		const itemType = Constants.Z_WIKIDATA_ITEM;

		const itemId = ref( null );
		const itemPage = ref( null );
		const isLoading = ref( false );

		/**
		 * Returns the Wikidata Item Id of the article that the new article
		 * is a copy of, or undefined if it is not a copy.
		 *
		 * @return {string|undefined}
		 */
		const cloneSource = computed( () => store.getAbstractCloneSource );

		/**
		 * Returns the LabelData object for the selected Item.
		 *
		 * @return {LabelData|undefined}
		 */
		const itemLabelData = computed( () => store.getItemLabelData( itemId.value ) );

		/**
		 * Returns the string label of the selected Wikidata Item or
		 * an empty string if none is selected.
		 *
		 * @return {string}
		 */
		const itemLabel = computed( () => itemLabelData.value ? itemLabelData.value.label : '' );

		/**
		 * Returns the URL of the existing Abstract Wiki page for the
		 * selected Item, or an empty string if there is none.
		 *
		 * @return {string}
		 */
		const itemPageUrl = computed( () => itemPage.value ? new mw.Title( itemPage.value.title ).getUrl() : '' );

		/**
		 * Returns whether we can create a new Abstract Wiki page, so:
		 * * itemId must be selected
		 * * itemId must be a valid Qid
		 * * itemId must be an existing Wikidata Id
		 * * itemId must be missing as Abstract Wiki content
		 *
		 * @return {boolean}
		 */
		const canCreateNewPage = computed( () => Boolean(
			itemId.value && // itemId is set
			!isLoading.value && // we are done fetching
			( !itemPage.value || itemPage.value.missing ) // itemPage is unset or missing
		) );

		/**
		 * Selects the Wikidata Item ID chosen in the lookup field.
		 *
		 * @param {string} id
		 */
		function selectItemId( id ) {
			itemId.value = id;
		}

		/**
		 * Checks whether an Abstract Wiki page exists for this Item ID
		 * and updates itemPage with the fetched page value.
		 *
		 * @param {string} id
		 */
		async function checkAvailability( id ) {
			isLoading.value = true;
			itemPage.value = null;

			// Build title with primary namespace and qid
			const title = buildAbstractWikiTitle( store.getAbstractWikipediaNamespace, id );

			try {
				const pages = await fetchPageInfo( { titles: [ title ] } );
				for ( const page of pages ) {
					if ( !page.missing ) {
						itemPage.value = page;
						return;
					}
				}
			} finally {
				isLoading.value = false;
			}
		}

		/**
		 * Sets the given Wikidata Item ID as the topic of the new page,
		 * which opens the editor.
		 *
		 * @param {string} qid
		 */
		function setTopic( qid ) {
			store.setAbstractWikiId( qid );

			// Record the topic selection, the first step of the creation journey
			// that identifies the page. Set the Id first, so that the event
			// carries the selected topic Qid.
			submitInteraction( 'create', store.getInteractionData, 'topic_selected' );
		}

		/**
		 * Proceeds to create an Abstract Wiki page for the selected
		 * Wikidata Item ID, by setting the Id in the store. (T442013) If the
		 * new page is a copy of another article, first change the topic in
		 * the fragments, so that the editor opens with the changed fragments.
		 */
		function createAbstractForQid() {
			if ( !canCreateNewPage.value ) {
				return;
			}
			const qid = itemId.value;
			if ( cloneSource.value ) {
				store.setAbstractCloneTopic( qid ).then( () => setTopic( qid ) );
				return;
			}
			setTopic( qid );
		}

		// Watch itemId changes, and fetch the data from AW and WD
		watch( itemId, ( id ) => {
			if ( !id ) {
				itemPage.value = null;
				return;
			}

			checkAvailability( id );
			store.fetchItems( { ids: [ id ] } );
		} );

		return {
			canCreateNewPage,
			isLoading,
			itemId,
			itemType,
			itemPageUrl,
			itemLabel,
			selectItemId,
			createAbstractForQid,
			i18n
		};
	}
} );
</script>

<style lang="less">
@import '../../ext.wikilambda.app.variables.less';

.ext-wikilambda-app-abstract-title {
	.ext-wikilambda-app-abstract-title__field {
		position: relative;
		max-width: @size-4000;
		margin-bottom: @spacing-150;
	}

	.ext-wikilambda-app-abstract-title__notice {
		margin-bottom: @spacing-100;
	}

	.ext-wikilambda-app-abstract-title__loading {
		position: absolute;
		right: @spacing-50;
		bottom: @spacing-25;

		.cdx-progress-indicator__indicator {
			width: @size-icon-small;
			height: @size-icon-small;
			min-width: @size-icon-small;
			min-height: @size-icon-small;
		}
	}
}
</style>
