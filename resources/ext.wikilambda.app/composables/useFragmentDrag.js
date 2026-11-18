/*!
 * Drag of the Abstract Content fragments at desktop width. The list opens a
 * gap at the target for a copy of the dragged fragment, and a line shows
 * where the fragment goes.
 *
 * usePointerDrag follows the pointer. This composable finds the target with
 * the gap open, and gives the place of the gap and the line.
 *
 * @module ext.wikilambda.app.composables.useFragmentDrag
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const { computed } = require( 'vue' );

const usePointerDrag = require( './usePointerDrag.js' );
const {
	changesOrder,
	getInsertionOffset,
	getInsertionPoint,
	placeRects
} = require( '../utils/dragUtils.js' );

/**
 * Composable that drives the drag of one fragment, with a gap at the target.
 *
 * @param {Object} options
 * @param {Function} options.getListRect - () => Object|null, rectangle of the list
 * @param {Function} options.getFragmentRects - () => Array<Object>, rectangles of the fragments
 * @param {Function} options.onDrop - ( fragmentIndex, targetIndex ) => undefined
 * @param {Function} [options.getGapHeight] - () => number, height of the gap at the target
 * @return {{
 *   isDragging: Object,
 *   draggedIndex: Object,
 *   insertionPoint: Object,
 *   isInPlace: Object,
 *   gapPoint: Object,
 *   gapShift: Object,
 *   insertionOffset: Object,
 *   startDrag: function(PointerEvent, number, Object=): undefined,
 *   cancelDrag: function(): undefined
 * }}
 */
module.exports = function useFragmentDrag( options ) {
	const getGapHeight = options.getGapHeight || ( () => 0 );

	const drag = usePointerDrag( {
		getListRect: options.getListRect,
		getFragmentRects: options.getFragmentRects,
		onDrop: options.onDrop,
		locate: locateWithGap
	} );
	const { draggedIndex, insertionPoint, isDragging, getLayout } = drag;

	// Whether a drop now leaves the fragment in its place. The two insertion
	// points next to the dragged fragment keep the order.
	const isInPlace = computed( () => insertionPoint.value !== null &&
		!changesOrder( insertionPoint.value, draggedIndex.value ) );

	// Position from which the fragments move down to open a gap for the ghost,
	// or null without a target. Over its old place, the dragged fragment gives
	// its own room to the ghost, so the gap opens after it.
	const gapPoint = computed( () => {
		if ( insertionPoint.value === null ) {
			return null;
		}
		return isInPlace.value ? draggedIndex.value + 1 : insertionPoint.value;
	} );

	// Distance that the fragments from the gap point move down. Over its old
	// place, the gap needs only the room that the old place does not give.
	const gapShift = computed( () => {
		const height = getGapHeight();
		if ( !isInPlace.value ) {
			return height;
		}
		const place = getLayout()[ draggedIndex.value - 1 ];
		return Math.max( 0, height - ( place ? place.height : 0 ) );
	} );

	// Distance from the top of the list to the line that shows the target, and
	// to the ghost under it. Over its old place, the line is at the top of
	// that place. The fragments before the line do not move, so the layout
	// gives the distance.
	const insertionOffset = computed( () => getInsertionOffset(
		isInPlace.value ? draggedIndex.value : insertionPoint.value,
		{ top: 0 },
		isDragging.value ? getLayout() : []
	) );

	/**
	 * Returns the insertion point for the pointer, with the fragments where
	 * the user sees them: the fragments from the gap point onwards moved down
	 * by the gap.
	 *
	 * @param {Object} state - The state of the drag, from usePointerDrag
	 * @param {Object} state.pointer
	 * @param {Object} state.listRect
	 * @param {Array<Object>} state.layout
	 * @return {number|null}
	 */
	function locateWithGap( { pointer, listRect, layout } ) {
		return getInsertionPoint(
			pointer,
			listRect,
			placeRects( layout, listRect.top, gapPoint.value, gapShift.value )
		);
	}

	return {
		isDragging,
		draggedIndex,
		insertionPoint,
		isInPlace,
		gapPoint,
		gapShift,
		insertionOffset,
		startDrag: drag.startDrag,
		cancelDrag: drag.cancelDrag
	};
};
