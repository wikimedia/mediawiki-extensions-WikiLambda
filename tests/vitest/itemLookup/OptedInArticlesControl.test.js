/*!
 * WikiLambda unit tests for the CommunityConfiguration opted-in articles control.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { mount, flushPromises } from '@vue/test-utils';
import { CdxButton, CdxChipInput, CdxLookup } from '@wikimedia/codex';

import OptedInArticlesControl from '../../../resources/ext.wikilambda.itemLookup/OptedInArticlesControl.vue';
import OptedInArticlesControlReasonPopover from '../../../resources/ext.wikilambda.itemLookup/OptedInArticlesControlReasonPopover.vue';
import OptedInArticlesControlRow from '../../../resources/ext.wikilambda.itemLookup/OptedInArticlesControlRow.vue';
import itemLookupApi from '../../../resources/ext.wikilambda.itemLookup/itemLookupApi.js';
import { mockArticleTitles } from '../helpers/articleTitleHelpers.js';

const SCHEMA = {
	type: 'array',
	items: {
		type: 'object',
		properties: {
			title: { type: 'array', items: { type: 'string' }, minItems: 1 },
			qid: { type: 'string', pattern: '^Q[1-9]\\d*$' }
		},
		required: [ 'title', 'qid' ],
		additionalProperties: false
	}
};

function mountControl( { data = { OptedInArticles: [] } } = {} ) {
	const jsonform = { data, errors: {} };
	const wrapper = mount( OptedInArticlesControl, {
		props: {
			schema: SCHEMA,
			uischema: {
				name: 'OptedInArticles',
				scope: '#/properties/OptedInArticles',
				type: 'Control'
			}
		},
		global: { provide: { jsonform } }
	} );
	return { wrapper, jsonform };
}

const rows = ( wrapper ) => wrapper.findAllComponents( OptedInArticlesControlRow );
const REMOVE_BUTTON = '.ext-wikilambda-opted-in-articles-control-row__remove';

// The listeners for the save of the form, so that a test can save it.
let saveListeners;

function saveForm() {
	saveListeners.forEach( ( listener ) => listener( 'AbstractWikiOptedInArticles' ) );
}

describe( 'OptedInArticlesControl', () => {
	beforeEach( () => {
		mw.config.get = vi.fn( ( key ) => {
			switch ( key ) {
				case 'wgUserLanguage':
					return 'en';
				case 'wgWikiLambdaClientModeOffline':
					return false;
				default:
					return null;
			}
		} );
		mockArticleTitles();
		vi.spyOn( itemLookupApi, 'fetchItemLabels' ).mockResolvedValue( { Q42: 'Douglas Adams' } );
		saveListeners = [];
		mw.hook = vi.fn( () => ( {
			add: ( listener ) => saveListeners.push( listener ),
			remove: ( listener ) => saveListeners.splice( saveListeners.indexOf( listener ), 1 )
		} ) );
	} );

	describe( 'the stored list', () => {
		it( 'shows one row for each article, with its titles as chips', () => {
			const { wrapper } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'Douglas Adams', 'Adams, Douglas' ], qid: 'Q42' },
				{ title: [ 'Berlin' ], qid: 'Q64' }
			] } } );

			expect( rows( wrapper ) ).toHaveLength( 2 );
			expect( wrapper.findAllComponents( CdxChipInput )[ 0 ].props( 'inputChips' ) ).toEqual( [
				{ value: 'Douglas Adams', label: 'Douglas Adams' },
				{ value: 'Adams, Douglas', label: 'Adams, Douglas' }
			] );
		} );

		it( 'shows no row for an empty list', () => {
			const { wrapper } = mountControl();

			expect( rows( wrapper ) ).toHaveLength( 0 );
		} );

		it( 'asks Wikidata for the labels of the topics and the stored items together', async () => {
			mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: 'Q42' },
				{ title: [ 'B' ], qid: 'Q90' }
			] } } );
			await flushPromises();

			expect( itemLookupApi.fetchItemLabels ).toHaveBeenCalledTimes( 1 );
			expect( itemLookupApi.fetchItemLabels ).toHaveBeenCalledWith(
				expect.objectContaining( { ids: [ 'Q42', 'Q64', 'Q90' ], language: 'en' } )
			);
		} );

		it( 'shows the name of a stored item in place of its bare QID', async () => {
			const { wrapper } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: 'Q42' }
			] } } );
			await flushPromises();

			expect( wrapper.findComponent( CdxLookup ).props( 'inputValue' ) )
				.toBe( 'Douglas Adams (Q42)' );
		} );

		it( 'keeps the bare QID when Wikidata has no label for it', async () => {
			const { wrapper } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'B' ], qid: 'Q64' }
			] } } );
			await flushPromises();

			expect( wrapper.findComponent( CdxLookup ).props( 'inputValue' ) ).toBe( 'Q64' );
		} );

		it( 'keeps the bare QID when the label request fails', async () => {
			itemLookupApi.fetchItemLabels.mockRejectedValue( new Error( 'network' ) );
			const { wrapper } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: 'Q42' }
			] } } );
			await flushPromises();

			expect( wrapper.findComponent( CdxLookup ).props( 'inputValue' ) ).toBe( 'Q42' );
		} );
	} );

	describe( 'the buttons', () => {
		it( 'do not submit the form around the control', () => {
			const { wrapper } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: 'Q42' }
			] } } );

			// The remove button of each chip belongs to Codex.
			const types = wrapper.findAll( 'button:not( .cdx-input-chip__button )' )
				.map( ( button ) => button.attributes( 'type' ) );
			expect( types ).toEqual( [ 'button', 'button' ] );
		} );
	} );

	describe( 'writing the value', () => {
		it( 'keeps the shape of the stored value', async () => {
			const { wrapper, jsonform } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: '' }
			] } } );
			await flushPromises();

			const lookup = wrapper.findComponent( CdxLookup );
			lookup.vm.$emit( 'update:input-value', 'doug' );
			await flushPromises();
			lookup.vm.$emit( 'update:selected', 'Q42' );
			await flushPromises();

			// Nothing that reads the configuration changes, so each entry has to stay a title
			// list and a QID, and nothing else.
			expect( jsonform.data.OptedInArticles ).toEqual( [
				{ title: [ 'A' ], qid: 'Q42' }
			] );
		} );

		it( 'writes the titles of the row that changed', async () => {
			const { wrapper, jsonform } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: 'Q42' },
				{ title: [ 'B' ], qid: 'Q64' }
			] } } );
			await flushPromises();

			wrapper.findAllComponents( CdxChipInput )[ 1 ].vm.$emit( 'update:input-chips', [
				{ value: 'Berlin', label: 'Berlin' },
				{ value: 'Berlin, Germany', label: 'Berlin, Germany' }
			] );
			await flushPromises();

			expect( jsonform.data.OptedInArticles ).toEqual( [
				{ title: [ 'A' ], qid: 'Q42' },
				{ title: [ 'Berlin', 'Berlin, Germany' ], qid: 'Q64' }
			] );
		} );

		it( 'adds a row without writing it, because it is not yet valid', async () => {
			const { wrapper, jsonform } = mountControl();

			await wrapper.findComponent( CdxButton ).trigger( 'click' );

			expect( rows( wrapper ) ).toHaveLength( 1 );
			// An entry with no item and no title would fail validation, and the sysop is still
			// filling it in.
			expect( jsonform.data.OptedInArticles ).toEqual( [] );
		} );

	} );

	describe( 'removing an article', () => {
		const popover = ( wrapper ) => wrapper.findComponent( OptedInArticlesControlReasonPopover );

		async function mountAndRemoveFirst() {
			const mounted = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A', 'A redirect' ], qid: 'Q42' },
				{ title: [ 'B' ], qid: 'Q64' }
			] } } );
			await flushPromises();
			await mounted.wrapper.find( REMOVE_BUTTON ).trigger( 'click' );
			return mounted;
		}

		async function remove( wrapper, removal ) {
			popover( wrapper ).vm.$emit( 'remove', removal );
			await wrapper.vm.$nextTick();
		}

		beforeEach( () => {
			vi.spyOn( itemLookupApi, 'saveRemovalReasons' ).mockResolvedValue( {} );
		} );

		it( 'asks why before it removes a stored article', async () => {
			const { wrapper, jsonform } = await mountAndRemoveFirst();

			expect( popover( wrapper ).props( 'open' ) ).toBe( true );
			expect( popover( wrapper ).props( 'topicName' ) ).toBe( 'Douglas Adams' );
			expect( rows( wrapper ) ).toHaveLength( 2 );
			expect( jsonform.data.OptedInArticles ).toHaveLength( 2 );
		} );

		it( 'names a topic by its QID when Wikidata has no name for it', async () => {
			const { wrapper } = await mountAndRemoveFirst();
			popover( wrapper ).vm.$emit( 'update:open', false );

			await wrapper.findAll( REMOVE_BUTTON )[ 1 ].trigger( 'click' );

			expect( popover( wrapper ).props( 'topicName' ) ).toBe( 'Q64' );
		} );

		it( 'writes the shorter list and keeps the reasons for each title of the article', async () => {
			const { wrapper, jsonform } = await mountAndRemoveFirst();

			await remove( wrapper, { reasons: [ 'inaccurate', 'other' ], other: 'Wrong birth date' } );

			expect( popover( wrapper ).props( 'open' ) ).toBe( false );
			expect( rows( wrapper ) ).toHaveLength( 1 );
			expect( jsonform.data.OptedInArticles ).toEqual( [
				{ title: [ 'B' ], qid: 'Q64' }
			] );
			expect( itemLookupApi.saveRemovalReasons ).toHaveBeenCalledWith( {
				titles: [ 'A', 'A redirect' ],
				reasons: [ 'inaccurate', 'other' ],
				other: 'Wrong birth date'
			} );
		} );

		it( 'removes one article only, when the popover is clicked again as it closes', async () => {
			const { wrapper, jsonform } = await mountAndRemoveFirst();

			await remove( wrapper, { reasons: [ 'inaccurate' ], other: '' } );
			await remove( wrapper, { reasons: [ 'inaccurate' ], other: '' } );

			expect( jsonform.data.OptedInArticles ).toEqual( [
				{ title: [ 'B' ], qid: 'Q64' }
			] );
			expect( itemLookupApi.saveRemovalReasons ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'removes the article with no reasons too, and sends nothing', async () => {
			const { wrapper } = await mountAndRemoveFirst();

			await remove( wrapper, { reasons: [], other: '' } );

			expect( rows( wrapper ) ).toHaveLength( 1 );
			expect( itemLookupApi.saveRemovalReasons ).not.toHaveBeenCalled();
		} );

		it( 'removes the article even when the reasons cannot be kept', async () => {
			itemLookupApi.saveRemovalReasons.mockRejectedValue( 'http' );
			const { wrapper } = await mountAndRemoveFirst();

			await remove( wrapper, { reasons: [ 'inaccurate' ], other: '' } );
			await flushPromises();

			expect( rows( wrapper ) ).toHaveLength( 1 );
		} );

		it( 'keeps the article when the user cancels', async () => {
			const { wrapper, jsonform } = await mountAndRemoveFirst();

			popover( wrapper ).vm.$emit( 'update:open', false );
			await wrapper.vm.$nextTick();

			expect( popover( wrapper ).props( 'open' ) ).toBe( false );
			expect( rows( wrapper ) ).toHaveLength( 2 );
			expect( jsonform.data.OptedInArticles ).toHaveLength( 2 );
		} );

		it( 'removes a row added since the form opened at once, without asking', async () => {
			const { wrapper, jsonform } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: 'Q42' }
			] } } );
			await flushPromises();
			await wrapper.findAll( 'button' ).find( ( button ) => button.text() === 'Add an article' )
				.trigger( 'click' );

			await wrapper.findAll( REMOVE_BUTTON )[ 1 ].trigger( 'click' );

			expect( popover( wrapper ).props( 'open' ) ).toBe( false );
			expect( rows( wrapper ) ).toHaveLength( 1 );
			expect( jsonform.data.OptedInArticles ).toEqual( [ { title: [ 'A' ], qid: 'Q42' } ] );
		} );

		it( 'asks why before it removes an article added and saved since the form opened', async () => {
			const { wrapper } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: 'Q42' }
			] } } );
			await flushPromises();
			await wrapper.findAll( 'button' ).find( ( button ) => button.text() === 'Add an article' )
				.trigger( 'click' );
			rows( wrapper )[ 1 ].vm.$emit( 'update:qid', 'Q64' );
			rows( wrapper )[ 1 ].vm.$emit( 'update:titles', [ 'Berlin' ] );
			saveForm();

			await wrapper.findAll( REMOVE_BUTTON )[ 1 ].trigger( 'click' );
			await remove( wrapper, { reasons: [ 'inaccurate' ], other: '' } );

			expect( itemLookupApi.saveRemovalReasons ).toHaveBeenCalledWith( {
				titles: [ 'Berlin' ],
				reasons: [ 'inaccurate' ],
				other: ''
			} );
		} );

		it( 'keeps the reasons for the titles that the last save stored', async () => {
			const { wrapper } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: 'Q42' }
			] } } );
			await flushPromises();
			rows( wrapper )[ 0 ].vm.$emit( 'update:titles', [ 'A renamed' ] );
			saveForm();

			await wrapper.find( REMOVE_BUTTON ).trigger( 'click' );
			await remove( wrapper, { reasons: [ 'inaccurate' ], other: '' } );

			expect( itemLookupApi.saveRemovalReasons ).toHaveBeenCalledWith( {
				titles: [ 'A renamed' ],
				reasons: [ 'inaccurate' ],
				other: ''
			} );
		} );

		it( 'stops listening for saves when the form goes away', () => {
			const { wrapper } = mountControl();

			wrapper.unmount();

			expect( saveListeners ).toHaveLength( 0 );
		} );
	} );

	describe( 'offline client mode', () => {
		beforeEach( () => {
			mw.config.get = vi.fn( ( key ) => (
				key === 'wgWikiLambdaClientModeOffline' ? true : null
			) );
		} );

		it( 'shows the stored list but lets nobody change it', async () => {
			const { wrapper } = mountControl( { data: { OptedInArticles: [
				{ title: [ 'A' ], qid: 'Q42' }
			] } } );
			await flushPromises();

			expect( rows( wrapper ) ).toHaveLength( 1 );
			expect( wrapper.findComponent( CdxLookup ).props( 'disabled' ) ).toBe( true );
			expect( wrapper.findComponent( CdxChipInput ).props( 'disabled' ) ).toBe( true );
			// There is no connection to Wikidata, so there is nothing to look up.
			expect( itemLookupApi.fetchItemLabels ).not.toHaveBeenCalled();
		} );
	} );
} );
