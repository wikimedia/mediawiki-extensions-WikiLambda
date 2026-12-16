/*!
 * WikiLambda unit test suite for the Publish Dialog.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

import { flushPromises, mount } from '@vue/test-utils';
import { waitFor } from '@testing-library/vue';
import { dialogGlobalStubs } from '../../../helpers/dialogTestHelpers.js';

import ApiError from '../../../../../resources/ext.wikilambda.app/store/classes/ApiError.js';
import Constants from '../../../../../resources/ext.wikilambda.app/Constants.js';
import PublishDialog from '../../../../../resources/ext.wikilambda.app/components/widgets/publish/PublishDialog.vue';
import useMainStore from '../../../../../resources/ext.wikilambda.app/store/index.js';
import ErrorData from '../../../../../resources/ext.wikilambda.app/store/classes/ErrorData.js';

import { createGettersWithFunctionsMock } from '../../../helpers/getterHelpers.js';

describe( 'Publish Dialog', () => {
	let store;
	let mockSubmitAction;
	let mockSuccessCallback;
	let mockErrorCallback;

	function renderPublishDialog( props = {}, options = {} ) {
		const defaultProps = {
			showDialog: true,
			submitAction: mockSubmitAction,
			successCallback: mockSuccessCallback,
			errorCallback: mockErrorCallback
		};
		const defaultOptions = {
			global: {
				stubs: {
					...dialogGlobalStubs,
					...options?.stubs
				}
			}
		};
		return mount( PublishDialog, {
			props: { ...defaultProps, ...props },
			...defaultOptions
		} );
	}

	beforeEach( () => {
		mockSubmitAction = vi.fn().mockResolvedValue( { success: true } );
		mockSuccessCallback = vi.fn();
		mockErrorCallback = vi.fn();

		store = useMainStore();
		store.getErrors = createGettersWithFunctionsMock( [] );
		store.getCurrentZObjectId = 'Z0';
		store.getCurrentZObjectType = Constants.Z_FUNCTION;
		store.getCurrentZImplementationType = undefined;
		store.isCreateNewPage = true;
		store.isAbstractContent = vi.fn().mockReturnValue( false );
		store.getUserLangZid = 'Z1002';
		store.getUserLangCode = 'en';
		store.submitZObject.mockResolvedValue( { page: 'Z10001' } );
	} );

	const triggerKeydown = async ( input, key, keyCode, modifierKey ) => {
		await input.trigger( 'keydown', {
			key: key,
			keyCode: keyCode,
			code: key,
			...modifierKey ? { [ modifierKey ]: true } : {}
		} );
	};

	it( 'renders without errors', () => {
		const wrapper = renderPublishDialog();
		expect( wrapper.find( '.ext-wikilambda-app-publish-dialog' ).exists() ).toBe( true );
	} );

	it( 'starts with the initial summary', () => {
		const wrapper = renderPublishDialog( { initialSummary: 'Undo revision 12345' } );

		const input = wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input input' );
		expect( input.element.value ).toBe( 'Undo revision 12345' );
	} );

	it( 'renders summary input field', () => {
		const wrapper = renderPublishDialog();
		expect( wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input' ).exists() ).toBe( true );
	} );

	it( 'names the summary input by its visible label', () => {
		const wrapper = renderPublishDialog();

		const input = wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input input' );
		const label = wrapper.find( `label[for="${ input.attributes( 'id' ) }"]` );
		expect( label.text() ).toBe( 'How did you improve this page?' );
		expect( input.attributes( 'aria-label' ) ).toBeUndefined();
	} );

	it( 'renders conditional legal text', () => {
		const wrapper = renderPublishDialog();
		expect( wrapper.find( '.ext-wikilambda-app-publish-dialog__legal-text' ).exists() ).toBe( true );
	} );

	it( 'renders page errors and warnings', () => {
		const errors = [
			new ErrorData( null, [], 'custom warning message', Constants.ERROR_TYPES.WARNING ),
			new ErrorData( 'wikilambda-unknown-error-message', [], null, Constants.ERROR_TYPES.ERROR )
		];
		store.getErrors = createGettersWithFunctionsMock( errors );

		const wrapper = renderPublishDialog();

		const messages = wrapper.findAllComponents( { name: 'cdx-message' } );
		expect( messages.length ).toBe( 2 );
		expect( messages[ 0 ].props( 'type' ) ).toBe( 'warning' );
		expect( messages[ 0 ].text() ).toBe( 'custom warning message' );
		expect( messages[ 1 ].props( 'type' ) ).toBe( 'error' );
		expect( messages[ 1 ].text() ).toBe( 'Unable to complete request. Please try again.' );
	} );

	it( 'sanitises unsafe messages before rendering them as html', async () => {
		// Simulate the sanitiser stripping the unsafe markup
		store.sanitiseHtml.mockResolvedValue( '' );
		const errors = [
			new ErrorData( null, [], "<button onmouseover=\"window.location = '//www.example.com'\">", Constants.ERROR_TYPES.ERROR )
		];
		store.getErrors = createGettersWithFunctionsMock( errors );

		const wrapper = renderPublishDialog();

		const messages = wrapper.findAllComponents( { name: 'cdx-message' } );
		expect( messages.length ).toBe( 1 );
		expect( messages[ 0 ].props( 'type' ) ).toBe( 'error' );

		// The message contains HTML, so it must be sent to the sanitiser
		expect( store.sanitiseHtml ).toHaveBeenCalledWith( "<button onmouseover=\"window.location = '//www.example.com'\">" );

		// Check that no unsafe element was rendered; on empty sanitiser output
		// it falls back to escaped text
		const element = messages[ 0 ].element;
		expect( element.querySelector( 'button' ) ).toBeNull();
		await waitFor( () => expect( element.textContent ).toContain( '<button onmouseover="window.location = \'//www.example.com\'">' ) );
	} );

	it( 'closes the dialog when click cancel button', () => {
		const wrapper = renderPublishDialog();

		wrapper.get( '.cdx-dialog__footer__default-action' ).trigger( 'click' );
		expect( wrapper.emitted( 'close-dialog' ) ).toBeTruthy();
	} );

	it( 'proceeds to publish when click publish button and disables button while publishing', async () => {
		const wrapper = renderPublishDialog( {
			showDialog: true
		} );

		// Set the summary value by triggering input event
		const summaryInput = wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input input' );
		await summaryInput.setValue( 'mock summary' );

		wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );

		// Verify the store method was called with correct parameters
		expect( mockSubmitAction ).toHaveBeenCalledWith( {
			summary: 'mock summary'
		} );

		// Wait for the publishing process to complete
		await waitFor( () => {
			// The button should be re-enabled after publishing completes
			const primaryButton = wrapper.find( '.cdx-dialog__footer__primary-action' );
			expect( primaryButton.attributes( 'disabled' ) ).toBeUndefined();
		} );
	} );

	it( 'closes dialog and navigates out when submission is successful', async () => {
		const wrapper = renderPublishDialog( {
			showDialog: true
		} );

		wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );
		await waitFor( () => expect( wrapper.emitted( 'close-dialog' ) ).toBeTruthy() );
	} );

	it( 'calls error callback with failed submission response', async () => {
		const error = new ApiError( 'http', { error: { message: 'mock submission error' } } );
		const mockFailedSubmission = vi.fn().mockRejectedValue( error );

		const wrapper = renderPublishDialog( {
			showDialog: true,
			submitAction: mockFailedSubmission
		} );

		wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );
		await waitFor( () => expect( mockErrorCallback ).toHaveBeenCalledWith( error ) );
	} );

	it( 'shows errors stored in main namespace', async () => {
		store.getErrors = createGettersWithFunctionsMock( [ new ErrorData( null, [], 'Some error ', 'error' ) ] );

		const wrapper = renderPublishDialog();

		const message = wrapper.findComponent( { name: 'cdx-message' } );

		expect( message.text() ).toContain( 'Some error' );
		expect( message.props( 'type' ) ).toBe( 'error' );
	} );

	it( 'shows a keyboard warning when trying to submit with the Enter key', async () => {
		const wrapper = renderPublishDialog( {
			showDialog: true
		}, {
			stubs: {
				CdxMessage: false
			}
		} );

		// Set the summary value by triggering input event
		const summaryInput = wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input input' );
		await summaryInput.setValue( 'mock summary' );

		// Find the input element
		const input = wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input input' );

		// Simulate hitting Enter on the input element
		await triggerKeydown( input, 'Enter', 13 );

		await waitFor( () => expect( wrapper.find( '.cdx-message--warning' ).exists() ).toBe( true ) );
		// Note: As the message is spliced into with the platform-appropriate key symbols, we regex-match.
		expect( wrapper.get( '.cdx-message--warning' ).text() ).toMatch( /You can press/ );
		expect( store.submitZObject ).not.toHaveBeenCalled();
	} );

	describe( 'with the forceeditsummary preference', () => {
		let originalGetImpl;

		beforeEach( () => {
			originalGetImpl = mw.user.options.get.getMockImplementation();
			mw.user.options.get.mockImplementation( ( key ) => key === 'forceeditsummary' ? 1 : null );
			store.isCreateNewPage = false;
			store.isAbstractCreatePage = false;
		} );

		afterEach( () => {
			mw.user.options.get.mockImplementation( originalGetImpl );
		} );

		const renderWithMessages = () => renderPublishDialog( {}, { stubs: { CdxMessage: false } } );

		it( 'warns once on a blank summary, then publishes on the second click', async () => {
			const wrapper = renderWithMessages();

			await wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );
			expect( mockSubmitAction ).not.toHaveBeenCalled();
			await waitFor( () => expect( wrapper.get( '.cdx-message--warning' ).text() ).toContain( 'You have not provided an edit summary' ) );

			await wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );
			expect( mockSubmitAction ).toHaveBeenCalledWith( { summary: '' } );
		} );

		it( 'publishes at once when there is a summary', async () => {
			const wrapper = renderWithMessages();
			await wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input input' ).setValue( 'mock summary' );

			await wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );
			expect( mockSubmitAction ).toHaveBeenCalledWith( { summary: 'mock summary' } );
		} );

		it( 'does not warn when creating a new object', async () => {
			store.isCreateNewPage = true;
			const wrapper = renderWithMessages();

			await wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );
			expect( mockSubmitAction ).toHaveBeenCalled();
		} );

		it( 'does not warn when creating a new abstract article', async () => {
			store.isAbstractCreatePage = true;
			const wrapper = renderWithMessages();

			await wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );
			expect( mockSubmitAction ).toHaveBeenCalled();
		} );
	} );

	it( 'proceeds to publish when pressing Ctrl + Enter on Windows', async () => {
		const wrapper = renderPublishDialog( {
			showDialog: true
		} );

		// Find the input element
		const input = wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input input' );

		// Simulate hitting Ctrl + Enter on the input element
		await triggerKeydown( input, 'Enter', 13, 'ctrlKey' );

		await waitFor( () => expect( wrapper.find( '.cdx-message--warning.ext-wikilambda-app-publish-dialog__keyboard-submit-warning' ).exists() ).toBe( false ) );
		expect( mockSubmitAction ).toHaveBeenCalled();
	} );

	it( 'proceeds to publish when pressing CMD + Enter on Mac', async () => {
		const wrapper = renderPublishDialog( {
			showDialog: true
		} );

		// Find the input element
		const input = wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input input' );

		// Simulate hitting Cmd + Enter on the input element
		await triggerKeydown( input, 'Enter', 13, 'metaKey' );

		await waitFor( () => expect( wrapper.find( '.cdx-message--warning.ext-wikilambda-app-publish-dialog__keyboard-submit-warning' ).exists() ).toBe( false ) );
		expect( mockSubmitAction ).toHaveBeenCalled();
	} );

	it( 'does not publish again when pressing Ctrl + Enter while publishing', async () => {
		let resolveSubmit;
		mockSubmitAction = vi.fn().mockReturnValue( new Promise( ( resolve ) => {
			resolveSubmit = resolve;
		} ) );
		const wrapper = renderPublishDialog( {
			showDialog: true
		} );

		// The teleport stub renders the input again after each update, so find it each time
		const findInput = () => wrapper.find( '.ext-wikilambda-app-publish-dialog__summary-input input' );
		await triggerKeydown( findInput(), 'Enter', 13, 'ctrlKey' );
		await triggerKeydown( findInput(), 'Enter', 13, 'ctrlKey' );

		expect( mockSubmitAction ).toHaveBeenCalledTimes( 1 );

		// After the first request finishes, the user can publish again
		resolveSubmit( { success: true } );
		await flushPromises();
		await triggerKeydown( findInput(), 'Enter', 13, 'ctrlKey' );
		expect( mockSubmitAction ).toHaveBeenCalledTimes( 2 );
	} );

	describe( 'Event logging', () => {
		it( 'emits publish event after successful edit of an implementation', async () => {
			store.isCreateNewPage = false;
			store.getCurrentZObjectId = 'Z10001';
			store.getCurrentZObjectType = 'Z14';
			store.getCurrentZImplementationType = 'Z14K3';

			const wrapper = renderPublishDialog( {
				showDialog: true
			} );

			wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );

			const action = 'publish';
			const interactionData = { action_source: 'zobject', haserrors: false, implementationtype: 'Z14K3', zlang: 'Z1002', zobjectid: 'Z10001', zobjecttype: 'Z14' };

			await waitFor( () => expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith( action, interactionData ) );
		} );

		it( 'emits publish event with the success subtype after saving abstract content', async () => {
			store.isAbstractContent = vi.fn().mockReturnValue( true );
			store.getAbstractWikiId = 'Q42';

			const wrapper = renderPublishDialog( {
				showDialog: true
			} );

			wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );

			const interactionData = {
				zobjectid: 'Q42',
				zobjecttype: 'abstractwiki',
				zlang: 'Z1002',
				action_source: 'abstractwiki',
				action_subtype: 'success',
				haserrors: false
			};

			await waitFor( () => expect( mw.testKitchen.getInstrument().send )
				.toHaveBeenCalledWith( 'publish', interactionData ) );
		} );

		it( 'emits publish event with the failure subtype after a failed save of abstract content', async () => {
			mockSubmitAction = vi.fn().mockRejectedValue(
				new ApiError( 'http', { error: { message: 'mock submission error' } } )
			);
			store.isAbstractContent = vi.fn().mockReturnValue( true );
			store.getAbstractWikiId = 'Q42';

			const wrapper = renderPublishDialog( {
				showDialog: true,
				submitAction: mockSubmitAction
			} );

			wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );

			const interactionData = {
				zobjectid: 'Q42',
				zobjecttype: 'abstractwiki',
				zlang: 'Z1002',
				action_source: 'abstractwiki',
				action_subtype: 'failure',
				haserrors: false
			};

			await waitFor( () => expect( mw.testKitchen.getInstrument().send )
				.toHaveBeenCalledWith( 'publish', interactionData ) );
		} );

		it( 'emits publish event after unsuccessful creation of a function', async () => {
			const error = new ApiError( 'http', { error: { message: 'mock submission error' } } );

			store.submitZObject.mockRejectedValue( error );
			store.getErrors = createGettersWithFunctionsMock( [ new ErrorData( null, [], 'some error', 'error' ) ] );
			store.isCreateNewPage = true;
			store.getCurrentZObjectId = 'Z0';
			store.getCurrentZObjectType = 'Z8';
			store.getCurrentZImplementationType = undefined;

			const wrapper = renderPublishDialog( {
				showDialog: true
			} );

			wrapper.get( '.cdx-dialog__footer__primary-action' ).trigger( 'click' );

			const action = 'publish';
			const interactionData = { action_source: 'zobject', haserrors: true, zlang: 'Z1002', zobjectid: 'Z0', zobjecttype: 'Z8' };

			await waitFor( () => expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith( action, interactionData ) );
		} );
	} );
} );
