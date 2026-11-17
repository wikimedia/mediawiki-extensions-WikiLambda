/*!
 * WikiLambda unit test suite for the AbstractLayoutTabs component.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
const { defineComponent, h, nextTick, ref } = require( 'vue' );
const useFragmentSelection = require( '../../../../resources/ext.wikilambda.app/composables/useFragmentSelection.js' );
const useMainStore = require( '../../../../resources/ext.wikilambda.app/store/index.js' );
const AbstractLayoutTabs = require( '../../../../resources/ext.wikilambda.app/components/abstract/AbstractLayoutTabs.vue' );

describe( 'AbstractLayoutTabs', () => {
	const originalScrollTo = window.scrollTo;
	let store;

	const keyPath = 'abstractwiki.sections.Q8776414.fragments.3';

	// The place on the screen of the content of the fragment in each column
	let fragmentRects;

	/**
	 * A column with one fragment, which uses the real useFragmentSelection.
	 *
	 * @param {string} name
	 * @param {string} column
	 * @return {Object}
	 */
	function columnStub( name, column ) {
		const Fragment = defineComponent( {
			name: 'test-fragment',
			setup() {
				const elementRef = ref( null );
				useFragmentSelection( () => keyPath, elementRef, column );
				return () => h( 'div', { ref: elementRef, 'data-column': column } );
			}
		} );
		return defineComponent( {
			name,
			props: {
				edit: { type: Boolean, default: false },
				hideTitle: { type: Boolean, default: false },
				hideLanguage: { type: Boolean, default: false },
				hidePublish: { type: Boolean, default: false }
			},
			setup() {
				return () => h( Fragment );
			}
		} );
	}

	function renderAbstractLayoutTabs( props = {} ) {
		return shallowMount( AbstractLayoutTabs, {
			props: {
				edit: true,
				...props
			},
			global: {
				stubs: {
					'cdx-tabs': false,
					'cdx-tab': false,
					'test-fragment': false,
					'wl-abstract-content': columnStub( 'wl-abstract-content', 'content' ),
					'wl-abstract-preview': columnStub( 'wl-abstract-preview', 'preview' )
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
		store = useMainStore();
		store.getSelectedFragment = undefined;
		fragmentRects = { content: { top: 0, height: 0 }, preview: { top: 0, height: 0 } };
		jest.spyOn( document, 'createRange' ).mockImplementation( () => {
			let measured;
			return {
				selectNodeContents: ( node ) => {
					measured = node;
				},
				getBoundingClientRect: () => fragmentRects[ measured.dataset.column ]
			};
		} );
	} );

	afterEach( () => {
		window.scrollTo = originalScrollTo;
		setScrollY( 0 );
		jest.restoreAllMocks();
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

	it( 'lets the toolbar and the tab bar scroll away in reorder mode', async () => {
		const wrapper = renderAbstractLayoutTabs();
		const reordering = 'ext-wikilambda-app-abstract-layout-tabs--reordering';
		expect( wrapper.classes() ).not.toContain( reordering );

		store.getReorderingSection = 'abstractwiki.sections.Q8776414.fragments';
		await nextTick();
		expect( wrapper.classes() ).toContain( reordering );

		store.getReorderingSection = undefined;
		await nextTick();
		expect( wrapper.classes() ).not.toContain( reordering );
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

	describe( 'selected fragment', () => {
		it( 'opens the generated text with the selected fragment in the middle of the screen', async () => {
			const wrapper = renderAbstractLayoutTabs( { edit: true } );
			store.getSelectedFragment = keyPath;
			fragmentRects.preview = { top: 1000, height: 100 };

			await selectTab( wrapper, 'preview' );
			await nextTick();

			expect( window.scrollTo ).toHaveBeenLastCalledWith( 0, 1000 - ( window.innerHeight - 100 ) / 2 );
		} );

		it( 'opens the fragments with the selected fragment in the middle of the screen', async () => {
			const wrapper = renderAbstractLayoutTabs( { edit: false } );
			store.getSelectedFragment = keyPath;
			fragmentRects.content = { top: 1000, height: 100 };

			await selectTab( wrapper, 'content' );
			await nextTick();

			expect( window.scrollTo ).toHaveBeenLastCalledWith( 0, 1000 - ( window.innerHeight - 100 ) / 2 );
		} );

		it( 'shows the top of a fragment that is taller than the screen under the toolbar and the tab bar', async () => {
			const wrapper = renderAbstractLayoutTabs();
			Object.defineProperty( wrapper.find( '.ext-wikilambda-app-abstract-layout-tabs__toolbar' ).element, 'offsetHeight', { value: 48 } );
			Object.defineProperty( wrapper.find( '.cdx-tabs__header' ).element, 'offsetHeight', { value: 45 } );
			store.getSelectedFragment = keyPath;
			fragmentRects.preview = { top: 1000, height: window.innerHeight * 2 };

			await selectTab( wrapper, 'preview' );
			await nextTick();

			expect( window.scrollTo ).toHaveBeenLastCalledWith( 0, 1000 - 48 - 45 );
		} );

		it( 'does not show a fragment that is not selected', async () => {
			const wrapper = renderAbstractLayoutTabs();
			jest.spyOn( wrapper.element, 'getBoundingClientRect' ).mockReturnValue( { top: 0 } );
			store.getSelectedFragment = 'abstractwiki.sections.Q8776414.fragments.4';
			fragmentRects.preview = { top: 1000, height: 100 };

			await selectTab( wrapper, 'preview' );
			await nextTick();

			expect( window.scrollTo ).toHaveBeenLastCalledWith( 0, 0 );
		} );

		it( 'opens a tab where the user left it when the selection did not change', async () => {
			const wrapper = renderAbstractLayoutTabs();
			jest.spyOn( wrapper.element, 'getBoundingClientRect' ).mockReturnValue( { top: 0 } );
			store.getSelectedFragment = keyPath;
			fragmentRects.preview = { top: 1000, height: 100 };

			await selectTab( wrapper, 'preview' );
			setScrollY( 300 );
			await selectTab( wrapper, 'content' );
			await selectTab( wrapper, 'preview' );
			await nextTick();

			expect( window.scrollTo ).toHaveBeenLastCalledWith( 0, 300 );
		} );

		it( 'opens a tab where the user left it when the selected fragment shows nothing', async () => {
			const wrapper = renderAbstractLayoutTabs();
			jest.spyOn( wrapper.element, 'getBoundingClientRect' ).mockReturnValue( { top: 0 } );
			store.getSelectedFragment = keyPath;

			await selectTab( wrapper, 'preview' );
			await nextTick();

			expect( window.scrollTo ).toHaveBeenLastCalledWith( 0, 0 );
		} );
	} );
} );
