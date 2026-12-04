/*!
 * WikiLambda unit test suite for the library Pinia store
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { createPinia, setActivePinia } from 'pinia';
import Constants from '../../../../resources/ext.wikilambda.app/Constants.js';
import LabelData from '../../../../resources/ext.wikilambda.app/store/classes/LabelData.js';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import { canonicalToHybrid } from '../../../../resources/ext.wikilambda.app/utils/schemata.js';
import { mockApiResponseFor, mockStoredObjects, mockEnumValues } from '../../fixtures/mocks.js';

const mockLabels = {
	Z1: new LabelData( 'Z1', 'Object', 'Z1002' ),
	Z6: new LabelData( 'Z6', 'String', 'Z1002' )
};

describe( 'library Pinia store', () => {
	let store, getMock, searchFunctionsGetMock;

	beforeEach( () => {
		setActivePinia( createPinia() );
		store = useMainStore();
		store.labels = {};
		store.objects = {};
		store.zidPromises = new Map();
		store.enums = {};
		store.languages = {};
		getMock = vi.fn().mockResolvedValue( mockApiResponseFor( [ 'Z1', 'Z2', 'Z6' ] ) );
		searchFunctionsGetMock = vi.fn().mockResolvedValue( {
			query: {
				wikilambdasearch_functions: [
					{ page_title: 'Z100', label: 'Test Function' }
				]
			}
		} );
		mw.Api = vi.fn( function () {
			return {
				get: vi.fn( ( params ) => {
					if ( params.list === 'wikilambdasearch_functions' ) {
						return searchFunctionsGetMock( params );
					}
					return getMock( params );
				} )
			};
		} );
	} );

	describe( 'Getters', () => {

		beforeEach( () => {
			global.$.uls = { data: { getDir: vi.fn( () => 'ltr' ) } };
		} );

		describe( 'getLabelData', () => {
			it( 'Returns untitled LabelData if label is not available in the state', () => {
				const labelData = store.getLabelData( 'Z10000' );

				expect( labelData.zid ).toEqual( 'Z10000' );
				expect( labelData.label ).toEqual( 'Z10000' );
				expect( labelData.isUntitled ).toBe( true );
				expect( labelData.labelOrUntitled ).toBe( 'Untitled' );

				// Language info
				expect( labelData.isUserLang ).toBe( false );
				expect( labelData.isFallbackLang ).toBe( false );
			} );

			it( 'Returns the label data if userlang is available in the state', () => {
				store.labels = mockLabels;
				Object.defineProperty( store, 'getLanguageIsoCodeOfZLang', {
					value: vi.fn().mockReturnValue( 'en' )
				} );

				mw.language.getFallbackLanguageChain = () => [ 'en' ];

				const labelData = store.getLabelData( 'Z6' );

				expect( labelData.zid ).toEqual( 'Z6' );
				expect( labelData.label ).toEqual( 'String' );
				expect( labelData.isUntitled ).toBe( false );
				expect( labelData.labelOrUntitled ).toBe( 'String' );

				// Language info
				expect( labelData.lang ).toBe( 'Z1002' );
				expect( labelData.langCode ).toBe( 'en' );
				expect( labelData.langDir ).toBe( 'ltr' );
				expect( labelData.isUserLang ).toBe( true );
				expect( labelData.isFallbackLang ).toBe( true );
			} );

			it( 'Returns the label data if fallback lang is available in the state', () => {
				store.labels = mockLabels;
				Object.defineProperty( store, 'getLanguageIsoCodeOfZLang', {
					value: vi.fn().mockReturnValue( 'en' )
				} );

				mw.language.getFallbackLanguageChain = () => [ 'es', 'en' ];

				const labelData = store.getLabelData( 'Z6' );

				expect( labelData.zid ).toEqual( 'Z6' );
				expect( labelData.label ).toEqual( 'String' );
				expect( labelData.isUntitled ).toBe( false );
				expect( labelData.labelOrUntitled ).toBe( 'String' );

				// Language info
				expect( labelData.lang ).toBe( 'Z1002' );
				expect( labelData.langCode ).toBe( 'en' );
				expect( labelData.langDir ).toBe( 'ltr' );
				expect( labelData.isUserLang ).toBe( false );
				expect( labelData.isFallbackLang ).toBe( true );
			} );

			it( 'Returns the label data if other than fallback lang is available in the state', () => {
				store.labels = mockLabels;
				Object.defineProperty( store, 'getLanguageIsoCodeOfZLang', {
					value: vi.fn().mockReturnValue( 'en' )
				} );

				mw.language.getFallbackLanguageChain = () => [ 'es' ];

				const labelData = store.getLabelData( 'Z6' );

				expect( labelData.zid ).toEqual( 'Z6' );
				expect( labelData.label ).toEqual( 'String' );
				expect( labelData.isUntitled ).toBe( false );
				expect( labelData.labelOrUntitled ).toBe( 'String' );

				// Language info
				expect( labelData.lang ).toBe( 'Z1002' );
				expect( labelData.langCode ).toBe( 'en' );
				expect( labelData.langDir ).toBe( 'ltr' );
				expect( labelData.isUserLang ).toBe( false );
				expect( labelData.isFallbackLang ).toBe( false );
			} );

			it( 'Returns raw zids when the requested language is qqx', () => {
				store.labels = mockLabels;
				mw.language.getFallbackLanguageChain = () => [ 'qqx', 'en' ];

				const labelData = store.getLabelData( 'Z6' );

				expect( labelData.zid ).toEqual( 'Z6' );
				expect( labelData.label ).toEqual( '(Z6)' );
				expect( labelData.isUntitled ).toBe( false );
				expect( labelData.labelOrUntitled ).toBe( '(Z6)' );
			} );
		} );

		describe( 'getStoredObject', () => {
			it( 'Returns undefined if the zid is not available in the state', () => {
				expect( store.getStoredObject( 'Z10000' ) ).toEqual( undefined );
			} );

			it( 'Returns the whole object if available in the state', () => {
				store.objects = mockStoredObjects;
				expect( store.getStoredObject( 'Z6' ) ).toEqual( mockStoredObjects.Z6.data );
			} );
		} );

		describe( 'getFetchedObject', () => {
			it( 'Returns undefined if the zid was not fetched', () => {
				expect( store.getFetchedObject( 'Z10000' ) ).toEqual( undefined );
			} );

			it( 'Returns the fetched object (including error data) if available in the state', () => {
				store.objects = mockStoredObjects;
				expect( store.getFetchedObject( 'Z6' ) ).toEqual( mockStoredObjects.Z6 );
			} );
		} );

		describe( 'getExpectedTypeOfKey', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'Returns Z_PERSISTENTOBJECT if the key is undefined', () => {
				expect( store.getExpectedTypeOfKey( undefined ) ).toEqual( Constants.Z_PERSISTENTOBJECT );
			} );

			it( 'Returns Z_OBJECT if the key is local', () => {
				expect( store.getExpectedTypeOfKey( 'K1' ) ).toEqual( Constants.Z_OBJECT );
			} );

			it( 'Returns Z_OBJECT if the key is not found', () => {
				expect( store.getExpectedTypeOfKey( 'Z10000K1' ) ).toEqual( Constants.Z_OBJECT );
			} );

			it( 'Returns the terminal type of a global key', () => {
				expect( store.getExpectedTypeOfKey( 'Z6K1' ) ).toEqual( Constants.Z_STRING );
			} );

			it( 'Returns the generic type of a global key', () => {
				const expected = {
					Z1K1: Constants.Z_FUNCTION_CALL,
					Z7K1: Constants.Z_TYPED_LIST,
					Z881K1: Constants.Z_STRING
				};
				expect( store.getExpectedTypeOfKey( 'Z31K2' ) ).toEqual( expected );
			} );

			it( 'Returns the argument type of a key if the zid is that of a function', () => {
				expect( store.getExpectedTypeOfKey( 'Z881K1' ) ).toEqual( Constants.Z_TYPE );
			} );

			it( 'Returns Z_OBJECT if the key is not from a type or a function', () => {
				expect( store.getExpectedTypeOfKey( 'Z10001K1' ) ).toEqual( Constants.Z_OBJECT );
			} );
		} );

		describe( 'isIdentityKey', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'returns false if the key is undefined', () => {
				expect( store.isIdentityKey( undefined ) ).toBe( false );
			} );

			it( 'returns false if the key is local', () => {
				expect( store.isIdentityKey( 'K1' ) ).toBe( false );
			} );

			it( 'returns false if the key is of a typed list item', () => {
				expect( store.isIdentityKey( '1' ) ).toBe( false );
			} );

			it( 'returns false if the key is unknown', () => {
				expect( store.isIdentityKey( 'Z1234K567' ) ).toBe( false );
			} );

			it( 'returns false if the key is not a type key', () => {
				expect( store.isIdentityKey( 'Z881K1' ) ).toBe( false );
			} );

			it( 'returns false if the key has no is identity/Z3K4 key', () => {
				expect( store.isIdentityKey( 'Z20007K1' ) ).toBe( false );
			} );

			it( 'returns false if the key has is identity/Z3K4 key set to false', () => {
				expect( store.isIdentityKey( 'Z20007K2' ) ).toBe( false );
			} );

			it( 'returns false if the type does not have the given key', () => {
				expect( store.isIdentityKey( 'Z20007K6' ) ).toBe( false );
			} );

			it( 'returns true if the key has is identity/Z3K4 key set to ref(true)', () => {
				expect( store.isIdentityKey( 'Z20007K3' ) ).toBe( true );
			} );

			it( 'returns true if the key has is identity/Z3K4 key set to boolean(true)', () => {
				expect( store.isIdentityKey( 'Z20007K4' ) ).toBe( true );
			} );
		} );

		describe( 'getLanguageIsoCodeOfZLang', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'Returns the language zid if the object has not been fetched', () => {
				expect( store.getLanguageIsoCodeOfZLang( 'Z1002' ) ).toEqual( 'Z1002' );
			} );

			it( 'Returns the zid if it is of the wrong type', () => {
				expect( store.getLanguageIsoCodeOfZLang( 'Z6' ) ).toEqual( 'Z6' );
			} );

			it( 'Returns the language ISO code if available', () => {
				expect( store.getLanguageIsoCodeOfZLang( 'Z1003' ) ).toEqual( 'es' );
			} );
		} );

		describe( 'getConnectedObjects', () => {
			it( 'Returns empty array if the zid is not available in the state', () => {
				expect( store.getConnectedObjects( 'Z802', Constants.Z_FUNCTION_IMPLEMENTATIONS ) ).toEqual( [] );
			} );

			it( 'Returns empty array if the zid is not of a function', () => {
				store.objects = mockStoredObjects;
				expect( store.getConnectedObjects( 'Z6', Constants.Z_FUNCTION_IMPLEMENTATIONS ) ).toEqual( [] );
			} );

			it( 'Returns array with the implementations of a given function', () => {
				store.objects = mockStoredObjects;
				expect( store.getConnectedObjects( 'Z802', Constants.Z_FUNCTION_IMPLEMENTATIONS ) ).toEqual( [ 'Z902' ] );
			} );

			it( 'Returns array with the tests of a given function', () => {
				store.objects = mockStoredObjects;
				expect( store.getConnectedObjects( 'Z802', Constants.Z_FUNCTION_TESTERS ) ).toEqual( [ 'Z8020', 'Z8021' ] );
			} );

			it( 'Returns empty array if key not valid', () => {
				store.objects = mockStoredObjects;
				expect( store.getConnectedObjects( 'Z802' ) ).toEqual( [] );
			} );
		} );

		describe( 'getInputsOfFunctionZid', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'Returns empty array when the zid has not been fetched', () => {
				expect( store.getInputsOfFunctionZid( 'Z999999' ) ).toHaveLength( 0 );
			} );

			it( 'Returns empty array when the zid is not a function', () => {
				expect( store.getInputsOfFunctionZid( 'Z32' ) ).toHaveLength( 0 );
			} );

			it( 'Returns one argument with a one-argument function', () => {
				const args = store.getInputsOfFunctionZid( 'Z881' );
				expect( args ).toHaveLength( 1 );
				expect( args[ 0 ].Z17K2 ).toEqual( 'Z881K1' );
			} );

			it( 'Returns all arguments with a three-argument function', () => {
				const args = store.getInputsOfFunctionZid( 'Z802' );
				expect( args ).toHaveLength( 3 );
				expect( args[ 0 ].Z17K2 ).toEqual( 'Z802K1' );
				expect( args[ 1 ].Z17K2 ).toEqual( 'Z802K2' );
				expect( args[ 2 ].Z17K2 ).toEqual( 'Z802K3' );
			} );
		} );

		describe( 'getFunctionZidOfImplementation', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'returns undefined if the implementation is not found', () => {
				const zid = 'Z20055';
				const expected = undefined;
				const actual = store.getFunctionZidOfImplementation( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns undefined if the object is not an implementation', () => {
				const zid = 'Z6';
				const expected = undefined;
				const actual = store.getFunctionZidOfImplementation( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns function zid of the implementation', () => {
				const zid = 'Z20005';
				const expected = 'Z20000';
				const actual = store.getFunctionZidOfImplementation( zid );
				expect( actual ).toBe( expected );
			} );
		} );

		describe( 'getTypeOfImplementation', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'returns undefined if the implementation is not found', () => {
				const zid = 'Z20055';
				const expected = undefined;
				const actual = store.getTypeOfImplementation( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns undefined if the object is not an implementation', () => {
				const zid = 'Z6';
				const expected = undefined;
				const actual = store.getTypeOfImplementation( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns type of code implementation', () => {
				const zid = 'Z20005';
				const expected = 'Z14K3';
				const actual = store.getTypeOfImplementation( zid );
				expect( actual ).toEqual( expected );
			} );
		} );

		describe( 'getLanguageOfImplementation', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'gets language of a code implementation', () => {
				const zid = 'Z20005';
				const expected = 'Z600';
				const actual = store.getLanguageOfImplementation( zid );
				expect( actual ).toBe( expected );
			} );
		} );

		describe( 'isEnumType', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'returns false when zid is undefined', () => {
				const zid = undefined;
				const expected = false;
				const actual = store.isEnumType( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns false when zid is in the excluded from enums list', () => {
				const zid = 'Z8';
				const expected = false;
				const actual = store.isEnumType( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns false when zid is not available', () => {
				const zid = 'Z50000';
				const expected = false;
				const actual = store.isEnumType( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns false when zid is not a type', () => {
				const zid = 'Z802';
				const expected = false;
				const actual = store.isEnumType( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns false when type is not enum', () => {
				const zid = 'Z3';
				const expected = false;
				const actual = store.isEnumType( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns true when type is enum', () => {
				const zid = 'Z30000';
				const expected = true;
				const actual = store.isEnumType( zid );
				expect( actual ).toBe( expected );
			} );

			it( 'returns true when type is Boolean', () => {
				const zid = 'Z40';
				const expected = true;
				const actual = store.isEnumType( zid );
				expect( actual ).toBe( expected );
			} );

			describe( 'isCustomEnum', () => {
				beforeEach( () => {
					store.objects = mockStoredObjects;
					Object.defineProperty( store, 'isEnumType', {
						value: vi.fn().mockReturnValue( true )
					} );
				} );

				it( 'returns true when type is custom enum', () => {
					const zid = 'Z30000';
					const expected = true;
					const actual = store.isCustomEnum( zid );
					expect( actual ).toBe( expected );
				} );

				it( 'returns false when type is Boolean (built-in enum)', () => {
					const zid = 'Z40';
					const expected = false;
					const actual = store.isCustomEnum( zid );
					expect( actual ).toBe( expected );
				} );
			} );
		} );

		describe( 'isWikidataEnum', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'returns false if zid is undefined', () => {
				const zid = undefined;
				expect( store.isWikidataEnum( zid ) ).toBe( false );
			} );

			it( 'returns false if object is not found', () => {
				const zid = 'Z99999';
				expect( store.isWikidataEnum( zid ) ).toBe( false );
			} );

			it( 'returns true if object is a Wikidata enum (Z6884)', () => {
				const zid = 'Z20009';
				expect( store.isWikidataEnum( zid ) ).toBe( true );
			} );

			it( 'returns false if object is not a Wikidata enum', () => {
				const zid = 'Z20008';
				expect( store.isWikidataEnum( zid ) ).toBe( false );
			} );
		} );

		describe( 'getReferencesOfWikidataEnum', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );
			it( 'returns undefined if zid is undefined', () => {
				expect( store.getReferencesOfWikidataEnum( undefined ) ).toBeUndefined();
			} );

			it( 'returns undefined if object is not found', () => {
				expect( store.getReferencesOfWikidataEnum( 'Z99999' ) ).toBeUndefined();
			} );

			it( 'returns references if present', () => {
				const zid = 'Z20009';
				const references = [
					'Z6091',
					{ Z1K1: 'Z6091', Z6091K1: 'Q499327' },
					{ Z1K1: 'Z6091', Z6091K1: 'Q1775415' },
					{ Z1K1: 'Z6091', Z6091K1: 'Q1775461' }
				];
				expect( store.getReferencesOfWikidataEnum( zid ) ).toEqual( references );
			} );
		} );

		describe( 'getTypeOfWikidataEnum', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );
			it( 'returns undefined if zid is undefined', () => {
				expect( store.getTypeOfWikidataEnum( undefined ) ).toBeUndefined();
			} );

			it( 'returns undefined if object is not found', () => {
				expect( store.getTypeOfWikidataEnum( 'Z99999' ) ).toBeUndefined();
			} );

			it( 'returns first value of references as type', () => {
				expect( store.getTypeOfWikidataEnum( 'Z20009' ) ).toBe( 'Z6091' );
			} );
		} );

		describe( 'getReferencesIdsOfWikidataEnum', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );
			it( 'returns empty array if references are not present', () => {
				Object.defineProperty( store, 'getReferencesOfWikidataEnum', {
					value: vi.fn().mockReturnValue( undefined )
				} );
				expect( store.getReferencesIdsOfWikidataEnum( 'Z20009' ) ).toEqual( [] );
			} );

			it( 'returns array of ids from references', () => {
				expect( store.getReferencesIdsOfWikidataEnum( 'Z20009' ) ).toEqual( [ 'Q499327', 'Q1775415', 'Q1775461' ] );
			} );
		} );

		describe( 'getDescription', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
				Object.defineProperty( store, 'getLanguageIsoCodeOfZLang', {
					value: vi.fn().mockReturnValue( 'en' )
				} );
			} );

			it( 'Returns undefined if the object is not stored', () => {
				expect( store.getDescription( 'Z99999' ) ).toBeUndefined();
			} );

			it( 'Returns undefined if the object has no description', () => {
				expect( store.getDescription( 'Z10001' ) ).toBeUndefined();
			} );

			it( 'Returns the first description if available', () => {
				mw.language.getFallbackLanguageChain = () => [ 'es', 'en' ];

				const descriptionData = store.getDescription( 'Z1' );

				expect( descriptionData.zid ).toEqual( 'Z1' );
				expect( descriptionData.label ).toEqual( 'Object description' );
				expect( descriptionData.isUntitled ).toBe( false );
				expect( descriptionData.lang ).toBe( 'Z1002' );
				expect( descriptionData.langCode ).toBe( 'en' );
				expect( descriptionData.langDir ).toBe( 'ltr' );
				expect( descriptionData.isUserLang ).toBe( false );
				expect( descriptionData.isFallbackLang ).toBe( true );
			} );

			it( 'Returns a ZID-like description as a string', () => {
				// Canonical form wraps a ZID-like string as a Z6 (T437013)
				store.objects = Object.assign( {}, mockStoredObjects, {
					Z40979: {
						success: true,
						data: {
							Z1K1: 'Z2',
							Z2K1: { Z1K1: 'Z6', Z6K1: 'Z40979' },
							Z2K2: { Z1K1: 'Z20', Z20K1: 'Z801' },
							Z2K5: {
								Z1K1: 'Z12',
								Z12K1: [ 'Z11', { Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: { Z1K1: 'Z6', Z6K1: 'Z10000' } } ]
							}
						}
					}
				} );

				const descriptionData = store.getDescription( 'Z40979' );

				expect( descriptionData.label ).toBe( 'Z10000' );
			} );
		} );

		describe( 'lookupFunctions', () => {
			beforeEach( () => {
				vi.useFakeTimers(); // Fake timers for debounce control
			} );
			it( 'Debounces and calls the API with the correct parameters', async () => {
				const payload = { search: 'Test', renderable: true };

				// Call lookupFunctions and simulate debounce
				const promise = store.lookupFunctions( payload );

				// Fast-forward time to simulate debounce delay
				vi.runAllTimers();

				// Ensure searchFunctionsGetMock is called after debounce timeout
				expect( mw.Api ).toHaveBeenCalledTimes( 1 );
				expect( searchFunctionsGetMock ).toHaveBeenCalledWith( {
					action: 'query',
					list: 'wikilambdasearch_functions',
					format: 'json',
					formatversion: '2',
					wikilambdasearch_functions_continue: undefined,
					wikilambdasearch_functions_input_types: undefined,
					wikilambdasearch_functions_language: 'en',
					wikilambdasearch_functions_limit: undefined,
					wikilambdasearch_functions_output_type: undefined,
					wikilambdasearch_functions_renderable: true,
					wikilambdasearch_functions_search: 'Test'
				} );

				// Resolve the promise and check results
				await expect( promise ).resolves.toEqual( {
					objects: [ { page_title: 'Z100', label: 'Test Function' } ],
					searchContinue: null
				} );
			} );
		} );

		describe( 'getOutputTypeOfFunctionZid', () => {
			it( 'Returns undefined if the function is not stored', () => {
				expect( store.getOutputTypeOfFunctionZid( 'Z99999' ) ).toBeUndefined();
			} );

			it( 'Returns undefined if the object is not a function', () => {
				store.objects = mockStoredObjects;
				expect( store.getOutputTypeOfFunctionZid( 'Z6' ) ).toBeUndefined();
			} );

			it( 'Returns the output type of a stored function', () => {
				store.objects = mockStoredObjects;
				expect( store.getOutputTypeOfFunctionZid( 'Z802' ) ).toEqual( 'Z1' );
			} );
		} );

		describe( 'getEnumValues', () => {
			beforeEach( () => {
				store.enums = {
					Z30000: {
						data: mockEnumValues
					}
				};
			} );

			it( 'returns empty array if no enums are available', () => {
				const expected = [];
				expect( store.getEnumValues( 'Z20000' ) ).toEqual( expected );
			} );

			it( 'returns available enums', () => {
				expect( store.getEnumValues( 'Z30000' ) ).toEqual( mockEnumValues );
			} );

			it( 'returns unaltered enums when selected item is present', () => {
				expect( store.getEnumValues( 'Z30000', 'Z30001' ) ).toEqual( mockEnumValues );
			} );

			it( 'returns unaltered enums when selected item was not found', () => {
				Object.defineProperty( store, 'getStoredObject', {
					value: vi.fn().mockReturnValue( undefined )
				} );

				expect( store.getEnumValues( 'Z30000', 'Z12345' ) ).toEqual( mockEnumValues );
			} );

			it( 'returns unaltered enums when selected item is not an instance of the enum type', () => {
				Object.defineProperty( store, 'getStoredObject', {
					value: vi.fn().mockReturnValue( { Z2K2: { Z1K1: 'Z4' } } )
				} );

				expect( store.getEnumValues( 'Z30000', 'Z11' ) ).toEqual( mockEnumValues );
			} );

			it( 'returns selected enum and existing enums when selected value is valid but not present', () => {
				Object.defineProperty( store, 'getStoredObject', {
					value: vi.fn().mockReturnValue( { Z2K2: { Z1K1: 'Z30000' } } )
				} );
				Object.defineProperty( store, 'getLabelData', {
					value: vi.fn().mockReturnValue( { label: 'April' } )
				} );

				const allEnumValues = [ { page_title: 'Z30004', label: 'April' }, ...mockEnumValues ];
				expect( store.getEnumValues( 'Z30000', 'Z30004' ) ).toEqual( allEnumValues );
			} );
		} );

		describe( 'getResolvingType', () => {
			beforeEach( () => {
				store.objects = mockStoredObjects;
			} );

			it( 'returns undefined if zobject is undefined', () => {
				expect( store.getResolvingType( undefined ) ).toBeUndefined();
			} );

			it( 'returns undefined if zobject is a function call of an unknown function', () => {
				const zobject = {
					Z1K1: 'Z7',
					Z7K1: 'Z444',
					Z444K1: 'booh'
				};
				const expected = undefined;
				expect( store.getResolvingType( zobject ) ).toEqual( expected );
				expect( store.getResolvingType( canonicalToHybrid( zobject ) ) ).toEqual( expected );
			} );

			it( 'returns function output type if zobject is a function call of a known function', () => {
				const zobject = {
					Z1K1: 'Z7',
					Z7K1: 'Z881',
					Z881K1: 'Z6'
				};
				const expected = 'Z4';
				expect( store.getResolvingType( zobject ) ).toEqual( expected );
				expect( store.getResolvingType( canonicalToHybrid( zobject ) ) ).toEqual( expected );
			} );

			it( 'returns type of referred object if zobject is a known reference', () => {
				const zobject = 'Z1003';
				const expected = 'Z60';
				expect( store.getResolvingType( zobject ) ).toEqual( expected );
				expect( store.getResolvingType( canonicalToHybrid( zobject ) ) ).toEqual( expected );
			} );

			it( 'returns undefined if zobject is an unknown reference', () => {
				const zobject = 'Z444';
				const expected = undefined;
				expect( store.getResolvingType( zobject ) ).toEqual( expected );
				expect( store.getResolvingType( canonicalToHybrid( zobject ) ) ).toEqual( expected );
			} );

			it( 'returns type of function input if zobject is an argument reference', () => {
				const zobject = {
					Z1K1: 'Z18',
					Z18K1: 'Z802K1'
				};
				const expected = 'Z40';
				expect( store.getResolvingType( zobject ) ).toEqual( expected );
				expect( store.getResolvingType( canonicalToHybrid( zobject ) ) ).toEqual( expected );
			} );

			it( 'returns undefined if zobject is an unknown argument reference', () => {
				const zobject = {
					Z1K1: 'Z18',
					Z18K1: 'Z444K1'
				};
				const expected = undefined;
				expect( store.getResolvingType( zobject ) ).toEqual( expected );
				expect( store.getResolvingType( canonicalToHybrid( zobject ) ) ).toEqual( expected );
			} );

			it( 'returns type of the literal object', () => {
				const zobject = {
					Z1K1: 'Z11',
					Z11K1: 'Z1002',
					Z11K2: 'text'
				};
				const expected = 'Z11';
				expect( store.getResolvingType( zobject ) ).toEqual( expected );
				expect( store.getResolvingType( canonicalToHybrid( zobject ) ) ).toEqual( expected );
			} );
		} );

		describe( 'getDependencies', () => {
			it( 'returns empty array for non-type non-function object', () => {
				store.objects = {
					Z1003: mockStoredObjects.Z1003
				};
				const findDependencies = store.getDependencies;
				expect( findDependencies( 'Z1003' ) ).toEqual( [] );
			} );

			it( 'returns dependencies of a type object', () => {
				store.objects = {
					Z10000: { success: true, data: {
						Z2K2: {
							Z1K1: 'Z4',
							Z4K2: [
								'Z3',
								// Exclude blank
								{ Z1K1: 'Z3', Z3K1: '' },
								{ Z1K1: 'Z3', Z3K1: 'Z6' },
								// Exclude duplicates
								{ Z1K1: 'Z3', Z3K1: 'Z10001' },
								{ Z1K1: 'Z3', Z3K1: 'Z10001' },
								{ Z1K1: 'Z3', Z3K1: { Z1K1: 'Z7', Z7K1: 'Z881', Z881K1: 'Z10002' } },
								{ Z1K1: 'Z3', Z3K1: { Z1K1: 'Z7', Z7K1: 'Z882', Z882K1: 'Z10003', Z882K2: 'Z40' } }
							]
						}
					} }
				};
				const findDependencies = store.getDependencies;
				expect( findDependencies( 'Z10000' ) ).toEqual( [ 'Z6', 'Z10001', 'Z10002', 'Z10003', 'Z40' ] );
			} );

			it( 'returns dependencies of a function object', () => {
				store.objects = {
					Z10000: { success: true, data: {
						Z2K2: {
							Z1K1: 'Z8',
							Z8K1: [
								'Z17',
								// Exclude blank
								{ Z1K1: 'Z17', Z17K1: '' },
								{ Z1K1: 'Z17', Z17K1: 'Z6' },
								// Exclude unknown generic type
								{ Z1K1: 'Z17', Z17K1: { Z1K1: 'Z7', Z7K1: 'Z999', Z999K1: 'Z10001' } },
								{ Z1K1: 'Z17', Z17K1: { Z1K1: 'Z7', Z7K1: 'Z883', Z883K1: 'Z10002', Z883K2: 'Z40' } }
							]
						}
					} }
				};
				const findDependencies = store.getDependencies;
				expect( findDependencies( 'Z10000' ) ).toEqual( [ 'Z6', 'Z10002', 'Z40' ] );
			} );
		} );

		describe( 'getErrorMessageForUserLanguage', () => {
			const mockMonolingualMessage = ( lang, html ) => ( {
				Z1K1: 'Z91',
				Z91K1: lang,
				Z91K2: { Z1K1: 'Z89', Z89K1: html }
			} );

			const mockStoredErrorType = ( messages ) => ( {
				Z10000: { success: true, data: {
					Z1K1: 'Z2',
					Z2K1: { Z1K1: 'Z6', Z6K1: 'Z10000' },
					Z2K2: {
						Z1K1: 'Z50',
						Z50K1: [ 'Z3' ],
						Z50K2: 'Z10000',
						Z50K3: { Z1K1: 'Z92', Z92K1: [ 'Z91', ...messages ] }
					}
				} }
			} );

			beforeEach( () => {
				Object.defineProperty( store, 'getFallbackLanguageZids', {
					value: [ 'Z1003', 'Z1002' ]
				} );
			} );

			it( 'returns undefined if the error type is not available in the state', () => {
				expect( store.getErrorMessageForUserLanguage( 'Z10000' ) ).toBeUndefined();
			} );

			it( 'returns undefined if the stored object is not an error type', () => {
				store.objects = {
					Z10000: { success: true, data: { Z1K1: 'Z2', Z2K2: { Z1K1: 'Z4' } } }
				};
				expect( store.getErrorMessageForUserLanguage( 'Z10000' ) ).toBeUndefined();
			} );

			it( 'returns undefined if the error type has no error message', () => {
				store.objects = {
					Z10000: { success: true, data: { Z1K1: 'Z2', Z2K2: { Z1K1: 'Z50' } } }
				};
				expect( store.getErrorMessageForUserLanguage( 'Z10000' ) ).toBeUndefined();
			} );

			it( 'returns undefined if the error type has an empty list of error messages', () => {
				store.objects = mockStoredErrorType( [] );
				expect( store.getErrorMessageForUserLanguage( 'Z10000' ) ).toBeUndefined();
			} );

			it( 'returns undefined if there are no error messages in the fallback languages', () => {
				store.objects = mockStoredErrorType( [
					mockMonolingualMessage( 'Z1004', '<b>Fatalité</b>' )
				] );
				expect( store.getErrorMessageForUserLanguage( 'Z10000' ) ).toBeUndefined();
			} );

			it( 'returns the error message in the user language', () => {
				store.objects = mockStoredErrorType( [
					mockMonolingualMessage( 'Z1002', '<b>Fatality</b>' ),
					mockMonolingualMessage( 'Z1003', '<b>Fatalidad</b>' )
				] );
				expect( store.getErrorMessageForUserLanguage( 'Z10000' ) )
					.toEqual( '<b>Fatalidad</b>' );
			} );

			it( 'returns the error message in the closest fallback language', () => {
				store.objects = mockStoredErrorType( [
					mockMonolingualMessage( 'Z1004', '<b>Fatalité</b>' ),
					mockMonolingualMessage( 'Z1002', '<b>Fatality</b>' )
				] );
				expect( store.getErrorMessageForUserLanguage( 'Z10000' ) )
					.toEqual( '<b>Fatality</b>' );
			} );
		} );
	} );

	describe( 'Actions', () => {
		beforeEach( () => {
			Object.defineProperty( store, 'getUserLangCode', {
				value: 'en'
			} );
		} );

		describe( 'setEnumData', () => {
			it( 'initializes enum data when no previous data exists', () => {
				store.enums = {};
				const payload = {
					zid: 'Z30000',
					data: mockEnumValues
				};

				store.setEnumData( payload );
				expect( store.enums.Z30000 ).toEqual( { data: mockEnumValues } );
			} );

			it( 'overwrites existing promise data with new values', () => {
				store.enums = {
					Z30000: {
						data: new Promise( ( resolve ) => {
							resolve();
						} )
					}
				};
				const payload = {
					zid: 'Z30000',
					data: mockEnumValues
				};

				store.setEnumData( payload );
				expect( store.enums.Z30000 ).toEqual( { data: mockEnumValues } );
			} );

			it( 'appends new values to existing data for the same enum zid', () => {
				store.enums = {
					Z30000: {
						data: mockEnumValues
					}
				};
				const payload = {
					zid: 'Z30000',
					data: mockEnumValues,
					searchContinue: 1
				};

				store.setEnumData( payload );
				const expected = mockEnumValues.concat( mockEnumValues );
				expect( store.enums.Z30000 ).toEqual( { searchContinue: 1, data: expected } );
			} );
		} );

		describe( 'prefetchData', () => {
			it( 'prefetchData function performs expected actions', () => {
				store.fetchZids = vi.fn();
				Object.defineProperty( store, 'getUserLangZid', {
					value: 'Z1002'
				} );

				store.prefetchData();

				expect( store.fetchZids ).toHaveBeenCalledTimes( 1 );
				// No need to check specific prefetched keys, just that keys are being fetched
				expect( store.fetchZids ).toHaveBeenCalledWith( expect.anything() );
			} );
		} );

		describe( 'fetchZids', () => {

			it( 'Call api.get if the zId is not already in the state', () => {
				const zids = [ 'Z1' ];

				return store.fetchZids( { zids } ).then( () => {
					expect( mw.Api ).toHaveBeenCalledTimes( 2 );
					expect( getMock ).toHaveBeenCalledWith( {
						action: 'query',
						list: 'wikilambdaload_zobjects',
						format: 'json',
						formatversion: '2',
						wikilambdaload_zids: 'Z1',
						wikilambdaload_language: 'en',
						wikilambdaload_get_dependencies: true
					} );
					expect( getMock ).toHaveBeenCalledWith( {
						action: 'query',
						list: 'wikilambdaload_zobjects',
						format: 'json',
						formatversion: '2',
						wikilambdaload_zids: 'Z1002',
						wikilambdaload_language: 'en',
						wikilambdaload_get_dependencies: true
					} );
				} );
			} );

			it( 'Call api.get with multiple Zids as a string separated by | ', () => {
				const zids = [ 'Z1', 'Z6' ];
				const expectedWikiLambdaloadZids = 'Z1|Z6';

				return store.fetchZids( { zids } ).then( () => {
					expect( mw.Api ).toHaveBeenCalledTimes( 2 );
					expect( getMock ).toHaveBeenCalledWith( {
						action: 'query',
						list: 'wikilambdaload_zobjects',
						format: 'json',
						formatversion: '2',
						wikilambdaload_zids: expectedWikiLambdaloadZids,
						wikilambdaload_language: 'en',
						wikilambdaload_get_dependencies: true
					} );
					expect( getMock ).toHaveBeenCalledWith( {
						action: 'query',
						list: 'wikilambdaload_zobjects',
						format: 'json',
						formatversion: '2',
						wikilambdaload_zids: 'Z1002',
						wikilambdaload_language: 'en',
						wikilambdaload_get_dependencies: true
					} );
				} );
			} );

			it( 'Will NOT call the APi if the Zids are already fetched', () => {
				const zids = [ 'Z1', 'Z6' ];
				store.objects = mockStoredObjects;

				return store.fetchZids( { zids } ).then( () => {
					expect( mw.Api ).toHaveBeenCalledTimes( 0 );
					expect( getMock ).toHaveBeenCalledTimes( 0 );
				} );
			} );

			it( 'Will call the API only with the Zids that are not yet fetched', () => {
				const zids = [ 'Z1', 'Z4', 'Z2', 'Z6' ];
				const expectedWikiLambdaloadZids = 'Z4|Z2|Z6';
				store.objects = {
					Z1: mockStoredObjects.Z1
				};

				return store.fetchZids( { zids } ).then( () => {
					expect( mw.Api ).toHaveBeenCalledTimes( 2 );
					expect( getMock ).toHaveBeenCalledTimes( 2 );
					expect( getMock ).toHaveBeenCalledWith( {
						action: 'query',
						list: 'wikilambdaload_zobjects',
						format: 'json',
						formatversion: '2',
						wikilambdaload_zids: expectedWikiLambdaloadZids,
						wikilambdaload_language: 'en',
						wikilambdaload_get_dependencies: true
					} );
					expect( getMock ).toHaveBeenCalledWith( {
						action: 'query',
						list: 'wikilambdaload_zobjects',
						format: 'json',
						formatversion: '2',
						wikilambdaload_zids: 'Z1002',
						wikilambdaload_language: 'en',
						wikilambdaload_get_dependencies: true
					} );
				} );
			} );

			it( 'Will Update the stored collection with the objects in the API response', () => {
				store.setStoredObject = vi.fn();
				const zids = [ 'Z1', 'Z2', 'Z6' ];
				const expectedAddZ1 = expect.objectContaining( {
					zid: 'Z1',
					data: expect.any( Object )
				} );
				const expectedAddZ2 = expect.objectContaining( {
					zid: 'Z2',
					data: expect.any( Object )
				} );
				const expectedAddZ6 = expect.objectContaining( {
					zid: 'Z6',
					data: expect.any( Object )
				} );

				return store.fetchZids( { zids } ).then( () => {
					expect( mw.Api ).toHaveBeenCalledTimes( 2 );
					expect( getMock ).toHaveBeenCalledTimes( 2 );
					expect( store.setStoredObject ).toHaveBeenCalledWith( expectedAddZ1 );
					expect( store.setStoredObject ).toHaveBeenCalledWith( expectedAddZ2 );
					expect( store.setStoredObject ).toHaveBeenCalledWith( expectedAddZ6 );
				} );
			} );

			it( 'fetches zids in batches of 50', () => {
				// 123 zids, three batches of lengths: 50, 50, 23
				const zids = [];
				for ( let i = 1; i <= 123; i++ ) {
					zids.push( `Z${ i }` );
				}
				const batch1 = zids.slice( 0, 50 );
				const batch2 = zids.slice( 50, 100 );
				const batch3 = zids.slice( 100, 123 );

				return store.fetchZids( { zids } ).then( () => {
					expect( getMock ).toHaveBeenCalledTimes( 4 );
					expect( getMock ).toHaveBeenNthCalledWith( 1, {
						action: 'query',
						list: 'wikilambdaload_zobjects',
						format: 'json',
						formatversion: '2',
						wikilambdaload_zids: batch1.join( '|' ),
						wikilambdaload_language: 'en',
						wikilambdaload_get_dependencies: true
					} );
					expect( getMock ).toHaveBeenNthCalledWith( 2, {
						action: 'query',
						list: 'wikilambdaload_zobjects',
						format: 'json',
						formatversion: '2',
						wikilambdaload_zids: batch2.join( '|' ),
						wikilambdaload_language: 'en',
						wikilambdaload_get_dependencies: true
					} );
					expect( getMock ).toHaveBeenNthCalledWith( 3, {
						action: 'query',
						list: 'wikilambdaload_zobjects',
						format: 'json',
						formatversion: '2',
						wikilambdaload_zids: batch3.join( '|' ),
						wikilambdaload_language: 'en',
						wikilambdaload_get_dependencies: true
					} );
				} );
			} );

			it( 'request only the zids that have not been requested before', () => {
				const first = [ 'Z1', 'Z2', 'Z3', 'Z4' ];
				const second = [ 'Z1', 'Z2', 'Z3', 'Z4', 'Z5', 'Z6' ];

				store.performFetchZids = vi.fn().mockResolvedValue( true );

				// Run two inmediate calls with repeated zids
				store.fetchZids( { zids: first } );
				return store.fetchZids( { zids: second } ).then( () => {
					expect( store.performFetchZids ).toHaveBeenNthCalledWith( 1, { zids: first } );
					expect( store.performFetchZids ).toHaveBeenNthCalledWith( 2, { zids: [ 'Z5', 'Z6' ] } );
				} );
			} );

			it( 'never requests the new-object placeholder zid', async () => {
				store.performFetchZids = vi.fn().mockResolvedValue( true );

				await store.fetchZids( { zids: [ Constants.NEW_ZID_PLACEHOLDER, 'Z6' ] } );

				expect( store.performFetchZids ).toHaveBeenCalledWith( { zids: [ 'Z6' ] } );
			} );

			it( 'clears the in-flight entries once the request settles', async () => {
				store.performFetchZids = vi.fn().mockResolvedValue( true );

				await store.fetchZids( { zids: [ 'Z6' ] } );

				expect( store.zidPromises.size ).toBe( 0 );
			} );

			it( 'clears the in-flight entries when the request fails, so a later call retries', async () => {
				store.performFetchZids = vi.fn()
					.mockRejectedValueOnce( new Error( 'network' ) )
					.mockResolvedValueOnce( true );

				await expect( store.fetchZids( { zids: [ 'Z6' ] } ) ).rejects.toThrow( 'network' );
				expect( store.zidPromises.size ).toBe( 0 );

				await store.fetchZids( { zids: [ 'Z6' ] } );

				expect( store.performFetchZids ).toHaveBeenCalledTimes( 2 );
			} );

			it( 'rejects and stores nothing when the request for the objects fails', async () => {
				getMock = vi.fn().mockRejectedValue( 'API error' );

				await expect( store.fetchZids( { zids: [ 'Z6' ] } ) ).rejects.toHaveProperty( 'code', 'API error' );
				expect( store.getStoredObject( 'Z6' ) ).toBeUndefined();
			} );

			it( 'updates the languages state property when language is retrieved', () => {
				const zids = [ 'Z1003' ];
				getMock = vi.fn().mockResolvedValue( mockApiResponseFor( zids ) );
				store.setLanguageCode = vi.fn();

				return store.fetchZids( { zids } ).then( () => {
					expect( store.setLanguageCode ).toHaveBeenCalledWith( { zid: 'Z1003', code: 'es' } );
				} );
			} );

			describe( 'Fetch dependencies', () => {
				it( 'requests the language Zids of the returned labels', async () => {
					const zids = [ 'Z20001' ];
					getMock = vi.fn().mockResolvedValue( mockApiResponseFor( zids ) );
					const fetchZidsSpy = vi.spyOn( store, 'fetchZids' );

					await store.fetchZids( { zids } );

					expect( fetchZidsSpy ).toHaveBeenCalledTimes( 3 );
					expect( fetchZidsSpy ).toHaveBeenCalledWith( { zids: [ 'Z1003', 'Z1002' ] } );

				} );

				it( 'requests the renderer/parser Zids of the returned type', async () => {
					const zids = [ 'Z20002' ];
					getMock = vi.fn().mockResolvedValue( mockApiResponseFor( zids ) );
					const fetchZidsSpy = vi.spyOn( store, 'fetchZids' );
					store.setRenderer = vi.fn();
					store.setParser = vi.fn();

					await store.fetchZids( { zids } );
					expect( fetchZidsSpy ).toHaveBeenCalledWith( { zids: [ 'Z1002', 'Z20020', 'Z20030' ] } );
					expect( store.setRenderer ).toHaveBeenCalledWith( { type: 'Z20002', renderer: 'Z20020' } );
					expect( store.setParser ).toHaveBeenCalledWith( { type: 'Z20002', parser: 'Z20030' } );
				} );

				it( 'stores null for a returned type which has no renderer or parser', async () => {
					getMock = vi.fn().mockResolvedValue( mockApiResponseFor( [ 'Z6' ] ) );

					await store.fetchZids( { zids: [ 'Z6' ] } );

					expect( store.getRendererZid( 'Z6' ) ).toBeNull();
					expect( store.getParserZid( 'Z6' ) ).toBeNull();
				} );
			} );

			describe( 'setLabel', () => {
				it( 'stores error type key labels when fetching an error type', async () => {
					const zids = [ 'Z500' ];
					getMock = vi.fn().mockResolvedValue( mockApiResponseFor( zids ) );
					store.setLabel = vi.fn();

					await store.fetchZids( { zids } );

					const nameLabel = new LabelData( 'Z500', 'Unspecified error', 'Z1002' );
					const keyLabel = new LabelData( 'Z500K1', 'error information', 'Z1002' );

					expect( store.setLabel ).toHaveBeenCalledWith( nameLabel );
					expect( store.setLabel ).toHaveBeenCalledWith( keyLabel );
				} );

				it( 'stores type key labels when fetching a type', async () => {
					const zids = [ 'Z31' ];
					getMock = vi.fn().mockResolvedValue( mockApiResponseFor( zids ) );
					store.setLabel = vi.fn();

					await store.fetchZids( { zids } );

					const nameLabel = new LabelData( 'Z31', 'Monolingual stringset', 'Z1002' );
					const key1Label = new LabelData( 'Z31K1', 'language', 'Z1002' );
					const key2Label = new LabelData( 'Z31K2', 'stringset', 'Z1002' );

					expect( store.setLabel ).toHaveBeenCalledWith( nameLabel );
					expect( store.setLabel ).toHaveBeenCalledWith( key1Label );
					expect( store.setLabel ).toHaveBeenCalledWith( key2Label );
				} );

				it( 'stores argument labels when fetching a function', async () => {
					const zids = [ 'Z802' ];
					getMock = vi.fn().mockResolvedValue( mockApiResponseFor( zids ) );
					store.setLabel = vi.fn();

					await store.fetchZids( { zids } );

					const nameLabel = new LabelData( 'Z802', 'If', 'Z1002' );
					const arg1Label = new LabelData( 'Z802K1', 'condition', 'Z1002' );
					const arg2Label = new LabelData( 'Z802K2', 'then', 'Z1002' );
					const arg3Label = new LabelData( 'Z802K3', 'else', 'Z1002' );

					expect( store.setLabel ).toHaveBeenCalledWith( nameLabel );
					expect( store.setLabel ).toHaveBeenCalledWith( arg1Label );
					expect( store.setLabel ).toHaveBeenCalledWith( arg2Label );
					expect( store.setLabel ).toHaveBeenCalledWith( arg3Label );
				} );

				describe( 'with ZID-like labels', () => {
					// Canonical form wraps a ZID-like string as a Z6 (T437013)
					const wrapped = ( value ) => ( { Z1K1: 'Z6', Z6K1: value } );
					const multilingual = ( value ) => ( {
						Z1K1: 'Z12',
						Z12K1: [ 'Z11', { Z1K1: 'Z11', Z11K1: 'Z1002', Z11K2: wrapped( value ) } ]
					} );
					const mockApiResponse = ( zid, value ) => ( {
						batchcomplete: '',
						query: {
							wikilambdaload_zobjects: {
								[ zid ]: {
									success: true,
									data: {
										Z1K1: 'Z2',
										Z2K1: wrapped( zid ),
										Z2K2: value,
										Z2K3: multilingual( 'Z10000' )
									}
								}
							}
						}
					} );

					beforeEach( () => {
						store.setLabel = vi.fn();
					} );

					it( 'stores the object label as a string', async () => {
						getMock = vi.fn().mockResolvedValue( mockApiResponse( 'Z40978', {
							Z1K1: 'Z20',
							Z20K1: 'Z801'
						} ) );

						await store.fetchZids( { zids: [ 'Z40978' ] } );

						expect( store.setLabel ).toHaveBeenCalledWith( new LabelData( 'Z40978', 'Z10000', 'Z1002' ) );
					} );

					it( 'stores the type key labels as strings', async () => {
						getMock = vi.fn().mockResolvedValue( mockApiResponse( 'Z40980', {
							Z1K1: 'Z4',
							Z4K1: wrapped( 'Z40980' ),
							Z4K2: [ 'Z3', { Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z40980K1', Z3K3: multilingual( 'Z10001' ) } ]
						} ) );

						await store.fetchZids( { zids: [ 'Z40980' ] } );

						expect( store.setLabel ).toHaveBeenCalledWith( new LabelData( 'Z40980K1', 'Z10001', 'Z1002' ) );
					} );

					it( 'stores the error type key labels as strings', async () => {
						getMock = vi.fn().mockResolvedValue( mockApiResponse( 'Z40981', {
							Z1K1: 'Z50',
							Z50K1: [ 'Z3', { Z1K1: 'Z3', Z3K1: 'Z6', Z3K2: 'Z40981K1', Z3K3: multilingual( 'Z10002' ) } ]
						} ) );

						await store.fetchZids( { zids: [ 'Z40981' ] } );

						expect( store.setLabel ).toHaveBeenCalledWith( new LabelData( 'Z40981K1', 'Z10002', 'Z1002' ) );
					} );

					it( 'stores the argument labels as strings', async () => {
						getMock = vi.fn().mockResolvedValue( mockApiResponse( 'Z40982', {
							Z1K1: 'Z8',
							Z8K1: [ 'Z17', { Z1K1: 'Z17', Z17K1: 'Z6', Z17K2: 'Z40982K1', Z17K3: multilingual( 'Z10003' ) } ],
							Z8K2: 'Z6',
							Z8K3: [ 'Z20' ],
							Z8K4: [ 'Z14' ],
							Z8K5: wrapped( 'Z40982' )
						} ) );

						await store.fetchZids( { zids: [ 'Z40982' ] } );

						expect( store.setLabel ).toHaveBeenCalledWith( new LabelData( 'Z40982K1', 'Z10003', 'Z1002' ) );
					} );
				} );
			} );
		} );

		describe( 'fetchEnumValues', () => {
			beforeEach( () => {
				store.setEnumData = vi.fn();
				getMock = vi.fn( () => new Promise( ( resolve ) => {
					const data = { query: { wikilambdasearch_labels: mockEnumValues } };
					resolve( data );
				} ) );
			} );

			it( 'exits early if enum type is already fetched', () => {
				Object.defineProperty( store, 'getEnum', {
					value: vi.fn().mockReturnValue( { data: [] } )
				} );

				store.fetchEnumValues( { type: 'Z30000' } );

				expect( store.setEnumData ).not.toHaveBeenCalled();
				expect( getMock ).not.toHaveBeenCalled();
			} );

			it( 'calls the lookup api with the requested zid and saves the pending and final states', async () => {
				Object.defineProperty( store, 'getEnum', {
					value: vi.fn().mockReturnValue( undefined )
				} );
				const promise = store.fetchEnumValues( { type: 'Z30000' } );

				expect( getMock ).toHaveBeenCalledWith( {
					action: 'query',
					list: 'wikilambdasearch_labels',
					format: 'json',
					formatversion: '2',
					wikilambdasearch_continue: undefined,
					wikilambdasearch_limit: 10,
					wikilambdasearch_return_type: undefined,
					wikilambdasearch_search: '',
					wikilambdasearch_type: 'Z30000',
					wikilambdasearch_language: 'en'
				} );

				expect( store.setEnumData ).toHaveBeenCalledWith( {
					zid: 'Z30000',
					data: promise
				} );

				await promise;
				expect( store.setEnumData ).toHaveBeenCalledWith( {
					zid: 'Z30000',
					data: mockEnumValues,
					searchContinue: null
				} );
			} );
		} );

		describe( 'fetchEnumValues with a failed request', () => {
			it( 'requests the first page again on the next call', async () => {
				getMock = vi.fn()
					.mockRejectedValueOnce( 'API error' )
					.mockResolvedValueOnce( { query: { wikilambdasearch_labels: mockEnumValues } } );

				await store.fetchEnumValues( { type: 'Z30000' } );
				expect( store.getEnum( 'Z30000' ) ).toBeUndefined();

				await store.fetchEnumValues( { type: 'Z30000' } );
				expect( getMock ).toHaveBeenCalledTimes( 2 );
				expect( store.getEnum( 'Z30000' ).data ).toEqual( mockEnumValues );
			} );

			it( 'keeps the loaded values and the continuation token when the next page fails', async () => {
				store.enums = { Z30000: { data: mockEnumValues, searchContinue: 10 } };
				getMock = vi.fn().mockRejectedValue( 'API error' );

				await store.fetchEnumValues( { type: 'Z30000' } );
				expect( store.getEnum( 'Z30000' ) ).toEqual( { data: mockEnumValues, searchContinue: 10 } );

				await store.fetchEnumValues( { type: 'Z30000' } );
				expect( getMock ).toHaveBeenCalledTimes( 2 );
				expect( getMock ).toHaveBeenLastCalledWith( expect.objectContaining( {
					wikilambdasearch_continue: 10
				} ) );
			} );
		} );

	} );
} );
