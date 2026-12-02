'use strict';

const apiUtils = require( '../../../resources/ext.wikilambda.app/utils/apiUtils.js' );
const ApiError = require( '../../../resources/ext.wikilambda.app/store/classes/ApiError.js' );

describe( 'apiUtils', () => {
	let foreignApiGetMock;
	let apiGetMock;
	let apiPostMock;
	let apiPostWithEditTokenMock;
	let apiGetTokenMock;

	beforeEach( () => {
		foreignApiGetMock = jest.fn();
		mw.ForeignApi = jest.fn( function () {
			return {
				get: foreignApiGetMock
			};
		} );

		apiGetMock = jest.fn();
		apiPostMock = jest.fn();
		apiPostWithEditTokenMock = jest.fn();
		apiGetTokenMock = jest.fn();
		mw.Api = jest.fn( function () {
			return {
				get: apiGetMock,
				post: apiPostMock,
				postWithEditToken: apiPostWithEditTokenMock,
				getToken: apiGetTokenMock
			};
		} );
	} );

	describe( 'searchWikidataEntities', () => {
		it( 'returns a native Promise with transformed response', async () => {
			foreignApiGetMock.mockResolvedValue( {
				search: [ { id: 'Q42' } ],
				'search-continue': '5'
			} );

			const resultPromise = apiUtils.searchWikidataEntities( {
				language: 'en',
				type: 'item',
				search: 'Douglas Adams',
				searchContinue: 5
			} );

			expect( typeof resultPromise.finally ).toBe( 'function' );
			await expect( resultPromise ).resolves.toEqual( {
				search: [ { id: 'Q42' } ],
				searchContinue: 5
			} );

			expect( foreignApiGetMock ).toHaveBeenCalledWith( {
				action: 'wbsearchentities',
				format: 'json',
				formatversion: '2',
				language: 'en',
				uselang: 'en',
				search: 'Douglas Adams',
				type: 'item',
				limit: '10',
				props: 'url',
				continue: 5
			}, { signal: undefined } );
		} );

		it( 'maps rejection to ApiError', async () => {
			foreignApiGetMock.mockRejectedValue( 'internal_api_error_WLWhatever' );

			await expect( apiUtils.searchWikidataEntities( {
				language: 'en',
				type: 'item',
				search: 'Douglas Adams'
			} ) ).rejects.toBeInstanceOf( ApiError );
		} );
	} );

	describe( 'fetchWikidataEntities', () => {
		it( 'returns a native Promise with finally', async () => {
			foreignApiGetMock.mockResolvedValue( {
				entities: {
					Q42: { id: 'Q42' }
				}
			} );

			const resultPromise = apiUtils.fetchWikidataEntities( {
				language: 'en',
				ids: 'Q42'
			} );

			expect( typeof resultPromise.finally ).toBe( 'function' );
			await expect( resultPromise ).resolves.toEqual( {
				entities: {
					Q42: { id: 'Q42' }
				}
			} );
		} );

		it( 'omits props when none is given', async () => {
			foreignApiGetMock.mockResolvedValue( { entities: {} } );

			await apiUtils.fetchWikidataEntities( { language: 'en', ids: 'Q42' } );

			expect( foreignApiGetMock ).toHaveBeenCalledWith( {
				action: 'wbgetentities',
				format: 'json',
				formatversion: '2',
				languages: 'en',
				languagefallback: true,
				ids: 'Q42',
				props: undefined
			}, { signal: undefined } );
		} );

		it( 'restricts the response to given props when provided', async () => {
			foreignApiGetMock.mockResolvedValue( { entities: {} } );

			await apiUtils.fetchWikidataEntities( { language: 'en', ids: 'Q42', props: 'labels' } );

			expect( foreignApiGetMock ).toHaveBeenCalledWith( {
				action: 'wbgetentities',
				format: 'json',
				formatversion: '2',
				languages: 'en',
				languagefallback: true,
				ids: 'Q42',
				props: 'labels'
			}, { signal: undefined } );
		} );
	} );

	describe( 'searchCommonsMedia', () => {
		it( 'returns sorted pages and pagination offset', async () => {
			foreignApiGetMock.mockResolvedValue( {
				query: {
					pages: {
						3: { pageid: 3, title: 'File:Cat.jpg', index: 2 },
						1: { pageid: 1, title: 'File:Apple.jpg', index: 1 }
					}
				},
				continue: { gsroffset: 10 }
			} );

			const result = await apiUtils.searchCommonsMedia( { search: 'cat' } );
			expect( result.pages[ 0 ].title ).toBe( 'File:Apple.jpg' );
			expect( result.pages[ 1 ].title ).toBe( 'File:Cat.jpg' );
			expect( result.searchContinue ).toBe( 10 );
		} );

		it( 'returns all file types without filtering', async () => {
			foreignApiGetMock.mockResolvedValue( {
				query: {
					pages: {
						1: { pageid: 1, title: 'File:Cat.jpg', index: 1, imageinfo: [ { mime: 'image/jpeg' } ] },
						2: { pageid: 2, title: 'File:Video.ogv', index: 2, imageinfo: [ { mime: 'video/ogg' } ] }
					}
				}
			} );

			const result = await apiUtils.searchCommonsMedia( { search: 'cat' } );
			expect( result.pages ).toHaveLength( 2 );
		} );

		it( 'passes gsroffset when searchContinue is provided', async () => {
			foreignApiGetMock.mockResolvedValue( { query: { pages: [] } } );

			await apiUtils.searchCommonsMedia( { search: 'cat', searchContinue: 20 } );

			expect( foreignApiGetMock ).toHaveBeenCalledWith(
				expect.objectContaining( { gsroffset: 20 } ),
				expect.anything()
			);
		} );

		it( 'maps rejection to ApiError', async () => {
			foreignApiGetMock.mockRejectedValue( 'internal_api_error' );

			await expect( apiUtils.searchCommonsMedia( { search: 'cat' } ) )
				.rejects.toBeInstanceOf( ApiError );
		} );
	} );

	describe( 'fetchCommonsMediaByIds', () => {
		it( 'passes pageids and resolves data', async () => {
			foreignApiGetMock.mockResolvedValue( {
				query: { pages: { 123: { pageid: 123, title: 'File:Cat.jpg' } } }
			} );

			const result = await apiUtils.fetchCommonsMediaByIds( { ids: '123' } );
			expect( result.query.pages[ 123 ].title ).toBe( 'File:Cat.jpg' );
			expect( foreignApiGetMock ).toHaveBeenCalledWith(
				expect.objectContaining( { action: 'query', pageids: '123' } ),
				expect.anything()
			);
		} );

		it( 'maps rejection to ApiError', async () => {
			foreignApiGetMock.mockRejectedValue( 'internal_api_error' );

			await expect( apiUtils.fetchCommonsMediaByIds( { ids: '123' } ) )
				.rejects.toBeInstanceOf( ApiError );
		} );
	} );

	describe( 'fetchZObjects', () => {
		it( 'passes dependencies flag and resolves payload', async () => {
			apiGetMock.mockResolvedValue( {
				query: {
					wikilambdaload_zobjects: { Z1: { success: true } }
				}
			} );

			await expect( apiUtils.fetchZObjects( {
				zids: 'Z1|Z2',
				revisions: '12|13',
				language: 'en',
				dependencies: true
			} ) ).resolves.toEqual( { Z1: { success: true } } );

			expect( apiGetMock ).toHaveBeenCalledWith( expect.objectContaining( {
				wikilambdaload_get_dependencies: true
			} ), { signal: undefined } );
		} );
	} );

	describe( 'searchLabels', () => {
		it( 'maps query data and continuation token', async () => {
			apiGetMock.mockResolvedValue( {
				query: { wikilambdasearch_labels: [ { zid: 'Z1' } ] },
				continue: { wikilambdasearch_continue: '20' }
			} );

			await expect( apiUtils.searchLabels( {
				input: 'foo',
				types: [ 'Z8', 'Z4' ],
				returnTypes: [ 'Z6' ],
				language: 'en',
				limit: 5,
				exact: true,
				searchContinue: 10
			} ) ).resolves.toEqual( {
				labels: [ { zid: 'Z1' } ],
				searchContinue: 20
			} );
		} );
	} );

	describe( 'performFunctionCall', () => {
		it( 'converts response and returns result/metadata', async () => {
			apiPostMock.mockResolvedValue( {
				wikilambda_function_call: {
					data: JSON.stringify( {
						Z1K1: 'Z22',
						Z22K1: 'Hello',
						Z22K2: { quality: 'ok' }
					} )
				}
			} );

			await expect( apiUtils.performFunctionCall( {
				functionCall: {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' }
				},
				language: 'en'
			} ) ).resolves.toEqual( {
				response: {
					Z1K1: 'Z22',
					Z22K1: 'Hello',
					Z22K2: { quality: 'ok' }
				},
				result: 'Hello',
				metadata: { quality: 'ok' }
			} );

			expect( apiPostMock ).toHaveBeenCalledWith(
				expect.objectContaining( {
					action: 'wikilambda_function_call',
					uselang: 'en'
				} ),
				{ signal: undefined }
			);
		} );
	} );

	describe( 'saveZObject', () => {
		it( 'uses local mw.Api and resolves edit response', async () => {
			apiPostWithEditTokenMock.mockResolvedValue( {
				wikilambda_edit: { zid: 'Z100', status: 'ok' }
			} );

			await expect( apiUtils.saveZObject( {
				zid: 'Z100',
				zobject: { Z1K1: 'Z2' },
				summary: 'Saving',
				language: 'en'
			} ) ).resolves.toEqual( { zid: 'Z100', status: 'ok' } );

			expect( apiPostWithEditTokenMock ).toHaveBeenCalledWith(
				expect.objectContaining( {
					action: 'wikilambda_edit',
					uselang: 'en',
					zobject: JSON.stringify( { Z1K1: 'Z2' } )
				} ),
				{ signal: undefined }
			);
		} );

		it( 'sends the base revision id when given', async () => {
			apiPostWithEditTokenMock.mockResolvedValue( {
				wikilambda_edit: { page: 'Z100', revisionId: 101 }
			} );

			await apiUtils.saveZObject( {
				zid: 'Z100',
				zobject: { Z1K1: 'Z2' },
				summary: 'Saving',
				language: 'en',
				baseRevisionId: 100
			} );

			expect( apiPostWithEditTokenMock ).toHaveBeenCalledWith(
				expect.objectContaining( {
					action: 'wikilambda_edit',
					zid: 'Z100',
					baserevid: 100
				} ),
				{ signal: undefined }
			);
		} );

		it( 'sends the undo revisions when given', async () => {
			apiPostWithEditTokenMock.mockResolvedValue( {
				wikilambda_edit: { page: 'Z100', revisionId: 102 }
			} );

			await apiUtils.saveZObject( {
				zid: 'Z100',
				zobject: { Z1K1: 'Z2' },
				summary: 'Saving',
				language: 'en',
				undo: 101,
				undoAfter: 100
			} );

			expect( apiPostWithEditTokenMock ).toHaveBeenCalledWith(
				expect.objectContaining( {
					action: 'wikilambda_edit',
					undo: 101,
					undoafter: 100
				} ),
				{ signal: undefined }
			);
		} );
	} );

	describe( 'sanitiseHtmlFragment', () => {
		it( 'returns sanitised html value', async () => {
			apiPostWithEditTokenMock.mockResolvedValue( {
				wikifunctions_html_sanitiser: { value: '<p>safe</p>' }
			} );

			await expect( apiUtils.sanitiseHtmlFragment( {
				html: '<script>bad()</script>'
			} ) ).resolves.toEqual( { html: '<p>safe</p>' } );
		} );

		it( 'returns empty html when value is absent', async () => {
			apiPostWithEditTokenMock.mockResolvedValue( {} );
			await expect( apiUtils.sanitiseHtmlFragment( { html: 'x' } ) ).resolves.toEqual( { html: '' } );
		} );
	} );

	describe( 'performTests', () => {
		it( 'rejects with ApiError when successful response has no result payload', async () => {
			apiGetMock.mockResolvedValue( { query: {}, warnings: { result: { '*': 'truncated' } } } );
			await expect( apiUtils.performTests( {
				functionZid: 'Z8',
				implementations: [ 'Z14' ],
				testers: [ 'Z20' ],
				language: 'en'
			} ) ).rejects.toBeInstanceOf( ApiError );
		} );

		it( 'runs tests with a GET', async () => {
			apiGetMock.mockResolvedValue( { query: { wikilambda_perform_test: [ { zTesterId: 'Z20' } ] } } );

			await expect( apiUtils.performTests( {
				functionZid: 'Z8',
				implementations: [ 'Z14' ],
				testers: [ 'Z20' ],
				language: 'en'
			} ) ).resolves.toEqual( [ { zTesterId: 'Z20' } ] );

			expect( apiGetMock ).toHaveBeenCalledWith( expect.not.objectContaining( {
				wikilambda_perform_test_fresh: expect.anything()
			} ), { signal: undefined } );
			expect( apiPostMock ).not.toHaveBeenCalled();
		} );

		it( 'asks for a fresh test result with a POST and a prefixed CSRF token (T445800)', async () => {
			apiGetTokenMock.mockResolvedValue( 'csrf-token+\\' );
			apiPostMock.mockResolvedValue( { query: { wikilambda_perform_test: [ { zTesterId: 'Z20' } ] } } );

			await expect( apiUtils.performTests( {
				functionZid: 'Z8',
				implementations: [ 'Z14' ],
				testers: [ 'Z20' ],
				language: 'en',
				fresh: true
			} ) ).resolves.toEqual( [ { zTesterId: 'Z20' } ] );

			expect( apiGetTokenMock ).toHaveBeenCalledWith( 'csrf' );
			expect( apiPostMock ).toHaveBeenCalledWith( expect.objectContaining( {
				action: 'wikilambda_perform_test',
				wikilambda_perform_test_zfunction: 'Z8',
				wikilambda_perform_test_zimplementations: 'Z14',
				wikilambda_perform_test_ztesters: 'Z20',
				wikilambda_perform_test_fresh: true,
				wikilambda_perform_test_token: 'csrf-token+\\'
			} ), { signal: undefined } );
			expect( apiGetMock ).not.toHaveBeenCalled();
		} );
	} );

	describe( 'fetchFunctionUsage', () => {
		it( 'returns the counts for the requested function', async () => {
			apiGetMock.mockResolvedValue( {
				query: { pages: [ { wikilambdafn_usage: { pages: 1000, wikis: 87, pagesLimited: true } } ] }
			} );

			await expect( apiUtils.fetchFunctionUsage( { zid: 'Z801' } ) ).resolves.toEqual( {
				pages: 1000,
				wikis: 87,
				pagesLimited: true
			} );

			expect( apiGetMock ).toHaveBeenCalledWith( {
				action: 'query',
				prop: 'wikilambdafn_usage',
				titles: 'Z801',
				format: 'json',
				formatversion: '2',
				maxage: 300,
				smaxage: 300
			}, { signal: undefined } );
		} );

		it( 'returns zeroes when the function has no recorded usage', async () => {
			apiGetMock.mockResolvedValue( { query: { pages: [ { title: 'Z801' } ] } } );

			await expect( apiUtils.fetchFunctionUsage( { zid: 'Z801' } ) ).resolves.toEqual( {
				pages: 0,
				wikis: 0,
				pagesLimited: false
			} );
		} );

		it( 'returns zeroes when the query matched no page', async () => {
			apiGetMock.mockResolvedValue( { query: { pages: [] } } );

			await expect( apiUtils.fetchFunctionUsage( { zid: 'Z801' } ) ).resolves.toEqual( {
				pages: 0,
				wikis: 0,
				pagesLimited: false
			} );
		} );

		it( 'rejects with ApiError when the request fails', async () => {
			apiGetMock.mockRejectedValue( 'internal_api_error' );

			await expect( apiUtils.fetchFunctionUsage( { zid: 'Z801' } ) )
				.rejects.toBeInstanceOf( ApiError );
		} );
	} );

	describe( 'runAbstractWikiFragment', () => {
		const payload = {
			qid: 'Q42',
			language: 'Z1002',
			fragment: { Z1K1: 'Z7', Z7K1: 'Z444' }
		};

		it( 'renders a fragment with a GET', async () => {
			apiGetMock.mockResolvedValue( { abstractwiki_run_fragment: { success: true, value: '<b>x</b>' } } );

			await expect( apiUtils.runAbstractWikiFragment( payload ) )
				.resolves.toEqual( { success: true, value: '<b>x</b>' } );

			expect( apiGetMock ).toHaveBeenCalledWith( {
				action: 'abstractwiki_run_fragment',
				format: 'json',
				formatversion: '2',
				abstractwiki_run_fragment_qid: 'Q42',
				abstractwiki_run_fragment_language: 'Z1002',
				abstractwiki_run_fragment_fragment: JSON.stringify( { Z1K1: 'Z7', Z7K1: 'Z444' } )
			}, { signal: undefined } );
			expect( apiPostMock ).not.toHaveBeenCalled();
		} );

		it( 'asks for a fresh render with a POST and a prefixed CSRF token (T441584)', async () => {
			apiGetTokenMock.mockResolvedValue( 'csrf-token+\\' );
			apiPostMock.mockResolvedValue( { abstractwiki_run_fragment: { success: true, value: '<b>new</b>' } } );

			await expect( apiUtils.runAbstractWikiFragment( Object.assign( { fresh: true }, payload ) ) )
				.resolves.toEqual( { success: true, value: '<b>new</b>' } );

			expect( apiGetTokenMock ).toHaveBeenCalledWith( 'csrf' );
			expect( apiPostMock ).toHaveBeenCalledWith( expect.objectContaining( {
				action: 'abstractwiki_run_fragment',
				abstractwiki_run_fragment_qid: 'Q42',
				abstractwiki_run_fragment_fresh: true,
				abstractwiki_run_fragment_token: 'csrf-token+\\'
			} ), { signal: undefined } );
			expect( apiGetMock ).not.toHaveBeenCalled();
		} );

		it( 'rejects with ApiError when a fresh render request fails', async () => {
			apiGetTokenMock.mockResolvedValue( 'csrf-token+\\' );
			apiPostMock.mockRejectedValue( 'ratelimited' );

			await expect( apiUtils.runAbstractWikiFragment( Object.assign( { fresh: true }, payload ) ) )
				.rejects.toBeInstanceOf( ApiError );
		} );
	} );
} );
