/*!
 * WikiLambda unit test suite for the AbstractLayoutColumns component.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
const AbstractLayoutColumns = require( '../../../../resources/ext.wikilambda.app/components/abstract/AbstractLayoutColumns.vue' );

describe( 'AbstractLayoutColumns', () => {
	function renderAbstractLayoutColumns( props = {} ) {
		return shallowMount( AbstractLayoutColumns, {
			props: {
				edit: true,
				...props
			}
		} );
	}

	it( 'shows the fragments and the generated text', () => {
		const wrapper = renderAbstractLayoutColumns();

		expect( wrapper.findComponent( { name: 'wl-abstract-content' } ).exists() ).toBe( true );
		expect( wrapper.findComponent( { name: 'wl-abstract-preview' } ).exists() ).toBe( true );
	} );

	it( 'passes edit to the fragments', () => {
		const wrapper = renderAbstractLayoutColumns( { edit: false } );

		expect( wrapper.findComponent( { name: 'wl-abstract-content' } ).props( 'edit' ) ).toBe( false );
	} );
} );
