/*!
 * WikiLambda unit test suite for the AbstractContentReorderCard component.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
const createLabelDataMock = require( '../../helpers/getterHelpers.js' ).createLabelDataMock;
const useMainStore = require( '../../../../resources/ext.wikilambda.app/store/index.js' );
const AbstractContentReorderCard = require( '../../../../resources/ext.wikilambda.app/components/abstract/AbstractContentReorderCard.vue' );

const keyPath = 'abstractwiki.sections.Q8776414.fragments.1';
const fragmentHash = 'somegood#';
const fragmentCall = {
	Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
	Z7K1: { Z1K1: 'Z9', Z9K1: 'Z444' }
};

describe( 'AbstractContentReorderCard', () => {
	let store;

	function renderCard( props = {} ) {
		return shallowMount( AbstractContentReorderCard, {
			props: {
				keyPath,
				fragment: fragmentCall,
				fragmentHash,
				...props
			}
		} );
	}

	/**
	 * @param {string} html
	 */
	function setGeneratedText( html ) {
		store.getFragmentPreview = jest.fn().mockReturnValue( { hasError: false, html } );
	}

	beforeEach( () => {
		store = useMainStore();
		store.getFragmentPreview = jest.fn().mockReturnValue( undefined );
		store.getPreviewLanguageZid = 'Z1002';
		store.getLabelDataForLangCode = jest.fn().mockReturnValue( { langCode: 'en', langDir: 'ltr' } );
		store.getLabelData = createLabelDataMock( {
			Z444: 'capital of country'
		} );
	} );

	/**
	 * @param {Object} wrapper
	 * @return {Object} the function call of the card
	 */
	function getFunctionCall( wrapper ) {
		return wrapper.findComponent( { name: 'wl-z-object-to-string' } );
	}

	it( 'shows the generated text and the function call of the fragment', () => {
		setGeneratedText( '<p>Paris is the <a href="/wiki/Q142">capital</a> of France.</p>' );

		const wrapper = renderCard();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__title' ).text() )
			.toBe( 'Paris is the capital of France.' );
		expect( getFunctionCall( wrapper ).props() ).toEqual( expect.objectContaining( {
			keyPath,
			objectValue: fragmentCall,
			edit: false,
			plain: true
		} ) );
		expect( wrapper.find( 'a' ).exists() ).toBe( false );
	} );

	it( 'leaves the notes of the references out of the generated text', () => {
		setGeneratedText( '<p>Paris is the capital of France.<sup class="ext-wikilambda-reference">Source</sup></p>' );

		const wrapper = renderCard();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__title' ).text() )
			.toBe( 'Paris is the capital of France.' );
	} );

	it( 'shows the image of a fragment that generates an image and no text', () => {
		setGeneratedText( '<figure><img src="/images/eiffel.jpg" alt="Eiffel tower"></figure>' );

		const wrapper = renderCard();

		const thumbnail = wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__thumbnail' );
		expect( thumbnail.attributes( 'src' ) ).toBe( '/images/eiffel.jpg' );
		expect( thumbnail.attributes( 'alt' ) ).toBe( '' );
		// The browser must not drag the image in place of the card
		expect( thumbnail.attributes( 'draggable' ) ).toBe( 'false' );
		const title = wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__title' );
		expect( title.text() ).toBe( 'Image' );
		// "Image" is in the language of the interface
		expect( title.attributes( 'lang' ) ).toBeUndefined();
	} );

	it( 'shows the generated text in the preview language', () => {
		setGeneratedText( '<p>باريس عاصمة فرنسا.</p>' );
		store.getPreviewLanguageZid = 'Z1001';
		store.getLabelDataForLangCode = jest.fn().mockReturnValue( { langCode: 'ar', langDir: 'rtl' } );

		const wrapper = renderCard();

		const title = wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__title' );
		expect( store.getLabelDataForLangCode ).toHaveBeenCalledWith( 'Z1001' );
		expect( title.attributes( 'lang' ) ).toBe( 'ar' );
		expect( title.attributes( 'dir' ) ).toBe( 'rtl' );
	} );

	it( 'shows that a fragment has no render yet', () => {
		const wrapper = renderCard();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__missing' ).text() )
			.toBe( 'Missing' );
		expect( wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__title' ).exists() ).toBe( false );
		expect( getFunctionCall( wrapper ).exists() ).toBe( true );
	} );

	it( 'shows that the render of a fragment waits', () => {
		store.getFragmentPreview = jest.fn().mockReturnValue( { isPending: true } );

		const wrapper = renderCard();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__missing' ).text() )
			.toBe( 'Pending' );
	} );

	it( 'shows that the fragment renders', () => {
		store.getFragmentPreview = jest.fn().mockReturnValue( { isLoading: true } );

		const wrapper = renderCard();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__loading' ).exists() ).toBe( true );
	} );

	it( 'shows the error of a fragment that failed to render', () => {
		store.getFragmentPreview = jest.fn().mockReturnValue( {
			hasError: true,
			error: { text: 'The function call failed.' }
		} );
		store.getHtmlErrorMessage = jest.fn().mockReturnValue( null );
		store.getFunctionCallLink = jest.fn().mockReturnValue( null );

		const wrapper = renderCard();

		const message = wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__message-text' );
		expect( message.text() ).toBe( 'The function call failed.' );
	} );

	it( 'shows a busy rendering service as a notice, not as an error', () => {
		store.getFragmentPreview = jest.fn().mockReturnValue( {
			hasError: true,
			isUnavailable: true,
			error: { type: 'notice', text: 'The rendering service is busy right now.' }
		} );
		store.getHtmlErrorMessage = jest.fn().mockReturnValue( null );

		const wrapper = renderCard();

		const message = wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__message' );
		expect( message.classes() ).toContain( 'ext-wikilambda-app-abstract-content-reorder-card__message--notice' );
		expect( message.findComponent( { name: 'CdxIcon' } ).props( 'icon' ) ).toBe( '<path data-testid="mock-icon-cdxIconInfo"/>' );
	} );

	it( 'shows nothing above the function call for a fragment that generates no text', () => {
		setGeneratedText( '<p> </p>' );

		const wrapper = renderCard();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__title' ).exists() ).toBe( false );
		expect( getFunctionCall( wrapper ).exists() ).toBe( true );
	} );

	it( 'starts a drag on the handle', async () => {
		const wrapper = renderCard();

		await wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__handle' ).trigger( 'pointerdown' );

		expect( wrapper.emitted( 'dragstart' ) ).toHaveLength( 1 );
	} );

	it( 'starts a drag that waits for a long press on the rest of the card', async () => {
		const wrapper = renderCard();

		await wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__summary' ).trigger( 'pointerdown' );

		expect( wrapper.emitted( 'holdstart' ) ).toHaveLength( 1 );
		expect( wrapper.emitted( 'dragstart' ) ).toBeUndefined();
	} );

	it( 'stops a long press on the handle from selecting text', () => {
		const wrapper = renderCard();

		const event = new Event( 'touchstart', { bubbles: true, cancelable: true } );
		wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__handle' ).element.dispatchEvent( event );

		expect( event.defaultPrevented ).toBe( true );
	} );

	it( 'asks to be selected when the user taps it', async () => {
		const wrapper = renderCard();

		await wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__summary' ).trigger( 'click' );

		expect( wrapper.emitted( 'select' ) ).toHaveLength( 1 );
	} );

	it( 'shows that it is selected, also to screen readers', () => {
		const wrapper = renderCard( { selected: true } );

		expect( wrapper.classes() ).toContain( 'ext-wikilambda-app-abstract-content-reorder-card--selected' );
		expect( wrapper.find( '.ext-wikilambda-app-abstract-content-reorder-card__summary' ).attributes( 'aria-pressed' ) )
			.toBe( 'true' );
	} );

	it( 'lifts while the user drags it', () => {
		const wrapper = renderCard( { dragged: true } );

		expect( wrapper.classes() ).toContain( 'ext-wikilambda-app-abstract-content-reorder-card--dragged' );
	} );
} );
