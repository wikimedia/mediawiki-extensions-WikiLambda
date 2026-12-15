<template>
	<cdx-field
		:id="controlWrapper.id"
		:status="statusMessages.error ? 'error' : 'default'"
		:messages="statusMessages"
		:is-fieldset="true"
	>
		<template v-if="hasLabel" #label>
			{{ controlWrapper.label.text() }}
		</template>
		<template v-if="hasDescription" #description>
			<span v-i18n-html="controlWrapper.description"></span>
		</template>

		<wl-opted-in-articles-control-row
			v-for="row in rows"
			:key="row.key"
			:qid="row.qid"
			:titles="row.titles"
			:labels="labels"
			:taken-qids="otherQids( row )"
			:taken-titles="takenTitles"
			:offline="offline"
			@update:qid="( qid ) => onQidChanged( row, qid )"
			@update:titles="( titles ) => onTitlesChanged( row, titles )"
			@remove="( removeButton ) => onRemoveRow( row, removeButton )"
		></wl-opted-in-articles-control-row>

		<!-- The form around the control must not submit on a click. -->
		<cdx-button
			type="button"
			:disabled="offline"
			@click="onAddRow"
		>
			<cdx-icon :icon="iconAdd"></cdx-icon>
			{{ $i18n(
				'communityconfiguration-abstractwikioptedinarticles-optedinarticles-add-element-button-label'
			).text() }}
		</cdx-button>

		<wl-opted-in-articles-control-reason-popover
			:open="removalOpen"
			:anchor="removalAnchor"
			:topic-name="removalTopicName"
			@update:open="( open ) => ( removalOpen = open )"
			@remove="onConfirmRemoval"
		></wl-opted-in-articles-control-reason-popover>
	</cdx-field>
</template>

<script>
/**
 * WikiLambda form control for the list of articles opted in to Abstract Wikipedia content.
 *
 * Each entry of the list pairs a Wikidata item with the local titles that show its Abstract
 * Wikipedia content. The data schema alone gives a generic array of objects, so a sysop types a
 * Qid with no way to tell whether it is the right topic. This control offers the topics that
 * Abstract Wikipedia generates articles for, by name, and shows the name of an item that the list
 * already holds. Each topic and each title can belong to one row only.
 *
 * This control takes the whole list, not one field of it, because the first iteration of the UI
 * schema in CommunityConfiguration places top-level properties only. The Qid sits at
 * `#/properties/OptedInArticles/items/properties/qid`, which a layout cannot yet name. Once the UI
 * schema reaches into a nested property, this can become a plain item lookup for the Qid field and
 * leave the shape of the list to the generic array control.
 *
 * The stored value keeps its shape exactly: a list of `{ title: [ ... ], qid: 'Q...' }`. The
 * pattern on the Qid and the one-title minimum stay in the data schema and still decide what is
 * valid, so this control only makes invalid input harder to produce.
 *
 * Removing a stored article asks why, in a popover. The form saves the list with an edit summary
 * only, so the reasons go ahead of the save to the abstractwiki_removal_reasons API, and the save
 * adds them to the log entry of the removal. The form stays open after a save, so the control
 * listens for the save to know which articles are stored.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
const { ref, unref, computed, onMounted, onBeforeUnmount } = require( 'vue' );
const { CdxButton, CdxField, CdxIcon } = require( './codex.js' );
const { cdxIconAdd } = require( './icons.json' );
const { topics } = require( './itemLookupConfig.json' );
const {
	rendererProps,
	useCodexControl,
	useJsonFormControl
} = require( 'ext.communityConfiguration.Editor.controls' );
// Required as a whole, not destructured, so that a test can replace the calls.
const itemLookupApi = require( './itemLookupApi.js' );
const OptedInArticlesControlReasonPopover = require( './OptedInArticlesControlReasonPopover.vue' );
const OptedInArticlesControlRow = require( './OptedInArticlesControlRow.vue' );

// Fired by CommunityConfiguration after the form saved.
const SAVE_HOOK = 'communityConfiguration.save.complete';

/**
 * @param {Object|null} message An mw.Message, or null when the key has no message
 * @return {boolean}
 */
function messageExists( message ) {
	return !!message && message.exists();
}

/**
 * A key of its own keeps Vue from reusing a row for another article when one is removed.
 *
 * @param {Object} entry One stored `{ title, qid }` entry
 * @param {number} index
 * @return {Object} The row
 */
function toRow( entry, index ) {
	const titles = Array.isArray( entry.title ) ? entry.title : [];
	return {
		key: `row-${ index }-${ entry.qid || 'new' }`,
		qid: entry.qid || '',
		titles: titles.slice(),
		// The titles as the page stores them, which a save logs when it removes the article.
		savedTitles: titles.slice()
	};
}

// @vue/component
module.exports = exports = {
	name: 'wl-opted-in-articles-control',
	components: {
		CdxButton,
		CdxField,
		CdxIcon,
		'wl-opted-in-articles-control-reason-popover': OptedInArticlesControlReasonPopover,
		'wl-opted-in-articles-control-row': OptedInArticlesControlRow
	},
	props: Object.assign( {}, rendererProps() ),
	setup( props ) {
		const {
			control,
			controlWrapper,
			onChange
		} = useCodexControl( useJsonFormControl( props ) );

		const offline = mw.config.get( 'wgWikiLambdaClientModeOffline' ) === true;
		const language = mw.config.get( 'wgUserLanguage' );

		const stored = unref( control.modelValue ) || [];
		const rows = ref( stored.map( toRow ) );
		let nextKey = rows.value.length;
		// The labels of the allowed topics and of the stored items, by QID.
		const labels = ref( {} );

		// The removal of a stored article asks why, in a popover.
		const removalOpen = ref( false );
		const removalRow = ref( null );
		const removalAnchor = ref( null );

		/**
		 * Write the rows back as the stored value. The row state that only the form needs stays
		 * out of it, so the shape of the configuration does not change.
		 */
		function save() {
			onChange( rows.value.map( ( row ) => ( {
				title: row.titles.slice(),
				qid: row.qid
			} ) ) );
		}

		/**
		 * @param {Object} row
		 */
		function removeRow( row ) {
			rows.value.splice( rows.value.indexOf( row ), 1 );
			save();
		}

		function markRowsSaved() {
			for ( const row of rows.value ) {
				row.savedTitles = row.titles.slice();
			}
		}

		onMounted( () => mw.hook( SAVE_HOOK ).add( markRowsSaved ) );
		onBeforeUnmount( () => mw.hook( SAVE_HOOK ).remove( markRowsSaved ) );

		/**
		 * Get the names of the allowed topics and of the items the list already holds. One
		 * request does both.
		 */
		onMounted( () => {
			const ids = [ ...new Set( topics.concat( rows.value.map( ( row ) => row.qid ) ) ) ]
				.filter( Boolean );
			if ( offline || ids.length === 0 ) {
				return;
			}
			itemLookupApi.fetchItemLabels( { ids, language } ).then( ( fetched ) => {
				labels.value = fetched;
			// An item that Wikidata does not know, or no connection, keeps its bare QID.
			}, () => {} );
		} );

		return {
			controlWrapper,
			statusMessages: computed( () => unref( controlWrapper.statusMessages ) || {} ),
			hasLabel: messageExists( controlWrapper.label ),
			hasDescription: messageExists( controlWrapper.description ),
			iconAdd: cdxIconAdd,
			offline,
			rows,
			labels,
			// Each title can belong to one row only.
			takenTitles: computed( () => rows.value.flatMap( ( row ) => row.titles ) ),
			removalOpen,
			removalAnchor,
			// The topic is named as Wikidata names it, or by its QID if it has no name there.
			removalTopicName: computed( () => (
				removalRow.value ? labels.value[ removalRow.value.qid ] || removalRow.value.qid : ''
			) ),
			/**
			 * Each topic can belong to one row only.
			 *
			 * @param {Object} row
			 * @return {string[]} The topics of the other rows
			 */
			otherQids( row ) {
				return rows.value.filter( ( other ) => other !== row ).map( ( other ) => other.qid );
			},
			onQidChanged( row, qid ) {
				row.qid = qid;
				save();
			},
			onTitlesChanged( row, titles ) {
				row.titles = titles;
				save();
			},
			onAddRow() {
				nextKey++;
				rows.value.push( toRow( { title: [], qid: '' }, nextKey ) );
				// Nothing is saved yet: a row with no item and no title would not validate, and
				// the sysop is in the middle of filling it in.
			},
			onRemoveRow( row, removeButton ) {
				// Only the removal of a stored article reaches the log, so only that one asks why.
				if ( !row.savedTitles.length ) {
					removeRow( row );
					return;
				}
				removalRow.value = row;
				removalAnchor.value = removeButton;
				removalOpen.value = true;
			},
			/**
			 * @param {Object} removal
			 * @param {string[]} removal.reasons The reasons that the sysop chose, if any
			 * @param {string} removal.other The text of the other reason
			 */
			onConfirmRemoval( { reasons, other } ) {
				// The popover still takes clicks while it fades out, after its row is gone.
				if ( !removalOpen.value ) {
					return;
				}
				const row = removalRow.value;
				removalOpen.value = false;
				if ( reasons.length ) {
					itemLookupApi.saveRemovalReasons( { titles: row.savedTitles, reasons, other } )
						// The reasons are optional, so losing them does not stop the removal.
						.catch( () => {} );
				}
				removeRow( row );
			}
		};
	}
};
</script>
