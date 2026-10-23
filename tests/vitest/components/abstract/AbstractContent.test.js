/*!
 * WikiLambda unit test suite for the AbstractContent component.
 *
 * @copyright 2020–
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import AbstractContent from '../../../../resources/ext.wikilambda.app/components/abstract/AbstractContent.vue';

describe( 'AbstractContent', () => {
	let store;

	const mockSections = [ {
		index: 0,
		fragments: [ 'Z89' ],
		fragmentsPath: 'abstractwiki.sections.Q8776414.fragments',
		isLede: true,
		labelData: { label: 'Abstract Wikipedia' },
		qid: 'Q8776414'
	} ];

	function renderAbstractContent( props = {} ) {
		return shallowMount( AbstractContent, {
			props: {
				edit: true,
				...props
			},
			global: {
				stubs: {
					'wl-widget-base': false,
					'wl-abstract-content-section': true,
					'wl-abstract-clone-notice': true,
					'wl-abstract-publish': false,
					'wl-publish-dialog': true,
					'wl-leave-editor-dialog': true,
					'cdx-button': false
				}
			}
		} );
	}

	beforeEach( () => {
		store = useMainStore();

		// Store state
		store.isDirty = true;
		store.getAbstractContentSections = mockSections;
		store.validateAbstractWikiContent = vi.fn().mockReturnValue( true );
		store.submitAbstractWikiContent = vi.fn();
		store.waitForRunningParsers = Promise.resolve();
	} );

	it( 'renders without errors', () => {
		const wrapper = renderAbstractContent();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-content' ).exists() ).toBe( true );
	} );

	it( 'renders one section component per section', () => {
		const wrapper = renderAbstractContent();

		const sections = wrapper.findAllComponents( { name: 'wl-abstract-content-section' } );

		expect( sections.length ).toBe( 1 );
		expect( sections[ 0 ].props( 'section' ) ).toEqual( mockSections[ 0 ] );
	} );

	it( 'does not show publish widget when edit=false', () => {
		const wrapper = renderAbstractContent( { edit: false } );

		expect( wrapper.findComponent( { name: 'wl-abstract-publish' } ).exists() ).toBe( false );
	} );

	it( 'shows publish widget when edit=true', () => {
		const wrapper = renderAbstractContent();

		expect( wrapper.findComponent( { name: 'wl-abstract-publish' } ).exists() ).toBe( true );
	} );

	it( 'shows the title', () => {
		const wrapper = renderAbstractContent();

		expect( wrapper.find( '.ext-wikilambda-app-widget-base__header-title' ).text() ).toBe( 'Abstract Article' );
	} );

	it( 'hides the title when the layout shows it', () => {
		const wrapper = renderAbstractContent( { hideTitle: true } );

		expect( wrapper.find( '.ext-wikilambda-app-widget-base__header-title' ).exists() ).toBe( false );
	} );

	it( 'keeps the header layout of a widget with an action in view mode', () => {
		const wrapper = renderAbstractContent( { edit: false } );

		expect( wrapper.find( '.ext-wikilambda-app-widget-base__header' ).classes() )
			.toContain( 'ext-wikilambda-app-widget-base__header--with-action' );
	} );

	it( 'does not show publish widget when the layout shows it', () => {
		const wrapper = renderAbstractContent( { hidePublish: true } );

		expect( wrapper.findComponent( { name: 'wl-abstract-publish' } ).exists() ).toBe( false );
	} );

	it( 'shows the copy notice when edit=true', () => {
		const wrapper = renderAbstractContent();

		expect( wrapper.findComponent( { name: 'wl-abstract-clone-notice' } ).exists() ).toBe( true );
	} );

	it( 'does not show the copy notice when edit=false', () => {
		const wrapper = renderAbstractContent( { edit: false } );

		expect( wrapper.findComponent( { name: 'wl-abstract-clone-notice' } ).exists() ).toBe( false );
	} );
} );
