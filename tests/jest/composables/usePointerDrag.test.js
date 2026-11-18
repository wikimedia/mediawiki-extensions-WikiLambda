/*!
 * WikiLambda unit test suite for the usePointerDrag composable.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const loadComposable = require( '../helpers/loadComposable.js' );
const { firePointer, pointerDown } = require( '../helpers/dragHelpers.js' );
const usePointerDrag = require( '../../../resources/ext.wikilambda.app/composables/usePointerDrag.js' );
const { getInsertionPoint, placeRects } = require( '../../../resources/ext.wikilambda.app/utils/dragUtils.js' );

describe( 'usePointerDrag', () => {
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
		const [ result, testWrapper ] = loadComposable( () => usePointerDrag( {
			getListRect: () => shift( listRect ),
			getFragmentRects: () => fragmentRects.map( shift ),
			// The target of a list that opens no gap
			locate: ( { pointer, listRect: rect, layout } ) => getInsertionPoint(
				pointer, rect, placeRects( layout, rect.top, null, 0 )
			),
			onDrop
		} ) );
		drag = result;
		wrapper = testWrapper;
	} );

	afterEach( () => {
		drag.cancelDrag();
		wrapper.unmount();
	} );

	describe( 'starting a drag', () => {
		it( 'does not start a drag before the pointer moves', () => {
			drag.startDrag( pointerDown(), 1 );

			expect( drag.isDragging.value ).toBe( false );
			expect( drag.draggedIndex.value ).toBe( 1 );
			expect( drag.insertionPoint.value ).toBeNull();
		} );

		it( 'does not start a drag for a move shorter than the threshold', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 52, clientY: 112 } );

			expect( drag.isDragging.value ).toBe( false );
		} );

		it( 'starts a drag when the pointer moves far enough', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 130 } );

			expect( drag.isDragging.value ).toBe( true );
		} );

		it( 'ignores a drag from a button other than the primary one', () => {
			drag.startDrag( pointerDown( { button: 2 } ), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 130 } );

			expect( drag.isDragging.value ).toBe( false );
			expect( drag.draggedIndex.value ).toBeNull();
		} );

		it( 'does not let the pointer down start a text selection', () => {
			const event = pointerDown( { preventDefault: jest.fn() } );
			drag.startDrag( event, 1 );

			expect( event.preventDefault ).toHaveBeenCalled();
		} );

		it( 'stops a text selection during the drag', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );

			const event = new Event( 'selectstart', { bubbles: true, cancelable: true } );
			document.body.dispatchEvent( event );

			expect( event.defaultPrevented ).toBe( true );
		} );

		it( 'stops the menu of a long press while the user holds the handle', () => {
			drag.startDrag( pointerDown( { pointerType: 'touch' } ), 1 );

			const event = new Event( 'contextmenu', { bubbles: true, cancelable: true } );
			document.body.dispatchEvent( event );

			expect( event.defaultPrevented ).toBe( true );
		} );

		it( 'allows the menu after the drag', () => {
			drag.startDrag( pointerDown( { pointerType: 'touch' } ), 1 );
			firePointer( 'pointerup', { clientX: 50, clientY: 110 } );

			const event = new Event( 'contextmenu', { bubbles: true, cancelable: true } );
			document.body.dispatchEvent( event );

			expect( event.defaultPrevented ).toBe( false );
		} );

		it( 'stops a touch from scrolling the page or selecting text during the drag', () => {
			drag.startDrag( pointerDown( { pointerType: 'touch' } ), 1 );

			const event = new Event( 'touchmove', { bubbles: true, cancelable: true } );
			document.body.dispatchEvent( event );

			expect( event.defaultPrevented ).toBe( true );
		} );

		it( 'allows a touch to scroll the page after the drag', () => {
			drag.startDrag( pointerDown( { pointerType: 'touch' } ), 1 );
			firePointer( 'pointerup', { clientX: 50, clientY: 110 } );

			const event = new Event( 'touchmove', { bubbles: true, cancelable: true } );
			document.body.dispatchEvent( event );

			expect( event.defaultPrevented ).toBe( false );
		} );

		it( 'allows a text selection after the drag', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			firePointer( 'pointerup', { clientX: 50, clientY: 155 } );

			const event = new Event( 'selectstart', { bubbles: true, cancelable: true } );
			document.body.dispatchEvent( event );

			expect( event.defaultPrevented ).toBe( false );
		} );

		it( 'ignores the moves of another pointer', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { pointerId: 2, clientX: 50, clientY: 900 } );

			expect( drag.isDragging.value ).toBe( false );
		} );
	} );

	describe( 'dropping a fragment', () => {
		it( 'moves the fragment to the target position', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			firePointer( 'pointerup', { clientX: 50, clientY: 155 } );

			expect( onDrop ).toHaveBeenCalledTimes( 1 );
			expect( onDrop ).toHaveBeenCalledWith( 1, 3 );
		} );

		it( 'moves the fragment up the list', () => {
			drag.startDrag( pointerDown( { clientY: 150 } ), 3 );
			firePointer( 'pointermove', { clientX: 50, clientY: 105 } );
			firePointer( 'pointerup', { clientX: 50, clientY: 105 } );

			expect( onDrop ).toHaveBeenCalledWith( 3, 1 );
		} );

		it( 'does not move the fragment when the order stays the same', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 115 } );
			firePointer( 'pointerup', { clientX: 50, clientY: 115 } );

			expect( onDrop ).not.toHaveBeenCalled();
		} );

		it( 'moves the fragment when the drop is beside the list', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 400, clientY: 155 } );
			firePointer( 'pointerup', { clientX: 400, clientY: 155 } );

			expect( onDrop ).toHaveBeenCalledWith( 1, 3 );
		} );

		it( 'does not move the fragment for a click on the drag handle', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointerup', { clientX: 50, clientY: 110 } );

			expect( onDrop ).not.toHaveBeenCalled();
		} );

		it( 'clears the state of the drag after the drop', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			firePointer( 'pointerup', { clientX: 50, clientY: 155 } );

			expect( drag.isDragging.value ).toBe( false );
			expect( drag.draggedIndex.value ).toBeNull();
			expect( drag.insertionPoint.value ).toBeNull();
		} );

		it( 'stops listening for the pointer after the drop', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			firePointer( 'pointerup', { clientX: 50, clientY: 155 } );
			firePointer( 'pointermove', { clientX: 50, clientY: 105 } );

			expect( drag.insertionPoint.value ).toBeNull();
			expect( onDrop ).toHaveBeenCalledTimes( 1 );
		} );
	} );

	describe( 'a touch that must hold still', () => {
		const holdDown = ( properties = {} ) => pointerDown( Object.assign( { pointerType: 'touch' }, properties ) );
		const startHold = ( properties ) => drag.startDrag( holdDown( properties ), 1, { hold: true } );

		beforeEach( () => {
			jest.useFakeTimers();
		} );

		afterEach( () => {
			jest.useRealTimers();
		} );

		it( 'starts the drag when the touch holds still', () => {
			startHold();
			expect( drag.isDragging.value ).toBe( false );

			jest.advanceTimersByTime( 300 );

			expect( drag.isDragging.value ).toBe( true );
		} );

		it( 'follows the touch after the hold', () => {
			startHold();
			jest.advanceTimersByTime( 300 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			firePointer( 'pointerup', { clientX: 50, clientY: 155 } );

			expect( onDrop ).toHaveBeenCalledWith( 1, 3 );
		} );

		it( 'does not start a drag when the touch moves first, because it scrolls the page', () => {
			startHold();
			firePointer( 'pointermove', { clientX: 50, clientY: 130 } );
			jest.advanceTimersByTime( 300 );

			expect( drag.isDragging.value ).toBe( false );
			expect( drag.draggedIndex.value ).toBeNull();
		} );

		it( 'lets the touch scroll the page before the hold', () => {
			startHold();

			const event = new Event( 'touchmove', { bubbles: true, cancelable: true } );
			document.body.dispatchEvent( event );

			expect( event.defaultPrevented ).toBe( false );
		} );

		it( 'keeps a short tap a tap', () => {
			startHold();
			firePointer( 'pointerup', { clientX: 50, clientY: 110 } );
			jest.advanceTimersByTime( 300 );

			expect( drag.isDragging.value ).toBe( false );
			expect( onDrop ).not.toHaveBeenCalled();
		} );

		it( 'keeps the action of the pointer down', () => {
			const event = holdDown( { preventDefault: jest.fn() } );
			drag.startDrag( event, 1, { hold: true } );

			expect( event.preventDefault ).not.toHaveBeenCalled();
		} );

		it( 'starts the drag of a mouse when it moves, with no hold', () => {
			drag.startDrag( pointerDown( { pointerType: 'mouse' } ), 1, { hold: true } );
			firePointer( 'pointermove', { clientX: 50, clientY: 130 } );

			expect( drag.isDragging.value ).toBe( true );
		} );
	} );

	describe( 'stopping a drag', () => {
		it( 'stops the drag when the browser takes the pointer', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			firePointer( 'pointercancel' );

			expect( drag.isDragging.value ).toBe( false );
			expect( onDrop ).not.toHaveBeenCalled();
		} );

		it( 'stops the drag when the user presses Escape', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );

			const event = new Event( 'keydown', { bubbles: true, cancelable: true } );
			event.key = 'Escape';
			window.dispatchEvent( event );

			expect( drag.isDragging.value ).toBe( false );
			expect( onDrop ).not.toHaveBeenCalled();
		} );

		it( 'keeps the drag for a key other than Escape', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );

			const event = new Event( 'keydown', { bubbles: true, cancelable: true } );
			event.key = 'a';
			window.dispatchEvent( event );

			expect( drag.isDragging.value ).toBe( true );
		} );

		it( 'stops the drag when the component goes away', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );

			wrapper.unmount();
			firePointer( 'pointerup', { clientX: 50, clientY: 155 } );

			expect( onDrop ).not.toHaveBeenCalled();
		} );

		it( 'keeps the Escape of a drag from the other listeners', () => {
			const otherListener = jest.fn();
			document.addEventListener( 'keydown', otherListener );
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );

			const event = new Event( 'keydown', { bubbles: true, cancelable: true } );
			event.key = 'Escape';
			document.body.dispatchEvent( event );

			expect( drag.isDragging.value ).toBe( false );
			expect( otherListener ).not.toHaveBeenCalled();
			document.removeEventListener( 'keydown', otherListener );
		} );

		it( 'lets the Escape through when the drag did not start', () => {
			const otherListener = jest.fn();
			document.addEventListener( 'keydown', otherListener );
			drag.startDrag( pointerDown(), 1 );

			const event = new Event( 'keydown', { bubbles: true, cancelable: true } );
			event.key = 'Escape';
			document.body.dispatchEvent( event );

			expect( otherListener ).toHaveBeenCalledTimes( 1 );
			document.removeEventListener( 'keydown', otherListener );
		} );
	} );

	describe( 'scrolling the page', () => {
		let frames;

		beforeEach( () => {
			frames = [];
			jest.spyOn( window, 'requestAnimationFrame' ).mockImplementation( ( callback ) => {
				frames.push( callback );
				return frames.length;
			} );
			jest.spyOn( window, 'cancelAnimationFrame' ).mockImplementation( () => {} );
			jest.spyOn( window, 'scrollBy' ).mockImplementation( () => {} );
		} );

		afterEach( () => {
			jest.restoreAllMocks();
		} );

		/**
		 * Run the animation frames that the drag asked for so far.
		 */
		const runFrames = () => {
			const pending = frames;
			frames = [];
			pending.forEach( ( callback ) => callback() );
		};

		it( 'follows the page when it scrolls under the pointer', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 135 } );
			expect( drag.insertionPoint.value ).toBe( 3 );

			scrolled = 20;
			window.dispatchEvent( new Event( 'scroll' ) );

			// The fragments moved up under the pointer, which now passes all three
			expect( drag.insertionPoint.value ).toBe( 4 );
		} );

		it( 'scrolls the page down when the pointer is near the bottom edge', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: window.innerHeight - 5 } );
			runFrames();

			expect( window.scrollBy ).toHaveBeenCalledTimes( 1 );
			expect( window.scrollBy.mock.calls[ 0 ][ 1 ] ).toBeGreaterThan( 0 );
			// It goes on while the pointer stays near the edge
			expect( frames.length ).toBe( 1 );
		} );

		it( 'scrolls the page up when the pointer is near the top edge', () => {
			drag.startDrag( pointerDown( { clientY: 100 } ), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 5 } );
			runFrames();

			expect( window.scrollBy.mock.calls[ 0 ][ 1 ] ).toBeLessThan( 0 );
		} );

		it( 'scrolls the page for a touch further from the edge than for a mouse', () => {
			// Outside the band of a mouse, inside the band of a finger
			const pointerY = window.innerHeight - 100;

			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: pointerY } );
			runFrames();
			expect( window.scrollBy ).not.toHaveBeenCalled();
			firePointer( 'pointerup', { clientX: 50, clientY: pointerY } );

			drag.startDrag( pointerDown( { pointerType: 'touch' } ), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: pointerY } );
			runFrames();
			expect( window.scrollBy ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'does not scroll the page when the pointer is away from the edges', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			runFrames();

			expect( window.scrollBy ).not.toHaveBeenCalled();
			expect( frames.length ).toBe( 0 );
		} );

		it( 'stops scrolling the page after the drop', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: window.innerHeight - 5 } );
			firePointer( 'pointerup', { clientX: 50, clientY: window.innerHeight - 5 } );
			runFrames();

			expect( window.cancelAnimationFrame ).toHaveBeenCalled();
			expect( window.scrollBy ).not.toHaveBeenCalled();
		} );
	} );

	describe( 'the click after the drop', () => {
		let clickListener;

		beforeEach( () => {
			clickListener = jest.fn();
			document.body.addEventListener( 'click', clickListener );
		} );

		afterEach( () => {
			document.body.removeEventListener( 'click', clickListener );
		} );

		const click = () => document.body.dispatchEvent( new Event( 'click', { bubbles: true, cancelable: true } ) );

		it( 'swallows the click that follows the drop', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			firePointer( 'pointerup', { clientX: 50, clientY: 155 } );
			click();

			expect( clickListener ).not.toHaveBeenCalled();
		} );

		it( 'keeps a later click', async () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointermove', { clientX: 50, clientY: 155 } );
			firePointer( 'pointerup', { clientX: 50, clientY: 155 } );
			await new Promise( ( resolve ) => {
				setTimeout( resolve );
			} );
			click();

			expect( clickListener ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'keeps the click on the drag handle when the drag did not start', () => {
			drag.startDrag( pointerDown(), 1 );
			firePointer( 'pointerup', { clientX: 50, clientY: 110 } );
			click();

			expect( clickListener ).toHaveBeenCalledTimes( 1 );
		} );
	} );
} );
