<template>
	<div class="ext-wikilambda-opted-in-articles-control-row">
		<cdx-field
			:is-fieldset="false"
			class="ext-wikilambda-opted-in-articles-control-row__item"
			:status="topicTouched && !qid ? 'error' : 'default'"
			:messages="{ error: $i18n(
				'communityconfiguration-abstractwikioptedinarticles-optedinarticles-qid-error-empty'
			).text() }"
		>
			<div class="ext-wikilambda-opted-in-articles-control-row__control">
				<cdx-lookup
					:selected="qid || null"
					:input-value="inputValue"
					:disabled="offline"
					:placeholder="$i18n(
						'communityconfiguration-abstractwikioptedinarticles-optedinarticles-qid-placeholder'
					).text()"
					:menu-items="menuItems"
					:menu-config="{ visibleItemLimit: 5 }"
					@update:input-value="onItemInput"
					@update:selected="onItemSelected"
					@blur="topicTouched = true"
				>
					<template #no-results>
						{{ $i18n(
							'communityconfiguration-abstractwikioptedinarticles-optedinarticles-qid-no-results'
						).text() }}
					</template>
				</cdx-lookup>
				<wl-opted-in-articles-control-link
					v-if="abstractUrl"
					:href="topicUrl"
					:label="$i18n(
						'communityconfiguration-abstractwikioptedinarticles-optedinarticles-qid-link-label'
					).text()"
				></wl-opted-in-articles-control-link>
			</div>
			<template #label>
				{{ $i18n( 'communityconfiguration-abstractwikioptedinarticles-optedinarticles-qid-label' ).text() }}
			</template>
			<template #help-text>
				{{ $i18n(
					'communityconfiguration-abstractwikioptedinarticles-optedinarticles-qid-help-text'
				).text() }}
			</template>
		</cdx-field>

		<cdx-field
			:is-fieldset="false"
			class="ext-wikilambda-opted-in-articles-control-row__titles"
			:status="titlesTouched && !titles.length ? 'error' : 'default'"
			:messages="{ error: $i18n(
				'communityconfiguration-abstractwikioptedinarticles-optedinarticles-title-error-empty'
			).text() }"
		>
			<!-- The buttons sit beside the input, so they line up with the inputs. -->
			<div class="ext-wikilambda-opted-in-articles-control-row__control">
				<cdx-chip-input
					:input-chips="titleChips"
					:disabled="offline"
					:separate-input="true"
					:chip-validator="isNewTitle"
					:placeholder="$i18n(
						'communityconfiguration-abstractwikioptedinarticles-optedinarticles-title-placeholder'
					).text()"
					@update:input-chips="onTitlesUpdated"
					@focusout="titlesTouched = true"
				></cdx-chip-input>
				<wl-opted-in-articles-control-link
					:href="pageUrl"
					:label="$i18n(
						'communityconfiguration-abstractwikioptedinarticles-optedinarticles-title-link-label'
					).text()"
				></wl-opted-in-articles-control-link>
				<cdx-button
					ref="removeButton"
					class="ext-wikilambda-opted-in-articles-control-row__remove"
					type="button"
					action="destructive"
					:disabled="offline"
					:aria-label="$i18n(
						'communityconfiguration-editor-array-remove-element-label-screen-reader'
					).text()"
					weight="quiet"
					@click="$emit( 'remove', removeButton )"
				>
					<cdx-icon :icon="iconTrash"></cdx-icon>
				</cdx-button>
			</div>
			<template #label>
				{{ $i18n(
					'communityconfiguration-abstractwikioptedinarticles-optedinarticles-title-label'
				).text() }}
			</template>
			<template #help-text>
				{{ $i18n(
					'communityconfiguration-abstractwikioptedinarticles-optedinarticles-title-help-text'
				).text() }}
			</template>
		</cdx-field>
	</div>
</template>

<script>
/**
 * WikiLambda form row for one article opted in to Abstract Wikipedia content: the Wikidata item
 * of its topic, and the local titles that show it.
 *
 * The row keeps the state that only the form needs, such as the text in the lookup and whether
 * the sysop has been to a field. The list, and what it stores, belong to OptedInArticlesControl.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
const { ref, computed, watch } = require( 'vue' );
const { CdxButton, CdxChipInput, CdxField, CdxIcon, CdxLookup } = require( './codex.js' );
const { cdxIconTrash } = require( './icons.json' );
const { abstractUrl, topics } = require( './itemLookupConfig.json' );
const OptedInArticlesControlLink = require( './OptedInArticlesControlLink.vue' );

/**
 * The text that names an item, in the lookup and in its menu. The QID stays in it, because
 * different items can have the same name.
 *
 * @param {string} label
 * @param {string} qid
 * @return {string}
 */
function itemText( label, qid ) {
	return `${ label } (${ qid })`;
}

/**
 * Only pages in the main namespace show Abstract Wikipedia content, and the integration finds them
 * by their normal form of the title.
 *
 * @param {string} value
 * @return {string|null} The normal form of the title, or null if it cannot be an article
 */
function articleTitle( value ) {
	const title = mw.Title.newFromText( String( value ) );
	return title && title.getNamespaceId() === 0 ? title.getPrefixedText() : null;
}

// @vue/component
module.exports = exports = {
	name: 'wl-opted-in-articles-control-row',
	components: {
		CdxButton,
		CdxChipInput,
		CdxField,
		CdxIcon,
		CdxLookup,
		'wl-opted-in-articles-control-link': OptedInArticlesControlLink
	},
	props: {
		qid: {
			type: String,
			required: true
		},
		titles: {
			type: Array,
			required: true
		},
		/**
		 * The names of the allowed topics and of the stored items, by QID
		 */
		labels: {
			type: Object,
			required: true
		},
		/**
		 * The topics that other rows have
		 */
		takenQids: {
			type: Array,
			required: true
		},
		/**
		 * The titles that every row has, this one included
		 */
		takenTitles: {
			type: Array,
			required: true
		},
		/**
		 * The offline client mode cannot reach Wikidata, so there is nothing to search with.
		 */
		offline: {
			type: Boolean,
			required: true
		}
	},
	emits: [ 'update:qid', 'update:titles', 'remove' ],
	setup( props, { emit } ) {
		/**
		 * @param {string} qid
		 * @return {string} The name and QID of the item, or the bare QID if it has no label
		 */
		function itemLabel( qid ) {
			return props.labels[ qid ] ? itemText( props.labels[ qid ], qid ) : qid;
		}

		const inputValue = ref( itemLabel( props.qid ) );
		const menuItems = ref( [] );
		// Set once the sysop leaves a field or changes it, so a new row is not wrong at once. The data
		// schema needs a topic and a title too, but tells only on save, in terms of the stored value.
		const topicTouched = ref( false );
		const titlesTouched = ref( false );
		const removeButton = ref( null );

		// The names come from Wikidata after the form opens.
		watch( () => props.labels, () => {
			if ( props.labels[ props.qid ] ) {
				inputValue.value = itemLabel( props.qid );
			}
		} );

		/**
		 * On selection CdxLookup puts the label of the item in the input, so the label holds the
		 * QID too, which also lets the sysop find a topic by its QID.
		 *
		 * @param {string} value The text in the lookup
		 * @return {Object[]} The allowed topics that match, less those that other rows have
		 */
		function topicMenu( value ) {
			const term = value.toLowerCase();
			return topics
				.filter( ( qid ) => !props.takenQids.includes( qid ) )
				.map( ( qid ) => ( { value: qid, label: itemLabel( qid ) } ) )
				.filter( ( item ) => item.label.toLowerCase().includes( term ) );
		}

		return {
			abstractUrl,
			iconTrash: cdxIconTrash,
			inputValue,
			menuItems,
			topicTouched,
			titlesTouched,
			removeButton,
			titleChips: computed( () => props.titles.map( ( title ) => ( { value: title, label: title } ) ) ),
			topicUrl: computed( () => (
				props.qid ? abstractUrl.replace( '$1', encodeURIComponent( props.qid ) ) : null
			) ),
			pageUrl: computed( () => ( props.titles.length ? mw.util.getUrl( props.titles[ 0 ] ) : null ) ),
			onItemInput( value ) {
				inputValue.value = value;
				menuItems.value = value && !props.offline ? topicMenu( value ) : [];
			},
			onItemSelected( value ) {
				// CdxLookup clears the selection when the text no longer matches an item. Keep the
				// stored QID until another item is chosen, so that typing does not silently empty
				// a row that was already set.
				if ( !value ) {
					return;
				}
				const chosen = menuItems.value.find( ( item ) => item.value === value );
				inputValue.value = chosen ? chosen.label : value;
				emit( 'update:qid', value );
			},
			/**
			 * @param {string} value The text of a new title
			 * @return {boolean} Whether it can be an article that no row has yet
			 */
			isNewTitle( value ) {
				// CdxChipInput also asks on blur with no text, and then adds no chip.
				if ( String( value ).trim() === '' ) {
					return true;
				}
				const text = articleTitle( value );
				return !!text && !props.takenTitles.includes( text );
			},
			onTitlesUpdated( chips ) {
				// A stored title that is not valid stays as it is, for the sysop to fix.
				titlesTouched.value = true;
				emit( 'update:titles', chips.map( ( chip ) => articleTitle( chip.value ) || String( chip.value ) ) );
			}
		};
	}
};
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-wikilambda-opted-in-articles-control-row {
	display: flex;
	flex-wrap: wrap;
	gap: @spacing-50;
	align-items: flex-start;
	margin-bottom: @spacing-100;
	padding-bottom: @spacing-75;
	border-bottom: @border-subtle;

	// Codex puts a top margin on each field after the first, which is wrong side by side.
	> .cdx-field {
		margin-top: 0;
	}

	// The columns share the row but keep room for their inputs and buttons, and wrap when narrow.
	&__item,
	&__titles {
		flex: 1 1 0;
	}

	&__control {
		display: flex;
		gap: @spacing-50;
		align-items: flex-start;

		// Codex clips these inputs, so without a minimum they shrink under their own content.
		.cdx-lookup,
		.cdx-chip-input {
			flex: 1;
			min-width: @min-width-medium;
		}
	}
}
</style>
