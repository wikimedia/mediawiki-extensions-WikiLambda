/*!
 * WikiLambda unit test suite for the zobject submission Pinia store
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const fs = require( 'fs' );
const path = require( 'path' );
const { setActivePinia, createPinia } = require( 'pinia' );
const ApiError = require( '../../../../resources/ext.wikilambda.app/store/classes/ApiError.js' );
const Constants = require( '../../../../resources/ext.wikilambda.app/Constants.js' );
const useMainStore = require( '../../../../resources/ext.wikilambda.app/store/index.js' );
const {
	canonicalToHybrid,
	hybridToCanonical
} = require( '../../../../resources/ext.wikilambda.app/utils/schemata.js' );

describe( 'zobject submission Pinia store', () => {
	let store;

	beforeEach( () => {
		setActivePinia( createPinia() );
		store = useMainStore();
		store.jsonObject = { main: {} };
	} );

	describe( 'Actions', () => {

		describe( 'validateZObject', () => {
			beforeEach( () => {
				store.setError = jest.fn();
			} );

			describe( 'validateZObject function', () => {
				beforeEach( () => {
					const basicFunction = canonicalToHybrid( {
						Z1K1: 'Z2',
						Z2K2: {
							Z1K1: 'Z8'
						}
					} );
					Object.defineProperty( store, 'getCurrentZObjectType', {
						value: Constants.Z_FUNCTION
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( basicFunction )
					} );
				} );

				it( 'Does not set error for a valid function', () => {
					Object.defineProperty( store, 'getValidatedOutputFields', {
						value: [ { keyPath: 'main.Z2K2.Z8K2', isValid: true } ]
					} );
					Object.defineProperty( store, 'getValidatedInputFields', {
						value: [ { keyPath: 'main.Z2K2.Z8K1.1.Z17K1', isValid: true } ]
					} );

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 0 );
					expect( isValid ).toEqual( true );
				} );

				it( 'Sets errors for a function with one invalid output field', () => {
					Object.defineProperty( store, 'getValidatedOutputFields', {
						value: [ { keyPath: 'main.Z2K2.Z8K2', isValid: false } ]
					} );
					Object.defineProperty( store, 'getValidatedInputFields', {
						value: [ { keyPath: 'main.Z2K2.Z8K1.1.Z17K1', isValid: true } ]
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z8K2',
						errorMessageKey: 'wikilambda-missing-function-output-error-message',
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );

				it( 'Sets errors for a function with many invalid output fields', () => {
					Object.defineProperty( store, 'getValidatedOutputFields', {
						value: [
							{ keyPath: 'main.Z2K2.Z8K2.Z7K1', isValid: false },
							{ keyPath: 'main.Z2K2.Z8K2.Z881K1', isValid: false }
						]
					} );
					Object.defineProperty( store, 'getValidatedInputFields', {
						value: []
					} );

					const mockErrors = [ {
						errorId: 'main.Z2K2.Z8K2.Z7K1',
						errorMessageKey: 'wikilambda-missing-function-output-error-message',
						errorType: Constants.ERROR_TYPES.ERROR
					}, {
						errorId: 'main.Z2K2.Z8K2.Z881K1',
						errorMessageKey: 'wikilambda-missing-function-output-error-message',
						errorType: Constants.ERROR_TYPES.ERROR
					} ];

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 2 );
					expect( store.setError ).toHaveBeenCalledWith( mockErrors[ 0 ] );
					expect( store.setError ).toHaveBeenCalledWith( mockErrors[ 1 ] );
					expect( isValid ).toEqual( false );
				} );

				it( 'Sets errors for a function with one invalid input field', () => {
					Object.defineProperty( store, 'getValidatedOutputFields', {
						value: [ { keyPath: 'main.Z2K2.Z8K2', isValid: true } ]
					} );
					Object.defineProperty( store, 'getValidatedInputFields', {
						value: [
							{ keyPath: 'main.Z2K2.Z8K1.1.Z17K1', isValid: true },
							{ keyPath: 'main.Z2K2.Z8K1.2.Z17K1', isValid: false }
						]
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z8K1.2.Z17K1',
						errorMessageKey: 'wikilambda-missing-function-input-type-error-message',
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );

				it( 'Sets errors for a function with many invalid input fields', () => {
					Object.defineProperty( store, 'getValidatedOutputFields', {
						value: [ { keyPath: 'main.Z2K2.Z8K2', isValid: true } ]
					} );
					Object.defineProperty( store, 'getValidatedInputFields', {
						value: [
							{ keyPath: 'main.Z2K2.Z8K1.1.Z17K1', isValid: true },
							{ keyPath: 'main.Z2K2.Z8K1.2.Z17K1', isValid: false },
							{ keyPath: 'main.Z2K2.Z8K1.3.Z17K1', isValid: false }
						]
					} );

					const mockErrors = [ {
						errorId: 'main.Z2K2.Z8K1.2.Z17K1',
						errorMessageKey: 'wikilambda-missing-function-input-type-error-message',
						errorType: Constants.ERROR_TYPES.ERROR
					}, {
						errorId: 'main.Z2K2.Z8K1.3.Z17K1',
						errorMessageKey: 'wikilambda-missing-function-input-type-error-message',
						errorType: Constants.ERROR_TYPES.ERROR
					} ];

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 2 );
					expect( store.setError ).toHaveBeenCalledWith( mockErrors[ 0 ] );
					expect( store.setError ).toHaveBeenCalledWith( mockErrors[ 1 ] );
					expect( isValid ).toEqual( false );
				} );

				it( 'Sets errors for a function with invalid output and input fields', () => {
					Object.defineProperty( store, 'getValidatedOutputFields', {
						value: [
							{ keyPath: 'main.Z2K2.Z8K2.Z7K1', isValid: true },
							{ keyPath: 'main.Z2K2.Z8K2.Z881K1', isValid: false }
						]
					} );
					Object.defineProperty( store, 'getValidatedInputFields', {
						value: [
							{ keyPath: 'main.Z2K2.Z8K1.1.Z17K1', isValid: false },
							{ keyPath: 'main.Z2K2.Z8K1.2.Z17K1', isValid: true },
							{ keyPath: 'main.Z2K2.Z8K1.3.Z17K1', isValid: true }
						]
					} );

					const mockErrors = [ {
						errorId: 'main.Z2K2.Z8K2.Z881K1',
						errorMessageKey: 'wikilambda-missing-function-output-error-message',
						errorType: Constants.ERROR_TYPES.ERROR
					}, {
						errorId: 'main.Z2K2.Z8K1.1.Z17K1',
						errorMessageKey: 'wikilambda-missing-function-input-type-error-message',
						errorType: Constants.ERROR_TYPES.ERROR
					} ];

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 2 );
					expect( store.setError ).toHaveBeenCalledWith( mockErrors[ 0 ] );
					expect( store.setError ).toHaveBeenCalledWith( mockErrors[ 1 ] );
					expect( isValid ).toEqual( false );
				} );
			} );

			describe( 'validateZObject implementation', () => {
				beforeEach( () => {
					Object.defineProperty( store, 'getCurrentZObjectType', {
						value: Constants.Z_IMPLEMENTATION
					} );
					Object.defineProperty( store, 'getCurrentTargetFunctionZid', {
						value: 'Z999'
					} );
				} );

				it( 'Does not set error for a valid code implementation', () => {
					const storedImplementation = { Z2K2: {
						Z1K1: 'Z14',
						Z14K1: 'Z999',
						Z14K3: {
							Z1K1: 'Z16',
							Z16K1: 'Z600',
							Z16K2: 'some code'
						}
					} };

					Object.defineProperty( store, 'getCurrentZImplementationType', {
						value: Constants.Z_IMPLEMENTATION_CODE
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedImplementation ) )
					} );

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 0 );
					expect( isValid ).toEqual( true );
				} );

				it( 'Does not set error for a valid composition implementation (function call)', () => {
					const storedImplementation = { Z2K2: {
						Z1K1: 'Z14',
						Z14K1: 'Z999',
						Z14K2: {
							Z1K1: 'Z7',
							Z7K1: 'Z801',
							Z801K1: { Z1K1: 'Z18', Z18K1: 'Z999K1' }
						}
					} };

					Object.defineProperty( store, 'getCurrentZImplementationType', {
						value: Constants.Z_IMPLEMENTATION_COMPOSITION
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedImplementation ) )
					} );

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 0 );
					expect( isValid ).toEqual( true );
				} );

				it( 'Does not set error for a valid composition implementation (argument reference)', () => {
					const storedImplementation = { Z2K2: {
						Z1K1: 'Z14',
						Z14K1: 'Z999',
						Z14K2: {
							Z1K1: 'Z18',
							Z18K1: 'Z999K1'
						}
					} };

					Object.defineProperty( store, 'getCurrentZImplementationType', {
						value: Constants.Z_IMPLEMENTATION_COMPOSITION
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedImplementation ) )
					} );

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 0 );
					expect( isValid ).toEqual( true );
				} );

				it( 'Does not set error for a valid composition implementation (type)', () => {
					const storedImplementation = { Z2K2: {
						Z1K1: 'Z14',
						Z14K1: 'Z999',
						Z14K2: {
							Z1K1: 'Z4',
							Z4K1: 'Z999',
							Z4K2: [ 'Z3' ]
						}
					} };

					Object.defineProperty( store, 'getCurrentZImplementationType', {
						value: Constants.Z_IMPLEMENTATION_COMPOSITION
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedImplementation ) )
					} );

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 0 );
					expect( isValid ).toEqual( true );
				} );

				it( 'Does not set error for a valid builtin implementation', () => {
					const storedImplementation = { Z2K2: {
						Z1K1: 'Z14',
						Z14K1: 'Z999',
						Z14K4: 'Z888'
					} };

					Object.defineProperty( store, 'getCurrentZImplementationType', {
						value: Constants.Z_IMPLEMENTATION_BUILT_IN
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedImplementation ) )
					} );

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 0 );
					expect( isValid ).toEqual( true );
				} );

				it( 'Sets error for an implementation with missing target function', () => {
					const storedImplementation = { Z2K2: {
						Z1K1: 'Z14',
						Z14K1: { Z1K1: 'Z9', Z9K1: '' },
						Z14K3: {
							Z1K1: 'Z16',
							Z16K1: 'Z600',
							Z16K2: 'some code'
						}
					} };

					Object.defineProperty( store, 'getCurrentTargetFunctionZid', {
						value: ''
					} );
					Object.defineProperty( store, 'getCurrentZImplementationType', {
						value: Constants.Z_IMPLEMENTATION_CODE
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedImplementation ) )
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z14K1',
						errorMessageKey: 'wikilambda-zobject-missing-attached-function',
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );

				it( 'Sets error for an implementation with missing composition', () => {
					const storedImplementation = { Z2K2: {
						Z1K1: 'Z14',
						Z14K1: 'Z999',
						Z14K2: {
							Z1K1: 'Z7',
							Z7K1: { Z1K1: 'Z9', Z9K1: '' }
						}
					} };

					Object.defineProperty( store, 'getCurrentZImplementationType', {
						value: Constants.Z_IMPLEMENTATION_COMPOSITION
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedImplementation ) )
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z14K2.Z7K1',
						errorMessageKey: 'wikilambda-zimplememntation-composition-missing',
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );

				it( 'Sets error for a code implementation with missing programming language', () => {
					const storedImplementation = { Z2K2: {
						Z1K1: 'Z14',
						Z14K1: 'Z999',
						Z14K3: {
							Z1K1: 'Z16',
							Z16K1: { Z1K1: 'Z9', Z9K1: '' },
							Z16K2: 'some code'
						}
					} };

					Object.defineProperty( store, 'getCurrentZImplementationType', {
						value: Constants.Z_IMPLEMENTATION_CODE
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedImplementation ) )
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z14K3.Z16K1',
						errorMessageKey: 'wikilambda-zimplementation-code-language-missing',
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );

				it( 'Sets error for a code implementation with missing code value', () => {
					const storedImplementation = { Z2K2: {
						Z1K1: 'Z14',
						Z14K1: 'Z999',
						Z14K3: {
							Z1K1: 'Z16',
							Z16K1: 'Z600',
							Z16K2: ''
						}
					} };

					Object.defineProperty( store, 'getCurrentZImplementationType', {
						value: Constants.Z_IMPLEMENTATION_CODE
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedImplementation ) )
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z14K3.Z16K2',
						errorMessageKey: 'wikilambda-zimplementation-code-missing',
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );
			} );

			describe( 'validateZObject tester', () => {
				beforeEach( () => {
					Object.defineProperty( store, 'getCurrentZObjectType', {
						value: Constants.Z_TESTER
					} );
					Object.defineProperty( store, 'getCurrentTargetFunctionZid', {
						value: 'Z999'
					} );
				} );

				it( 'Does not set error for a valid tester', () => {
					const storedTester = { Z2K2: {
						Z1K1: 'Z20',
						Z20K1: 'Z999',
						Z20K2: {
							Z1K1: 'Z7',
							Z7K1: 'Z999',
							Z999K1: 'foo'
						},
						Z20K3: {
							Z1K1: 'Z7',
							Z7K1: 'Z866',
							Z866K2: 'foo'
						}
					} };
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedTester ) )
					} );

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 0 );
					expect( isValid ).toEqual( true );
				} );

				it( 'Sets error for a tester with missing target function', () => {
					const storedTester = { Z2K2: {
						Z1K1: 'Z20',
						Z20K1: { Z1K1: 'Z9', Z9K1: '' },
						Z20K2: {
							Z1K1: 'Z7',
							Z7K1: 'Z801',
							Z801K1: 'foo'
						},
						Z20K3: {
							Z1K1: 'Z7',
							Z7K1: 'Z866',
							Z866K2: 'foo'
						}
					} };
					Object.defineProperty( store, 'getCurrentTargetFunctionZid', {
						value: ''
					} );
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedTester ) )
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z20K1',
						errorMessageKey: 'wikilambda-zobject-missing-attached-function',
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );

				it( 'Sets error for a tester with missing call', () => {
					const storedTester = { Z2K2: {
						Z1K1: 'Z20',
						Z20K1: 'Z999',
						Z20K2: {
							Z1K1: 'Z7',
							Z7K1: { Z1K1: 'Z9', Z9K1: '' }
						},
						Z20K3: {
							Z1K1: 'Z7',
							Z7K1: 'Z866',
							Z866K2: 'foo'
						}
					} };
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedTester ) )
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z20K2.Z7K1',
						errorMessageKey: 'wikilambda-ztester-missing-call-function',
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );

				it( 'Does not set error for a tester that uses the function in a nested call', () => {
					const storedTester = { Z2K2: {
						Z1K1: 'Z20',
						Z20K1: 'Z999',
						Z20K2: {
							Z1K1: 'Z7',
							Z7K1: 'Z801',
							Z801K1: { Z1K1: 'Z7', Z7K1: 'Z999', Z999K1: 'foo' }
						},
						Z20K3: {
							Z1K1: 'Z7',
							Z7K1: 'Z866',
							Z866K2: 'foo'
						}
					} };
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedTester ) )
					} );

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 0 );
					expect( isValid ).toEqual( true );
				} );

				it( 'Sets error for a tester whose call does not use the function', () => {
					const storedTester = { Z2K2: {
						Z1K1: 'Z20',
						Z20K1: 'Z999',
						Z20K2: {
							Z1K1: 'Z7',
							Z7K1: 'Z801',
							Z801K1: { Z1K1: 'Z6', Z6K1: 'Z999' }
						},
						Z20K3: {
							Z1K1: 'Z7',
							Z7K1: 'Z866',
							Z866K2: 'foo'
						}
					} };
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedTester ) )
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z20K2.Z7K1',
						errorMessageKey: 'wikilambda-ztester-call-missing-target-function',
						errorParams: [ 'Z999' ],
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );

				it( 'Sets error for a tester with missing validation', () => {
					const storedTester = { Z2K2: {
						Z1K1: 'Z20',
						Z20K1: 'Z999',
						Z20K2: {
							Z1K1: 'Z7',
							Z7K1: 'Z999',
							Z999K1: 'foo'
						},
						Z20K3: {
							Z1K1: 'Z7',
							Z7K1: { Z1K1: 'Z9', Z9K1: '' }
						}
					} };
					Object.defineProperty( store, 'getJsonObject', {
						value: jest.fn().mockReturnValue( canonicalToHybrid( storedTester ) )
					} );

					const mockError = {
						errorId: 'main.Z2K2.Z20K3.Z7K1',
						errorMessageKey: 'wikilambda-ztester-missing-validation-function',
						errorType: Constants.ERROR_TYPES.ERROR
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockError );
					expect( isValid ).toEqual( false );
				} );
			} );

			describe( 'validateZObject empty references', () => {
				beforeEach( () => {
					Object.defineProperty( store, 'getValidatedOutputFields', {
						value: []
					} );
					Object.defineProperty( store, 'getValidatedInputFields', {
						value: []
					} );
				} );

				it( 'Sets warning for zobject with empty Z9K1 reference', () => {
					const zobjectWithEmptyRef = canonicalToHybrid( {
						Z1K1: 'Z2',
						Z2K2: {
							Z1K1: 'Z8',
							Z8K2: { Z1K1: 'Z9', Z9K1: '' }
						}
					} );

					store.jsonObject.main = zobjectWithEmptyRef;

					const mockWarning = {
						errorId: 'main.Z2K2.Z8K2',
						errorMessageKey: 'wikilambda-empty-reference-warning',
						errorType: Constants.ERROR_TYPES.WARNING
					};

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 1 );
					expect( store.setError ).toHaveBeenCalledWith( mockWarning );
					// Should still be valid as it's just a warning
					expect( isValid ).toEqual( true );
				} );

				it( 'Sets warnings for zobject with multiple empty Z9K1 references', () => {
					const zobjectWithMultipleEmptyRefs = canonicalToHybrid( {
						Z1K1: 'Z2',
						Z2K2: {
							Z1K1: 'Z8',
							Z8K1: [
								'Z17',
								{
									Z1K1: 'Z17',
									Z17K1: { Z1K1: 'Z9', Z9K1: '' },
									Z17K2: 'Z123K1'
								}
							],
							Z8K2: { Z1K1: 'Z9', Z9K1: '' }
						}
					} );

					store.jsonObject.main = zobjectWithMultipleEmptyRefs;

					const mockWarnings = [
						{
							errorId: 'main.Z2K2.Z8K1.1.Z17K1',
							errorMessageKey: 'wikilambda-empty-reference-warning',
							errorType: Constants.ERROR_TYPES.WARNING
						},
						{
							errorId: 'main.Z2K2.Z8K2',
							errorMessageKey: 'wikilambda-empty-reference-warning',
							errorType: Constants.ERROR_TYPES.WARNING
						}
					];

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 2 );
					expect( store.setError ).toHaveBeenCalledWith( mockWarnings[ 0 ] );
					expect( store.setError ).toHaveBeenCalledWith( mockWarnings[ 1 ] );
					// Should still be valid as they're just warnings
					expect( isValid ).toEqual( true );
				} );

				it( 'Does not set warning for zobject with valid Z9K1 references', () => {
					const zobjectWithValidRefs = canonicalToHybrid( {
						Z1K1: 'Z2',
						Z2K2: {
							Z1K1: 'Z8',
							Z8K2: { Z1K1: 'Z9', Z9K1: 'Z6' }
						}
					} );

					store.jsonObject.main = zobjectWithValidRefs;

					const isValid = store.validateZObject();
					expect( store.setError ).not.toHaveBeenCalled();
					expect( isValid ).toEqual( true );
				} );

				it( 'Sets warnings for nested empty Z9K1 references', () => {
					const zobjectWithNestedEmptyRefs = canonicalToHybrid( {
						Z1K1: 'Z2',
						Z2K2: {
							Z1K1: 'Z8',
							Z8K1: [
								'Z17',
								{
									Z1K1: 'Z17',
									Z17K1: {
										Z1K1: 'Z7',
										Z7K1: { Z1K1: 'Z9', Z9K1: '' },
										Z881K1: { Z1K1: 'Z9', Z9K1: '' }
									},
									Z17K2: 'Z123K1'
								}
							]
						}
					} );

					store.jsonObject.main = zobjectWithNestedEmptyRefs;

					const mockWarnings = [
						{
							errorId: 'main.Z2K2.Z8K1.1.Z17K1.Z7K1',
							errorMessageKey: 'wikilambda-empty-reference-warning',
							errorType: Constants.ERROR_TYPES.WARNING
						},
						{
							errorId: 'main.Z2K2.Z8K1.1.Z17K1.Z881K1',
							errorMessageKey: 'wikilambda-empty-reference-warning',
							errorType: Constants.ERROR_TYPES.WARNING
						}
					];

					const isValid = store.validateZObject();
					expect( store.setError ).toHaveBeenCalledTimes( 2 );
					expect( store.setError ).toHaveBeenCalledWith( mockWarnings[ 0 ] );
					expect( store.setError ).toHaveBeenCalledWith( mockWarnings[ 1 ] );
					expect( isValid ).toEqual( true );
				} );
			} );
		} );

		describe( 'submitZObject', () => {
			let postWithEditTokenMock;

			beforeEach( () => {
				store.jsonObject = { main: {} };

				postWithEditTokenMock = jest.fn( () => new Promise( ( resolve ) => {
					resolve( { wikilambda_edit: { page: 'sample' } } );
				} ) );
				mw.Api = jest.fn( function () {
					return {
						postWithEditToken: postWithEditTokenMock
					};
				} );

				Object.defineProperty( store, 'isCreateNewPage', {
					value: true
				} );
				Object.defineProperty( store, 'getCurrentZObjectId', {
					value: 'Z0'
				} );
			} );

			it( 'submits a new zobject to create', () => {
				const zobject = {
					Z1K1: 'Z2',
					Z2K1: { Z1K1: 'Z6', Z6K1: 'Z0' },
					Z2K2: 'some object',
					Z2K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
				};
				store.jsonObject.main = canonicalToHybrid( zobject );
				store.isCreateNewPage = true;

				store.submitZObject( { summary: 'A summary' } );

				expect( mw.Api ).toHaveBeenCalledTimes( 1 );
				expect( postWithEditTokenMock ).toHaveBeenCalledWith( {
					action: 'wikilambda_edit',
					format: 'json',
					formatversion: '2',
					uselang: 'en',
					summary: 'A summary',
					zid: undefined,
					zobject: JSON.stringify( zobject )
				}, { signal: undefined } );
			} );

			it( 'submits an existing zobject to edit', () => {
				const zobject = {
					Z1K1: 'Z2',
					Z2K1: { Z1K1: 'Z6', Z6K1: 'Z999' },
					Z2K2: 'some object',
					Z2K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
				};
				store.jsonObject.main = canonicalToHybrid( zobject );
				store.isCreateNewPage = false;

				store.submitZObject( { summary: 'A summary' } );

				expect( mw.Api ).toHaveBeenCalledTimes( 1 );
				expect( postWithEditTokenMock ).toHaveBeenCalledWith( {
					action: 'wikilambda_edit',
					format: 'json',
					formatversion: '2',
					uselang: 'en',
					summary: 'A summary',
					zid: 'Z0',
					zobject: JSON.stringify( zobject )
				}, { signal: undefined } );
			} );

			it( 'submits an object after calling transform', () => {
				const zobject = {
					Z1K1: 'Z2',
					Z2K1: { Z1K1: 'Z6', Z6K1: 'Z999' },
					Z2K2: 'some object',
					Z2K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
				};
				store.jsonObject.main = canonicalToHybrid( zobject );
				store.isCreateNewPage = false;
				store.transformZObjectForSubmission = jest.fn();

				store.submitZObject( { summary: 'A summary' } );

				expect( store.transformZObjectForSubmission ).toHaveBeenCalledWith();

				expect( mw.Api ).toHaveBeenCalledTimes( 1 );
				expect( postWithEditTokenMock ).toHaveBeenCalledWith( {
					action: 'wikilambda_edit',
					format: 'json',
					formatversion: '2',
					uselang: 'en',
					summary: 'A summary',
					zid: 'Z0',
					zobject: JSON.stringify( zobject )
				}, { signal: undefined } );
			} );

			it( 'submits a function with its implementations and testers', () => {
				const zobject = JSON.parse(
					fs.readFileSync( path.join( __dirname, './objects/getZFunction.json' ) )
				).clean;

				store.jsonObject.main = canonicalToHybrid( zobject );
				// The function identity (Z8K5) is a self-reference: the editor builds it
				// as a Z9 reference to the placeholder, not a string. Mirror that here,
				// since Z0 is not a valid zid format and canonicalToHybrid treats a bare
				// "Z0" as a string.
				store.jsonObject.main.Z2K2.Z8K5 = { Z1K1: 'Z9', Z9K1: 'Z0' };
				store.getCurrentZObjectId = 'Z0';
				store.isCreateNewPage = false;

				store.submitZObject( { summary: 'A summary' } );

				// The server disconnects them if the edit changes the function signature
				expect( mw.Api ).toHaveBeenCalledTimes( 1 );
				expect( postWithEditTokenMock ).toHaveBeenCalledWith( {
					action: 'wikilambda_edit',
					format: 'json',
					formatversion: '2',
					uselang: 'en',
					summary: 'A summary',
					zid: 'Z0',
					zobject: JSON.stringify( zobject )
				}, { signal: undefined } );
			} );

			describe( 'editor state after the submission', () => {
				// The transformation removes the empty label and the invalid list item
				const zobject = {
					Z1K1: 'Z2',
					Z2K1: { Z1K1: 'Z6', Z6K1: 'Z0' },
					Z2K2: [ 'Z6', { Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'invalid item' }, 'valid item' ],
					Z2K3: { Z1K1: 'Z12', Z12K1: [ 'Z11', { Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: '' } ] }
				};
				const transformed = {
					Z1K1: 'Z2',
					Z2K1: { Z1K1: 'Z6', Z6K1: 'Z0' },
					Z2K2: [ 'Z6', 'valid item' ],
					Z2K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
				};
				const invalidListItems = { 'main.Z2K2': [ 1 ] };
				// The removal of the invalid list item moves the warning of the valid item
				const warning = [ { messageKey: 'mock-warning' } ];

				beforeEach( () => {
					store.jsonObject.main = canonicalToHybrid( zobject );
					store.invalidListItems = JSON.parse( JSON.stringify( invalidListItems ) );
					store.errors = { 'main.Z2K2.2': warning };
				} );

				it( 'keeps the transformed object when the submission succeeds', async () => {
					await store.submitZObject( { summary: 'A summary' } );

					expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( transformed );
					expect( store.invalidListItems ).toEqual( {} );
					expect( store.errors ).toEqual( { 'main.Z2K2.1': warning } );
				} );

				it( 'restores the object, the invalid list items and the errors when the submission fails', async () => {
					const error = new ApiError( 'http', { error: { message: 'mock submission error' } } );
					postWithEditTokenMock.mockImplementation( () => Promise.reject( error ) );

					await expect( store.submitZObject( { summary: 'A summary' } ) ).rejects.toBe( error );

					// The request contained the transformed object
					expect( postWithEditTokenMock ).toHaveBeenCalledWith(
						expect.objectContaining( { zobject: JSON.stringify( transformed ) } ),
						{ signal: undefined }
					);
					expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( zobject );
					expect( store.invalidListItems ).toEqual( invalidListItems );
					expect( store.errors ).toEqual( { 'main.Z2K2.2': warning } );
				} );
			} );

			it( 'submits an object after cleaning empty monolingual objects', () => {
				const zobject = JSON.parse(
					fs.readFileSync( path.join( __dirname, './objects/getZFunction.json' ) )
				);

				store.jsonObject.main = canonicalToHybrid( zobject.dirty );
				// The function identity (Z8K5) is a self-reference: the editor builds it
				// as a Z9 reference to the placeholder, not a string. Mirror that here,
				// since Z0 is not a valid zid format and canonicalToHybrid treats a bare
				// "Z0" as a string.
				store.jsonObject.main.Z2K2.Z8K5 = { Z1K1: 'Z9', Z9K1: 'Z0' };
				store.getCurrentZObjectId = 'Z0';
				store.isCreateNewPage = false;

				store.submitZObject( { summary: 'A summary' } );

				expect( mw.Api ).toHaveBeenCalledTimes( 1 );

				expect( postWithEditTokenMock ).toHaveBeenCalledWith( {
					action: 'wikilambda_edit',
					format: 'json',
					formatversion: '2',
					uselang: 'en',
					summary: 'A summary',
					zid: 'Z0',
					zobject: JSON.stringify( zobject.clean )
				}, { signal: undefined } );
			} );

			it( 'submits an object after removing invalid list items', () => {
				Object.defineProperty( store, 'removeEmptyMonolingualValues', {
					value: jest.fn()
				} );
				const initialObject = {
					Z2K2: [
						'Z6',
						{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'invalid' },
						'valid'
					],
					Z2K3: {
						Z1K1: 'Z12',
						Z12K1: [
							'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'valid label 1' },
							'invalid label 1',
							'invalid label 2',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'valid label 2' }
						]
					}
				};

				store.jsonObject.main = canonicalToHybrid( initialObject );
				store.getCurrentZObjectId = 'Z0';
				store.isCreateNewPage = false;

				Object.defineProperty( store, 'hasInvalidListItems', {
					value: true
				} );
				Object.defineProperty( store, 'getInvalidListItems', {
					value: {
						'main.Z2K2': [ 1 ],
						'main.Z2K3.Z12K1': [ 2, 3 ]
					}
				} );
				store.deleteListItemsByKeyPath = jest.fn();
				store.clearInvalidListItems = jest.fn();

				store.submitZObject( { summary: 'A summary' } );

				expect( store.deleteListItemsByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2' ],
					indexes: [ 1 ]
				} );
				expect( store.deleteListItemsByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K3', 'Z12K1' ],
					indexes: [ 2, 3 ]
				} );
				expect( store.clearInvalidListItems ).toHaveBeenCalled();
			} );

			describe( 'edit conflict check', () => {
				beforeEach( () => {
					store.jsonObject.main = canonicalToHybrid( {
						Z1K1: 'Z2',
						Z2K1: { Z1K1: 'Z6', Z6K1: 'Z999' },
						Z2K2: 'some object',
						Z2K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
					} );
					store.currentRevisionId = 12345;
				} );

				it( 'sends the loaded revision as base revision if checkEditConflict is set', () => {
					store.submitZObject( { summary: 'A summary', checkEditConflict: true } );

					expect( postWithEditTokenMock ).toHaveBeenCalledWith(
						expect.objectContaining( { baserevid: 12345 } ),
						{ signal: undefined }
					);
				} );

				it( 'does not send a base revision by default', () => {
					store.submitZObject( { summary: 'A summary' } );

					expect( postWithEditTokenMock.mock.calls[ 0 ][ 0 ].baserevid ).toBeUndefined();
				} );

				it( 'does not send a base revision if the loaded revision is unknown', () => {
					store.currentRevisionId = null;
					store.submitZObject( { summary: 'A summary', checkEditConflict: true } );

					// A null value would reach the API as an empty, invalid baserevid
					expect( postWithEditTokenMock.mock.calls[ 0 ][ 0 ].baserevid ).toBeUndefined();
				} );

				it( 'stores the new revision returned by a successful save', async () => {
					postWithEditTokenMock.mockResolvedValueOnce( {
						wikilambda_edit: { page: 'Z999', revisionId: 12346 }
					} );

					const response = await store.submitZObject( { summary: 'A summary', checkEditConflict: true } );

					expect( response ).toEqual( { page: 'Z999', revisionId: 12346 } );
					expect( store.getCurrentRevisionId ).toBe( 12346 );
				} );

				it( 'keeps the loaded revision if the response has no revision', async () => {
					const response = await store.submitZObject( { summary: 'A summary', checkEditConflict: true } );

					expect( response ).toEqual( { page: 'sample' } );
					expect( store.getCurrentRevisionId ).toBe( 12345 );
				} );
			} );

			describe( 'undo', () => {
				beforeEach( () => {
					store.jsonObject.main = canonicalToHybrid( {
						Z1K1: 'Z2',
						Z2K1: { Z1K1: 'Z6', Z6K1: 'Z999' },
						Z2K2: 'some object',
						Z2K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
					} );
				} );

				const getConfig = mw.config.get.getMockImplementation();

				afterEach( () => {
					mw.config.get.mockImplementation( getConfig );
				} );

				it( 'sends the undo revisions if the editor loaded an undo', () => {
					mw.config.get.mockImplementation( ( key ) => (
						key === 'wgWikiLambda' ?
							Object.assign( {}, getConfig( key ), { undo: { rev: 12345, after: 12344 } } ) :
							getConfig( key )
					) );
					store.submitZObject( { summary: 'A summary' } );

					expect( postWithEditTokenMock ).toHaveBeenCalledWith(
						expect.objectContaining( { undo: 12345, undoafter: 12344 } ),
						{ signal: undefined }
					);
				} );

				it( 'does not send undo revisions otherwise', () => {
					store.submitZObject( { summary: 'A summary' } );

					expect( postWithEditTokenMock.mock.calls[ 0 ][ 0 ].undo ).toBeUndefined();
					expect( postWithEditTokenMock.mock.calls[ 0 ][ 0 ].undoafter ).toBeUndefined();
				} );
			} );
		} );

		describe( 'transformZObjectForSubmission', () => {
			beforeEach( () => {
				store.removeEmptyMonolingualValues = jest.fn();
				store.removeEmptyAliasValues = jest.fn();
				store.removeEmptyArguments = jest.fn();
				store.removeEmptyTypeFunctions = jest.fn();
				store.deleteListItemsByKeyPath = jest.fn();
				store.recalculateKeys = jest.fn();
				store.clearInvalidListItems = jest.fn();
				store.setEmptyIsIdentityAsFalse = jest.fn();

				const zobject = { Z2K2: 'string object' };
				Object.defineProperty( store, 'getJsonObject', {
					value: jest.fn().mockReturnValue( canonicalToHybrid( zobject ) )
				} );
			} );

			it( 'removes empty names', () => {
				store.transformZObjectForSubmission();
				expect( store.removeEmptyMonolingualValues ).toHaveBeenCalledWith( [ 'main', 'Z2K3' ] );
			} );

			it( 'removes empty descriptions', () => {
				store.transformZObjectForSubmission();
				expect( store.removeEmptyMonolingualValues ).toHaveBeenCalledWith( [ 'main', 'Z2K5' ] );
			} );

			it( 'removes empty aliases', () => {
				store.transformZObjectForSubmission();
				expect( store.removeEmptyAliasValues ).toHaveBeenCalled();
			} );

			it( 'does not remove empty arguments if it is not a function', () => {
				store.transformZObjectForSubmission();
				expect( store.removeEmptyArguments ).not.toHaveBeenCalled();
			} );

			it( 'removes empty arguments if it is a function', () => {
				Object.defineProperty( store, 'getJsonObject', {
					value: jest.fn().mockReturnValue( canonicalToHybrid( { Z2K2: { Z1K1: 'Z8' } } ) )
				} );

				store.transformZObjectForSubmission();
				expect( store.removeEmptyArguments ).toHaveBeenCalled();
			} );

			it( 'removes undefined parser, renderer and equality functions if it is a type', () => {
				Object.defineProperty( store, 'getJsonObject', {
					value: jest.fn().mockReturnValue( canonicalToHybrid( { Z2K2: {
						Z1K1: 'Z4',
						Z4K2: [ 'Z3' ]
					} } ) )
				} );

				store.transformZObjectForSubmission();
				expect( store.removeEmptyTypeFunctions ).toHaveBeenCalled();
			} );

			it( 'recalculates keys if it is a type', () => {
				Object.defineProperty( store, 'getJsonObject', {
					value: jest.fn().mockReturnValue( canonicalToHybrid( { Z2K2: {
						Z1K1: 'Z4',
						Z4K2: [ 'Z3' ]
					} } ) )
				} );

				store.transformZObjectForSubmission();
				expect( store.recalculateKeys ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z4K2' ] );
			} );

			it( 'sets emtpy isIdentity/Z3K4 keys to false if it is a type', () => {
				Object.defineProperty( store, 'getJsonObject', {
					value: jest.fn().mockReturnValue( canonicalToHybrid( { Z2K2: {
						Z1K1: 'Z4',
						Z4K2: [ 'Z3',
							{ Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z999K1', Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } },
							{ Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z999K1', Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } }
						]
					} } ) )
				} );

				store.transformZObjectForSubmission();
				expect( store.setEmptyIsIdentityAsFalse ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z4K2', 1 ] );
				expect( store.setEmptyIsIdentityAsFalse ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z4K2', 2 ] );
			} );

			it( 'removes empty key labels if it is a type', () => {
				Object.defineProperty( store, 'getJsonObject', {
					value: jest.fn().mockReturnValue( canonicalToHybrid( { Z2K2: {
						Z1K1: 'Z4',
						Z4K2: [ 'Z3',
							{ Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z999K1', Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } },
							{ Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z999K1', Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } }
						]
					} } ) )
				} );

				store.transformZObjectForSubmission();
				expect( store.removeEmptyMonolingualValues ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z4K2', 1, 'Z3K3' ] );
				expect( store.removeEmptyMonolingualValues ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z4K2', 2, 'Z3K3' ] );
			} );

			it( 'recalculates keys if it is an error type', () => {
				Object.defineProperty( store, 'getJsonObject', {
					value: jest.fn().mockReturnValue( canonicalToHybrid( { Z2K2: {
						Z1K1: 'Z50',
						Z50K1: [ 'Z3' ]
					} } ) )
				} );

				store.transformZObjectForSubmission();
				expect( store.recalculateKeys ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z50K1' ] );
			} );

			it( 'sets emtpy isIdentity/Z3K4 keys to false if it is an errortype', () => {
				Object.defineProperty( store, 'getJsonObject', {
					value: jest.fn().mockReturnValue( canonicalToHybrid( { Z2K2: {
						Z1K1: 'Z50',
						Z50K1: [ 'Z3',
							{ Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z999K1', Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } },
							{ Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z999K1', Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } }
						]
					} } ) )
				} );

				store.transformZObjectForSubmission();
				expect( store.setEmptyIsIdentityAsFalse ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z50K1', 1 ] );
				expect( store.setEmptyIsIdentityAsFalse ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z50K1', 2 ] );
			} );

			it( 'removes empty key labels if it is an errortype', () => {
				Object.defineProperty( store, 'getJsonObject', {
					value: jest.fn().mockReturnValue( canonicalToHybrid( { Z2K2: {
						Z1K1: 'Z50',
						Z50K1: [ 'Z3',
							{ Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z999K1', Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } },
							{ Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z999K1', Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } }
						]
					} } ) )
				} );

				store.transformZObjectForSubmission();
				expect( store.removeEmptyMonolingualValues ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z50K1', 1, 'Z3K3' ] );
				expect( store.removeEmptyMonolingualValues ).toHaveBeenCalledWith( [ 'main', 'Z2K2', 'Z50K1', 2, 'Z3K3' ] );
			} );

			it( 'removes list items marked as invalid', () => {
				store.jsonObject.main = canonicalToHybrid( { Z2K2: [ 'Z6', 'a', { Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'b' } ] } );
				Object.defineProperty( store, 'hasInvalidListItems', {
					value: true
				} );
				Object.defineProperty( store, 'getInvalidListItems', {
					value: {
						'main.Z2K2': [ 2 ]
					}
				} );

				store.transformZObjectForSubmission();
				expect( store.deleteListItemsByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2' ],
					indexes: [ 2 ]
				} );
				expect( store.clearInvalidListItems ).toHaveBeenCalled();
			} );

			it( 'skips a list that is not there anymore', () => {
				store.jsonObject.main = canonicalToHybrid( { Z2K2: 'not a list' } );
				Object.defineProperty( store, 'hasInvalidListItems', {
					value: true
				} );
				Object.defineProperty( store, 'getInvalidListItems', {
					value: {
						'main.Z2K2': [ 1 ],
						'main.Z2K2.Z20K2.Z10001K1': []
					}
				} );

				store.transformZObjectForSubmission();
				expect( store.deleteListItemsByKeyPath ).not.toHaveBeenCalled();
				expect( store.clearInvalidListItems ).toHaveBeenCalledWith( 'main.Z2K2' );
				expect( store.clearInvalidListItems ).toHaveBeenCalledWith( 'main.Z2K2.Z20K2.Z10001K1' );
			} );

			it( 'skips list items that are not there anymore', () => {
				store.jsonObject.main = canonicalToHybrid( { Z2K2: [ 'Z6', 'a', { Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'b' } ] } );
				Object.defineProperty( store, 'hasInvalidListItems', {
					value: true
				} );
				Object.defineProperty( store, 'getInvalidListItems', {
					value: {
						'main.Z2K2': [ 2, 3, 4 ]
					}
				} );

				store.transformZObjectForSubmission();
				expect( store.deleteListItemsByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2' ],
					indexes: [ 2 ]
				} );
			} );

			it( 'does not remove a marked item that now matches the item type of the list', () => {
				store.jsonObject.main = canonicalToHybrid( { Z2K2: [ 'Z6', 'a', 'b' ] } );
				Object.defineProperty( store, 'hasInvalidListItems', {
					value: true
				} );
				Object.defineProperty( store, 'getInvalidListItems', {
					value: {
						'main.Z2K2': [ 2 ]
					}
				} );

				store.transformZObjectForSubmission();
				expect( store.deleteListItemsByKeyPath ).toHaveBeenCalledWith( {
					keyPath: [ 'main', 'Z2K2' ],
					indexes: []
				} );
			} );

			it( 'removes the items of the lists inside list items first', () => {
				store.jsonObject.main = canonicalToHybrid( { Z2K2: [
					{ Z1K1: 'Z7', Z7K1: 'Z881', Z881K1: 'Z6' },
					'not a list',
					[ 'Z6', 'a', { Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'b' } ]
				] } );
				Object.defineProperty( store, 'hasInvalidListItems', {
					value: true
				} );
				Object.defineProperty( store, 'getInvalidListItems', {
					value: {
						'main.Z2K2': [ 1 ],
						'main.Z2K2.2': [ 2 ]
					}
				} );

				store.transformZObjectForSubmission();
				expect( store.deleteListItemsByKeyPath ).toHaveBeenNthCalledWith( 1, {
					keyPath: [ 'main', 'Z2K2', '2' ],
					indexes: [ 2 ]
				} );
				expect( store.deleteListItemsByKeyPath ).toHaveBeenNthCalledWith( 2, {
					keyPath: [ 'main', 'Z2K2' ],
					indexes: [ 1 ]
				} );
			} );

			it( 'does not remove list items if none are marked as invalid', () => {
				Object.defineProperty( store, 'hasInvalidListItems', {
					value: false
				} );

				store.transformZObjectForSubmission();
				expect( store.deleteListItemsByKeyPath ).not.toHaveBeenCalled();
				expect( store.clearInvalidListItems ).not.toHaveBeenCalled();
			} );
		} );

		describe( 'invalid list items after the user changes the list', () => {
			// The user changes the item type of the list from Object to String,
			// thus the Boolean item is marked as invalid
			beforeEach( () => {
				store.jsonObject.main = canonicalToHybrid( {
					Z1K1: 'Z2',
					Z2K1: { Z1K1: 'Z6', Z6K1: 'Z0' },
					Z2K2: [ 'Z1', 'foo', { Z1K1: 'Z40', Z40K1: 'Z41' }, 'bar' ],
					Z2K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
				} );
				store.setValueByKeyPath( {
					keyPath: [ 'main', 'Z2K2', '0' ],
					value: canonicalToHybrid( 'Z6' )
				} );
				store.handleListTypeChange( {
					keyPath: 'main.Z2K2',
					objectValue: store.jsonObject.main.Z2K2,
					newType: 'Z6'
				} );
			} );

			it( 'removes the invalid item after the user deletes an item before it', () => {
				store.deleteListItemsByKeyPath( { keyPath: [ 'main', 'Z2K2' ], indexes: [ 1 ] } );

				store.transformZObjectForSubmission();
				expect( hybridToCanonical( store.jsonObject.main.Z2K2 ) ).toEqual( [ 'Z6', 'bar' ] );
			} );

			it( 'removes the invalid item after the user moves it', () => {
				store.moveListItemByKeyPath( { keyPath: [ 'main', 'Z2K2', '2' ], toIndex: 1 } );

				store.transformZObjectForSubmission();
				expect( hybridToCanonical( store.jsonObject.main.Z2K2 ) ).toEqual( [ 'Z6', 'foo', 'bar' ] );
			} );

			it( 'removes the invalid item after the user inserts an item before it', () => {
				store.insertListItemAtKeyPath( {
					keyPath: [ 'main', 'Z2K2', '1' ],
					value: canonicalToHybrid( 'new' )
				} );

				store.transformZObjectForSubmission();
				expect( hybridToCanonical( store.jsonObject.main.Z2K2 ) ).toEqual( [ 'Z6', 'new', 'foo', 'bar' ] );
			} );

			it( 'keeps the item after the user changes it to the item type of the list', () => {
				store.setValueByKeyPath( {
					keyPath: [ 'main', 'Z2K2', '2' ],
					value: canonicalToHybrid( 'baz' )
				} );

				store.transformZObjectForSubmission();
				expect( hybridToCanonical( store.jsonObject.main.Z2K2 ) ).toEqual( [ 'Z6', 'foo', 'baz', 'bar' ] );
			} );
		} );

		describe( 'removeEmptyMonolingualValues', () => {
			it( 'does nothing when nothing is present', () => {
				const zobject = {
					Z2K3: {
						Z1K1: 'Z12',
						Z12K1: [ 'Z11' ]
					}
				};
				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyMonolingualValues( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_LABEL
				] );

				expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( zobject );
			} );

			it( 'removes monolingual value when text is empty', () => {
				const zobject = {
					Z2K3: {
						Z1K1: 'Z12',
						Z12K1: [
							'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1003', Z11K2: '' },
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'this is good' }
						]
					}
				};
				const expected = {
					Z2K3: {
						Z1K1: 'Z12',
						Z12K1: [
							'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'this is good' }
						]
					}
				};
				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyMonolingualValues( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_LABEL
				] );

				expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( expected );
			} );

			it( 'removes monolingual value when language is empty', () => {
				const zobject = {
					Z2K3: {
						Z1K1: 'Z12',
						Z12K1: [
							'Z11',
							{ Z1K1: 'Z11', Z11K1: '', Z11K2: 'this is bad' },
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'this is good' }
						]
					}
				};

				const expected = {
					Z2K3: {
						Z1K1: 'Z12',
						Z12K1: [
							'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'this is good' }
						]
					}
				};
				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyMonolingualValues( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_LABEL
				] );

				expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( expected );
			} );

			it( 'does not remove well formed monolingual values', () => {
				const zobject = {
					Z2K3: {
						Z1K1: 'Z12',
						Z12K1: [
							'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1003', Z11K2: 'esto está bien' },
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'this is good' }
						]
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyMonolingualValues( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_LABEL
				] );

				expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( zobject );
			} );

			it( 'only removes values of the given key', () => {
				const zobject = {
					Z2K3: {
						Z1K1: 'Z12',
						Z12K1: [
							'Z11',
							{ Z1K1: 'Z11', Z11K1: '', Z11K2: 'remove this…' }
						]
					},
					Z2K5: {
						Z1K1: 'Z12',
						Z12K1: [
							'Z11',
							{ Z1K1: 'Z11', Z11K1: '', Z11K2: '…but not this' }
						]
					}
				};

				const expected = {
					Z2K3: {
						Z1K1: 'Z12',
						Z12K1: [ 'Z11' ]
					},
					Z2K5: {
						Z1K1: 'Z12',
						Z12K1: [
							'Z11',
							{ Z1K1: 'Z11', Z11K1: '', Z11K2: '…but not this' }
						]
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyMonolingualValues( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_LABEL
				] );

				expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( expected );
			} );
		} );

		describe( 'setEmptyIsIdentityAsFalse', () => {
			it( 'does nothing when no Z3K4 key is present', () => {
				const zobject = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1'
				} };

				const expected = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1'
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.setEmptyIsIdentityAsFalse( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated ).toEqual( expected );
			} );

			it( 'does nothing when Z3K4 is true literal', () => {
				const zobject = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: { Z1K1: 'Z40', Z40K1: 'Z41' }
				} };

				const expected = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: { Z1K1: 'Z40', Z40K1: 'Z41' }
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.setEmptyIsIdentityAsFalse( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated ).toEqual( expected );
			} );

			it( 'does nothing when Z3K4 is true reference', () => {
				const zobject = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: 'Z41'
				} };

				const expected = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: 'Z41'
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.setEmptyIsIdentityAsFalse( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated ).toEqual( expected );
			} );

			it( 'does nothing when Z3K4 is false literal', () => {
				const zobject = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: { Z1K1: 'Z40', Z40K1: 'Z42' }
				} };

				const expected = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: { Z1K1: 'Z40', Z40K1: 'Z42' }
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.setEmptyIsIdentityAsFalse( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated ).toEqual( expected );
			} );

			it( 'does nothing when Z3K4 is false reference', () => {
				const zobject = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: 'Z42'
				} };

				const expected = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: 'Z42'
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.setEmptyIsIdentityAsFalse( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated ).toEqual( expected );
			} );

			it( 'sets to false when Z3K4 is empty literal', () => {
				const zobject = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: { Z1K1: 'Z40', Z40K1: { Z1K1: 'Z9', Z9K1: '' } }
				} };

				const expected = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: { Z1K1: 'Z40', Z40K1: 'Z42' }
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.setEmptyIsIdentityAsFalse( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated ).toEqual( expected );
			} );

			it( 'sets to false when Z3K4 is empty reference', () => {
				const zobject = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: { Z1K1: 'Z9', Z9K1: '' }
				} };

				const expected = { Z2K2: {
					Z1K1: 'Z3',
					Z3K1: 'Z6',
					Z3K2: 'Z111K1',
					Z3K4: 'Z42'
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.setEmptyIsIdentityAsFalse( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated ).toEqual( expected );
			} );
		} );

		describe( 'removeEmptyAliasValues', () => {
			it( 'removes empty strings from the stringset', () => {
				const zobject = {
					Z2K4: {
						Z1K1: 'Z32',
						Z32K1: [
							'Z31',
							{ Z1K1: 'Z31', Z31K1: 'Z1003', Z31K2: [ 'Z6', '', 'un alias' ] },
							{ Z1K1: 'Z31', Z31K1: 'Z1002', Z31K2: [ 'Z6', 'one alias', '', 'another alias' ] }
						]
					}
				};

				const expected = {
					Z2K4: {
						Z1K1: 'Z32',
						Z32K1: [
							'Z31',
							{ Z1K1: 'Z31', Z31K1: 'Z1003', Z31K2: [ 'Z6', 'un alias' ] },
							{ Z1K1: 'Z31', Z31K1: 'Z1002', Z31K2: [ 'Z6', 'one alias', 'another alias' ] }
						]
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyAliasValues( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_ALIASES
				] );

				expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( expected );
			} );

			it( 'removes alias with empty stringset', () => {
				const zobject = {
					Z2K4: {
						Z1K1: 'Z32',
						Z32K1: [
							'Z31',
							{ Z1K1: 'Z31', Z31K1: 'Z1002', Z31K2: [ 'Z6', 'this is good' ] },
							{ Z1K1: 'Z31', Z31K1: 'Z1003', Z31K2: [ 'Z6' ] },
							{ Z1K1: 'Z31', Z31K1: 'Z1004', Z31K2: [ 'Z6', '', '' ] }
						]
					}
				};

				const expected = {
					Z2K4: {
						Z1K1: 'Z32',
						Z32K1: [
							'Z31',
							{ Z1K1: 'Z31', Z31K1: 'Z1002', Z31K2: [ 'Z6', 'this is good' ] }
						]
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyAliasValues( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_ALIASES
				] );

				expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( expected );
			} );

			it( 'removes alias with undefined language', () => {
				const zobject = {
					Z2K4: {
						Z1K1: 'Z32',
						Z32K1: [
							'Z31',
							{ Z1K1: 'Z31', Z31K1: '', Z31K2: [ 'Z6', 'this has no language' ] },
							{ Z1K1: 'Z31', Z31K1: 'Z1003', Z31K2: [ 'Z6', 'un alias' ] },
							{ Z1K1: 'Z31', Z31K1: '', Z31K2: [ 'Z6', '', '' ] }
						]
					}
				};

				const expected = {
					Z2K4: {
						Z1K1: 'Z32',
						Z32K1: [
							'Z31',
							{ Z1K1: 'Z31', Z31K1: 'Z1003', Z31K2: [ 'Z6', 'un alias' ] }
						]
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyAliasValues( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_ALIASES
				] );

				expect( hybridToCanonical( store.jsonObject.main ) ).toEqual( expected );
			} );
		} );

		describe( 'recalculateKeys', () => {
			beforeEach( () => {
				Object.defineProperty( store, 'getCurrentZObjectId', {
					value: 'Z999'
				} );
			} );

			it( 'does not change arguments that are correctly numbered', () => {
				const zobject = { Z2K2: {
					Z8K1: [ 'Z17',
						{
							Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z999K1',
							Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
						},
						{
							Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z999K2',
							Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11', { Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'label' } ] }
						}
					]
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.recalculateKeys( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE,
					Constants.Z_FUNCTION_ARGUMENTS
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated ).toEqual( zobject );
				expect( updated.Z2K2.Z8K1.length ).toBe( 3 );
				expect( updated.Z2K2.Z8K1[ 1 ].Z17K2 ).toBe( 'Z999K1' );
				expect( updated.Z2K2.Z8K1[ 2 ].Z17K2 ).toBe( 'Z999K2' );
			} );

			it( 'renumbers argument keys to sequential numbers', () => {
				const zobject = { Z2K2: {
					Z8K1: [ 'Z17',
						{
							Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z999K2',
							Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
						},
						{
							Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z999K7',
							Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11', { Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'label' } ] }
						}
					]
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.recalculateKeys( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE,
					Constants.Z_FUNCTION_ARGUMENTS
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated.Z2K2.Z8K1.length ).toBe( 3 );
				expect( updated.Z2K2.Z8K1[ 1 ].Z17K2 ).toBe( 'Z999K1' );
				expect( updated.Z2K2.Z8K1[ 2 ].Z17K2 ).toBe( 'Z999K2' );
			} );

			it( 'renumbers type keys', () => {
				const zobject = { Z2K2: {
					Z4K2: [ 'Z3',
						{
							Z1K1: 'Z3',
							Z3K1: 'Z6',
							Z3K2: 'Z999K6',
							Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
						},
						{
							Z1K1: 'Z3',
							Z3K1: 'Z6',
							Z3K2: 'Z999K3',
							Z3K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] }
						}
					]
				} };

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.recalculateKeys( [
					Constants.STORED_OBJECTS.MAIN,
					Constants.Z_PERSISTENTOBJECT_VALUE,
					Constants.Z_TYPE_KEYS
				] );

				const updated = hybridToCanonical( store.jsonObject.main );
				expect( updated.Z2K2.Z4K2.length ).toBe( 3 );
				expect( updated.Z2K2.Z4K2[ 1 ].Z3K2 ).toBe( 'Z999K1' );
				expect( updated.Z2K2.Z4K2[ 2 ].Z3K2 ).toBe( 'Z999K2' );
			} );
		} );

		describe( 'removeEmptyArguments', () => {
			beforeEach( () => {
				Object.defineProperty( store, 'getCurrentZObjectId', {
					value: 'Z12345'
				} );
			} );

			it( 'removes empty labels from arguments', () => {
				const zobject = {
					Z2K2: { Z8K1: [ 'Z17',
						{ Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z12345K1', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'input one' },
							{ Z1K1: 'Z11', Z11K1: 'Z1003', Z11K2: 'primer parámetro' },
							{ Z1K1: 'Z11', Z11K1: '', Z11K2: 'input with no language' }
						] } },
						{ Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z12345K2', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'input two' },
							{ Z1K1: 'Z11', Z11K1: 'Z1003', Z11K2: 'segundo parámetro' },
							{ Z1K1: 'Z11', Z11K1: 'Z1004', Z11K2: '' },
							{ Z1K1: 'Z11', Z11K1: 'Z1005', Z11K2: '' },
							{ Z1K1: 'Z11', Z11K1: 'Z1005', Z11K2: '' },
							{ Z1K1: 'Z11', Z11K1: '', Z11K2: 'some label with empty language' }
						] } }
					] }
				};

				const expected = {
					Z2K2: { Z8K1: [ 'Z17',
						{ Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z12345K1', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'input one' },
							{ Z1K1: 'Z11', Z11K1: 'Z1003', Z11K2: 'primer parámetro' }
						] } },
						{ Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z12345K2', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'input two' },
							{ Z1K1: 'Z11', Z11K1: 'Z1003', Z11K2: 'segundo parámetro' }
						] } }
					] }
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyArguments();

				const transformed = hybridToCanonical( store.jsonObject.main );
				expect( transformed ).toEqual( expected );
			} );

			it( 'removes arguments with empty labels and undefined type', () => {
				const zobject = {
					Z2K2: { Z8K1: [ 'Z17',
						{ Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z12345K1', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'input one' }
						] } },
						{ Z1K1: 'Z17', Z17K1: '', Z17K2: 'Z12345K2', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } },
						{ Z1K1: 'Z17', Z17K1: '', Z17K2: 'Z12345K3', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: '' },
							{ Z1K1: 'Z11', Z11K1: '', Z11K2: 'input one' }
						] } },
						{ Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z12345K4', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'input two' }
						] } }
					] }
				};

				const expected = {
					Z2K2: { Z8K1: [ 'Z17',
						{ Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z12345K1', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'input one' }
						] } },
						{ Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z12345K2', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
							{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'input two' }
						] } }
					] }
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyArguments();

				const transformed = hybridToCanonical( store.jsonObject.main );
				expect( transformed ).toEqual( expected );
			} );

			it( 'does not remove arguments with empty labels and generic type', () => {
				const zobject = {
					Z2K2: { Z8K1: [ 'Z17',
						{ Z1K1: 'Z17',
							Z17K1: { Z1K1: 'Z7', Z7K1: 'Z881', Z881K1: 'Z6' },
							Z17K2: 'Z12345K1', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } },
						{ Z1K1: 'Z17',
							Z17K1: { Z1K1: 'Z7', Z7K1: 'Z881', Z881K1: 'Z6' },
							Z17K2: 'Z12345K2', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } }
					] }
				};

				const expected = {
					Z2K2: { Z8K1: [ 'Z17',
						{ Z1K1: 'Z17',
							Z17K1: { Z1K1: 'Z7', Z7K1: 'Z881', Z881K1: 'Z6' },
							Z17K2: 'Z12345K1', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } },
						{ Z1K1: 'Z17',
							Z17K1: { Z1K1: 'Z7', Z7K1: 'Z881', Z881K1: 'Z6' },
							Z17K2: 'Z12345K2', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } }
					] }
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyArguments();

				const transformed = hybridToCanonical( store.jsonObject.main );
				expect( transformed ).toEqual( expected );
			} );

			it( 'removes arguments with multilingual list, removes empty monolinguals and rewrites keys', () => {
				const zobject = {
					Z2K2: { Z8K1: [ 'Z17',
						{ Z1K1: 'Z17',
							Z17K1: { Z1K1: 'Z9', Z9K1: '' },
							Z17K2: 'Z12345K1', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
								{ Z1K1: 'Z11', Z11K1: { Z1K1: 'Z9', Z9K1: '' }, Z11K2: 'bad monolingual' },
								{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: '' },
								{ Z1K1: 'Z11', Z11K1: { Z1K1: 'Z9', Z9K1: '' }, Z11K2: '' }
							] } },
						{ Z1K1: 'Z17',
							Z17K1: 'Z6',
							Z17K2: 'Z12345K2', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
								{ Z1K1: 'Z11', Z11K1: { Z1K1: 'Z9', Z9K1: '' }, Z11K2: 'bad monolingual' },
								{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: '' },
								{ Z1K1: 'Z11', Z11K1: { Z1K1: 'Z9', Z9K1: '' }, Z11K2: '' }
							] } },
						{ Z1K1: 'Z17',
							Z17K1: 'Z6',
							Z17K2: 'Z12345K3', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
								{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'was third now is second' }
							] } }
					] }
				};

				const expected = {
					Z2K2: { Z8K1: [ 'Z17',
						{ Z1K1: 'Z17',
							Z17K1: 'Z6',
							Z17K2: 'Z12345K1', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11' ] } },
						{ Z1K1: 'Z17',
							Z17K1: 'Z6',
							Z17K2: 'Z12345K2', Z17K3: { Z1K1: 'Z12', Z12K1: [ 'Z11',
								{ Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: 'was third now is second' }
							] } }
					] }
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyArguments();

				const transformed = hybridToCanonical( store.jsonObject.main );
				expect( transformed ).toEqual( expected );
			} );
		} );

		describe( 'removeEmptyTypeFunctions', () => {

			it( 'removes undefined validator function/Z4K3', () => {
				const zobject = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ],
						Z4K3: { Z1K1: 'Z9', Z9K1: '' },
						Z4K4: 'Z10001',
						Z4K5: 'Z10002',
						Z4K6: 'Z10003'
					}
				};

				const expected = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ],
						Z4K4: 'Z10001',
						Z4K5: 'Z10002',
						Z4K6: 'Z10003'
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyTypeFunctions();

				const transformed = hybridToCanonical( store.jsonObject.main );
				expect( hybridToCanonical( transformed ) ).toEqual( expected );
			} );

			it( 'removes undefined equality function/Z4K4', () => {
				const zobject = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ],
						Z4K3: 'Z10001',
						Z4K4: { Z1K1: 'Z9', Z9K1: '' },
						Z4K5: 'Z10002',
						Z4K6: 'Z10003'
					}
				};

				const expected = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ],
						Z4K3: 'Z10001',
						Z4K5: 'Z10002',
						Z4K6: 'Z10003'
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyTypeFunctions();

				const transformed = hybridToCanonical( store.jsonObject.main );
				expect( hybridToCanonical( transformed ) ).toEqual( expected );
			} );

			it( 'removes undefined renderer function/Z4K5', () => {
				const zobject = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ],
						Z4K3: 'Z10001',
						Z4K4: 'Z10002',
						Z4K5: { Z1K1: 'Z9', Z9K1: '' },
						Z4K6: 'Z10003'
					}
				};

				const expected = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ],
						Z4K3: 'Z10001',
						Z4K4: 'Z10002',
						Z4K6: 'Z10003'
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyTypeFunctions();

				const transformed = hybridToCanonical( store.jsonObject.main );
				expect( hybridToCanonical( transformed ) ).toEqual( expected );
			} );

			it( 'removes undefined parser function/Z4K6', () => {
				const zobject = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ],
						Z4K3: 'Z10001',
						Z4K4: 'Z10002',
						Z4K5: 'Z10003',
						Z4K6: { Z1K1: 'Z9', Z9K1: '' }
					}
				};

				const expected = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ],
						Z4K3: 'Z10001',
						Z4K4: 'Z10002',
						Z4K5: 'Z10003'
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyTypeFunctions();

				const transformed = hybridToCanonical( store.jsonObject.main );
				expect( hybridToCanonical( transformed ) ).toEqual( expected );
			} );

			it( 'removes all undefined type functions', () => {
				const zobject = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ],
						Z4K3: { Z1K1: 'Z9', Z9K1: '' },
						Z4K4: { Z1K1: 'Z9', Z9K1: '' },
						Z4K5: { Z1K1: 'Z9', Z9K1: '' },
						Z4K6: { Z1K1: 'Z9', Z9K1: '' }
					}
				};

				const expected = {
					Z2K2: {
						Z1K1: 'Z4',
						Z4K1: 'Z12345',
						Z4K2: [ 'Z3' ]
					}
				};

				store.jsonObject.main = canonicalToHybrid( zobject );
				store.removeEmptyTypeFunctions();

				const transformed = hybridToCanonical( store.jsonObject.main );
				expect( hybridToCanonical( transformed ) ).toEqual( expected );
			} );
		} );
	} );
} );
