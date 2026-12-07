/*!
 * WikiLambda unit test suite for the AbstractPublish component.
 *
 * @copyright 2020–
 * @license MIT
 */
'use strict';

const { shallowMount } = require( '@vue/test-utils' );
const { waitFor } = require( '@testing-library/vue' );
const useMainStore = require( '../../../../resources/ext.wikilambda.app/store/index.js' );
const AbstractPublish = require( '../../../../resources/ext.wikilambda.app/components/abstract/AbstractPublish.vue' );
const ApiError = require( '../../../../resources/ext.wikilambda.app/store/classes/ApiError.js' );

describe( 'AbstractPublish', () => {
	let store;

	beforeEach( () => {
		store = useMainStore();
		store.isDirty = true;
		store.getReorderingSection = undefined;
		store.validateAbstractWikiContent = jest.fn().mockReturnValue( true );
		store.submitAbstractWikiContent = jest.fn();
		store.clearErrors = jest.fn();
		store.setError = jest.fn();
		store.waitForRunningParsers = Promise.resolve();
		store.getInteractionData = {
			zobjectid: 'Q42',
			zobjecttype: 'abstractwiki',
			zlang: 'Z1002',
			action_source: 'abstractwiki'
		};
		jest.spyOn( window, 'addEventListener' ).mockImplementation( () => {} );
		jest.spyOn( window, 'removeEventListener' ).mockImplementation( () => {} );
	} );

	afterEach( () => {
		window.addEventListener.mockRestore();
		window.removeEventListener.mockRestore();
	} );

	function renderAbstractPublish() {
		return shallowMount( AbstractPublish, {
			global: {
				renderStubDefaultSlot: true,
				stubs: {
					'wl-publish-dialog': true,
					'wl-leave-editor-dialog': true
				}
			}
		} );
	}

	it( 'renders without errors', () => {
		const wrapper = renderAbstractPublish();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-publish' ).exists() ).toBe( true );
	} );

	describe( 'Event logging', () => {
		it( 'emits cancel event when the user leaves the page', async () => {
			// Leave at once, with no confirmation dialog
			store.isDirty = false;

			renderAbstractPublish();

			// The leave-editor composable adds its click handler to the window,
			// which the test replaces with a mock. Take the handler from the mock.
			const [ , handleClickAway ] = window.addEventListener.mock.calls
				.find( ( [ eventName ] ) => eventName === 'click' );

			const link = document.createElement( 'a' );
			link.href = 'https://example.com/leave';

			handleClickAway( { target: link, button: 0, preventDefault: jest.fn() } );

			await waitFor( () => expect( mw.testKitchen.getInstrument().send )
				.toHaveBeenCalledWith( 'cancel', store.getInteractionData ) );
		} );
	} );

	it( 'disables publish button when content is not dirty', () => {
		store.isDirty = false;

		const wrapper = renderAbstractPublish();

		const publishButton = wrapper.find( '.ext-wikilambda-app-abstract-publish__publish' );
		expect( publishButton.exists() ).toBe( true );
		expect( publishButton.attributes( 'disabled' ) ).toBeDefined();
	} );

	it( 'enables publish button when content is dirty', () => {
		store.isDirty = true;

		const wrapper = renderAbstractPublish();

		const publishButton = wrapper.find( '.ext-wikilambda-app-abstract-publish__publish' );
		expect( publishButton.exists() ).toBe( true );
		expect( publishButton.attributes( 'disabled' ) ).not.toBe( 'true' );
	} );

	it( 'disables publish button while a section is in reorder mode', () => {
		store.isDirty = true;
		store.getReorderingSection = 'abstractwiki.sections.Q8776414.fragments';

		const wrapper = renderAbstractPublish();

		const publishButton = wrapper.find( '.ext-wikilambda-app-abstract-publish__publish' );
		expect( publishButton.attributes( 'disabled' ) ).toBe( 'true' );
	} );

	it( 'enables publish button if oldid', () => {
		store.isDirty = false;
		store.isCreateNewPage = false;
		store.getQueryParams = {
			oldid: '12345'
		};

		const wrapper = renderAbstractPublish();

		const publishButton = wrapper.find( '.ext-wikilambda-app-abstract-publish__publish' );
		expect( publishButton.exists() ).toBe( true );
		expect( publishButton.attributes( 'disabled' ) ).not.toBe( 'true' );
	} );

	it( 'enables publish button if the undo content loaded', () => {
		store.isDirty = false;
		store.isCreateNewPage = false;
		store.getQueryParams = {
			undo: '12345',
			undoafter: '12344'
		};
		store.getWikilambdaConfig = { undo: { rev: 12345, after: 12344 } };

		const wrapper = renderAbstractPublish();

		const publishButton = wrapper.find( '.ext-wikilambda-app-abstract-publish__publish' );
		expect( publishButton.attributes( 'disabled' ) ).toBe( 'false' );
	} );

	it( 'disables publish button if the undo failed', () => {
		store.isDirty = false;
		store.isCreateNewPage = false;
		store.getQueryParams = {
			undo: '12345',
			undoafter: '12344'
		};
		store.getWikilambdaConfig = {};

		const wrapper = renderAbstractPublish();

		const publishButton = wrapper.find( '.ext-wikilambda-app-abstract-publish__publish' );
		expect( publishButton.attributes( 'disabled' ) ).toBe( 'true' );
	} );

	it( 'opens publish dialog when clicking publish and content is valid', async () => {
		const wrapper = renderAbstractPublish();

		const publishDialog = wrapper.findComponent( { name: 'wl-publish-dialog' } );
		expect( publishDialog.props( 'showDialog' ) ).toBe( false );

		const publishButton = wrapper.find( '.ext-wikilambda-app-abstract-publish__publish' );
		publishButton.trigger( 'click' );

		await waitFor( () => expect( publishDialog.props( 'showDialog' ) ).toBe( true ) );
	} );

	it( 'sets a publish warning before opening dialog when there are empty reference errors', async () => {
		store.getErrorPaths = [ 'abstractwiki.sections.Q8776414.fragments.2.Z12781K2' ];
		store.getErrors = jest.fn().mockReturnValue( [ { messageKey: 'wikilambda-empty-reference-warning' } ] );
		store.setError = jest.fn();

		const wrapper = renderAbstractPublish();
		const publishButton = wrapper.find( '.ext-wikilambda-app-abstract-publish__publish' );
		publishButton.trigger( 'click' );

		await waitFor( () => {
			expect( store.setError ).toHaveBeenCalledWith( {
				errorId: 'main',
				errorMessageKey: 'wikilambda-empty-references-publish-warning',
				errorType: 'warning'
			} );
			expect( wrapper.findComponent( { name: 'wl-publish-dialog' } ).props( 'showDialog' ) ).toBe( true );
		} );
	} );

	it( 'does not open publish dialog if content validation fails', async () => {
		store.validateAbstractWikiContent.mockReturnValue( false );

		const wrapper = renderAbstractPublish();

		const publishDialog = wrapper.findComponent( { name: 'wl-publish-dialog' } );
		expect( publishDialog.props( 'showDialog' ) ).toBe( false );

		const publishButton = wrapper.find( '.ext-wikilambda-app-abstract-publish__publish' );
		publishButton.trigger( 'click' );

		await Promise.resolve();

		expect( publishDialog.props( 'showDialog' ) ).toBe( false );
	} );

	describe( 'CAPTCHA', () => {
		const captchaData = { type: 'hcaptcha', key: 'sitekey' };
		const captchaFields = { captchaid: '', captchaword: 'token' };
		let captchaWidget;

		beforeEach( () => {
			captchaWidget = {
				captchaRendered: false,
				updateForFailure: jest.fn().mockResolvedValue( false ),
				renderCaptcha: jest.fn( () => {
					captchaWidget.captchaRendered = true;
					return Promise.resolve();
				} ),
				getCaptchaDataForSubmission: jest.fn().mockResolvedValue( captchaFields )
			};
			const CaptchaWidget = jest.fn( () => captchaWidget );
			mw.libs = { confirmEdit: { CaptchaWidget } };
		} );

		afterEach( () => {
			delete mw.libs;
		} );

		function getDialog( wrapper ) {
			return wrapper.findComponent( { name: 'wl-publish-dialog' } );
		}

		function failWithCaptcha( wrapper ) {
			const error = new ApiError( 'edit-failure', { edit: { result: 'Failure', captcha: captchaData } } );
			return getDialog( wrapper ).props( 'errorCallback' )( error );
		}

		it( 'renders the CAPTCHA that the server asks for', async () => {
			const wrapper = renderAbstractPublish();

			await failWithCaptcha( wrapper );

			expect( mw.loader.using ).toHaveBeenCalledWith( 'ext.confirmEdit.CaptchaWidget' );
			expect( mw.libs.confirmEdit.CaptchaWidget ).toHaveBeenCalledWith( {
				container: wrapper.vm.captchaContainer,
				interfaceName: 'abstractwikipedia'
			} );
			expect( wrapper.vm.captchaContainer ).toBeInstanceOf( HTMLDivElement );
			expect( captchaWidget.updateForFailure ).toHaveBeenCalledWith( captchaData );
			expect( captchaWidget.renderCaptcha ).toHaveBeenCalled();
			expect( store.setError ).toHaveBeenCalledWith( expect.objectContaining( {
				errorId: 'main',
				errorType: 'warning'
			} ) );
		} );

		it( 'sends the edit without CAPTCHA fields before the server asks for them', async () => {
			const wrapper = renderAbstractPublish();

			await getDialog( wrapper ).props( 'submitAction' )( { summary: 'summary' } );

			expect( store.submitAbstractWikiContent ).toHaveBeenCalledWith( {
				summary: 'summary',
				captcha: undefined
			} );
		} );

		it( 'sends the CAPTCHA fields with the next edit', async () => {
			const wrapper = renderAbstractPublish();
			await failWithCaptcha( wrapper );

			await getDialog( wrapper ).props( 'submitAction' )( { summary: 'summary' } );

			expect( captchaWidget.getCaptchaDataForSubmission ).toHaveBeenCalled();
			expect( store.submitAbstractWikiContent ).toHaveBeenCalledWith( {
				summary: 'summary',
				captcha: captchaFields
			} );
		} );

		it( 'resets the CAPTCHA after a failure for a different reason', async () => {
			const wrapper = renderAbstractPublish();
			await failWithCaptcha( wrapper );
			captchaWidget.updateForFailure.mockClear();

			await getDialog( wrapper ).props( 'errorCallback' )(
				new ApiError( 'some-error', { error: { info: 'Some error' } } )
			);

			expect( captchaWidget.updateForFailure ).toHaveBeenCalledWith( undefined );
			expect( store.setError ).toHaveBeenLastCalledWith( {
				errorId: 'main',
				errorType: 'error',
				errorMessage: 'Some error'
			} );
		} );

		it( 'does not load the CAPTCHA widget for other failures', async () => {
			const wrapper = renderAbstractPublish();

			await getDialog( wrapper ).props( 'errorCallback' )(
				new ApiError( 'some-error', { error: { info: 'Some error' } } )
			);

			expect( mw.libs.confirmEdit.CaptchaWidget ).not.toHaveBeenCalled();
		} );

		it( 'shows the save error when the CAPTCHA does not load', async () => {
			mw.loader.using.mockRejectedValueOnce( new Error( 'load failed' ) );
			const wrapper = renderAbstractPublish();

			await failWithCaptcha( wrapper );

			expect( store.setError ).toHaveBeenLastCalledWith( expect.objectContaining( {
				errorId: 'main',
				errorType: 'error'
			} ) );
		} );

		it( 'drops the CAPTCHA when it does not render', async () => {
			captchaWidget.renderCaptcha.mockRejectedValueOnce( new Error( 'render failed' ) );
			const wrapper = renderAbstractPublish();
			await failWithCaptcha( wrapper );

			await getDialog( wrapper ).props( 'submitAction' )( { summary: 'summary' } );

			expect( captchaWidget.getCaptchaDataForSubmission ).not.toHaveBeenCalled();
			expect( store.submitAbstractWikiContent ).toHaveBeenCalledWith( {
				summary: 'summary',
				captcha: undefined
			} );
		} );

		it( 'drops the CAPTCHA when the dialog closes', async () => {
			const wrapper = renderAbstractPublish();
			await failWithCaptcha( wrapper );

			getDialog( wrapper ).vm.$emit( 'close-dialog' );
			await getDialog( wrapper ).props( 'submitAction' )( { summary: 'summary' } );

			expect( store.submitAbstractWikiContent ).toHaveBeenCalledWith( {
				summary: 'summary',
				captcha: undefined
			} );
		} );
	} );
} );
