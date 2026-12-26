/*!
 * WikiLambda unit test suite for urlUtils
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

import {
	getParameterByName,
	getZidParameterByName,
	removeHashFromURL,
	isLinkCurrentPath,
	generateViewUrl,
	generateEditUrl,
	generateWikifunctionsPageUrl,
	generateShareUrl,
	buildAbstractWikiTitle,
	extractIdFromUrl
} from '../../../resources/ext.wikilambda.app/utils/urlUtils.js';
import { mockWindowLocation } from '../fixtures/location.js';

describe( 'urlUtils', () => {
	const defaultConfigGetter = mw.config.get.getMockImplementation();
	const withWikifunctionsBaseUrl = ( baseUrl ) => {
		mw.config.get.mockImplementation( ( endpoint ) => (
			endpoint === 'wgWikifunctionsBaseUrl' ?
				baseUrl :
				defaultConfigGetter( endpoint )
		) );
	};

	afterEach( () => {
		mw.config.get.mockImplementation( defaultConfigGetter );
	} );

	describe( 'getParameterByName', () => {
		it( 'should return the value of the specified parameter from the URL', () => {
			mockWindowLocation( 'http://example.com/?name=John&age=30' );

			const nameValue = getParameterByName( 'name' );
			const ageValue = getParameterByName( 'age' );

			expect( nameValue ).toBe( 'John' );
			expect( ageValue ).toBe( '30' );
		} );

		it( 'should return null if the specified parameter is not found in the URL', () => {
			mockWindowLocation( 'http://example.com/?name=John&age=30' );

			const nonExistingValue = getParameterByName( 'email' );

			expect( nonExistingValue ).toBeNull();

		} );
	} );

	describe( 'getZidParameterByName', () => {
		it( 'returns a ZID in upper case', () => {
			mockWindowLocation( 'http://example.com/?zid=z14&Z14K1=Z10001' );

			expect( getZidParameterByName( 'zid' ) ).toBe( 'Z14' );
			expect( getZidParameterByName( 'Z14K1' ) ).toBe( 'Z10001' );
		} );

		it( 'returns null if the parameter is missing or not a ZID', () => {
			mockWindowLocation( 'http://example.com/?zid=notAzid' );

			expect( getZidParameterByName( 'zid' ) ).toBeNull();
			expect( getZidParameterByName( 'Z14K1' ) ).toBeNull();
		} );
	} );

	describe( 'removeHashFromURL', () => {
		it( 'should remove the hash from the URL', () => {
			delete window.location;
			mockWindowLocation( 'http://example.com#section1' );

			// Call the removeHashFromURL method
			removeHashFromURL();

			// Assert the window.location.href has been updated and replaceState was called
			expect( window.history.replaceState ).toHaveBeenCalledWith( null, '', 'http://example.com/' );
			expect( window.location.href ).toBe( 'http://example.com/#section1' );
		} );
	} );
	describe( 'isLinkCurrentPath', () => {
		it( 'should return true if the link href is the same as the current path', () => {
			mockWindowLocation( 'http://example.com/path/to/page' );

			// Call the isLinkCurrentPath method with a link href that matches the current path
			const isCurrentPath = isLinkCurrentPath( 'http://example.com/path/to/page' );

			// Assert that the method returns true
			expect( isCurrentPath ).toBe( true );

		} );

		it( 'should return false if the link href is different from the current path', () => {
			mockWindowLocation( 'http://example.com/path/to/page' );

			// Call the isLinkCurrentPath method with a link href that does not match the current path
			const isCurrentPath = isLinkCurrentPath( 'http://example.com/other/page' );

			// Assert that the method returns false
			expect( isCurrentPath ).toBe( false );

		} );

		it( 'should return true for a fragment link on an index.php URL', () => {
			mockWindowLocation( 'http://example.com/w/index.php?title=Z801&action=edit' );

			expect( isLinkCurrentPath( 'http://example.com/w/index.php?title=Z801&action=edit#section' ) ).toBe( true );
		} );

		it( 'should return false for another page on the same index.php path', () => {
			mockWindowLocation( 'http://example.com/w/index.php?title=Z801&action=edit' );

			expect( isLinkCurrentPath( 'http://example.com/w/index.php?title=Z801&action=history' ) ).toBe( false );
			expect( isLinkCurrentPath( 'http://example.com/w/index.php?title=Special:RecentChanges' ) ).toBe( false );
		} );

		it( 'should return false for the view page when editing with ?action=edit', () => {
			mockWindowLocation( 'http://example.com/wiki/Z801?action=edit' );

			expect( isLinkCurrentPath( 'http://example.com/wiki/Z801' ) ).toBe( false );
		} );
	} );

	describe( 'generateViewUrl', () => {
		it( 'should generate a relative URL without baseUrl', () => {
			const url = generateViewUrl( {
				langCode: 'en',
				zid: 'Z123',
				params: { foo: 'bar' }
			} );
			expect( url ).toBe( '/view/en/Z123?foo=bar' );
		} );

		it( 'should generate a full URL with baseUrl', () => {
			const url = generateViewUrl( {
				langCode: 'en',
				zid: 'Z123',
				params: { foo: 'bar' },
				baseUrl: 'http://example.com'
			} );
			expect( url ).toBe( 'http://example.com/view/en/Z123?foo=bar' );
		} );

		it( 'should handle empty params correctly', () => {
			const url = generateViewUrl( {
				langCode: 'en',
				zid: 'Z123'
			} );
			expect( url ).toBe( '/view/en/Z123' );
		} );

		it( 'should ensure no double slashes in the URL with baseUrl', () => {
			const url = generateViewUrl( {
				langCode: 'en',
				zid: 'Z123',
				baseUrl: 'http://example.com/'
			} );
			expect( url ).toBe( 'http://example.com/view/en/Z123' );
		} );

		it( 'should generate a full URL with configured wikifunctions base URL', () => {
			withWikifunctionsBaseUrl( 'https://wikifunctions.org' );
			const url = generateViewUrl( {
				langCode: 'en',
				zid: 'Z123',
				params: { foo: 'bar' }
			} );
			expect( url ).toBe( 'https://wikifunctions.org/view/en/Z123?foo=bar' );
		} );

		it( 'should support protocol-relative configured wikifunctions base URL', () => {
			withWikifunctionsBaseUrl( '//www.wikifunctions.org' );
			const url = generateViewUrl( {
				langCode: 'en',
				zid: 'Z123'
			} );
			expect( url ).toBe( 'http://www.wikifunctions.org/view/en/Z123' );
		} );
	} );

	describe( 'generateEditUrl', () => {
		it( 'should generate edit URL with hash for scroll navigation', () => {
			const url = generateEditUrl( {
				langCode: 'en',
				zid: 'Z123',
				hash: 'main-Z2K2-Z12K1'
			} );

			expect( url ).toBe( '/wiki/Z123?uselang=en&action=edit#main-Z2K2-Z12K1' );
		} );

		it( 'should generate edit URL without hash when not provided', () => {
			const url = generateEditUrl( {
				langCode: 'en',
				zid: 'Z123'
			} );

			expect( url ).toBe( '/wiki/Z123?uselang=en&action=edit' );
		} );

		it( 'should combine hash with additional query parameters', () => {
			const url = generateEditUrl( {
				langCode: 'en',
				zid: 'Z123',
				params: { debug: '1', test: 'true' },
				hash: 'main-Z2K2-Z12K1'
			} );

			expect( url ).toBe( '/wiki/Z123?uselang=en&action=edit&debug=1&test=true#main-Z2K2-Z12K1' );
		} );

		it( 'should work with base URL and hash', () => {
			const url = generateEditUrl( {
				langCode: 'en',
				zid: 'Z123',
				hash: 'main-Z2K2-Z12K1',
				baseUrl: 'https://wikifunctions.org'
			} );

			expect( url ).toBe( 'https://wikifunctions.org/wiki/Z123?uselang=en&action=edit#main-Z2K2-Z12K1' );
		} );

		it( 'should generate full edit URL with configured wikifunctions base URL', () => {
			withWikifunctionsBaseUrl( 'https://wikifunctions.org' );
			const url = generateEditUrl( {
				langCode: 'en',
				zid: 'Z123'
			} );

			expect( url ).toBe( 'https://wikifunctions.org/wiki/Z123?uselang=en&action=edit' );
		} );

		it( 'should support protocol-relative configured wikifunctions base URL for edit URL', () => {
			withWikifunctionsBaseUrl( '//www.wikifunctions.org' );
			const url = generateEditUrl( {
				langCode: 'en',
				zid: 'Z123'
			} );

			expect( url ).toBe( 'http://www.wikifunctions.org/wiki/Z123?uselang=en&action=edit' );
		} );
	} );

	describe( 'generateWikifunctionsPageUrl', () => {
		it( 'generates a link on the current wiki without a configured base URL', () => {
			const url = generateWikifunctionsPageUrl( { title: 'Special:CreateObject' } );

			expect( url ).toBe( '/wiki/Special:CreateObject' );
		} );

		it( 'generates a link with parameters on the current wiki', () => {
			const url = generateWikifunctionsPageUrl( {
				title: 'Special:CreateObject',
				params: { zid: 'Z8' }
			} );

			expect( url ).toBe( '/w/index.php?zid=Z8&title=Special:CreateObject' );
		} );

		it( 'generates a full URL with the configured wikifunctions base URL', () => {
			withWikifunctionsBaseUrl( 'https://wikifunctions.org' );
			const url = generateWikifunctionsPageUrl( {
				title: 'Special:ListObjectsByType/Z8',
				params: { return_type: 'Z89' }
			} );

			expect( url ).toBe( 'https://wikifunctions.org/wiki/Special:ListObjectsByType/Z8?return_type=Z89' );
		} );

		it( 'supports a protocol-relative configured wikifunctions base URL', () => {
			withWikifunctionsBaseUrl( '//www.wikifunctions.org' );
			const url = generateWikifunctionsPageUrl( { title: 'Wikifunctions:Project_chat' } );

			expect( url ).toBe( 'http://www.wikifunctions.org/wiki/Wikifunctions:Project_chat' );
		} );
	} );

	describe( 'generateShareUrl', () => {
		it( 'should generate share URL with encoded function call', () => {
			mockWindowLocation( 'http://example.com/wiki/Special:RunFunction' );

			const functionCall = {
				Z1K1: 'Z7',
				Z7K1: 'Z801',
				Z801K1: 'hello'
			};

			const url = generateShareUrl( functionCall );

			// Verify URL contains call parameter
			expect( url ).toContain( 'call=' );
			// Verify we can decode it back to the original function call
			const urlObj = new URL( url );
			const decodedParam = urlObj.searchParams.get( 'call' );
			const decodedCall = JSON.parse( decodeURIComponent( decodedParam ) );
			expect( decodedCall ).toEqual( functionCall );
		} );

		it( 'should clear existing query params before adding call parameter', () => {
			mockWindowLocation( 'http://example.com/wiki/Z801?foo=bar&baz=qux' );

			const functionCall = {
				Z1K1: 'Z7',
				Z7K1: 'Z801',
				Z801K1: 'hello'
			};

			const url = generateShareUrl( functionCall );

			// Verify old params are removed
			expect( url ).not.toContain( 'foo=bar' );
			expect( url ).not.toContain( 'baz=qux' );
			// Verify call param is present
			expect( url ).toContain( 'call=' );
			// Verify we can decode it back
			const urlObj = new URL( url );
			expect( urlObj.pathname ).toBe( '/wiki/Z801' );
			expect( [ ...urlObj.searchParams.keys() ] ).toEqual( [ 'call' ] );
			const decodedParam = urlObj.searchParams.get( 'call' );
			const decodedCall = JSON.parse( decodeURIComponent( decodedParam ) );
			expect( decodedCall ).toEqual( functionCall );
		} );

		it( 'should keep the title of an index.php URL and drop the other params', () => {
			mockWindowLocation( 'http://example.com/w/index.php?title=Z801&oldid=123' );

			const functionCall = {
				Z1K1: 'Z7',
				Z7K1: 'Z801',
				Z801K1: 'hello'
			};

			const urlObj = new URL( generateShareUrl( functionCall ) );

			expect( urlObj.pathname ).toBe( '/w/index.php' );
			expect( [ ...urlObj.searchParams.keys() ] ).toEqual( [ 'title', 'call' ] );
			expect( urlObj.searchParams.get( 'title' ) ).toBe( 'Z801' );
			expect( JSON.parse( urlObj.searchParams.get( 'call' ) ) ).toEqual( functionCall );
		} );

		it( 'should keep the title of Special:RunFunction in an index.php URL', () => {
			mockWindowLocation( 'http://example.com/w/index.php?title=Special:RunFunction' );

			const urlObj = new URL( generateShareUrl( { Z1K1: 'Z7', Z7K1: 'Z801' } ) );

			expect( urlObj.pathname ).toBe( '/w/index.php' );
			expect( urlObj.searchParams.get( 'title' ) ).toBe( 'Special:RunFunction' );
		} );

		it( 'should properly encode special characters in JSON', () => {
			mockWindowLocation( 'http://example.com/wiki/Special:RunFunction' );

			const functionCall = {
				Z1K1: 'Z7',
				Z7K1: 'Z801',
				Z801K1: 'hello world & special chars: {}[]'
			};

			const url = generateShareUrl( functionCall );

			expect( url ).toContain( 'call=' );
			// Use URLSearchParams to properly decode (handles + as space)
			const urlObj = new URL( url );
			const decodedCall = urlObj.searchParams.get( 'call' );
			expect( decodedCall ).toBe( JSON.stringify( functionCall ) );
		} );
	} );

	describe( 'extractIdFromUrl', () => {
		it( 'returns null for input that is not a URL', () => {
			expect( extractIdFromUrl( 'echo' ) ).toBeNull();
			expect( extractIdFromUrl( 'Z801' ) ).toBeNull();
			expect( extractIdFromUrl( '' ) ).toBeNull();
			expect( extractIdFromUrl( undefined ) ).toBeNull();
			expect( extractIdFromUrl( 'wikifunctions.org/wiki/Z801' ) ).toBeNull();
		} );

		it( 'extracts a Zid from a Wikifunctions wiki URL', () => {
			expect( extractIdFromUrl( 'https://www.wikifunctions.org/wiki/Z801' ) ).toBe( 'Z801' );
			expect( extractIdFromUrl( 'https://wikifunctions.org/wiki/Z801' ) ).toBe( 'Z801' );
			expect( extractIdFromUrl( 'http://localhost:8080/wiki/Z801' ) ).toBe( 'Z801' );
		} );

		it( 'extracts a Zid from a Wikifunctions view URL', () => {
			expect( extractIdFromUrl( 'https://www.wikifunctions.org/view/fr/Z801' ) ).toBe( 'Z801' );
		} );

		it( 'extracts a Zid from the title parameter', () => {
			expect( extractIdFromUrl( 'https://www.wikifunctions.org/w/index.php?title=Z801' ) ).toBe( 'Z801' );
		} );

		it( 'ignores the query, the trailing slash and the surrounding spaces', () => {
			expect( extractIdFromUrl( '  https://www.wikifunctions.org/wiki/Z801?uselang=fr  ' ) ).toBe( 'Z801' );
			expect( extractIdFromUrl( 'https://www.wikifunctions.org/wiki/Z801/' ) ).toBe( 'Z801' );
		} );

		it( 'accepts a protocol relative URL', () => {
			expect( extractIdFromUrl( '//www.wikifunctions.org/wiki/Z801' ) ).toBe( 'Z801' );
		} );

		it( 'extracts an Item and a Property from a Wikidata URL', () => {
			expect( extractIdFromUrl( 'https://www.wikidata.org/wiki/Q42' ) ).toBe( 'Q42' );
			expect( extractIdFromUrl( 'https://www.wikidata.org/wiki/Property:P31' ) ).toBe( 'P31' );
		} );

		it( 'extracts a Lexeme, and its form or sense, from a Wikidata URL', () => {
			expect( extractIdFromUrl( 'https://www.wikidata.org/wiki/Lexeme:L29564' ) ).toBe( 'L29564' );
			expect( extractIdFromUrl( 'https://www.wikidata.org/wiki/Lexeme:L29564#F1' ) ).toBe( 'L29564-F1' );
			expect( extractIdFromUrl( 'https://www.wikidata.org/wiki/Lexeme:L29564#S2' ) ).toBe( 'L29564-S2' );
		} );

		it( 'ignores a fragment that is not a form or a sense', () => {
			expect( extractIdFromUrl( 'https://www.wikifunctions.org/wiki/Z801#Z801K1' ) ).toBe( 'Z801' );
		} );

		it( 'returns the last part of the path even if it is not an ID', () => {
			// The caller decides whether the result is an ID that it accepts
			expect( extractIdFromUrl( 'https://www.wikifunctions.org/wiki/Special:RunFunction' ) ).toBe( 'RunFunction' );
			expect( extractIdFromUrl( 'https://www.wikifunctions.org/' ) ).toBeNull();
		} );
	} );

	describe( 'buildAbstractWikiTitle', () => {
		it( 'builds url with namespace:qid if namespace is not empty', () => {
			expect( buildAbstractWikiTitle( 'Abstract Wikipedia', 'Q319' ) ).toBe( 'Abstract Wikipedia:Q319' );
		} );

		it( 'builds url with qid if namespace is empty', () => {
			expect( buildAbstractWikiTitle( '', 'Q319' ) ).toBe( 'Q319' );
		} );
	} );
} );
