/*!
 * WikiLambda unit test suite for the Abstract view.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
const { nextTick } = require( 'vue' );
const Constants = require( '../../../resources/ext.wikilambda.app/Constants.js' );
const useMainStore = require( '../../../resources/ext.wikilambda.app/store/index.js' );
const AbstractView = require( '../../../resources/ext.wikilambda.app/views/Abstract.vue' );
const { createJQueryAbstractCreateTitleMocks } = require( '../helpers/jqueryHelpers.js' );

describe( 'Abstract view', () => {
	let store;
	const originalWidth = window.innerWidth;

	// The view attaches a listener to the document, so every mounted view must
	// be taken down again. Otherwise a view from an earlier test still answers
	// events and makes later tests fail.
	let mountedWrappers = [];

	function renderAbstractView( options = {} ) {
		const wrapper = shallowMount( AbstractView, {
			global: {
				stubs: {
					'wl-abstract-title': true,
					'wl-abstract-layout-columns': true,
					'wl-abstract-layout-tabs': true
				}
			},
			...options
		} );
		mountedWrappers.push( wrapper );
		return wrapper;
	}

	/**
	 * Take a view down and stop tracking it.
	 *
	 * @param {Object} wrapper
	 * @return {undefined}
	 */
	function unmountAbstractView( wrapper ) {
		mountedWrappers = mountedWrappers.filter( ( tracked ) => tracked !== wrapper );
		wrapper.unmount();
	}

	beforeEach( () => {
		window.innerWidth = Constants.BREAKPOINTS.DESKTOP;
		store = useMainStore();

		store.getAbstractWikiId = null;
		store.getViewMode = false;
		store.isAbstractCreatePage = jest.fn().mockReturnValue( false );
		store.getItemLabelData = jest.fn().mockReturnValue( { isUntitled: true } );

		store.getUserLangZid = 'Z1002';
		store.getFallbackLanguageZids = [];
		store.getLanguageIsoCodeOfZLang = jest.fn();
		store.getLabelData = jest.fn();
		store.getZObjectByKeyPath = jest.fn();
		store.getZPersistentName = jest.fn();

		store.getSelectedFragment = undefined;
		store.setSelectedFragment = jest.fn();

		store.getInteractionData = {
			zobjectid: 'Q42',
			zobjecttype: 'abstractwiki',
			zlang: 'Z1002',
			action_source: 'abstractwiki'
		};
	} );

	afterEach( () => {
		mountedWrappers.splice( 0 ).forEach( ( wrapper ) => wrapper.unmount() );
		window.innerWidth = originalWidth;
	} );

	describe( 'Event logging', () => {
		it( 'emits view event when the page is in view mode', () => {
			store.getViewMode = true;

			renderAbstractView();

			expect( mw.testKitchen.getInstrument().send )
				.toHaveBeenCalledWith( 'view', store.getInteractionData );
		} );

		it( 'emits create event with no topic when the page has no topic yet', () => {
			store.isAbstractCreatePage = jest.fn().mockReturnValue( true );
			store.getInteractionData = {
				zobjecttype: 'abstractwiki',
				zlang: 'Z1002',
				action_source: 'abstractwiki'
			};

			renderAbstractView();

			expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith( 'create', {
				zobjecttype: 'abstractwiki',
				zlang: 'Z1002',
				action_source: 'abstractwiki',
				action_subtype: 'entry_no_topic'
			} );
		} );

		it( 'emits create event with the topic when the URL names it', () => {
			store.isAbstractCreatePage = jest.fn().mockReturnValue( true );
			store.getAbstractWikiId = 'Q42';

			renderAbstractView();

			expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith( 'create', {
				zobjectid: 'Q42',
				zobjecttype: 'abstractwiki',
				zlang: 'Z1002',
				action_source: 'abstractwiki',
				action_subtype: 'entry_with_topic'
			} );
		} );

		it( 'emits edit event when the page edits an existing abstract article', () => {
			renderAbstractView();

			expect( mw.testKitchen.getInstrument().send )
				.toHaveBeenCalledWith( 'edit', store.getInteractionData );
		} );
	} );

	it( 'renders without errors', () => {
		const wrapper = renderAbstractView();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-view' ).exists() ).toBe( true );
	} );

	it( 'shows title selector component when no qid is set', () => {
		store.getAbstractWikiId = null;

		const wrapper = renderAbstractView();

		expect( wrapper.findComponent( { name: 'wl-abstract-title' } ).exists() ).toBe( true );
		expect( wrapper.findComponent( { name: 'wl-abstract-layout-columns' } ).exists() ).toBe( false );
		expect( wrapper.findComponent( { name: 'wl-abstract-layout-tabs' } ).exists() ).toBe( false );
	} );

	it( 'shows the column layout when qid is set', () => {
		store.getAbstractWikiId = 'Q42';

		const wrapper = renderAbstractView();

		expect( wrapper.findComponent( { name: 'wl-abstract-title' } ).exists() ).toBe( false );
		expect( wrapper.findComponent( { name: 'wl-abstract-layout-columns' } ).exists() ).toBe( true );
	} );

	it( 'shows the tab layout below desktop width', () => {
		window.innerWidth = Constants.BREAKPOINTS.DESKTOP - 1;
		store.getAbstractWikiId = 'Q42';

		const wrapper = renderAbstractView();

		expect( wrapper.findComponent( { name: 'wl-abstract-layout-columns' } ).exists() ).toBe( false );
		expect( wrapper.findComponent( { name: 'wl-abstract-layout-tabs' } ).exists() ).toBe( true );
		expect( wrapper.findComponent( { name: 'wl-abstract-layout-tabs' } ).props( 'edit' ) ).toBe( true );
	} );

	it( 'passes edit=true when not in view mode', () => {
		store.getViewMode = false;
		store.getAbstractWikiId = 'Q42';

		const wrapper = renderAbstractView();

		expect( wrapper.findComponent( { name: 'wl-abstract-layout-columns' } ).props( 'edit' ) ).toBe( true );
	} );

	it( 'passes edit=false when in view mode', () => {
		store.getViewMode = true;
		store.getAbstractWikiId = 'Q42';

		const wrapper = renderAbstractView();

		expect( wrapper.findComponent( { name: 'wl-abstract-layout-columns' } ).props( 'edit' ) ).toBe( false );
	} );

	it( 'emits mounted event on mount', () => {
		const wrapper = renderAbstractView();

		expect( wrapper.emitted( 'mounted' ) ).toBeTruthy();
		expect( wrapper.emitted( 'mounted' ).length ).toBe( 1 );
	} );

	it( 'watcher updates create-page heading when qid is selected (DOM via usePageTitle)', async () => {
		const { $titleSpan } = createJQueryAbstractCreateTitleMocks( false );

		store.getAbstractWikiId = null;
		store.isAbstractCreatePage = jest.fn().mockReturnValue( true );
		store.getItemLabelData = jest.fn().mockReturnValue( undefined );

		const wrapper = renderAbstractView();

		// Label “arrives” before qid is committed so qidLabelData goes undefined → object.
		store.getItemLabelData.mockReturnValue( { label: 'Douglas Adams', isUntitled: false } );
		store.getAbstractWikiId = 'Q42';
		await nextTick();

		expect( $titleSpan.text ).toHaveBeenCalled();
		expect( wrapper.exists() ).toBe( true );
	} );

	it( 'watcher skips heading update when not on create-new-abstract page', async () => {
		const { $titleSpan } = createJQueryAbstractCreateTitleMocks( false );

		store.getAbstractWikiId = null;
		store.isAbstractCreatePage = jest.fn().mockReturnValue( false );
		store.getItemLabelData = jest.fn().mockReturnValue( undefined );

		const wrapper = renderAbstractView();

		store.getItemLabelData.mockReturnValue( { label: 'Douglas Adams', isUntitled: false } );
		store.getAbstractWikiId = 'Q42';
		await nextTick();

		expect( store.isAbstractCreatePage ).toHaveBeenCalled();
		expect( $titleSpan.text ).not.toHaveBeenCalled();
		expect( wrapper.exists() ).toBe( true );
	} );

	describe( 'clearing the fragment selection', () => {
		/**
		 * Send a key to the document, as the browser does when the focus is
		 * anywhere on the page.
		 *
		 * @param {string} key
		 * @return {undefined}
		 */
		function pressKey( key ) {
			document.dispatchEvent( new KeyboardEvent( 'keydown', { key: key } ) );
		}

		it( 'clears the selection on Escape', () => {
			store.getSelectedFragment = 'abstractwiki.sections.Q8776414.fragments.1';
			renderAbstractView();

			pressKey( 'Escape' );

			expect( store.setSelectedFragment ).toHaveBeenCalledWith( undefined );
		} );

		it( 'ignores Escape when no fragment is selected', () => {
			renderAbstractView();

			pressKey( 'Escape' );

			expect( store.setSelectedFragment ).not.toHaveBeenCalled();
		} );

		it( 'ignores other keys', () => {
			store.getSelectedFragment = 'abstractwiki.sections.Q8776414.fragments.1';
			renderAbstractView();

			pressKey( 'Enter' );

			expect( store.setSelectedFragment ).not.toHaveBeenCalled();
		} );

		it( 'stops listening after unmount', () => {
			store.getSelectedFragment = 'abstractwiki.sections.Q8776414.fragments.1';
			const wrapper = renderAbstractView();

			unmountAbstractView( wrapper );
			pressKey( 'Escape' );

			expect( store.setSelectedFragment ).not.toHaveBeenCalled();
		} );
	} );
} );
