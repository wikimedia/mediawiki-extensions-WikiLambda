/*!
 * WikiLambda Vue composable for managing clipboard operations across the app
 *
 * @module ext.wikilambda.app.composables.useClipboardManager
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const { inject, onMounted, onBeforeUnmount, ref } = require( 'vue' );
const useClipboard = require( './useClipboard.js' );

/**
 * Composable that sets up global clipboard event listeners for specified CSS classes.
 * Automatically attaches/detaches listeners on mount/unmount.
 *
 * @param {Object} options - Configuration options
 * @param {Array<string>} options.classNames - Array of CSS class names to watch for copy events
 * @return {Object} Clipboard functionality, plus copyAnnouncement: the text for a live region
 */
module.exports = function useClipboardManager( { classNames = [] } = {} ) {
	const i18n = inject( 'i18n' );
	const clipboard = useClipboard();
	// The copyable elements are in the page title, where core strips aria-live.
	const copyAnnouncement = ref( '' );

	/**
	 * Display "Copied!" message on the element
	 *
	 * @param {HTMLElement} element - The element to display the copied message on
	 * @param {string} value - The copied value
	 */
	function displayCopiedMessage( element, value ) {
		element.setAttribute( 'data-copied', 'true' );
		element.innerText = clipboard.getCopiedText.value;
		copyAnnouncement.value = i18n( 'wikilambda-function-explorer-copied-aria-text' ).params( [ value ] ).text();
	}

	/**
	 * Clear the copied message and restore original text
	 *
	 * @param {HTMLElement} element - The element to clear the copied message for
	 * @param {string} value - The original value to restore
	 */
	function clearCopiedMessage( element, value ) {
		element.removeAttribute( 'data-copied' );
		element.innerText = value;
		copyAnnouncement.value = '';
	}

	/**
	 * Handle click and keydown events for copy operations
	 *
	 * @param {Event} event - Click or keydown event
	 */
	function handleEvent( event ) {
		const element = event.target;

		if ( !classNames.some( ( className ) => element.classList.contains( className ) ) ) {
			return;
		}

		// Like a native button, activate with Enter or Space
		if ( event instanceof KeyboardEvent ) {
			if ( event.key !== 'Enter' && event.key !== ' ' ) {
				return;
			}
			// Stop Space from scrolling the page
			event.preventDefault();
		}

		// Already copied: wait until the "Copied!" message clears
		if ( element.hasAttribute( 'data-copied' ) ) {
			return;
		}

		const value = element.textContent;
		clipboard.copyToClipboard(
			value,
			() => displayCopiedMessage( element, value ),
			() => clearCopiedMessage( element, value )
		);
	}

	// Set up event listeners on mount
	onMounted( () => {
		window.addEventListener( 'click', handleEvent );
		window.addEventListener( 'keydown', handleEvent );
	} );

	// Clean up event listeners on unmount
	onBeforeUnmount( () => {
		window.removeEventListener( 'click', handleEvent );
		window.removeEventListener( 'keydown', handleEvent );
	} );

	// Return clipboard functionality (optional - for components that need it)
	return Object.assign( {}, clipboard, { copyAnnouncement } );
};
