/*!
 * WikiLambda unit tests for the Wikidata (Abstract Wikipedia) search client
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

'use strict';

const wikidataSearch = require( '../../../resources/ext.wikilambda.search/wikidata.js' );

describe( 'ext.wikilambda.search.wikidata', () => {
	let wikidataApiGetMock;
	let apiGetMock;

	beforeEach( () => {
		wikidataApiGetMock = jest.fn();
		mw.ForeignApi = jest.fn( function () {
			return {
				get: wikidataApiGetMock
			};
		} );

		apiGetMock = jest.fn();
		mw.Api = jest.fn( function () {
			return {
				get: apiGetMock,
				abort: jest.fn()
			};
		} );
	} );

	describe( 'vectorSearchClient', () => {
		it( 'fetchByTitle returns object with fetch promise and abort, resolving to results with value, description, url', async () => {
			const searchResponse = {
				search: [
					{ id: 'Q90', label: 'Paris', description: 'capital of France' }
				]
			};
			// First ForeignApi call: wbsearchentities; second: pageimages (no thumbnail for this test)
			wikidataApiGetMock
				.mockResolvedValueOnce( searchResponse )
				.mockResolvedValueOnce( { query: { pages: [] } } );
			apiGetMock.mockResolvedValue( {
				query: {
					pages: [
						{ title: 'Abstract_Wikipedia:Q90' }
					]
				}
			} );

			const client = wikidataSearch.vectorSearchClient;
			const result = client.fetchByTitle( 'Paris', 10, true );

			expect( result ).toHaveProperty( 'fetch' );
			expect( result ).toHaveProperty( 'abort' );
			expect( typeof result.abort ).toBe( 'function' );

			const payload = await result.fetch;
			expect( payload ).toHaveProperty( 'query', 'Paris' );
			expect( payload ).toHaveProperty( 'results' );
			expect( Array.isArray( payload.results ) ).toBe( true );
			expect( payload.results.length ).toBe( 1 );

			const item = payload.results[ 0 ];
			expect( item ).toHaveProperty( 'value' );
			expect( item ).toHaveProperty( 'url' );
			expect( item.value ).toContain( 'Paris' );
			expect( item.value ).toContain( 'Q90' );
			expect( item.class ).toBeUndefined();
			expect( item.supportingText ).toBeUndefined();
			expect( item.url ).toContain( '/view/' );
			expect( item.url ).toContain( 'Q90' );
		} );

		it( 'marks entities with no abstract article as missing, in colour and in text', async () => {
			wikidataApiGetMock
				.mockResolvedValueOnce( {
					search: [ { id: 'Q90', label: 'Paris', description: 'capital of France' } ]
				} )
				.mockResolvedValueOnce( { query: { pages: [] } } );
			apiGetMock.mockResolvedValue( { query: { pages: [ { title: 'Abstract_Wikipedia:Q90', missing: true } ] } } );

			const client = wikidataSearch.vectorSearchClient;
			const payload = await client.fetchByTitle( 'Paris', 10, true ).fetch;

			expect( payload.results[ 0 ].class ).toBe( 'ext-wikilambda-search-result--new' );
			// mw.msg returns a string in production, but an object in the jest mock.
			expect( String( payload.results[ 0 ].supportingText ) ).toBe( '– No article yet' );
			expect( payload.results[ 0 ].url ).toBe( '/wiki/Special:CreateAbstract/Q90' );
		} );

		it( 'includes thumbnail in result when Wikidata pageimages returns one', async () => {
			wikidataApiGetMock
				.mockResolvedValueOnce( {
					search: [ { id: 'Q90', label: 'Paris', description: 'capital of France' } ]
				} )
				.mockResolvedValueOnce( {
					query: {
						pages: [ {
							title: 'Q90',
							thumbnail: { source: 'https://upload.wikimedia.org/paris.jpg', width: 50, height: 35 }
						} ]
					}
				} );
			apiGetMock.mockResolvedValue( { query: { pages: [] } } );

			const client = wikidataSearch.vectorSearchClient;
			const payload = await client.fetchByTitle( 'Paris', 10, true ).fetch;

			expect( payload.results[ 0 ].thumbnail ).toEqual( {
				url: 'https://upload.wikimedia.org/paris.jpg',
				width: 50,
				height: 35
			} );
		} );

		it( 'sets thumbnail to undefined when no pageimage exists for an entity', async () => {
			wikidataApiGetMock
				.mockResolvedValueOnce( {
					search: [ { id: 'Q90', label: 'Paris', description: 'capital of France' } ]
				} )
				.mockResolvedValueOnce( { query: { pages: [ { title: 'Q90' } ] } } );
			apiGetMock.mockResolvedValue( { query: { pages: [] } } );

			const client = wikidataSearch.vectorSearchClient;
			const payload = await client.fetchByTitle( 'Paris', 10, true ).fetch;

			expect( payload.results[ 0 ].thumbnail ).toBeUndefined();
		} );

		it( 'loadMore returns object with fetch promise resolving to results', async () => {
			wikidataApiGetMock
				.mockResolvedValueOnce( {
					search: [ { id: 'Q42', label: 'Douglas Adams', description: 'British writer' } ]
				} )
				.mockResolvedValueOnce( { query: { pages: [] } } );
			apiGetMock.mockResolvedValue( { query: { pages: [] } } );

			const client = wikidataSearch.vectorSearchClient;
			const result = client.loadMore( 'Adams', 1, 10, true );

			const payload = await result.fetch;
			expect( payload.query ).toBe( 'Adams' );
			expect( payload.results.length ).toBe( 1 );
			expect( payload.results[ 0 ].value ).toContain( 'Douglas Adams' );
			expect( payload.results[ 0 ].value ).toContain( 'Q42' );
		} );

		it( 'returns empty results when Wikidata returns no matches', async () => {
			wikidataApiGetMock.mockResolvedValue( { search: [] } );

			const client = wikidataSearch.vectorSearchClient;
			const result = client.fetchByTitle( 'Nope', 10, true );

			const payload = await result.fetch;
			expect( payload.query ).toBe( 'Nope' );
			expect( payload.results ).toEqual( [] );
			expect( apiGetMock ).not.toHaveBeenCalled();
		} );

		it( 'omits description when showDescription=false and no abstract content exists', async () => {
			wikidataApiGetMock
				.mockResolvedValueOnce( { search: [ { id: 'Q90', label: 'Paris', description: 'capital of France' } ] } )
				.mockResolvedValueOnce( { query: { pages: [] } } );
			apiGetMock.mockResolvedValue( { query: { pages: [] } } );

			const client = wikidataSearch.vectorSearchClient;
			const result = client.fetchByTitle( 'Paris', 10, false );

			const payload = await result.fetch;
			expect( payload.results ).toHaveLength( 1 );
			expect( payload.results[ 0 ].description ).toBeUndefined();
		} );

		it( 'omits description when Wikidata description is empty but keeps existing abstracts unmarked', async () => {
			wikidataApiGetMock
				.mockResolvedValueOnce( { search: [ { id: 'Q90', label: 'Paris', description: '' } ] } )
				.mockResolvedValueOnce( { query: { pages: [] } } );
			apiGetMock.mockResolvedValue( {
				query: {
					pages: [
						{ title: 'Abstract_Wikipedia:Q90' }
					]
				}
			} );

			const client = wikidataSearch.vectorSearchClient;
			const result = client.fetchByTitle( 'Paris', 10, true );

			const payload = await result.fetch;
			expect( payload.results ).toHaveLength( 1 );
			expect( payload.results[ 0 ].description ).toBeUndefined();
			expect( payload.results[ 0 ].class ).toBeUndefined();
			expect( payload.results[ 0 ].supportingText ).toBeUndefined();
		} );

		it( 'handles existence-check response without query/pages (treats as no abstract content)', async () => {
			wikidataApiGetMock
				.mockResolvedValueOnce( { search: [ { id: 'Q90', label: 'Paris', description: 'capital of France' } ] } )
				.mockResolvedValueOnce( { query: { pages: [] } } );
			apiGetMock.mockResolvedValue( {} );

			const client = wikidataSearch.vectorSearchClient;
			const result = client.fetchByTitle( 'Paris', 10, true );

			const payload = await result.fetch;
			expect( payload.results ).toHaveLength( 1 );
			expect( payload.results[ 0 ].url ).toBe( '/wiki/Special:CreateAbstract/Q90' );
		} );

		it( 'ignores page objects without a title when checking for existing abstracts', async () => {
			wikidataApiGetMock
				.mockResolvedValueOnce( { search: [ { id: 'Q90', label: 'Paris', description: 'capital of France' } ] } )
				.mockResolvedValueOnce( { query: { pages: [] } } );
			apiGetMock.mockResolvedValue( { query: { pages: [ {} ] } } );

			const client = wikidataSearch.vectorSearchClient;
			const result = client.fetchByTitle( 'Paris', 10, true );

			const payload = await result.fetch;
			expect( payload.results ).toHaveLength( 1 );
			expect( payload.results[ 0 ].url ).toBe( '/wiki/Special:CreateAbstract/Q90' );
		} );

		it( 'builds titles without namespace when abstract namespace config is empty', async () => {
			const originalGetImpl = mw.config.get.getMockImplementation();
			mw.config.get.mockImplementation( ( key ) => (
				key === 'wgWikiLambdaAbstractPrimaryNamespace' ? '' : originalGetImpl( key )
			) );

			wikidataApiGetMock
				.mockResolvedValueOnce( { search: [ { id: 'Q90', label: 'Paris', description: 'capital of France' } ] } )
				.mockResolvedValueOnce( { query: { pages: [] } } );
			apiGetMock.mockResolvedValue( { query: { pages: [ { title: 'Q90' } ] } } );

			const client = wikidataSearch.vectorSearchClient;
			const result = client.fetchByTitle( 'Paris', 10, true );

			const payload = await result.fetch;
			expect( apiGetMock ).toHaveBeenCalled();
			expect( apiGetMock.mock.calls[ 0 ][ 0 ].titles ).toBe( 'Q90' );
			expect( payload.results[ 0 ].url ).toBe( '/view/en/Q90' );

			mw.config.get.mockImplementation( originalGetImpl );
		} );
	} );
} );
