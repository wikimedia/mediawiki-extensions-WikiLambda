/*!
 * WikiLambda unit test suite for the useVisibleTimeout composable.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import loadComposable from '../helpers/loadComposable.js';
import useVisibleTimeout from '../../../resources/ext.wikilambda.app/composables/useVisibleTimeout.js';

describe( 'useVisibleTimeout', () => {
	let callback;
	let timeout;
	let wrapper;
	let isPageHidden;

	/**
	 * Sets whether the page is hidden, and sends the visibilitychange event.
	 *
	 * @param {boolean} hidden
	 */
	function setPageHidden( hidden ) {
		isPageHidden = hidden;
		document.dispatchEvent( new Event( 'visibilitychange' ) );
	}

	beforeEach( () => {
		vi.useFakeTimers();
		isPageHidden = false;
		Object.defineProperty( document, 'hidden', { configurable: true, get: () => isPageHidden } );

		callback = vi.fn();
		[ timeout, wrapper ] = loadComposable( () => useVisibleTimeout( callback, 1000 ) );
	} );

	afterEach( () => {
		wrapper.unmount();
		vi.useRealTimers();
		delete document.hidden;
	} );

	it( 'runs the callback once after the delay', () => {
		timeout.start();

		vi.advanceTimersByTime( 999 );
		expect( callback ).not.toHaveBeenCalled();

		vi.advanceTimersByTime( 1 );
		expect( callback ).toHaveBeenCalledTimes( 1 );

		vi.advanceTimersByTime( 5000 );
		expect( callback ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'does not run the callback after stop', () => {
		timeout.start();
		timeout.stop();

		vi.advanceTimersByTime( 5000 );
		expect( callback ).not.toHaveBeenCalled();
	} );

	it( 'starts the delay again when it starts again', () => {
		timeout.start();
		vi.advanceTimersByTime( 600 );
		timeout.start();
		vi.advanceTimersByTime( 600 );
		expect( callback ).not.toHaveBeenCalled();

		vi.advanceTimersByTime( 400 );
		expect( callback ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'waits until the page is visible if the page is hidden when the delay is over', () => {
		timeout.start();
		setPageHidden( true );

		vi.advanceTimersByTime( 5000 );
		expect( callback ).not.toHaveBeenCalled();

		// An event while the page is still hidden: keep waiting
		setPageHidden( true );
		expect( callback ).not.toHaveBeenCalled();

		setPageHidden( false );
		expect( callback ).toHaveBeenCalledTimes( 1 );

		// The callback runs only once
		setPageHidden( true );
		setPageHidden( false );
		expect( callback ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'runs at the normal time if the page is visible again before the delay is over', () => {
		timeout.start();
		setPageHidden( true );
		setPageHidden( false );
		expect( callback ).not.toHaveBeenCalled();

		vi.advanceTimersByTime( 1000 );
		expect( callback ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'does not run the callback if it stops while it waits for the page', () => {
		timeout.start();
		setPageHidden( true );
		vi.advanceTimersByTime( 1000 );

		timeout.stop();
		setPageHidden( false );
		expect( callback ).not.toHaveBeenCalled();
	} );

	it( 'does not run the callback after the component unmounts', () => {
		timeout.start();
		wrapper.unmount();

		vi.advanceTimersByTime( 5000 );
		expect( callback ).not.toHaveBeenCalled();
	} );

	it( 'stops waiting for the page when the component unmounts', () => {
		timeout.start();
		setPageHidden( true );
		vi.advanceTimersByTime( 1000 );

		wrapper.unmount();
		setPageHidden( false );
		expect( callback ).not.toHaveBeenCalled();
	} );
} );
