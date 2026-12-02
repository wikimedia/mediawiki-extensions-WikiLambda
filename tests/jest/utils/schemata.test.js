/*!
 * WikiLambda unit test suite for the schemata util
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

import Constants from '../../../resources/ext.wikilambda.app/Constants.js';
import schemata from '../../../resources/ext.wikilambda.app/utils/schemata.js';
import hybridInitialZObject from './schemata/hybridInitialZObject.json';
import canonicalInitialZObject from './schemata/canonicalInitialZObject.json';
import canonicalResultWithLargeZQuote from './schemata/canonicalResultWithLargeZQuote.json';
import hybridResultWithLargeZQuote from './schemata/hybridResultWithLargeZQuote.json';
import hybridZFunction from './schemata/hybridZFunction.json';
import canonicalZFunction from './schemata/canonicalZFunction.json';
import hybridZList from './schemata/hybridZList.json';
import canonicalZList from './schemata/canonicalZList.json';
import normalZList from './schemata/normalZList.json';
import normalFunctionCall from './schemata/normalFunctionCall.json';
import canonicalFunctionCall from './schemata/canonicalFunctionCall.json';

const extractZIDs = schemata.extractZIDs;
const hybridToCanonical = schemata.hybridToCanonical;
const canonicalToHybrid = schemata.canonicalToHybrid;

describe( 'schemata', () => {
	describe( 'extractZIDs', () => {
		it( 'extracts ZID from normal string', () => {
			expect( extractZIDs( { Z1K1: Constants.Z_STRING, Z6K1: 'Hello, Test!' } ) ).toEqual(
				[ 'Z1', 'Z6' ]
			);
		} );

		it( 'extracts no ZID from canonical string', () => {
			expect( extractZIDs( 'Hello' ) ).toEqual(
				[]
			);
		} );

		it( 'extracts ZID from canonical reference', () => {
			expect( extractZIDs( 'Z10023' ) ).toEqual(
				[ 'Z10023' ]
			);
		} );

		it( 'extracts ZIDs from hybrid function', () => {
			expect( extractZIDs( hybridZFunction ) ).toEqual(
				[ 'Z1', 'Z9', 'Z2', 'Z6', 'Z10023', 'Z8', 'Z17', 'Z12', 'Z11', 'Z14', 'Z16', 'Z600' ]
			);
		} );

		it( 'extracts ZIDs from canonical function', () => {
			expect( extractZIDs( canonicalZFunction ) ).toEqual(
				[ 'Z1', 'Z2', 'Z6', 'Z10023', 'Z8', 'Z17', 'Z12', 'Z11', 'Z14', 'Z16', 'Z600' ]
			);
		} );
	} );

	describe( 'hybridToCanonical', () => {
		it( 'canonicalizes strings', () => {
			expect( hybridToCanonical( { Z1K1: Constants.Z_STRING, Z6K1: 'Hello, Test!' } ) ).toEqual( 'Hello, Test!' );
		} );

		it( 'canonicalizes references', () => {
			expect( hybridToCanonical( { Z1K1: Constants.Z_REFERENCE, Z9K1: 'Z400' } ) ).toEqual( 'Z400' );
		} );

		it( 'canonicalizes empty reference', () => {
			expect( hybridToCanonical( { Z1K1: Constants.Z_REFERENCE, Z9K1: '' } ) ).toEqual( { Z1K1: Constants.Z_REFERENCE, Z9K1: '' } );
		} );

		it( 'canonicalizes real suspicious-lookin\' Z6s', () => {
			expect( hybridToCanonical( { Z1K1: Constants.Z_STRING, Z6K1: 'Z400' } ) ).toEqual( { Z1K1: Constants.Z_STRING, Z6K1: 'Z400' } );
		} );

		it( 'hybridToCanonical handles Z0 because the front end uses it', () => {
			expect( hybridToCanonical( { Z1K1: Constants.Z_REFERENCE, Z9K1: Constants.NEW_ZID_PLACEHOLDER } ) ).toEqual( 'Z0' );
		} );

		it( 'canonicalizes hybrid input - initial ZObject', () => {
			expect( hybridToCanonical( hybridInitialZObject ) ).toEqual( canonicalInitialZObject );
		} );

		it( 'canonicalized canonical input is identical - initial ZObject', () => {
			expect( hybridToCanonical( canonicalInitialZObject ) ).toEqual( canonicalInitialZObject );
		} );

		it( 'canonicalizes hybrid input - Large ZQuote example', () => {
			expect( hybridToCanonical( hybridResultWithLargeZQuote ) ).toEqual( canonicalResultWithLargeZQuote );
		} );

		it( 'canonicalized canonical input is identical - Large ZQuote example', () => {
			expect( hybridToCanonical( canonicalResultWithLargeZQuote ) ).toEqual( canonicalResultWithLargeZQuote );
		} );

		it( 'canonicalizes hybrid input - ZFunction example', () => {
			expect( hybridToCanonical( hybridZFunction ) ).toEqual( canonicalZFunction );
		} );

		it( 'canonicalized canonical input is identical - ZFunction example', () => {
			expect( hybridToCanonical( canonicalZFunction ) ).toEqual( canonicalZFunction );
		} );
		it( 'hybrid ZList is correctly canonicalized', () => {
			expect( hybridToCanonical( hybridZList ) ).toEqual( canonicalZList );
		} );

		it( 'normal ZList is correctly canonicalized', () => {
			expect( hybridToCanonical( normalZList ) ).toEqual( canonicalZList );
		} );

		it( 'normal function call is correctly canonicalized', () => {
			expect( hybridToCanonical( normalFunctionCall ) ).toEqual( canonicalFunctionCall );
		} );

		it( 'canonicalize an undefined string value as an empty string', () => {
			expect( hybridToCanonical( { Z1K1: Constants.Z_STRING } ) ).toEqual( '' );
		} );

		it( 'canonicalize an undefined reference ID as an empty reference object', () => {
			expect( hybridToCanonical( { Z1K1: Constants.Z_REFERENCE } ) ).toEqual( { Z1K1: Constants.Z_REFERENCE, Z9K1: '' } );
		} );

		it( 'canonicalize an undefined zobject as undefined', () => {
			expect( hybridToCanonical( undefined ) ).toEqual( undefined );
		} );
	} );

	describe( 'canonicalToHybrid', () => {
		it( 'hybridizes canonical input - initial ZObject', () => {
			expect( canonicalToHybrid( canonicalInitialZObject ) ).toEqual( hybridInitialZObject );
		} );

		it( 'hybridized hybrid input is identical - initial ZObject', () => {
			expect( canonicalToHybrid( hybridInitialZObject ) ).toEqual( hybridInitialZObject );
		} );

		it( 'hybridizes canonical input - Large ZQuote example', () => {
			expect( canonicalToHybrid( canonicalResultWithLargeZQuote ) ).toEqual( hybridResultWithLargeZQuote );
		} );

		it( 'hybridized hybrid input is identical - Large ZQuote example', () => {
			expect( canonicalToHybrid( hybridResultWithLargeZQuote ) ).toEqual( hybridResultWithLargeZQuote );
		} );

		it( 'hybridizes canonical input - ZFunction example', () => {
			expect( canonicalToHybrid( canonicalZFunction ) ).toEqual( hybridZFunction );
		} );

		it( 'hybridizes supremely sketch Z6s', () => {
			expect( canonicalToHybrid( { Z1K1: Constants.Z_STRING, Z6K1: 'Z400' } ) ).toEqual( { Z1K1: Constants.Z_STRING, Z6K1: 'Z400' } );
		} );

		it( 'hybridizes Z9s', () => {
			expect( canonicalToHybrid( 'Z400' ) ).toEqual( { Z1K1: Constants.Z_REFERENCE, Z9K1: 'Z400' } );
		} );

		it( 'hybridizes Z6s', () => {
			expect( canonicalToHybrid( 'not a reference' ) ).toEqual( { Z1K1: Constants.Z_STRING, Z6K1: 'not a reference' } );
		} );

		it( 'hybridized hybrid input is identical - ZFunction example', () => {
			expect( canonicalToHybrid( hybridZFunction ) ).toEqual( hybridZFunction );
		} );

		it( 'canonical ZList is correctly hybridized', () => {
			expect( canonicalToHybrid( canonicalZList ) ).toEqual( hybridZList );
		} );

		it( 'hybridize an undefined zobject as undefined', () => {
			expect( canonicalToHybrid( undefined ) ).toEqual( undefined );
		} );
	} );
} );
