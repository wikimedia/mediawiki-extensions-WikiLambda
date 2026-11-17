/*!
 * WikiLambda unit test suite for the AbstractLayoutTabs component.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
const { nextTick } = require( 'vue' );
const AbstractLayoutTabs = require( '../../../../resources/ext.wikilambda.app/components/abstract/AbstractLayoutTabs.vue' );

describe( 'AbstractLayoutTabs', () => {
	const originalScrollTo = window.scrollTo;

	function renderAbstractLayoutTabs( props = {} ) {
		return shallowMount( AbstractLayoutTabs, {
			props: {
				edit: true,
				...props
			},
			global: {
				stubs: {
					'cdx-tabs': false,
					'cdx-tab': false
				}
			}
		} );
	}

	/**
	 * @param {number} position
	 */
	function setScrollY( position ) {
		Object.defineProperty( window, 'scrollY', { value: position, configurable: true } );
	}

	/**
	 * @param {Object} wrapper
	 * @param {string} tab
	 */
	async function selectTab( wrapper, tab ) {
		wrapper.findComponent( { name: 'CdxTabs' } ).vm.$emit( 'update:active', tab );
		await nextTick();
	}

	beforeEach( () => {
		window.scrollTo = jest.fn( ( x, y ) => setScrollY( y ) );
		setScrollY( 0 );
	} );

	afterEach( () => {
		window.scrollTo = originalScrollTo;
		setScrollY( 0 );
	} );

	it( 'shows the fragments and the generated text in two tabs', () => {
		const wrapper = renderAbstractLayoutTabs();

		const tabs = wrapper.findAllComponents( { name: 'CdxTab' } );
		expect( tabs.map( ( tab ) => tab.props( 'label' ) ) ).toEqual( [ 'Abstract Article', 'Generated text' ] );
		expect( tabs[ 0 ].findComponent( { name: 'wl-abstract-content' } ).exists() ).toBe( true );
		expect( tabs[ 1 ].findComponent( { name: 'wl-abstract-preview' } ).exists() ).toBe( true );
	} );

	it( 'shows the name of each widget in its tab only', () => {
		const wrapper = renderAbstractLayoutTabs();

		expect( wrapper.findComponent( { name: 'wl-abstract-content' } ).props( 'hideTitle' ) ).toBe( true );
		expect( wrapper.findComponent( { name: 'wl-abstract-preview' } ).props( 'hideTitle' ) ).toBe( true );
	} );

	it( 'passes edit to the fragments', () => {
		const wrapper = renderAbstractLayoutTabs( { edit: false } );

		expect( wrapper.findComponent( { name: 'wl-abstract-content' } ).props( 'edit' ) ).toBe( false );
	} );

	it( 'shows the language and the publish button above the tabs in edit mode', () => {
		const wrapper = renderAbstractLayoutTabs( { edit: true } );

		const toolbar = wrapper.find( '.ext-wikilambda-app-abstract-layout-tabs__toolbar' );
		expect( toolbar.findComponent( { name: 'wl-abstract-preview-language' } ).exists() ).toBe( true );
		expect( toolbar.findComponent( { name: 'wl-abstract-publish' } ).exists() ).toBe( true );
		expect( wrapper.findComponent( { name: 'wl-abstract-content' } ).props( 'hidePublish' ) ).toBe( true );
		expect( wrapper.findComponent( { name: 'wl-abstract-preview' } ).props( 'hideLanguage' ) ).toBe( true );
	} );

	it( 'shows only the language above the tabs in view mode', () => {
		const wrapper = renderAbstractLayoutTabs( { edit: false } );

		const toolbar = wrapper.find( '.ext-wikilambda-app-abstract-layout-tabs__toolbar' );
		expect( toolbar.findComponent( { name: 'wl-abstract-preview-language' } ).exists() ).toBe( true );
		expect( wrapper.findComponent( { name: 'wl-abstract-publish' } ).exists() ).toBe( false );
	} );

	it( 'opens on the fragments in edit mode', () => {
		const wrapper = renderAbstractLayoutTabs( { edit: true } );

		expect( wrapper.findComponent( { name: 'CdxTabs' } ).props( 'active' ) ).toBe( 'content' );
	} );

	it( 'opens on the generated text in view mode', () => {
		const wrapper = renderAbstractLayoutTabs( { edit: false } );

		expect( wrapper.findComponent( { name: 'CdxTabs' } ).props( 'active' ) ).toBe( 'preview' );
	} );

	it( 'shows the tab that the user selects', async () => {
		const wrapper = renderAbstractLayoutTabs();

		await selectTab( wrapper, 'preview' );

		expect( wrapper.findComponent( { name: 'CdxTabs' } ).props( 'active' ) ).toBe( 'preview' );
	} );

	it( 'opens a new tab no lower than the top of the tabs', async () => {
		const wrapper = renderAbstractLayoutTabs();
		jest.spyOn( wrapper.element, 'getBoundingClientRect' ).mockReturnValue( { top: -300 } );
		setScrollY( 500 );

		await selectTab( wrapper, 'preview' );

		// The tabs start at 500 - 300 = 200 in the page
		expect( window.scrollTo ).toHaveBeenCalledWith( 0, 200 );
	} );

	it( 'keeps the scroll position of each tab', async () => {
		const wrapper = renderAbstractLayoutTabs();
		jest.spyOn( wrapper.element, 'getBoundingClientRect' ).mockReturnValue( { top: 0 } );

		setScrollY( 800 );
		await selectTab( wrapper, 'preview' );
		setScrollY( 50 );
		await selectTab( wrapper, 'content' );
		expect( window.scrollTo ).toHaveBeenLastCalledWith( 0, 800 );

		await selectTab( wrapper, 'preview' );
		expect( window.scrollTo ).toHaveBeenLastCalledWith( 0, 50 );
	} );

	it( 'does nothing when the user selects the open tab', async () => {
		const wrapper = renderAbstractLayoutTabs();

		await selectTab( wrapper, 'content' );

		expect( window.scrollTo ).not.toHaveBeenCalled();
	} );
} );
