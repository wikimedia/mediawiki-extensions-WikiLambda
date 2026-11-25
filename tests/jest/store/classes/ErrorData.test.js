/*!
 * WikiLambda unit test suite for the ErrorData class
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const ErrorData = require( '../../../../resources/ext.wikilambda.app/store/classes/ErrorData.js' );

describe( 'ErrorData class', () => {

	describe( 'ErrorData constructor', () => {
		it( 'returns an ErrorData object with message key and response', () => {
			const messageKey = 'error';
			const params = [ 'param1', 'param2' ];
			const message = 'message';
			const type = 'error';

			const errorData = new ErrorData( messageKey, params, message, type );

			expect( errorData.messageKey ).toBe( messageKey );
			expect( errorData.params ).toEqual( params );
			expect( errorData.message ).toBe( message );
			expect( errorData.type ).toBe( type );
		} );
	} );

	describe( 'isSafeForHtml', () => {
		it( 'returns true if error message is built from a i18n message key', () => {
			const errorData = new ErrorData( 'wikilambda-wikidata-entity-fetch-error', [], null, 'error' );
			expect( errorData.isSafeForHtml ).toBe( true );
		} );

		it( 'returns false if the message key is not an existing message', () => {
			const errorData = new ErrorData( 'not-a-message-key', [], null, 'error' );
			expect( errorData.isSafeForHtml ).toBe( false );
		} );

		it( 'returns false if error message comes from a raw unsafe text', () => {
			const errorData = new ErrorData( null, [], 'Some arbitrary error message', 'error' );
			expect( errorData.isSafeForHtml ).toBe( false );
		} );
	} );

	describe( 'errorMessage', () => {
		it( 'returns parsed i18n message', () => {
			const errorData = new ErrorData( 'wikilambda-wikidata-entity-fetch-error', [], null, 'error' );
			expect( errorData.errorMessage ).toBe(
				global.mw.message( 'wikilambda-wikidata-entity-fetch-error' ).parse()
			);
		} );

		it( 'returns raw string message', () => {
			const errorData = new ErrorData( null, [], 'Some arbitrary error message', 'error' );
			expect( errorData.errorMessage ).toBe( 'Some arbitrary error message' );
		} );

		it( 'returns the raw message if the message key is not an existing message', () => {
			const errorData = new ErrorData( 'not-a-message-key', [], 'Some arbitrary error message', 'error' );
			expect( errorData.errorMessage ).toBe( 'Some arbitrary error message' );
		} );

		it( 'returns the bare key if the message key is not an existing message and there is no raw message', () => {
			const errorData = new ErrorData( 'not-a-message-key', [], null, 'error' );
			expect( errorData.errorMessage ).toBe( 'not-a-message-key' );
		} );
	} );

	describe( 'buildErrorData', () => {
		it( 'returns input if already ErrorData', () => {
			const errorPayload = new ErrorData( 'message-key', [], null, 'error' );
			const errorData = ErrorData.buildErrorData( errorPayload );
			expect( errorData ).toEqual( errorPayload );
		} );

		it( 'builds safe ErrorData object if it has error message key', () => {
			const errorPayload = {
				errorMessageKey: 'wikilambda-wikidata-entity-fetch-error'
			};
			const errorData = ErrorData.buildErrorData( errorPayload );
			expect( errorData.messageKey ).toBe( 'wikilambda-wikidata-entity-fetch-error' );
			expect( errorData.message ).toBe( null );
			expect( errorData.params ).toEqual( [] );
			expect( errorData.type ).toBe( 'error' );
			expect( errorData.isSafeForHtml ).toBe( true );
		} );

		it( 'builds unsafe ErrorData object if it has no error message key', () => {
			const errorPayload = {
				errorMessage: 'Some message'
			};
			const errorData = ErrorData.buildErrorData( errorPayload );
			expect( errorData.messageKey ).toBe( null );
			expect( errorData.message ).toBe( 'Some message' );
			expect( errorData.params ).toEqual( [] );
			expect( errorData.type ).toBe( 'error' );
			expect( errorData.isSafeForHtml ).toBe( false );
		} );
	} );
} );
