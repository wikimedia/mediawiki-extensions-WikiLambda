/*!
 * WikiLambda unit test suite helpers for the drag composables.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

/**
 * Dispatch a pointer event on the window, as the browser does during a drag.
 *
 * @param {string} type
 * @param {Object} [properties]
 */
function firePointer( type, properties = {} ) {
	const event = new Event( type, { bubbles: true, cancelable: true } );
	Object.assign( event, { pointerId: 1, clientX: 0, clientY: 0 }, properties );
	window.dispatchEvent( event );
}

/**
 * Build the pointer down event that the drag handle gives to startDrag.
 *
 * @param {Object} [properties]
 * @return {Object}
 */
function pointerDown( properties = {} ) {
	return Object.assign( { pointerId: 1, button: 0, clientX: 50, clientY: 110 }, properties );
}

module.exports = { firePointer, pointerDown };
