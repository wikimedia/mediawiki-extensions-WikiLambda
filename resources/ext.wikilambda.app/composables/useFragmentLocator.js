/*!
 * Lets a layout find the element of the selected fragment in a column of an
 * abstract article.
 *
 * On desktop, both columns show, and the selected fragment moves itself into
 * view when the selection changes (see useFragmentSelection). Below desktop
 * width, the columns are tabs, and a hidden tab cannot move a fragment into
 * view. So the tab layout uses this composable when the user opens a tab: it
 * asks the fragment components of that column for a fragment, and that
 * fragment gives its element to `onLocate`. The layout then scrolls to it.
 *
 * @module ext.wikilambda.app.composables.useFragmentLocator
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const { provide, ref } = require( 'vue' );

/**
 * Composable for the layout. The fragment components inject what it provides,
 * as 'fragmentLocator'.
 *
 * @param {Function} onLocate - ( element: HTMLElement ) => undefined, receives
 *  the element of the fragment
 * @return {{ locateFragment: function(string, string): undefined }}
 */
module.exports = function useFragmentLocator( onLocate ) {
	// The last request: { column, keyPath }, or null
	const request = ref( null );

	provide( 'fragmentLocator', { request, onLocate } );

	/**
	 * Ask the fragment with the given keyPath in the given column for its
	 * element.
	 *
	 * @param {string} column - one of Constants.ABSTRACT_COLUMNS
	 * @param {string} keyPath
	 */
	function locateFragment( column, keyPath ) {
		request.value = { column, keyPath };
	}

	return { locateFragment };
};
