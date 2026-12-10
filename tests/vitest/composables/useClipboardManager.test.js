/*!
 * WikiLambda unit test suite for useClipboardManager composable
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

import loadComposable from '../helpers/loadComposable.js';
import { waitFor } from '@testing-library/vue';
import useClipboardManager from '../../../resources/ext.wikilambda.app/composables/useClipboardManager.js';

describe( 'useClipboardManager', () => {
	let wrapper, clipboardManager;
	let addEventListenerSpy;
	let removeEventListenerSpy;

	beforeEach( () => {
		// Mock navigator.clipboard
		navigator.clipboard = {
			writeText: vi.fn().mockResolvedValue()
		};

		// Spy on window event listeners
		addEventListenerSpy = vi.spyOn( window, 'addEventListener' );
		removeEventListenerSpy = vi.spyOn( window, 'removeEventListener' );

		// Mount component
		const [ result, wrapperInstance ] = loadComposable( () => useClipboardManager( {
			classNames: [ 'test-copyable' ]
		} ) );
		wrapper = wrapperInstance;
		clipboardManager = result;

		vi.useFakeTimers();
	} );

	afterEach( () => {
		wrapper.unmount();
		vi.useRealTimers();
		vi.restoreAllMocks();
	} );

	describe( 'event listener setup', () => {
		it( 'attaches click event listener on mount', () => {
			expect( addEventListenerSpy ).toHaveBeenCalledWith( 'click', expect.any( Function ) );
		} );

		it( 'attaches keydown event listener on mount', () => {
			expect( addEventListenerSpy ).toHaveBeenCalledWith( 'keydown', expect.any( Function ) );
		} );

		it( 'removes event listeners on unmount', () => {
			wrapper.unmount();

			expect( removeEventListenerSpy ).toHaveBeenCalledWith( 'click', expect.any( Function ) );
			expect( removeEventListenerSpy ).toHaveBeenCalledWith( 'keydown', expect.any( Function ) );
		} );
	} );

	describe( 'clipboard operations via event handlers', () => {
		it( 'copies text when clicking on element with target class', async () => {
			const testElement = document.createElement( 'div' );
			testElement.className = 'test-copyable';
			testElement.textContent = 'Copy Me';
			document.body.appendChild( testElement );

			testElement.click();
			await waitFor( () => {
				expect( navigator.clipboard.writeText ).toHaveBeenCalledWith( 'Copy Me' );
				expect( testElement.getAttribute( 'data-copied' ) ).toBe( 'true' );
				expect( testElement.innerText ).toBe( 'Copied!' );
			} );

			document.body.removeChild( testElement );
		} );

		it( 'copies text when pressing Enter on element with target class', async () => {
			const testElement = document.createElement( 'div' );
			testElement.className = 'test-copyable';
			testElement.textContent = 'Press Enter';
			document.body.appendChild( testElement );

			const enterEvent = new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true } );
			testElement.dispatchEvent( enterEvent );
			await waitFor( () => {
				expect( navigator.clipboard.writeText ).toHaveBeenCalledWith( 'Press Enter' );
			} );

			document.body.removeChild( testElement );
		} );

		it( 'copies text when pressing Space, without scrolling the page', async () => {
			const testElement = document.createElement( 'div' );
			testElement.className = 'test-copyable';
			testElement.textContent = 'Press Space';
			document.body.appendChild( testElement );

			const spaceEvent = new KeyboardEvent( 'keydown', { key: ' ', bubbles: true, cancelable: true } );
			testElement.dispatchEvent( spaceEvent );
			expect( spaceEvent.defaultPrevented ).toBe( true );
			await waitFor( () => {
				expect( navigator.clipboard.writeText ).toHaveBeenCalledWith( 'Press Space' );
			} );

			document.body.removeChild( testElement );
		} );

		it( 'does not scroll the page when pressing Space again while showing "Copied!"', () => {
			const testElement = document.createElement( 'div' );
			testElement.className = 'test-copyable';
			testElement.textContent = 'Already Copied';
			testElement.setAttribute( 'data-copied', 'true' );
			document.body.appendChild( testElement );

			const spaceEvent = new KeyboardEvent( 'keydown', { key: ' ', bubbles: true, cancelable: true } );
			testElement.dispatchEvent( spaceEvent );

			expect( spaceEvent.defaultPrevented ).toBe( true );
			expect( navigator.clipboard.writeText ).not.toHaveBeenCalled();

			document.body.removeChild( testElement );
		} );

		it( 'does not copy when pressing a key other than Enter or Space', () => {
			const testElement = document.createElement( 'div' );
			testElement.className = 'test-copyable';
			testElement.textContent = 'Press Escape';
			document.body.appendChild( testElement );

			const escapeEvent = new KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } );
			testElement.dispatchEvent( escapeEvent );

			expect( escapeEvent.defaultPrevented ).toBe( false );
			expect( navigator.clipboard.writeText ).not.toHaveBeenCalled();

			document.body.removeChild( testElement );
		} );

		it( 'does not copy from elements without target class', () => {
			const testElement = document.createElement( 'div' );
			testElement.className = 'not-copyable';
			testElement.textContent = 'Cannot Copy';
			document.body.appendChild( testElement );

			testElement.click();

			expect( navigator.clipboard.writeText ).not.toHaveBeenCalled();

			document.body.removeChild( testElement );
		} );

		it( 'does not copy if element already has data-copied attribute', () => {
			const testElement = document.createElement( 'div' );
			testElement.className = 'test-copyable';
			testElement.textContent = 'Already Copied';
			testElement.setAttribute( 'data-copied', 'true' );
			document.body.appendChild( testElement );

			testElement.click();

			expect( navigator.clipboard.writeText ).not.toHaveBeenCalled();

			document.body.removeChild( testElement );
		} );

		it( 'restores original text after 2 seconds', async () => {
			const testElement = document.createElement( 'div' );
			testElement.className = 'test-copyable';
			testElement.textContent = 'Original Text';
			document.body.appendChild( testElement );

			testElement.click();
			await waitFor( () => {
				expect( testElement.innerText ).toBe( 'Copied!' );
			} );

			vi.advanceTimersByTime( 2000 );

			await waitFor( () => {
				expect( testElement.innerText ).toBe( 'Original Text' );
				expect( testElement.hasAttribute( 'data-copied' ) ).toBe( false );
			} );

			document.body.removeChild( testElement );
		} );
	} );

	describe( 'copy announcement', () => {
		it( 'announces the copied value, then clears the announcement after 2 seconds', async () => {
			const testElement = document.createElement( 'div' );
			testElement.className = 'test-copyable';
			testElement.textContent = 'Z801';
			document.body.appendChild( testElement );

			expect( clipboardManager.copyAnnouncement.value ).toBe( '' );

			testElement.click();
			await waitFor( () => {
				expect( clipboardManager.copyAnnouncement.value ).toBe( 'Copied Z801 to clipboard' );
			} );

			vi.advanceTimersByTime( 2000 );

			await waitFor( () => {
				expect( clipboardManager.copyAnnouncement.value ).toBe( '' );
			} );

			document.body.removeChild( testElement );
		} );
	} );

	describe( 'returns clipboard composable API', () => {
		it( 'exposes clipboard functionality', () => {
			// Clipboard logic is fully tested in useClipboard.test.js
			// This just verifies the API is exposed
			expect( clipboardManager.itemsCopied ).toBeDefined();
			expect( clipboardManager.getCopiedText ).toBeDefined();
			expect( clipboardManager.copy ).toBeDefined();
			expect( clipboardManager.clear ).toBeDefined();
			expect( clipboardManager.copyToClipboard ).toBeDefined();
			expect( clipboardManager.showValueOrCopiedMessage ).toBeDefined();
		} );
	} );
} );
