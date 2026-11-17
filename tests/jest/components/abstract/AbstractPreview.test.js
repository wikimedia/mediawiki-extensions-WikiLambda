/*!
 * WikiLambda unit test suite for the AbstractPreview component.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
const useMainStore = require( '../../../../resources/ext.wikilambda.app/store/index.js' );
const AbstractPreview = require( '../../../../resources/ext.wikilambda.app/components/abstract/AbstractPreview.vue' );

const ledeQid = 'Q8776414';
const biblioQid = 'Q1631107';

const benjaminType = { Z1K1: 'Z9', Z9K1: 'Z89' };
const fragmentCall = {
	Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
	Z7K1: { Z1K1: 'Z9', Z9K1: 'Z444' }
};

const sections = [ {
	index: 0,
	qid: ledeQid,
	isLede: true,
	labelData: { label: 'Lead paragraph' },
	fragments: [ benjaminType, fragmentCall, fragmentCall ],
	fragmentsPath: `abstractwiki.sections.${ ledeQid }.fragments`
}, {
	index: 1,
	qid: biblioQid,
	isLede: false,
	labelData: { label: 'Bibliography' },
	fragments: [ benjaminType, fragmentCall ],
	fragmentsPath: `abstractwiki.sections.${ biblioQid }.fragments`
} ];

describe( 'AbstractPreview', () => {
	let store;
	let mountedWrapper;

	function renderPreview( props = {} ) {
		mountedWrapper = shallowMount( AbstractPreview, {
			props,
			global: {
				stubs: {
					'wl-widget-base': false,
					'wl-abstract-preview-section': false,
					'wl-abstract-preview-fragment': true
				}
			}
		} );
		return mountedWrapper;
	}

	beforeEach( () => {
		store = useMainStore();

		store.getAbstractContentSections = sections;
		store.getAbstractWikiId = 'Q42';
		store.getUserLangZid = 'Z1002';
		store.getPreviewLanguageZid = 'Z1002';
		store.getLabelData = jest.fn().mockReturnValue( { label: 'English' } );
		store.getLabelDataForLangCode = jest.fn().mockReturnValue( { langCode: 'en', langDir: 'ltr' } );
		store.getItemLabelData = jest.fn().mockImplementation( ( id ) => ( id === 'Q42' ) ? { label: 'Douglas Adams' } : undefined );
		store.getLanguageIsoCodeOfZLang = jest.fn().mockReturnValue( 'en' );
		store.fetchItemLabelInLanguage = jest.fn();
		store.setPreviewLanguageZid = jest.fn();
		store.getInteractionData = {
			zobjectid: 'Q42',
			zobjecttype: 'abstractwiki',
			zlang: 'Z1002',
			action_source: 'abstractwiki'
		};
	} );

	it( 'emits preview event when the preview language changes', () => {
		const wrapper = renderPreview();

		wrapper.findComponent( { name: 'wl-z-object-selector' } ).vm.$emit( 'select-item', 'Z1003' );

		expect( store.setPreviewLanguageZid ).toHaveBeenCalledWith( 'Z1003' );
		expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith( 'preview', {
			zobjectid: 'Q42',
			zobjecttype: 'abstractwiki',
			zlang: 'Z1002',
			action_source: 'abstractwiki',
			action_subtype: 'language_selected'
		} );
	} );

	afterEach( () => {
		if ( mountedWrapper ) {
			mountedWrapper.unmount();
			mountedWrapper = undefined;
		}
	} );

	it( 'renders without errors', () => {
		const wrapper = renderPreview();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-preview' ).exists() ).toBe( true );
	} );

	it( 'renders preview header with language label', () => {
		const wrapper = renderPreview();

		expect( wrapper.text() ).toContain( 'Generated text' );
	} );

	it( 'hides the header title when the layout shows it', () => {
		const wrapper = renderPreview( { hideTitle: true } );

		expect( wrapper.find( '.ext-wikilambda-app-widget-base__header-title' ).exists() ).toBe( false );
		expect( wrapper.findComponent( { name: 'wl-z-object-selector' } ).exists() ).toBe( true );
	} );

	it( 'renders abstract title', () => {
		const wrapper = renderPreview();

		const title = wrapper.find( 'h1' );
		expect( title.exists() ).toBe( true );
		expect( title.text() ).toBe( 'Douglas Adams' );
	} );

	it( 'renders one preview section per section in store', () => {
		const wrapper = renderPreview();

		const sectionElements = wrapper.findAll( '.ext-wikilambda-app-abstract-preview__section' );

		expect( sectionElements.length ).toBe( 2 );
	} );

	it( 'renders section headings only for non-lede sections', () => {
		const wrapper = renderPreview();

		const headings = wrapper.findAll( 'h2' );

		expect( headings.length ).toBe( 1 );
		expect( headings[ 0 ].text() ).toBe( 'Bibliography' );
	} );

	it( 'renders preview fragments excluding the benjamin type item', () => {
		const wrapper = renderPreview();

		const fragments = wrapper.findAllComponents( { name: 'wl-abstract-preview-fragment' } );

		expect( fragments.length ).toBe( 3 );
	} );

	it( 'passes correct props to preview fragments', () => {
		const wrapper = renderPreview();

		const fragments = wrapper.findAllComponents( { name: 'wl-abstract-preview-fragment' } );

		// Two fragments for first section
		expect( fragments[ 0 ].props( 'keyPath' ) ).toBe( `abstractwiki.sections.${ ledeQid }.fragments.1` );
		expect( fragments[ 1 ].props( 'keyPath' ) ).toBe( `abstractwiki.sections.${ ledeQid }.fragments.2` );
		// One fragment for second section
		expect( fragments[ 2 ].props( 'keyPath' ) ).toBe( `abstractwiki.sections.${ biblioQid }.fragments.1` );
	} );

	it( 'makes the preview scroller reachable and named for assistive technology', () => {
		const wrapper = renderPreview();
		const scroller = wrapper.find( '.ext-wikilambda-app-abstract-preview__scroller' );

		expect( scroller.exists() ).toBe( true );
		expect( scroller.attributes( 'tabindex' ) ).toBe( '0' );
		expect( scroller.attributes( 'role' ) ).toBe( 'group' );
		expect( scroller.attributes( 'aria-label' ) ).toBe( 'Generated text' );
	} );

	it( 'keeps the preview body inside the scroller, so the highlight overlay spans its full height', () => {
		const wrapper = renderPreview();
		const body = wrapper.find(
			'.ext-wikilambda-app-abstract-preview__scroller > .ext-wikilambda-app-abstract-preview__body'
		);

		expect( body.exists() ).toBe( true );
	} );

	it( 'sets lang and dir attributes in preview body from selected preview language', () => {
		store.getPreviewLanguageZid = 'Z11926';
		store.getLabelDataForLangCode = jest.fn().mockReturnValue( {
			langCode: 'he',
			langDir: 'rtl'
		} );

		const wrapper = renderPreview();
		const body = wrapper.find( '.ext-wikilambda-app-abstract-preview__body' );

		expect( body.attributes( 'lang' ) ).toBe( 'he' );
		expect( body.attributes( 'dir' ) ).toBe( 'rtl' );
		expect( store.getLabelDataForLangCode ).toHaveBeenCalledWith( 'Z11926' );
	} );

	it( 'requests each section again when the preview language changes', async () => {
		store.fetchSectionPreview = jest.fn();
		const wrapper = renderPreview();
		expect( store.fetchSectionPreview ).toHaveBeenCalledTimes( 2 );

		store.getPreviewLanguageZid = 'Z1001';
		await wrapper.vm.$nextTick();

		expect( store.fetchSectionPreview ).toHaveBeenCalledTimes( 4 );
	} );

	it( 'does not fetch the topic item label on mount', () => {
		// The initial item fetch already requests it in the interface language
		renderPreview();

		expect( store.fetchItemLabelInLanguage ).not.toHaveBeenCalled();
	} );

	it( 'fetches the topic item label again when the preview language changes', async () => {
		const wrapper = renderPreview();
		store.getLanguageIsoCodeOfZLang = jest.fn().mockReturnValue( 'ar' );

		store.getPreviewLanguageZid = 'Z1001';
		await wrapper.vm.$nextTick();

		expect( store.getLanguageIsoCodeOfZLang ).toHaveBeenCalledWith( 'Z1001' );
		expect( store.fetchItemLabelInLanguage ).toHaveBeenCalledWith( { id: 'Q42', langCode: 'ar' } );
	} );

	it( 'waits for the selected ZLanguage before fetching the topic item label', async () => {
		const wrapper = renderPreview();
		// ZLanguage object not fetched yet, so the ZID is returned
		store.getLanguageIsoCodeOfZLang = jest.fn().mockImplementation( ( zid ) => zid );

		store.getPreviewLanguageZid = 'Z1830';
		await wrapper.vm.$nextTick();

		expect( store.fetchItemLabelInLanguage ).not.toHaveBeenCalled();

		// ZLanguage object is now fetched
		store.getLanguageIsoCodeOfZLang = jest.fn().mockReturnValue( 'ja' );
		await wrapper.vm.$nextTick();

		expect( store.fetchItemLabelInLanguage ).toHaveBeenCalledTimes( 1 );
		expect( store.fetchItemLabelInLanguage ).toHaveBeenCalledWith( { id: 'Q42', langCode: 'ja' } );
	} );

	it( 'fetches the selected ZLanguage object and sets it as the preview language', () => {
		const wrapper = renderPreview();

		wrapper.findComponent( { name: 'wl-z-object-selector' } ).vm.$emit( 'select-item', 'Z1830' );

		expect( store.fetchZids ).toHaveBeenCalledWith( { zids: [ 'Z1830' ] } );
		expect( store.setPreviewLanguageZid ).toHaveBeenCalledWith( 'Z1830' );
	} );
} );
