/*!
 * WikiLambda unit test suite for the useFragmentLocator composable.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const { defineComponent, h, inject, watch } = require( 'vue' );
const { mount } = require( '@vue/test-utils' );

const useFragmentLocator = require( '../../../resources/ext.wikilambda.app/composables/useFragmentLocator.js' );

describe( 'useFragmentLocator', () => {
	const keyPath = 'abstractwiki.sections.Q8776414.fragments.2';

	/**
	 * Mount a layout that uses the composable, with a child that injects
	 * what the layout provides.
	 *
	 * @param {Function} onLocate
	 * @return {{ locateFragment: Function, injected: Object }}
	 */
	function mountLayout( onLocate ) {
		let locateFragment;
		let injected;
		const Child = defineComponent( {
			setup() {
				injected = inject( 'fragmentLocator' );
				return () => h( 'div' );
			}
		} );
		const Layout = defineComponent( {
			setup() {
				( { locateFragment } = useFragmentLocator( onLocate ) );
				return () => h( Child );
			}
		} );
		mount( Layout );
		return { locateFragment, injected };
	}

	it( 'gives the fragments the function that receives an element', () => {
		const onLocate = jest.fn();
		const { injected } = mountLayout( onLocate );

		expect( injected.onLocate ).toBe( onLocate );
		expect( injected.request.value ).toBeNull();
	} );

	it( 'asks the fragments of a column for a fragment', () => {
		const { locateFragment, injected } = mountLayout( jest.fn() );

		locateFragment( 'preview', keyPath );

		expect( injected.request.value ).toEqual( { column: 'preview', keyPath } );
	} );

	it( 'asks again for the same fragment', () => {
		const { locateFragment, injected } = mountLayout( jest.fn() );
		const onRequest = jest.fn();
		watch( injected.request, onRequest, { flush: 'sync' } );

		locateFragment( 'preview', keyPath );
		locateFragment( 'preview', keyPath );

		expect( onRequest ).toHaveBeenCalledTimes( 2 );
	} );
} );
