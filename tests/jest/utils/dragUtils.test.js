/*!
 * WikiLambda unit test suite for the dragUtils util
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const {
	DRAG_THRESHOLD,
	passesDragThreshold,
	getInsertionPoint,
	getTargetIndex,
	changesOrder,
	getInsertionOffset,
	placeRects,
	clampFollowOffset,
	getFollowTarget,
	getRoomShift,
	getScrollEdge,
	getScrollStep,
	SCROLL_EDGE,
	SCROLL_STEP_MAX,
	TOUCH_SCROLL_EDGE_SHARE
} = require( '../../../resources/ext.wikilambda.app/utils/dragUtils.js' );

describe( 'dragUtils', () => {
	// A list of three fragments, each 20px high, from y=100 to y=160
	const listRect = { top: 100, left: 0, right: 200, height: 60 };
	const fragmentRects = [
		{ top: 100, left: 0, right: 200, height: 20 },
		{ top: 120, left: 0, right: 200, height: 20 },
		{ top: 140, left: 0, right: 200, height: 20 }
	];

	describe( 'passesDragThreshold', () => {
		it( 'returns false when the pointer does not move', () => {
			expect( passesDragThreshold( { x: 10, y: 10 }, { x: 10, y: 10 } ) ).toBe( false );
		} );

		it( 'returns false for a move shorter than the threshold', () => {
			expect( passesDragThreshold( { x: 10, y: 10 }, { x: 12, y: 12 } ) ).toBe( false );
		} );

		it( 'returns true for a move at the threshold', () => {
			expect( passesDragThreshold( { x: 10, y: 10 }, { x: 10, y: 10 + DRAG_THRESHOLD } ) ).toBe( true );
		} );

		it( 'returns true for a long move in any direction', () => {
			expect( passesDragThreshold( { x: 10, y: 10 }, { x: 10, y: -40 } ) ).toBe( true );
			expect( passesDragThreshold( { x: 10, y: 10 }, { x: -40, y: 10 } ) ).toBe( true );
		} );
	} );

	describe( 'getInsertionPoint', () => {
		it( 'returns null when there are no fragments', () => {
			expect( getInsertionPoint( { x: 50, y: 110 }, listRect, [] ) ).toBeNull();
		} );

		it( 'returns null when there is no list rectangle', () => {
			expect( getInsertionPoint( { x: 50, y: 110 }, null, fragmentRects ) ).toBeNull();
		} );

		it( 'keeps the insertion point when the pointer is right of the list', () => {
			expect( getInsertionPoint( { x: 260, y: 115 }, listRect, fragmentRects ) ).toBe( 2 );
		} );

		it( 'keeps the insertion point when the pointer is left of the list', () => {
			expect( getInsertionPoint( { x: -10, y: 115 }, listRect, fragmentRects ) ).toBe( 2 );
		} );

		it( 'returns the first insertion point above the middle of the first fragment', () => {
			expect( getInsertionPoint( { x: 50, y: 105 }, listRect, fragmentRects ) ).toBe( 1 );
		} );

		it( 'returns the next insertion point below the middle of a fragment', () => {
			expect( getInsertionPoint( { x: 50, y: 115 }, listRect, fragmentRects ) ).toBe( 2 );
		} );

		it( 'returns the insertion point past the last fragment', () => {
			expect( getInsertionPoint( { x: 50, y: 155 }, listRect, fragmentRects ) ).toBe( 4 );
		} );

		it( 'returns the first insertion point above the list', () => {
			expect( getInsertionPoint( { x: 50, y: 10 }, listRect, fragmentRects ) ).toBe( 1 );
		} );

		it( 'returns the last insertion point below the list', () => {
			expect( getInsertionPoint( { x: 50, y: 900 }, listRect, fragmentRects ) ).toBe( 4 );
		} );
	} );

	describe( 'getTargetIndex', () => {
		it( 'keeps the insertion point for a move up the list', () => {
			expect( getTargetIndex( 1, 3 ) ).toBe( 1 );
		} );

		it( 'loses one place for a move down the list', () => {
			expect( getTargetIndex( 4, 1 ) ).toBe( 3 );
		} );

		it( 'gives the current position for the insertion point at the fragment', () => {
			expect( getTargetIndex( 2, 2 ) ).toBe( 2 );
		} );

		it( 'gives the current position for the insertion point after the fragment', () => {
			expect( getTargetIndex( 3, 2 ) ).toBe( 2 );
		} );

		it( 'never gives the position of the list type', () => {
			expect( getTargetIndex( 1, 1 ) ).toBe( 1 );
			expect( getTargetIndex( 0, 2 ) ).toBe( 1 );
		} );
	} );

	describe( 'changesOrder', () => {
		it( 'returns false for the insertion point at the fragment', () => {
			expect( changesOrder( 2, 2 ) ).toBe( false );
		} );

		it( 'returns false for the insertion point after the fragment', () => {
			expect( changesOrder( 3, 2 ) ).toBe( false );
		} );

		it( 'returns true for an insertion point up the list', () => {
			expect( changesOrder( 1, 2 ) ).toBe( true );
		} );

		it( 'returns true for an insertion point down the list', () => {
			expect( changesOrder( 4, 2 ) ).toBe( true );
		} );
	} );

	describe( 'getInsertionOffset', () => {
		it( 'returns null when there is no insertion point', () => {
			expect( getInsertionOffset( null, listRect, fragmentRects ) ).toBeNull();
		} );

		it( 'returns null when there are no fragments', () => {
			expect( getInsertionOffset( 1, listRect, [] ) ).toBeNull();
		} );

		it( 'returns the top edge of the first fragment', () => {
			expect( getInsertionOffset( 1, listRect, fragmentRects ) ).toBe( 0 );
		} );

		it( 'returns the top edge of a middle fragment', () => {
			expect( getInsertionOffset( 2, listRect, fragmentRects ) ).toBe( 20 );
		} );

		it( 'returns the bottom edge of the last fragment', () => {
			expect( getInsertionOffset( 4, listRect, fragmentRects ) ).toBe( 60 );
		} );
	} );

	describe( 'placeRects', () => {
		// The same three fragments, from the top of the list
		const layout = [
			{ top: 0, left: 0, right: 200, height: 20 },
			{ top: 20, left: 0, right: 200, height: 20 },
			{ top: 40, left: 0, right: 200, height: 20 }
		];

		it( 'places the fragments in the viewport', () => {
			expect( placeRects( layout, 100, null, 30 ) ).toEqual( fragmentRects );
		} );

		it( 'moves the fragments from the insertion point down by the gap', () => {
			const rects = placeRects( layout, 100, 2, 30 );
			expect( rects.map( ( rect ) => rect.top ) ).toEqual( [ 100, 150, 170 ] );
		} );

		it( 'moves no fragment for a gap after the last fragment', () => {
			const rects = placeRects( layout, 100, 4, 30 );
			expect( rects.map( ( rect ) => rect.top ) ).toEqual( [ 100, 120, 140 ] );
		} );
	} );

	describe( 'clampFollowOffset', () => {
		const layout = [
			{ top: 0, height: 20 },
			{ top: 30, height: 20 },
			{ top: 60, height: 20 }
		];

		it( 'follows the pointer inside the list', () => {
			expect( clampFollowOffset( layout, 2, 25 ) ).toBe( 25 );
			expect( clampFollowOffset( layout, 2, -25 ) ).toBe( -25 );
		} );

		it( 'stops the fragment at the top and the bottom of the list', () => {
			expect( clampFollowOffset( layout, 2, 100 ) ).toBe( 30 );
			expect( clampFollowOffset( layout, 2, -100 ) ).toBe( -30 );
			expect( clampFollowOffset( layout, 3, 10 ) ).toBe( 0 );
		} );
	} );

	describe( 'getFollowTarget', () => {
		// Three fragments of 20px with 10px between them, from the top of the list
		const layout = [
			{ top: 0, height: 20 },
			{ top: 30, height: 20 },
			{ top: 60, height: 20 }
		];

		it( 'keeps the place while the edge passes no other middle', () => {
			expect( getFollowTarget( layout, 2, 0 ) ).toBe( 2 );
			expect( getFollowTarget( layout, 2, 20 ) ).toBe( 2 );
			expect( getFollowTarget( layout, 2, -20 ) ).toBe( 2 );
		} );

		it( 'takes the place of a fragment whose middle its edge passes', () => {
			expect( getFollowTarget( layout, 2, 21 ) ).toBe( 3 );
			expect( getFollowTarget( layout, 2, -21 ) ).toBe( 1 );
		} );

		it( 'passes more than one fragment', () => {
			expect( getFollowTarget( layout, 1, 51 ) ).toBe( 3 );
			expect( getFollowTarget( layout, 3, -51 ) ).toBe( 1 );
		} );

		it( 'reaches the last place with a fragment that is taller than the last', () => {
			const tall = [ { top: 0, height: 60 }, { top: 70, height: 20 } ];
			expect( getFollowTarget( tall, 1, 30 ) ).toBe( 2 );
		} );
	} );

	describe( 'getRoomShift', () => {
		const layout = [
			{ top: 0, height: 20 },
			{ top: 30, height: 20 },
			{ top: 60, height: 20 }
		];

		it( 'moves up the fragments that the dragged fragment passes down', () => {
			expect( getRoomShift( layout, 1, 3, 2 ) ).toBe( -30 );
			expect( getRoomShift( layout, 1, 3, 3 ) ).toBe( -30 );
		} );

		it( 'moves down the fragments that the dragged fragment passes up', () => {
			expect( getRoomShift( layout, 3, 2, 2 ) ).toBe( 30 );
			expect( getRoomShift( layout, 3, 2, 1 ) ).toBe( 0 );
		} );

		it( 'does not move the fragments outside the move', () => {
			expect( getRoomShift( layout, 1, 2, 3 ) ).toBe( 0 );
			expect( getRoomShift( layout, 2, 2, 1 ) ).toBe( 0 );
		} );
	} );

	describe( 'getScrollEdge', () => {
		it( 'keeps the fixed band for a mouse or a pen', () => {
			expect( getScrollEdge( 'mouse', 800 ) ).toBe( SCROLL_EDGE );
			expect( getScrollEdge( 'pen', 800 ) ).toBe( SCROLL_EDGE );
		} );

		it( 'gives a touch a band of a part of the viewport', () => {
			expect( getScrollEdge( 'touch', 800 ) ).toBe( 800 * TOUCH_SCROLL_EDGE_SHARE );
		} );

		it( 'gives a touch at least the fixed band on a short viewport', () => {
			expect( getScrollEdge( 'touch', 100 ) ).toBe( SCROLL_EDGE );
		} );
	} );

	describe( 'getScrollStep', () => {
		const viewportHeight = 600;

		it( 'does not scroll when the pointer is away from the edges', () => {
			expect( getScrollStep( 300, viewportHeight ) ).toBe( 0 );
			expect( getScrollStep( SCROLL_EDGE, viewportHeight ) ).toBe( 0 );
			expect( getScrollStep( viewportHeight - SCROLL_EDGE, viewportHeight ) ).toBe( 0 );
		} );

		it( 'scrolls up when the pointer is near the top edge', () => {
			expect( getScrollStep( SCROLL_EDGE - 1, viewportHeight ) ).toBeLessThan( 0 );
		} );

		it( 'scrolls down when the pointer is near the bottom edge', () => {
			expect( getScrollStep( viewportHeight - SCROLL_EDGE + 1, viewportHeight ) ).toBeGreaterThan( 0 );
		} );

		it( 'scrolls faster nearer to the edge', () => {
			expect( getScrollStep( 10, viewportHeight ) ).toBeLessThan( getScrollStep( 40, viewportHeight ) );
			expect( getScrollStep( 590, viewportHeight ) ).toBeGreaterThan( getScrollStep( 560, viewportHeight ) );
		} );

		it( 'scrolls in a band of the given height', () => {
			expect( getScrollStep( 100, viewportHeight, 120 ) ).toBeLessThan( 0 );
			expect( getScrollStep( 500, viewportHeight, 120 ) ).toBeGreaterThan( 0 );
			expect( getScrollStep( 130, viewportHeight, 120 ) ).toBe( 0 );
		} );

		it( 'scrolls at most the largest step, also past the edge', () => {
			expect( getScrollStep( 0, viewportHeight ) ).toBe( -SCROLL_STEP_MAX );
			expect( getScrollStep( -100, viewportHeight ) ).toBe( -SCROLL_STEP_MAX );
			expect( getScrollStep( viewportHeight + 100, viewportHeight ) ).toBe( SCROLL_STEP_MAX );
		} );
	} );
} );
