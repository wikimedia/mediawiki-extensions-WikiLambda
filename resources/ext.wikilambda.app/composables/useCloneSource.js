/*!
 * Clone source composable for Vue 3 Composition API.
 * Gives the Abstract Article that a new article is a copy of (T442013),
 * for the notices on the create page and in the editor.
 *
 * @module ext.wikilambda.app.composables.useCloneSource
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const { computed } = require( 'vue' );
const useMainStore = require( '../store/index.js' );
const { buildAbstractWikiTitle } = require( '../utils/urlUtils.js' );

/**
 * Composable for the Abstract Article that a new article is a copy of.
 *
 * @return {Object} Composable API with cloneSource, cloneSourceTitle and cloneSourceLabel
 */
module.exports = function useCloneSource() {
	const store = useMainStore();

	/**
	 * Returns the Wikidata Item Id of the topic of the article that the new
	 * article is a copy of, or undefined if it is not a copy.
	 *
	 * @return {string|undefined}
	 */
	const cloneSource = computed( () => store.getAbstractCloneSource );

	/**
	 * Returns the page title of the article that the new article is a copy of.
	 *
	 * @return {string}
	 */
	const cloneSourceTitle = computed( () => buildAbstractWikiTitle(
		store.getAbstractWikipediaNamespace,
		cloneSource.value
	) );

	/**
	 * Returns the label of the topic of the article that the new article
	 * is a copy of, or its Qid if there is no label.
	 *
	 * @return {string}
	 */
	const cloneSourceLabel = computed( () => {
		const labelData = store.getItemLabelData( cloneSource.value );
		return labelData ? labelData.label : '';
	} );

	return {
		cloneSource,
		cloneSourceLabel,
		cloneSourceTitle
	};
};
