<!--
	WikiLambda Vue root component to render the Abstract View

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<div class="ext-wikilambda-app-abstract-view">
		<!-- No selected title -->
		<div v-if="!qid" class="ext-wikilambda-app-row">
			<div class="ext-wikilambda-app-col ext-wikilambda-app-col-24">
				<wl-abstract-title :edit="edit"></wl-abstract-title>
			</div>
		</div>
		<!-- Selected title: the columns stack below desktop width, so show tabs there -->
		<wl-abstract-layout-tabs v-else-if="isStacked" :edit="edit"></wl-abstract-layout-tabs>
		<wl-abstract-layout-columns v-else :edit="edit"></wl-abstract-layout-columns>
	</div>
</template>

<script>
const { computed, defineComponent, onMounted, onUnmounted, watch } = require( 'vue' );

const useEventLog = require( '../composables/useEventLog.js' );
const useMainStore = require( '../store/index.js' );
const usePageTitle = require( '../composables/usePageTitle.js' );
const useStackedColumns = require( '../composables/useStackedColumns.js' );

// Abstract components
const AbstractLayoutColumns = require( '../components/abstract/AbstractLayoutColumns.vue' );
const AbstractLayoutTabs = require( '../components/abstract/AbstractLayoutTabs.vue' );
const AbstractTitle = require( '../components/abstract/AbstractTitle.vue' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-view',
	components: {
		'wl-abstract-layout-columns': AbstractLayoutColumns,
		'wl-abstract-layout-tabs': AbstractLayoutTabs,
		'wl-abstract-title': AbstractTitle
	},
	emits: [ 'mounted' ],
	setup( _props, { emit } ) {
		const store = useMainStore();
		const { submitInteraction } = useEventLog();
		const { updateAbstractPageTitle } = usePageTitle();
		const { isStacked } = useStackedColumns();

		/**
		 * Returns whether we are in an edit page according to the URL
		 *
		 * @return {boolean}
		 */
		const edit = computed( () => !store.getViewMode );

		/**
		 * Returns the Abstract Wiki Page Id saved in the store, which
		 * identifies the existing Abstract Wiki Page to view or edit,
		 * or the Wikidata Item Id for which to create a new AW page.
		 *
		 * @return {string}
		 */
		const qid = computed( () => store.getAbstractWikiId );

		/**
		 * Returns the LabelData for the selected Wikidata item, or undefined when
		 * no item is selected. When item data has not yet been fetched, LabelData
		 * uses the QID itself as the label (isUntitled = true).
		 *
		 * @return {LabelData|undefined}
		 */
		const qidLabelData = computed( () => store.getItemLabelData( qid.value ) );

		/**
		 * Update the page heading whenever the QID or its label changes.
		 * Uses the resolved Wikidata label, or the QID as a placeholder until
		 * the async fetch completes.
		 *
		 * @param {LabelData|undefined} labelData
		 */
		watch( qidLabelData, ( labelData ) => {
			if ( labelData && store.isAbstractCreatePage() ) {
				updateAbstractPageTitle( qid.value, labelData.label );
			}
		} );

		/**
		 * Clear the fragment selection when the user presses Escape. The
		 * listener is on the document, because the selection can be set from
		 * either column and the focus can be anywhere.
		 *
		 * @param {KeyboardEvent} event
		 */
		function onKeyDown( event ) {
			if ( event.key === 'Escape' && store.getSelectedFragment ) {
				store.setSelectedFragment( undefined );
			}
		}

		/**
		 * Dispatch the event (via Test Kitchen) that records the load of this
		 * view. The event tells us that the user views an abstract page, starts
		 * to create one, or starts to edit an existing one.
		 *
		 * A create page gets the topic either from the URL or from the selector
		 * in AbstractTitle. The sub-type separates these two entry routes, so
		 * that a count of create events stays correct for both. With no topic,
		 * the event carries no object id, and AbstractTitle records the topic
		 * selection later.
		 */
		function dispatchLoadEvent() {
			let action = 'view';
			let subtype;
			if ( edit.value ) {
				if ( store.isAbstractCreatePage() ) {
					action = 'create';
					subtype = qid.value ? 'entry_with_topic' : 'entry_no_topic';
				} else {
					action = 'edit';
				}
			}
			submitInteraction( action, store.getInteractionData, subtype );
		}

		/**
		 * Lifecycle hook to emit the mounted event.
		 */
		onMounted( () => {
			document.addEventListener( 'keydown', onKeyDown );
			dispatchLoadEvent();
			emit( 'mounted' );
		} );

		onUnmounted( () => {
			document.removeEventListener( 'keydown', onKeyDown );
		} );

		return {
			edit,
			isStacked,
			qid
		};
	}
} );
</script>
