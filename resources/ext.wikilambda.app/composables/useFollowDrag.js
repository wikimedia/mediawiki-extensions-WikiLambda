/*!
 * Drag of the reorder cards, as in the lists of a phone: the dragged card
 * follows the pointer inside the list, and the other cards make room for it.
 *
 * usePointerDrag follows the pointer. This composable finds the place that
 * the dragged card takes, and gives the distance that each card moves.
 *
 * @module ext.wikilambda.app.composables.useFollowDrag
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const { ref } = require( 'vue' );

const usePointerDrag = require( './usePointerDrag.js' );
const {
	clampFollowOffset,
	getFollowTarget,
	getRoomShift,
	getTargetIndex
} = require( '../utils/dragUtils.js' );

/**
 * Composable that drives the drag of one card, which follows the pointer.
 *
 * @param {Object} options
 * @param {Function} options.getListRect - () => Object|null, rectangle of the list
 * @param {Function} options.getCardRects - () => Array<Object>, rectangles of the cards
 * @param {Function} options.onDrop - ( from, to ) => undefined, positions from 1
 * @return {{
 *   isDragging: Object,
 *   draggedIndex: Object,
 *   getFollowShift: function(number): number,
 *   startDrag: function(PointerEvent, number, Object=): undefined,
 *   cancelDrag: function(): undefined
 * }}
 */
module.exports = function useFollowDrag( options ) {
	// Distance that the dragged card moved down
	const followOffset = ref( 0 );

	const drag = usePointerDrag( {
		getListRect: options.getListRect,
		getFragmentRects: options.getCardRects,
		onDrop: options.onDrop,
		locate: ( { pointer, listRect, layout, grabTop } ) => {
			const dragged = drag.draggedIndex.value;
			if ( !layout[ dragged - 1 ] ) {
				return null;
			}
			followOffset.value = clampFollowOffset( layout, dragged, pointer.y - listRect.top - grabTop );
			const target = getFollowTarget( layout, dragged, followOffset.value );
			// The insertion point is the position that the card goes before
			return target > dragged ? target + 1 : target;
		}
	} );
	const { draggedIndex, insertionPoint, isDragging, getLayout } = drag;

	/**
	 * Returns the distance that a card moves down: the dragged card with the
	 * pointer, and the others to make room for it.
	 *
	 * @param {number} position - Position of the card, from 1
	 * @return {number}
	 */
	function getFollowShift( position ) {
		if ( !isDragging.value || insertionPoint.value === null ) {
			return 0;
		}
		if ( position === draggedIndex.value ) {
			return followOffset.value;
		}
		const target = getTargetIndex( insertionPoint.value, draggedIndex.value );
		return getRoomShift( getLayout(), draggedIndex.value, target, position );
	}

	return {
		isDragging,
		draggedIndex,
		getFollowShift,
		startDrag: drag.startDrag,
		cancelDrag: drag.cancelDrag
	};
};
