/*!
 * WikiLambda unit test suite for the useFragmentDrag composable.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const { nextTick } = require( 'vue' );
const loadComposable = require( '../helpers/loadComposable.js' );
const { firePointer, pointerDown } = require( '../helpers/dragHelpers.js' );
const useFragmentDrag = require( '../../../resources/ext.wikilambda.app/composables/useFragmentDrag.js' );

describe( 'useFragmentDrag', () => {
	// A list of three fragments, each 20px high, from y=100 to y=160
	const listRect = { top: 100, left: 0, right: 200, height: 60 };
	const fragmentRects = [
		{ top: 100, left: 0, right: 200, height: 20 },
		{ top: 120, left: 0, right: 200, height: 20 },
		{ top: 140, left: 0, right: 200, height: 20 }
	];

	let drag;
	let wrapper;
	let onDrop;
	// Distance that the page scrolled down since the start of the test
	let scrolled;
	// Height of the gap that the list opens at the target
	let gap;
	// Distance that the fragments moved down in the list since the drag started
	let moved;

	/**
	 * Move a rectangle as the page scroll moves it in the viewport.
	 *
	 * @param {Object} rect
	 * @return {Object}
	 */
	const shift = ( rect ) => Object.assign( {}, rect, { top: rect.top - scrolled } );

	beforeEach( () => {
		scrolled = 0;
		gap = 0;
		moved = 0;
		onDrop = jest.fn();
		const [ result, testWrapper ] = loadComposable( () => useFragmentDrag( {
			getListRect: () => shift( listRect ),
			getFragmentRects: () => fragmentRects.map( shift )
				.map( ( rect ) => Object.assign( rect, { top: rect.top + moved } ) ),
			getGapHeight: () => gap,
			onDrop
		} ) );
		drag = result;
		wrapper = testWrapper;
	} );

	afterEach( () => {
		drag.cancelDrag();
		wrapper.unmount();
	} );

	describe( 'following the pointer', () => {
		it( 'gives the insertion point for the pointer position', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );

			expect( drag.insertionPoint.value ).toBe( 4 );
		} );

		it( 'keeps the insertion point when the pointer leaves the list sideways', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			firePointer( 'pointermove', { clientX: 400, clientY: 155 } );

			expect( drag.insertionPoint.value ).toBe( 4 );
		} );

		it( 'gives the offset of the line that shows the insertion point', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 135 } );

			// The pointer passed the middle of the first two fragments
			expect( drag.insertionPoint.value ).toBe( 3 );
			expect( drag.insertionOffset.value ).toBe( 40 );
		} );
	} );

	describe( 'opening a gap at the target', () => {
		it( 'finds the target with the gap open', () => {
			gap = 20;
			drag.startDrag( pointerDown( { clientY: 150 } ), 3 );
			// The pointer passes the middle of the first fragment, so the gap opens before the second
			firePointer( 'pointermove', { clientX: 50, clientY: 115 } );
			expect( drag.insertionPoint.value ).toBe( 2 );

			// The pointer is in the gap, which moved the second fragment down to 140–160
			firePointer( 'pointermove', { clientX: 50, clientY: 135 } );

			expect( drag.insertionPoint.value ).toBe( 2 );
		} );

		it( 'shows the line at the top of the gap', () => {
			gap = 20;
			drag.startDrag( pointerDown( { clientY: 150 } ), 3 );
			firePointer( 'pointermove', { clientX: 50, clientY: 115 } );

			expect( drag.insertionOffset.value ).toBe( 20 );
		} );

		it( 'shows the target at the old place when a drop keeps the order', () => {
			gap = 30;
			drag.startDrag( pointerDown(), 1 );
			// The pointer passes the middle of the dragged fragment only
			firePointer( 'pointermove', { clientX: 50, clientY: 125 } );

			expect( drag.insertionPoint.value ).toBe( 2 );
			expect( drag.isInPlace.value ).toBe( true );
			// The line is at the top of the old place
			expect( drag.insertionOffset.value ).toBe( 0 );
			// The old place gives its 20px to the ghost, so the gap after it needs 10px more
			expect( drag.gapPoint.value ).toBe( 2 );
			expect( drag.gapShift.value ).toBe( 10 );
		} );

		it( 'opens no gap at the old place for a ghost that fits in it', () => {
			gap = 15;
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 125 } );

			expect( drag.gapShift.value ).toBe( 0 );
		} );

		it( 'opens a gap of the full height when a drop changes the order', () => {
			gap = 30;
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 135 } );

			expect( drag.isInPlace.value ).toBe( false );
			expect( drag.gapPoint.value ).toBe( 3 );
			expect( drag.gapShift.value ).toBe( 30 );
		} );

		it( 'measures the places again when the dragged fragment collapses', async () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 145 } );
			expect( drag.insertionPoint.value ).toBe( 3 );

			// The dragged fragment collapses, so the fragments move up 10px
			moved = -10;
			await nextTick();

			// The pointer now passes the middle of all three fragments
			expect( drag.insertionPoint.value ).toBe( 4 );
		} );

		it( 'uses the places of the fragments from the start of the drag', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 125 } );

			// The gap moves the fragments, but the target must not follow them
			moved = 100;
			firePointer( 'pointermove', { clientX: 50, clientY: 135 } );

			expect( drag.insertionPoint.value ).toBe( 3 );
		} );
	} );
} );
