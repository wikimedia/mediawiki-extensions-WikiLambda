/*!
 * Reorder mode of an Abstract Content section.
 *
 * Below desktop width, a drag handle on each fragment takes room, and a drag
 * on a touch screen can start a text selection. So there, the fragments have
 * no drag handle, and the user moves them in a reorder mode, as compact cards.
 * The store keeps the old order until the user finishes, so a cancel only
 * leaves the mode. Only one section at a time is in reorder mode.
 *
 * @module ext.wikilambda.app.composables.useReorderMode
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const { computed, onUnmounted, ref } = require( 'vue' );

const useMainStore = require( '../store/index.js' );

/**
 * Composable that holds the reorder mode of one section.
 *
 * @param {Object} options
 * @param {Function} options.getSection - () => Object, the section
 * @param {Function} options.isAvailable - () => boolean, whether the section
 *  can go into reorder mode at all, for example in edit mode on a narrow screen
 * @param {Function} options.moveTo - ( keyPath, index ) => undefined, moves
 *  a fragment in the store to an index
 * @return {{
 *   canReorder: Object,
 *   canStartReorder: Object,
 *   cardOrder: Object,
 *   isReordering: Object,
 *   startReorder: function(): undefined,
 *   cancelReorder: function(): undefined,
 *   finishReorder: function(): undefined
 * }}
 */
module.exports = function useReorderMode( options ) {
	const { getSection, isAvailable, moveTo } = options;
	const store = useMainStore();

	// The fragments start after the benjamin item, and one fragment has no
	// order to change
	const canReorder = computed( () => isAvailable() && getSection().fragments.length > 2 );
	const isReordering = computed( () => store.getReorderingSection === getSection().fragmentsPath );
	const canStartReorder = computed( () => canReorder.value && !store.getReorderingSection );
	// Indexes of the fragments in the store, in the order of the cards. The
	// store keeps the benjamin item at index 0, so the fragments start at 1.
	const cardOrder = ref( [] );

	/**
	 * Show the fragments as cards, in their current order.
	 *
	 * @return {undefined}
	 */
	function startReorder() {
		cardOrder.value = getSection().fragments.map( ( _fragment, index ) => index ).slice( 1 );
		store.setReorderingSection( getSection().fragmentsPath );
	}

	/**
	 * Leave the reorder mode, and keep the old order.
	 *
	 * @return {undefined}
	 */
	function cancelReorder() {
		store.setReorderingSection( undefined );
		cardOrder.value = [];
	}

	/**
	 * Move the fragments in the store to the order of the cards, and leave
	 * the reorder mode. Each move takes the hash, the field errors and the
	 * selection of the fragment with it.
	 *
	 * @return {undefined}
	 */
	function finishReorder() {
		const { fragmentsPath } = getSection();
		// Order of the fragments in the store, after each move
		const storeOrder = cardOrder.value.slice().sort( ( a, b ) => a - b );
		cardOrder.value.forEach( ( fragmentIndex, cardIndex ) => {
			const storeIndex = storeOrder.indexOf( fragmentIndex );
			if ( storeIndex !== cardIndex ) {
				// The paths of the store count the benjamin item, so add 1
				moveTo( `${ fragmentsPath }.${ storeIndex + 1 }`, cardIndex + 1 );
				storeOrder.splice( storeIndex, 1 );
				storeOrder.splice( cardIndex, 0, fragmentIndex );
			}
		} );
		cancelReorder();
	}

	// A section that goes away must not keep the other sections and the
	// publish button blocked
	onUnmounted( () => {
		if ( isReordering.value ) {
			store.setReorderingSection( undefined );
		}
	} );

	return {
		canReorder,
		canStartReorder,
		cardOrder,
		isReordering,
		startReorder,
		cancelReorder,
		finishReorder
	};
};
