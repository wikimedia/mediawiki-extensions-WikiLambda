/*!
 * WikiLambda unit test suite for the useFollowDrag composable.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const loadComposable = require( '../helpers/loadComposable.js' );
const { firePointer, pointerDown } = require( '../helpers/dragHelpers.js' );
const useFollowDrag = require( '../../../resources/ext.wikilambda.app/composables/useFollowDrag.js' );

describe( 'useFollowDrag', () => {
	// A list of three cards, each 20px high, from y=100 to y=160
	const listRect = { top: 100, left: 0, right: 200, height: 60 };
	const cardRects = [
		{ top: 100, left: 0, right: 200, height: 20 },
		{ top: 120, left: 0, right: 200, height: 20 },
		{ top: 140, left: 0, right: 200, height: 20 }
	];

	let drag;
	let wrapper;
	let onDrop;
	// Distance that the page scrolled down since the start of the test
	let scrolled;

	/**
	 * Move a rectangle as the page scroll moves it in the viewport.
	 *
	 * @param {Object} rect
	 * @return {Object}
	 */
	const shift = ( rect ) => Object.assign( {}, rect, { top: rect.top - scrolled } );

	beforeEach( () => {
		scrolled = 0;
		onDrop = jest.fn();
		const [ result, testWrapper ] = loadComposable( () => useFollowDrag( {
			getListRect: () => shift( listRect ),
			getCardRects: () => cardRects.map( shift ),
			onDrop
		} ) );
		drag = result;
		wrapper = testWrapper;
	} );

	afterEach( () => {
		drag.cancelDrag();
		wrapper.unmount();
	} );

	it( 'moves the dragged card with the pointer', () => {
		drag.startDrag( pointerDown( { clientY: 110 } ), 1 );
		firePointer( 'pointermove', { clientX: 50, clientY: 118 } );

		expect( drag.getFollowShift( 1 ) ).toBe( 8 );
		expect( drag.getFollowShift( 2 ) ).toBe( 0 );
	} );

	it( 'moves the other cards to make room for the dragged card', () => {
		drag.startDrag( pointerDown( { clientY: 110 } ), 1 );
		// The bottom of the first card passes the middle of the second
		firePointer( 'pointermove', { clientX: 50, clientY: 131 } );

		expect( drag.getFollowShift( 2 ) ).toBe( -20 );
		expect( drag.getFollowShift( 3 ) ).toBe( 0 );
	} );

	it( 'drops the card at the place that it took', () => {
		drag.startDrag( pointerDown( { clientY: 110 } ), 1 );
		firePointer( 'pointermove', { clientX: 50, clientY: 151 } );
		firePointer( 'pointerup', { clientX: 50, clientY: 151 } );

		expect( onDrop ).toHaveBeenCalledWith( 1, 3 );
	} );

	it( 'drops the card at the top of the list', () => {
		drag.startDrag( pointerDown( { clientY: 150 } ), 3 );
		firePointer( 'pointermove', { clientX: 50, clientY: 105 } );
		firePointer( 'pointerup', { clientX: 50, clientY: 105 } );

		expect( onDrop ).toHaveBeenCalledWith( 3, 1 );
	} );

	it( 'keeps the dragged card inside the list', () => {
		drag.startDrag( pointerDown( { clientY: 110 } ), 1 );
		firePointer( 'pointermove', { clientX: 50, clientY: 300 } );

		expect( drag.getFollowShift( 1 ) ).toBe( 40 );
	} );

	it( 'follows the pointer when the page scrolls', () => {
		drag.startDrag( pointerDown( { clientY: 110 } ), 1 );
		firePointer( 'pointermove', { clientX: 50, clientY: 118 } );

		scrolled = 10;
		window.dispatchEvent( new Event( 'scroll' ) );

		expect( drag.getFollowShift( 1 ) ).toBe( 18 );
	} );

	it( 'moves nothing outside a drag', () => {
		expect( drag.getFollowShift( 1 ) ).toBe( 0 );
	} );
} );
