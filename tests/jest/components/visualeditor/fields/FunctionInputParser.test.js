'use strict';

const { flushPromises, shallowMount } = require( '@vue/test-utils' );
const { waitFor } = require( '@testing-library/vue' );
const FunctionInputParser = require( '../../../../../resources/ext.wikilambda.app/components/visualeditor/fields/FunctionInputParser.vue' );
const useMainStore = require( '../../../../../resources/ext.wikilambda.app/store/index.js' );
const ErrorData = require( '../../../../../resources/ext.wikilambda.app/store/classes/ErrorData.js' );
const { createGettersWithFunctionsMock } = require( '../../../helpers/getterHelpers.js' );

describe( 'FunctionInputParser', () => {
	let store;
	const typeZid = 'Z30000';
	const parserZid = 'Z30020';
	const errorParser = new ErrorData( 'wikilambda-visualeditor-wikifunctionscall-error-parser-empty', [], null, 'error' );
	const gregorianCalendarDateZid = 'Z20420';

	// Helper function to render FunctionInputParser with common configuration
	const renderFunctionInputParser = ( props = {}, options = {} ) => {
		const defaultProps = {
			inputType: typeZid,
			value: 'Test value'
		};
		const defaultOptions = {
			global: {
				stubs: {
					CdxField: false,
					CdxLabel: false,
					...options?.stubs
				}
			}
		};
		return shallowMount( FunctionInputParser, {
			props: { ...defaultProps, ...props },
			...defaultOptions
		} );
	};

	beforeEach( () => {
		store = useMainStore();
		store.getParserZid = createGettersWithFunctionsMock( parserZid );
		store.getUserLangZid = 'Z1002';
		store.runParser.mockResolvedValue( {
			response: {
				Z1K1: 'Z22',
				Z22K1: {
					Z1K1: typeZid,
					[ `${ typeZid }K1` ]: 'Returned value'
				}
			},
			resolver: { resolve: jest.fn() }

		} );
		store.getTestResults.mockResolvedValue();
		store.getDefaultValueForType = createGettersWithFunctionsMock( '02-03-2020' );
		store.hasDefaultValueForType = createGettersWithFunctionsMock( false );
		// Mock isNewParameterSetup to false for tests that expect auto-checking behavior
		store.isNewParameterSetup = false;
	} );

	it( 'renders without errors', () => {
		const wrapper = renderFunctionInputParser();
		expect( wrapper.getComponent( { name: 'cdx-text-input' } ).exists() ).toBe( true );
	} );

	it( 'emits input event when value changes', () => {
		const wrapper = renderFunctionInputParser();
		wrapper.getComponent( { name: 'cdx-text-input' } ).vm.$emit( 'update:model-value', 'New value' );
		expect( wrapper.emitted().input[ 0 ] ).toEqual( [ 'New value' ] );
	} );

	it( 'validates on mount with non-empty value', async () => {
		const wrapper = renderFunctionInputParser( {
			value: 'Non empty value'
		} );

		// Wait for initial validation to complete
		await waitFor( () => expect( wrapper.vm.isParserRunning ).toBe( false ) );
		expect( store.runParser ).toHaveBeenCalledWith( {
			parserZid: 'Z30020',
			wait: true,
			zlang: 'Z1002',
			zobject: 'Non empty value',
			signal: expect.any( Object )
		} );
	} );

	it( 'validates on mount with empty value without calling the parser', async () => {
		const wrapper = renderFunctionInputParser( {
			value: ''
		} );

		// Wait for validation to complete
		await waitFor( () => expect( wrapper.emitted().validate.length ).toBe( 2 ) );

		// Should not call the parser for an empty value
		expect( store.runParser ).not.toHaveBeenCalled();
	} );

	it( 'on model update, debounces validation and emits validate event if succeeds', async () => {
		// Use fake timers to test debounce
		jest.useFakeTimers();

		const wrapper = renderFunctionInputParser();

		// Wait for initial validation of input value to be done...
		await waitFor( () => expect( wrapper.emitted().validate.length ).toBe( 2 ) );
		// ... which takes a validate=false on start, and a validate=true on success
		expect( wrapper.emitted().validate[ 0 ][ 0 ].isValid ).toBe( false );
		expect( wrapper.emitted().validate[ 1 ][ 0 ].isValid ).toBe( true );

		// Update field, simulate multiple keystrokes
		const input = wrapper.getComponent( { name: 'cdx-text-input' } );
		input.vm.$emit( 'update:model-value', 'New va' );
		input.vm.$emit( 'update:model-value', 'New val' );
		input.vm.$emit( 'update:model-value', 'New valu' );
		input.vm.$emit( 'update:model-value', 'New value' );

		// Advance timer 100ms, nothing should have happened
		jest.advanceTimersByTime( 100 );

		// Check that no new validation events were emitted yet
		expect( wrapper.emitted().validate.length ).toBe( 2 );

		// Advance timer 1000ms, validation should have started
		jest.advanceTimersByTime( 1000 );

		// Wait for validation to complete
		await waitFor( async () => expect( wrapper.emitted().validate.length ).toBe( 4 ) );
		// ... which takes a validate=false on start, and a validate=true on success
		expect( wrapper.emitted().validate[ 2 ][ 0 ].isValid ).toBe( false );
		expect( wrapper.emitted().validate[ 3 ][ 0 ].isValid ).toBe( true );

		// Expect that the parser was only called twice...
		expect( store.runParser ).toHaveBeenCalledTimes( 2 );

		// ... the first time on start:
		expect( store.runParser ).toHaveBeenNthCalledWith( 1, {
			parserZid: 'Z30020',
			wait: true,
			zlang: 'Z1002',
			zobject: 'Test value',
			signal: expect.any( Object )
		} );

		// ... and the second with the new value:
		expect( store.runParser ).toHaveBeenNthCalledWith( 2, {
			parserZid: 'Z30020',
			wait: true,
			zlang: 'Z1002',
			zobject: 'New value',
			signal: expect.any( Object )
		} );
	} );

	it( 'emits validate event with error message on validation failure', async () => {
		store.runParser.mockRejectedValue( new Error( 'Invalid value' ) );

		const wrapper = renderFunctionInputParser( {
			value: 'Invalid value'
		} );

		// Initial state: no progress indicator
		expect( wrapper.find( '.ext-wikilambda-app-function-input-parser__progress-indicator' ).exists() ).toBe( false );

		// Wait for initial validation to complete
		await waitFor( () => expect( wrapper.emitted().validate ).toBeTruthy() );

		// Update the input to trigger validation
		const input = wrapper.getComponent( { name: 'cdx-text-input' } );
		input.vm.$emit( 'update:model-value', 'Invalid value' );

		// Progress indicator should appear
		expect( wrapper.find( '.ext-wikilambda-app-function-input-parser__progress-indicator' ).exists() ).toBe( true );

		// Wait for validation to complete
		await waitFor( async () => expect( wrapper.emitted().validate.length ).toBe( 2 ) );

		expect( store.runParser ).toHaveBeenCalledWith( {
			parserZid: 'Z30020',
			wait: true,
			zlang: 'Z1002',
			zobject: 'Invalid value',
			signal: expect.any( Object )
		} );
		// First, emits invalid (while validating), then emits invalid with error
		expect( wrapper.emitted().validate[ 0 ] ).toEqual( [ { isValid: false } ] );
		expect( wrapper.emitted().validate[ 1 ] ).toEqual( [ { isValid: false, error: expect.any( Object ) } ] );
		// Progress indicator should disappear
		expect( wrapper.find( '.ext-wikilambda-app-function-input-parser__progress-indicator' ).exists() ).toBe( false );
	} );

	it( 'emits the error from the metadata when the parser returns void', async () => {
		store.runParser.mockResolvedValue( {
			response: { Z1K1: 'Z22', Z22K1: 'Z24', Z22K2: { Z1K1: 'Z883' } },
			resolver: { resolve: jest.fn() }
		} );
		store.handleMetadataError.mockImplementation( ( { errorHandler } ) => {
			errorHandler( { errorMessage: 'Not a date' } );
		} );

		const wrapper = renderFunctionInputParser();

		await waitFor( () => expect( wrapper.emitted().validate.length ).toBe( 2 ) );
		expect( store.handleMetadataError ).toHaveBeenCalledWith( expect.objectContaining( {
			metadata: { Z1K1: 'Z883' }
		} ) );
		expect( wrapper.emitted().validate[ 1 ][ 0 ].error.errorMessage ).toBe( 'Not a date' );
		expect( wrapper.vm.isParserRunning ).toBe( false );
	} );

	it( 'emits the parser error when the parser returns another type', async () => {
		store.runParser.mockResolvedValue( {
			response: { Z1K1: 'Z22', Z22K1: { Z1K1: 'Z6', Z6K1: 'a string' } },
			resolver: { resolve: jest.fn() }
		} );

		const wrapper = renderFunctionInputParser();

		await waitFor( () => expect( wrapper.emitted().validate.length ).toBe( 2 ) );
		expect( wrapper.emitted().validate[ 1 ][ 0 ].error.messageKey )
			.toBe( 'wikilambda-visualeditor-wikifunctionscall-error-parser' );
		expect( wrapper.emitted().update ).toBeUndefined();
	} );

	it( 'emits the parser error when the parser response cannot be read', async () => {
		store.runParser.mockResolvedValue( {} );

		const wrapper = renderFunctionInputParser();

		await waitFor( () => expect( wrapper.emitted().validate.length ).toBe( 2 ) );
		expect( wrapper.emitted().validate[ 1 ][ 0 ].error.messageKey )
			.toBe( 'wikilambda-visualeditor-wikifunctionscall-error-parser' );
		expect( wrapper.emitted().update ).toBeUndefined();
	} );

	it( 'shows progress indicator while parser is running', async () => {
		// Keep the parser calls pending until the test checks the progress indicator
		const parse = store.runParser.getMockImplementation();
		const pendingCalls = [];
		store.runParser.mockImplementation( ( payload ) => new Promise( ( resolve ) => {
			pendingCalls.push( () => resolve( parse( payload ) ) );
		} ) );

		const wrapper = renderFunctionInputParser();

		// Trigger validation by updating the input
		const input = wrapper.getComponent( { name: 'cdx-text-input' } );
		input.vm.$emit( 'update:model-value', 'Test value' );

		// Wait for the progress indicator to appear
		await waitFor( () => expect( wrapper.find( '.ext-wikilambda-app-function-input-parser__progress-indicator' ).exists() ).toBe( true ) );

		// Let the parser calls complete
		pendingCalls.forEach( ( complete ) => complete() );

		// Wait for validation to complete
		await waitFor( () => expect( wrapper.emitted().validate.length ).toBe( 2 ) );

		// Progress indicator should disappear
		expect( wrapper.find( '.ext-wikilambda-app-function-input-parser__progress-indicator' ).exists() ).toBe( false );
	} );

	describe( 'allowed empty types', () => {
		it( 'validates successfully an empty value for gregorian calendar date without calling the parser', async () => {
			const wrapper = renderFunctionInputParser( {
				inputType: gregorianCalendarDateZid,
				value: ''
			} );

			// Wait for validation to complete
			await waitFor( () => expect( wrapper.emitted().validate.length ).toBe( 2 ) );

			expect( store.runParser ).not.toHaveBeenCalled();
			expect( wrapper.emitted().validate[ 1 ] ).toEqual( [ { isValid: true } ] );
		} );

		it( 'fails validation on any other empty values without calling the parser', async () => {
			const wrapper = renderFunctionInputParser( {
				inputType: typeZid,
				value: ''
			} );

			// Wait for validation to complete
			await waitFor( () => expect( wrapper.emitted().validate.length ).toBe( 2 ) );

			expect( store.runParser ).not.toHaveBeenCalled();
			expect( wrapper.emitted().validate[ 1 ] ).toEqual( [ { isValid: false, error: errorParser } ] );
		} );
	} );

	describe( 'default value functionality', () => {
		it( 'shows default value as placeholder when shouldUseDefaultValue is true', () => {
			const wrapper = renderFunctionInputParser( {
				inputType: typeZid,
				shouldUseDefaultValue: true,
				defaultValue: '02-03-2020'
			} );

			expect( wrapper.vm.placeholder ).toBe( '02-03-2020' );
		} );

		it( 'shows example placeholder when shouldUseDefaultValue is false and examples are available', () => {
			// Mock rendered examples
			store.getRendererExamples = jest.fn().mockReturnValue( [
				{ result: 'Example result' }
			] );
			const wrapper = renderFunctionInputParser( {
				inputType: typeZid,
				shouldUseDefaultValue: false
			} );

			expect( wrapper.vm.placeholder ).toContain( 'Example result' );
		} );

		it( 'cancels validation and clears parser state when shouldUseDefaultValue changes to true', async () => {
			// Mock runParser to never resolve so we can test the abort behavior
			let parserResolve;
			const parserPromise = new Promise( ( resolve ) => {
				parserResolve = resolve;
			} );
			store.runParser.mockReturnValue( parserPromise );

			const wrapper = renderFunctionInputParser( {
				value: 'Test value',
				shouldUseDefaultValue: false,
				hasDefaultValue: true
			} );

			// Wait for parser to start running
			await waitFor( () => expect( wrapper.vm.isParserRunning ).toBe( true ) );

			// Change shouldUseDefaultValue to true - should abort parser and clear state
			await wrapper.setProps( { shouldUseDefaultValue: true } );

			// Parser should be stopped
			expect( wrapper.vm.isParserRunning ).toBe( false );

			// Cleanup: resolve the parser promise to avoid open handles
			parserResolve( {
				response: { Z22K1: { Z1K1: typeZid } },
				resolver: { resolve: jest.fn() }
			} );
		} );
	} );

	describe( 'parser result of an older value', () => {
		const parserResponse = {
			response: {
				Z1K1: 'Z22',
				Z22K1: {
					Z1K1: typeZid,
					[ `${ typeZid }K1` ]: 'Returned value'
				}
			},
			resolver: { resolve: jest.fn() }
		};

		beforeEach( () => {
			jest.useFakeTimers();
		} );

		afterEach( () => {
			jest.useRealTimers();
		} );

		it( 'does not save the older value when the user clears the field while the parser runs', async () => {
			// The parser request of the older value finishes after the user clears the
			// field, unless it is aborted: then it rejects, as the API does
			let resolveParser, rejectParser;
			store.runParser.mockReturnValueOnce( new Promise( ( resolve, reject ) => {
				resolveParser = resolve;
				rejectParser = reject;
			} ) );
			global.abortSpy.mockImplementation( () => rejectParser( { code: 'abort' } ) );

			const wrapper = renderFunctionInputParser( { value: '' } );
			await flushPromises();

			const input = wrapper.getComponent( { name: 'cdx-text-input' } );
			input.vm.$emit( 'update:model-value', 'Older value' );
			jest.advanceTimersByTime( 1000 );
			expect( store.runParser ).toHaveBeenCalledTimes( 1 );

			input.vm.$emit( 'update:model-value', '' );
			jest.advanceTimersByTime( 1000 );
			await flushPromises();

			resolveParser( parserResponse );
			await flushPromises();

			// The empty value cancels the parser request of the older value
			expect( global.abortSpy ).toHaveBeenCalledTimes( 1 );
			// Only the empty value is saved, and the field stays invalid
			expect( wrapper.emitted().update ).toEqual( [ [ '' ] ] );
			expect( wrapper.emitted().validate.at( -1 ) ).toEqual( [ { isValid: false, error: expect.any( Object ) } ] );
		} );

		it( 'does not save the older value when the user checks the default value while the parser runs', async () => {
			let rejectParser;
			store.runParser.mockReturnValueOnce( new Promise( ( resolve, reject ) => {
				rejectParser = reject;
			} ) );
			// The parser request rejects when it is aborted, as the API does
			global.abortSpy.mockImplementation( () => rejectParser( { code: 'abort' } ) );

			const wrapper = renderFunctionInputParser( { value: '', hasDefaultValue: true } );
			await flushPromises();

			const input = wrapper.getComponent( { name: 'cdx-text-input' } );
			input.vm.$emit( 'update:model-value', 'Older value' );
			jest.advanceTimersByTime( 1000 );
			expect( store.runParser ).toHaveBeenCalledTimes( 1 );

			await wrapper.setProps( { shouldUseDefaultValue: true } );
			await flushPromises();

			expect( global.abortSpy ).toHaveBeenCalledTimes( 1 );
			expect( wrapper.emitted().update ).toBeUndefined();
			expect( wrapper.vm.isParserRunning ).toBe( false );
		} );
	} );

} );
