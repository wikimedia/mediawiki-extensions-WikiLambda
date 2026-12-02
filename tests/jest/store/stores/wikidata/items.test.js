/*!
 * WikiLambda unit test suite for the Wikidata items Pinia store module
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

'use strict';

const { createPinia, setActivePinia } = require( 'pinia' );
const Constants = require( '../../../../../resources/ext.wikilambda.app/Constants.js' );
const useMainStore = require( '../../../../../resources/ext.wikilambda.app/store/index.js' );
const LabelData = require( '../../../../../resources/ext.wikilambda.app/store/classes/LabelData.js' );

const itemId = 'Q223044';
const itemData = {
	title: 'Q223044',
	labels: {
		en: { language: 'en', value: 'turtle' },
		ar: { language: 'ar', value: 'سلحفاة' }
	}
};

describe( 'Wikidata Items Pinia store', () => {
	let store;

	beforeEach( () => {
		setActivePinia( createPinia() );
		store = useMainStore();
		store.items = {};
		store.itemPromises = new Map();
	} );

	describe( 'Getters', () => {
		describe( 'getItemLabelData', () => {
			it( 'returns undefined when item ID is undefined', () => {
				const expected = undefined;
				expect( store.getItemLabelData( undefined ) ).toEqual( expected );
			} );

			it( 'returns item ID as label when item data is not available', () => {
				const expected = new LabelData( itemId, itemId, null );
				expect( store.getItemLabelData( itemId ) ).toEqual( expected );
			} );

			it( 'returns item ID as label when Wikidata has no such item', () => {
				store.items[ itemId ] = null;
				const expected = new LabelData( itemId, itemId, null );
				expect( store.getItemLabelData( itemId ) ).toEqual( expected );
			} );

			it( 'returns item label data when item data is available', () => {
				store.items[ itemId ] = itemData;
				const expected = new LabelData( itemId, 'turtle', null, 'en' );
				expect( store.getItemLabelData( itemId ) ).toEqual( expected );
			} );

			it( 'returns item label data in the requested language when available', () => {
				store.items[ itemId ] = itemData;
				const expected = new LabelData( itemId, 'سلحفاة', null, 'ar' );
				expect( store.getItemLabelData( itemId, 'ar' ) ).toEqual( expected );
			} );

			it( 'falls back to another available language when the requested one is missing', () => {
				store.items[ itemId ] = itemData;
				const expected = new LabelData( itemId, 'turtle', null, 'en' );
				expect( store.getItemLabelData( itemId, 'fr' ) ).toEqual( expected );
			} );
		} );

		describe( 'getItemData', () => {
			it( 'returns undefined if item is not available', () => {
				expect( store.getItemData( itemId ) ).toEqual( undefined );
			} );

			it( 'returns item data if available', () => {
				store.items[ itemId ] = itemData;
				expect( store.getItemData( itemId ) ).toEqual( itemData );
			} );
		} );

		describe( 'getItemDataAsync', () => {
			it( 'returns resolved promise if item is cached', async () => {
				store.items[ itemId ] = itemData;
				const result = await store.getItemDataAsync( itemId );
				expect( result ).toEqual( itemData );
			} );

			it( 'returns in-flight promise if item is being fetched', async () => {
				let resolveFn;
				const promise = new Promise( ( resolve ) => {
					resolveFn = resolve;
				} );
				store.items[ itemId ] = promise;
				const resultPromise = store.getItemDataAsync( itemId );
				// Should be the same promise
				expect( resultPromise ).toBe( promise );
				// Resolve and check
				resolveFn( itemData );
				await expect( resultPromise ).resolves.toEqual( itemData );
			} );

			it( 'returns rejected promise if item is not present', async () => {
				await expect( store.getItemDataAsync( 'Q_NOT_PRESENT' ) ).rejects.toThrow( 'Item Q_NOT_PRESENT not found' );
			} );

			it( 'returns rejected promise if Wikidata has no such item', async () => {
				store.items[ itemId ] = null;
				await expect( store.getItemDataAsync( itemId ) ).rejects.toThrow( `Item ${ itemId } does not exist` );
			} );
		} );

		describe( 'getItemUrl', () => {
			it( 'returns undefined if id is not provided', () => {
				expect( store.getItemUrl( undefined ) ).toBeUndefined();
				expect( store.getItemUrl( '' ) ).toBeUndefined();
			} );
			it( 'returns undefined with non-valid item Id', () => {
				expect( store.getItemUrl( 'bad' ) ).toBeUndefined();
			} );
			it( 'returns wikidata item URL with valid item Id', () => {
				expect( store.getItemUrl( 'Q123' ) ).toContain( Constants.WIKIDATA_BASE_URL );
				expect( store.getItemUrl( 'Q123' ) ).toContain( 'Q123' );
			} );
		} );
	} );

	describe( 'Actions', () => {
		describe( 'setItemData', () => {
			it( 'unwraps and stores only title and labels if data is an object', () => {
				const data = { ...itemData, extra: 'should not be stored' };
				store.setItemData( { id: itemId, data } );
				expect( store.items[ itemId ] ).toEqual( itemData );
			} );
		} );

		describe( 'fetchItemLabelInLanguage', () => {
			it( 'does nothing when id is missing', async () => {
				mw.ForeignApi = jest.fn();
				await store.fetchItemLabelInLanguage( { id: undefined, langCode: 'fr' } );
				expect( mw.ForeignApi ).not.toHaveBeenCalled();
			} );

			it( 'does nothing when langCode is missing', async () => {
				mw.ForeignApi = jest.fn();
				await store.fetchItemLabelInLanguage( { id: itemId, langCode: undefined } );
				expect( mw.ForeignApi ).not.toHaveBeenCalled();
			} );

			it( 'does nothing when Wikidata has no such item', async () => {
				store.items[ itemId ] = null;
				mw.ForeignApi = jest.fn();
				await store.fetchItemLabelInLanguage( { id: itemId, langCode: 'fr' } );
				expect( mw.ForeignApi ).not.toHaveBeenCalled();
				expect( store.items[ itemId ] ).toBeNull();
			} );

			it( 'does not fetch when the item already has the requested language cached', async () => {
				store.items[ itemId ] = itemData; // already has en and ar
				mw.ForeignApi = jest.fn();

				await store.fetchItemLabelInLanguage( { id: itemId, langCode: 'ar' } );

				expect( mw.ForeignApi ).not.toHaveBeenCalled();
				expect( store.items[ itemId ] ).toEqual( itemData );
			} );

			it( 'fetches and merges the label into the cached item, preserving other languages', async () => {
				store.items[ itemId ] = { title: itemId, labels: { en: itemData.labels.en }, descriptions: {} };
				const getMock = jest.fn().mockResolvedValue( {
					entities: {
						[ itemId ]: { labels: { fr: { language: 'fr', value: 'tortue' } } }
					}
				} );
				mw.ForeignApi = jest.fn( function () {
					return { get: getMock };
				} );

				await store.fetchItemLabelInLanguage( { id: itemId, langCode: 'fr' } );

				expect( getMock ).toHaveBeenCalledWith(
					{
						action: 'wbgetentities',
						format: 'json',
						formatversion: '2',
						languages: 'fr',
						languagefallback: true,
						ids: itemId,
						props: 'labels'
					},
					{ signal: undefined }
				);
				expect( store.items[ itemId ] ).toEqual( {
					title: itemId,
					labels: {
						en: itemData.labels.en,
						fr: { language: 'fr', value: 'tortue' }
					},
					descriptions: {}
				} );
			} );

			it( 'creates a new cache entry when the item was never cached before', async () => {
				const getMock = jest.fn().mockResolvedValue( {
					entities: {
						[ itemId ]: { labels: { fr: { language: 'fr', value: 'tortue' } } }
					}
				} );
				mw.ForeignApi = jest.fn( function () {
					return { get: getMock };
				} );

				await store.fetchItemLabelInLanguage( { id: itemId, langCode: 'fr' } );

				expect( store.items[ itemId ] ).toEqual( {
					title: itemId,
					labels: { fr: { language: 'fr', value: 'tortue' } },
					descriptions: {}
				} );
			} );

			it( 'leaves the cache untouched when the response has no label for the requested language', async () => {
				store.items[ itemId ] = itemData;
				const getMock = jest.fn().mockResolvedValue( { entities: { [ itemId ]: { labels: {} } } } );
				mw.ForeignApi = jest.fn( function () {
					return { get: getMock };
				} );

				await store.fetchItemLabelInLanguage( { id: itemId, langCode: 'fr' } );

				expect( store.items[ itemId ] ).toEqual( itemData );
			} );

			it( 'leaves the cache untouched and does not throw when the fetch fails', async () => {
				store.items[ itemId ] = itemData;
				const getMock = jest.fn().mockRejectedValue( new Error( 'network error' ) );
				mw.ForeignApi = jest.fn( function () {
					return { get: getMock };
				} );

				await expect(
					store.fetchItemLabelInLanguage( { id: itemId, langCode: 'fr' } )
				).resolves.toBeUndefined();
				expect( store.items[ itemId ] ).toEqual( itemData );
			} );
		} );

		describe( 'fetchItems', () => {
			// NOTE: the time window (T429766) collects the Ids of the calls which
			// arrive close together into one request, and
			// `storeUtils.doDeduplicatedBatchFetch` keeps the Ids which are cached
			// or already being fetched out of it. The request itself, which splits
			// the Ids into batches, is fully tested in entities.js
			beforeEach( () => {
				store.items = {};
				store.itemPromises = new Map();
				store.scheduledItems = [];
				store.scheduledItemsPromise = null;
				jest.useFakeTimers();
				Object.defineProperty( store, 'getUserLangCode', { value: 'en' } );
				store.fetchWikidataEntitiesBatched = jest.fn().mockResolvedValue( {} );
			} );

			afterEach( () => {
				jest.useRealTimers();
			} );

			it( 'opens a window and schedules the ids on the first call', () => {
				const promise = store.fetchItems( { ids: [ 'Q111111' ] } );

				expect( store.scheduledItems ).toEqual( [ 'Q111111' ] );
				expect( store.scheduledItemsPromise ).toBeInstanceOf( Promise );
				expect( promise ).toBeInstanceOf( Promise );
			} );

			it( 'subsequent calls within the time window add to scheduledItems', () => {
				store.fetchItems( { ids: [ 'Q111111' ] } );
				store.fetchItems( { ids: [ 'Q222222' ] } );
				store.fetchItems( { ids: [ 'Q111111', 'Q333333' ] } );

				expect( store.scheduledItems ).toEqual( [ 'Q111111', 'Q222222', 'Q333333' ] );
			} );

			it( 'deduplicates ids across concurrent calls', () => {
				store.fetchItems( { ids: [ 'Q111111', 'Q222222' ] } );
				store.fetchItems( { ids: [ 'Q222222', 'Q333333' ] } );

				expect( store.scheduledItems ).toEqual( [ 'Q111111', 'Q222222', 'Q333333' ] );
			} );

			it( 'does not schedule an id which is already cached', () => {
				store.items = { Q111111: itemData };

				store.fetchItems( { ids: [ 'Q111111', 'Q222222' ] } );

				expect( store.scheduledItems ).toEqual( [ 'Q222222' ] );
			} );

			it( 'calls fetchWikidataEntitiesBatched with collected qids', () => {
				store.fetchItems( { ids: [ 'Q111111' ] } );
				store.fetchItems( { ids: [ 'Q222222' ] } );

				jest.runAllTimers();

				expect( store.fetchWikidataEntitiesBatched ).toHaveBeenCalledWith( {
					ids: [ 'Q111111', 'Q222222' ]
				} );
			} );

			it( 'caches the items which the request returned', async () => {
				store.fetchWikidataEntitiesBatched = jest.fn().mockResolvedValue( {
					Q111111: { ...itemData, extra: 'should not be stored' }
				} );

				const promise = store.fetchItems( { ids: [ 'Q111111' ] } );
				jest.runAllTimers();
				await promise;

				expect( store.items.Q111111 ).toEqual( itemData );
				expect( store.itemPromises.size ).toBe( 0 );
			} );

			it( 'does not cache an id which the request left out, and asks again', async () => {
				const promise = store.fetchItems( { ids: [ 'Q111111' ] } );
				jest.runAllTimers();
				await promise;

				expect( store.items.Q111111 ).toBeUndefined();
				expect( store.itemPromises.size ).toBe( 0 );

				const retry = store.fetchItems( { ids: [ 'Q111111' ] } );
				jest.runAllTimers();
				await retry;

				expect( store.fetchWikidataEntitiesBatched ).toHaveBeenCalledTimes( 2 );
			} );

			it( 'caches null for an id which Wikidata does not have, and does not ask again', async () => {
				store.fetchWikidataEntitiesBatched = jest.fn().mockResolvedValue( { Q111111: null } );

				const promise = store.fetchItems( { ids: [ 'Q111111' ] } );
				jest.runAllTimers();
				await promise;

				expect( store.items.Q111111 ).toBeNull();

				const retry = store.fetchItems( { ids: [ 'Q111111' ] } );
				jest.runAllTimers();
				await retry;

				expect( store.fetchWikidataEntitiesBatched ).toHaveBeenCalledTimes( 1 );
			} );

			it( 'resolves the promise after the time window', async () => {
				const promise = store.fetchItems( { ids: [ 'Q111111' ] } );

				jest.runAllTimers();
				await promise;

				expect( store.fetchWikidataEntitiesBatched ).toHaveBeenCalledTimes( 1 );
			} );

			it( 'resets scheduledItems and scheduledItemsPromise after the time window', async () => {
				const promise = store.fetchItems( { ids: [ 'Q111111' ] } );

				jest.runAllTimers();
				await promise;

				expect( store.scheduledItems ).toEqual( [] );
				expect( store.scheduledItemsPromise ).toBeNull();
			} );

			it( 'allows a new window to start after the previous one resolves', async () => {
				const promise1 = store.fetchItems( { ids: [ 'Q111111' ] } );
				jest.runAllTimers();
				await promise1;

				const promise2 = store.fetchItems( { ids: [ 'Q222222' ] } );
				jest.runAllTimers();
				await promise2;

				expect( store.fetchWikidataEntitiesBatched ).toHaveBeenCalledTimes( 2 );
			} );
		} );
	} );
} );
