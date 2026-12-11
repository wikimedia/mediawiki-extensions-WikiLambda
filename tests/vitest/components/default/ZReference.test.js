/*!
 * WikiLambda unit test suite for the default ZReference component.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import Constants from '../../../../resources/ext.wikilambda.app/Constants.js';
import { createLabelDataMock } from '../../helpers/getterHelpers.js';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import ZReference from '../../../../resources/ext.wikilambda.app/components/types/ZReference.vue';

// General use
const keyPath = 'main.Z2K2.Z1K1';
const objectValue = { Z1K1: 'Z9', Z9K1: 'Z6' };
const emptyObjectValue = { Z1K1: 'Z9', Z9K1: '' };

// Terminal value
const terminalKeyPath = 'main.Z2K2.Z1K1.Z9K1';
const terminalObjectValue = 'Z6';

// Function call function
const functionCallKeyPath = 'main.Z2K2.Z7K1';

// Root level

describe( 'ZReference', () => {
	let store;

	/**
	 * Helper function to render ZReference component
	 *
	 * @param {Object} props - Props to pass to the component
	 * @param {Object} options - Additional mount options
	 * @return {Object} Mounted wrapper
	 */
	function renderZReference( props = {}, options = {} ) {
		const defaultProps = {
			keyPath,
			objectValue,
			edit: false,
			expectedType: Constants.Z_STRING
		};
		return shallowMount( ZReference, { props: { ...defaultProps, ...props }, ...options } );
	}

	beforeEach( () => {
		store = useMainStore();
		store.getUserLangCode = 'en';
		store.isCreateNewPage = false;
		store.getLabelData = createLabelDataMock( {
			Z6: 'String',
			Z89: 'HTML Fragment'
		} );
	} );

	describe( 'in view mode', () => {
		it( 'renders without errors', () => {
			const wrapper = renderZReference();

			expect( wrapper.find( 'div' ).exists() ).toBe( true );
		} );

		it( 'displays the reference link with its label if there is one', () => {
			const wrapper = renderZReference();

			const referenceLink = wrapper.get( 'a' );
			expect( referenceLink.attributes().href ).toBe( '/view/en/Z6' );
			expect( referenceLink.text() ).toBe( 'String' );
		} );

		it( 'displays the reference link with its value if there is no label', () => {
			store.getLabelData = createLabelDataMock();
			const wrapper = renderZReference();

			const referenceLink = wrapper.get( 'a' );
			expect( referenceLink.attributes().href ).toBe( '/view/en/Z6' );
			expect( referenceLink.text() ).toBe( 'Z6' );
		} );
	} );

	describe( 'in edit mode', () => {
		it( 'renders without errors', () => {
			const wrapper = renderZReference( { edit: true } );

			expect( wrapper.find( 'div' ).exists() ).toBe( true );
		} );

		it( 'displays a selector and emits the value with a Z_REFERENCE_ID (Z9K1) keyPath if its key is not a Z_REFERENCE_ID', async () => {
			const wrapper = renderZReference( { edit: true } );

			expect( wrapper.getComponent( { name: 'wl-z-object-selector' } ).exists() ).toBe( true );

			await wrapper.getComponent( { name: 'wl-z-object-selector' } ).vm.$emit( 'select-item', 'String' );

			expect( wrapper.emitted() ).toHaveProperty( 'set-value', [ [ { keyPath: [ 'Z9K1' ], value: 'String' } ] ] );
		} );

		it( 'displays a selector and emits the value with an empty keyPath if its key is a Z_REFERENCE_ID (Z9K1)', async () => {
			const wrapper = renderZReference( {
				keyPath: terminalKeyPath,
				objectValue: terminalObjectValue,
				edit: true
			} );

			expect( wrapper.getComponent( { name: 'wl-z-object-selector' } ).exists() ).toBe( true );

			await wrapper.getComponent( { name: 'wl-z-object-selector' } ).vm.$emit( 'select-item', 'String' );

			expect( wrapper.emitted() ).toHaveProperty( 'set-value', [ [ { keyPath: [], value: 'String' } ] ] );
		} );

		it( 'binds the returnType to the selector when key is a function call function', async () => {
			const wrapper = renderZReference( {
				keyPath: functionCallKeyPath,
				objectValue,
				edit: true,
				expectedType: Constants.Z_FUNCTION,
				parentExpectedType: Constants.Z_STRING
			} );

			const selector = wrapper.getComponent( { name: 'wl-z-object-selector' } );
			expect( selector.props( 'returnType' ) ).toBe( Constants.Z_STRING );
			expect( selector.props( 'type' ) ).toBe( Constants.Z_FUNCTION );
		} );

		it( 'shows helper text and help button inline in abstract content when function field is empty', () => {
			store.isAbstractContent = vi.fn().mockReturnValue( true );

			const wrapper = renderZReference( {
				keyPath: functionCallKeyPath,
				objectValue: emptyObjectValue,
				edit: true,
				expectedType: Constants.Z_FUNCTION,
				parentExpectedType: Constants.Z_HTML_FRAGMENT
			} );

			expect( wrapper.find( '.ext-wikilambda-app-reference__helper-text' ).exists() ).toBe( true );
			expect( wrapper.find( '.ext-wikilambda-app-reference__helper-text' ).text() ).toContain(
				'Only functions that return a HTML Fragment (Z89) are listed.'
			);
			expect( wrapper.findComponent( { name: 'wl-function-selector-help' } ).exists() ).toBe( true );
		} );

		it( 'hides helper text when a function is already selected', () => {
			store.isAbstractContent = vi.fn().mockReturnValue( true );

			const wrapper = renderZReference( {
				keyPath: functionCallKeyPath,
				objectValue: { Z1K1: 'Z9', Z9K1: 'Z89' },
				edit: true,
				expectedType: Constants.Z_FUNCTION,
				parentExpectedType: Constants.Z_HTML_FRAGMENT
			} );

			expect( wrapper.find( '.ext-wikilambda-app-reference__helper-text' ).exists() ).toBe( false );
			expect( wrapper.findComponent( { name: 'wl-function-selector-help' } ).exists() ).toBe( false );
		} );

		it( 'does not show helper text outside abstract content', () => {
			store.isAbstractContent = vi.fn().mockReturnValue( false );

			const wrapper = renderZReference( {
				keyPath: functionCallKeyPath,
				objectValue: emptyObjectValue,
				edit: true,
				expectedType: Constants.Z_FUNCTION,
				parentExpectedType: Constants.Z_HTML_FRAGMENT
			} );

			expect( wrapper.find( '.ext-wikilambda-app-reference__helper-text' ).exists() ).toBe( false );
		} );

		it( 'shows helper text for non-HTML bound return types when field is empty', () => {
			store.getLabelData = createLabelDataMock( {
				Z6: 'String'
			} );
			store.isAbstractContent = vi.fn().mockReturnValue( true );

			const wrapper = renderZReference( {
				keyPath: functionCallKeyPath,
				objectValue: emptyObjectValue,
				edit: true,
				expectedType: Constants.Z_FUNCTION,
				parentExpectedType: Constants.Z_STRING
			} );

			expect( wrapper.find( '.ext-wikilambda-app-reference__helper-text' ).exists() ).toBe( true );
			expect( wrapper.find( '.ext-wikilambda-app-reference__helper-text' ).text() ).toContain(
				'Only functions that return a String (Z6) are listed.'
			);
			expect( wrapper.findComponent( { name: 'wl-function-selector-help' } ).exists() ).toBe( true );
		} );

		describe( 'next steps when the function search finds nothing', () => {
			// Renders the slot that the selector shows in its menu when a search finds nothing
			const selectorStub = {
				name: 'wl-z-object-selector',
				template: '<div class="selector-no-results"><slot name="no-results"></slot></div>'
			};

			/**
			 * Renders a function field, with the given return type.
			 *
			 * @param {Object} props - Props to pass to the component
			 * @return {Object} Mounted wrapper
			 */
			function renderFunctionField( props = {} ) {
				return renderZReference( {
					keyPath: functionCallKeyPath,
					objectValue: emptyObjectValue,
					edit: true,
					expectedType: Constants.Z_FUNCTION,
					parentExpectedType: Constants.Z_HTML_FRAGMENT,
					...props
				}, { global: { stubs: { 'wl-z-object-selector': selectorStub } } } );
			}

			beforeEach( () => {
				store.isAbstractContent = vi.fn().mockReturnValue( true );
			} );

			it( 'adds the next steps to the selector menu in abstract content', () => {
				const wrapper = renderFunctionField();

				const nextSteps = wrapper.get( '.selector-no-results' )
					.findComponent( { name: 'wl-function-search-next-steps' } );
				expect( nextSteps.exists() ).toBe( true );
				expect( nextSteps.props( 'returnType' ) ).toBe( Constants.Z_HTML_FRAGMENT );
			} );

			it( 'adds the next steps when the field already has a function', () => {
				const wrapper = renderFunctionField( { objectValue: { Z1K1: 'Z9', Z9K1: 'Z10000' } } );

				expect( wrapper.findComponent( { name: 'wl-function-search-next-steps' } ).exists() ).toBe( true );
				// The helper text is only for an empty field
				expect( wrapper.find( '.ext-wikilambda-app-reference__helper-text' ).exists() ).toBe( false );
			} );

			it( 'uses the return type of a nested function field', () => {
				const wrapper = renderFunctionField( { parentExpectedType: Constants.Z_STRING } );

				const nextSteps = wrapper.findComponent( { name: 'wl-function-search-next-steps' } );
				expect( nextSteps.props( 'returnType' ) ).toBe( Constants.Z_STRING );
			} );

			it( 'does not add the next steps outside abstract content', () => {
				store.isAbstractContent = vi.fn().mockReturnValue( false );
				const wrapper = renderFunctionField();

				expect( wrapper.findComponent( { name: 'wl-function-search-next-steps' } ).exists() ).toBe( false );
			} );

			it( 'does not add the next steps to a field that is not a function field', () => {
				const wrapper = renderZReference( { edit: true }, {
					global: { stubs: { 'wl-z-object-selector': selectorStub } }
				} );

				expect( wrapper.findComponent( { name: 'wl-function-search-next-steps' } ).exists() ).toBe( false );
			} );
		} );

		it( 'returns empty returnType when the key is a function call but parent expected type is unbound', async () => {
			const wrapper = renderZReference( {
				keyPath: functionCallKeyPath,
				objectValue,
				edit: true,
				expectedType: Constants.Z_FUNCTION,
				parentExpectedType: Constants.Z_OBJECT
			} );

			const selector = wrapper.getComponent( { name: 'wl-z-object-selector' } );
			expect( selector.props( 'returnType' ) ).toBe( undefined );
			expect( selector.props( 'type' ) ).toBe( Constants.Z_FUNCTION );
		} );

		it( 'returns empty returnType when the key is a function call but parent expected type is a resolver', async () => {
			const wrapper = renderZReference( {
				keyPath: functionCallKeyPath,
				objectValue,
				edit: true,
				expectedType: Constants.Z_FUNCTION,
				parentExpectedType: Constants.Z_FUNCTION_CALL
			} );

			const selector = wrapper.getComponent( { name: 'wl-z-object-selector' } );
			expect( selector.props( 'returnType' ) ).toBe( undefined );
			expect( selector.props( 'type' ) ).toBe( Constants.Z_FUNCTION );
		} );

		it( 'sets excluded zids from root persistent content', () => {
			const wrapper = renderZReference( {
				edit: true,
				expectedType: 'Z4'
			} );

			const selector = wrapper.getComponent( { name: 'wl-z-object-selector' } );
			expect( selector.props( 'excludeZids' ) ).toEqual( Constants.EXCLUDE_FROM_PERSISTENT_CONTENT );
		} );

		it( 'says that choosing Function switches to the function editor when creating an object', () => {
			store.isCreateNewPage = true;
			const wrapper = renderZReference( {
				objectValue: emptyObjectValue,
				edit: true,
				expectedType: Constants.Z_TYPE
			} );

			const help = wrapper.get( '.ext-wikilambda-app-reference__helper-text' );
			expect( help.text() ).toBe( 'Choosing Function switches to the function editor.' );
		} );

		it( 'does not mention the function editor when editing an existing object', () => {
			const wrapper = renderZReference( {
				edit: true,
				expectedType: Constants.Z_TYPE
			} );

			expect( wrapper.find( '.ext-wikilambda-app-reference__helper-text' ).exists() ).toBe( false );
		} );

		it( 'does not mention the function editor for other type fields', () => {
			store.isCreateNewPage = true;
			const wrapper = renderZReference( {
				keyPath: 'main.Z2K2.Z11K1.Z1K1',
				edit: true,
				expectedType: Constants.Z_TYPE
			} );

			expect( wrapper.find( '.ext-wikilambda-app-reference__helper-text' ).exists() ).toBe( false );
		} );
	} );
} );
