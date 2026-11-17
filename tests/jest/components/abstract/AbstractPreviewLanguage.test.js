/*!
 * WikiLambda unit test suite for the AbstractPreviewLanguage component.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
const useMainStore = require( '../../../../resources/ext.wikilambda.app/store/index.js' );
const AbstractPreviewLanguage = require( '../../../../resources/ext.wikilambda.app/components/abstract/AbstractPreviewLanguage.vue' );

describe( 'AbstractPreviewLanguage', () => {
	let store;

	beforeEach( () => {
		store = useMainStore();
		store.getPreviewLanguageZid = 'Z1002';
		store.setPreviewLanguageZid = jest.fn();
		store.getInteractionData = {
			zobjectid: 'Q42',
			zobjecttype: 'abstractwiki',
			zlang: 'Z1002',
			action_source: 'abstractwiki'
		};
	} );

	it( 'shows the preview language, and leaves it out of the options', () => {
		const wrapper = shallowMount( AbstractPreviewLanguage );

		const selector = wrapper.findComponent( { name: 'wl-z-object-selector' } );
		expect( selector.props( 'selectedZid' ) ).toBe( 'Z1002' );
		expect( selector.props( 'excludeZids' ) ).toEqual( [ 'Z1002' ] );
		expect( selector.props( 'type' ) ).toBe( 'Z60' );
	} );

	it( 'fetches the selected ZLanguage object and sets it as the preview language', () => {
		const wrapper = shallowMount( AbstractPreviewLanguage );

		wrapper.findComponent( { name: 'wl-z-object-selector' } ).vm.$emit( 'select-item', 'Z1830' );

		expect( store.fetchZids ).toHaveBeenCalledWith( { zids: [ 'Z1830' ] } );
		expect( store.setPreviewLanguageZid ).toHaveBeenCalledWith( 'Z1830' );
		expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith( 'preview', {
			zobjectid: 'Q42',
			zobjecttype: 'abstractwiki',
			zlang: 'Z1002',
			action_source: 'abstractwiki',
			action_subtype: 'language_selected'
		} );
	} );
} );
