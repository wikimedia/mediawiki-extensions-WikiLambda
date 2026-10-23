/*!
 * WikiLambda unit test suite for the AbstractTitle component.
 *
 * @copyright 2020–
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import { waitFor } from '@testing-library/vue';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import AbstractTitle from '../../../../resources/ext.wikilambda.app/components/abstract/AbstractTitle.vue';

const getMockPageInfo = ( pages ) => ( { query: { pages } } );

const mockPageExists = getMockPageInfo( [ {
	pageid: 22706,
	ns: 2300,
	title: 'Abstract Wikipedia:Q42',
	contentmodel: 'abstractwiki'
} ] );

const mockPageMissing = getMockPageInfo( [ {
	ns: 2300,
	title: 'Abstract Wikipedia:Q42',
	missing: true,
	contentmodel: 'abstractwiki'
} ] );

describe( 'AbstractTitle', () => {
	let store;
	let getMock;

	function renderAbstractTitle() {
		return shallowMount( AbstractTitle, {
			global: {
				stubs: {
					'wl-widget-base': false,
					'wl-abstract-clone-create-notice': true,
					'wl-wikidata-entity-selector': true,
					'cdx-button': false,
					'cdx-field': false,
					'cdx-message': false,
					'cdx-progress-indicator': true
				}
			}
		} );
	}

	beforeEach( () => {
		store = useMainStore();

		store.fetchItems = vi.fn();
		store.setAbstractWikiId = vi.fn();
		store.getInteractionData = {
			zobjectid: 'Q42',
			zobjecttype: 'abstractwiki',
			zlang: 'Z1002',
			action_source: 'abstractwiki'
		};
		store.getAbstractCloneSource = undefined;
		store.getAbstractWikipediaNamespace = 'Abstract Wikipedia';

		store.getItemLabelData = vi.fn().mockImplementation( ( qid ) => qid === 'Q2' ? { label: 'Douglas Adams' } : undefined );

		// fetchPageInfo mock (with existing Q42 page)
		getMock = vi.fn().mockResolvedValue( mockPageExists );
		mw.Api = vi.fn( function () {
			return { get: getMock };
		} );
	} );

	it( 'renders without errors', () => {
		const wrapper = renderAbstractTitle();

		expect( wrapper.find( '.ext-wikilambda-app-abstract-title' ).exists() ).toBe( true );
	} );

	it( 'initializes with empty selector and disabled button', () => {
		const wrapper = renderAbstractTitle();

		const lookup = wrapper.findComponent( { name: 'wl-wikidata-entity-selector' } );
		expect( lookup.exists() ).toBe( true );
		expect( lookup.vm.entityId ).toBe( null );
		expect( lookup.vm.entityLabel ).toBe( '' );

		const createButton = wrapper.findComponent( { name: 'cdx-button' } );
		expect( createButton.attributes( 'disabled' ) ).toBeDefined();
	} );

	it( 'fetches page info when an item is selected', async () => {
		const wrapper = renderAbstractTitle();

		const lookup = wrapper.findComponent( { name: 'wl-wikidata-entity-selector' } );
		lookup.vm.$emit( 'select-wikidata-entity', 'Q42' );

		await waitFor( () => {
			expect( wrapper.vm.itemId ).toBe( 'Q42' );
		} );
		expect( wrapper.vm.isLoading ).toBe( true );
		expect( store.fetchItems ).toHaveBeenCalledWith( {
			ids: [ 'Q42' ]
		} );

		expect( getMock ).toHaveBeenCalledTimes( 1 );
		expect( getMock ).toHaveBeenCalledWith( {
			action: 'query',
			prop: 'info',
			titles: [ 'Abstract Wikipedia:Q42' ],
			format: 'json',
			formatversion: '2'
		}, { signal: undefined } );
	} );

	it( 'enables create button when selected item has no abstract page', async () => {
		getMock = vi.fn().mockResolvedValue( mockPageMissing );

		const wrapper = renderAbstractTitle();

		const lookup = wrapper.findComponent( { name: 'wl-wikidata-entity-selector' } );
		lookup.vm.$emit( 'select-wikidata-entity', 'Q42' );

		// Wait till promises resolve and status is no longer loading

		await Promise.resolve();
		await waitFor( () => {
			expect( wrapper.vm.isLoading ).toBe( false );
		} );

		const createButton = wrapper.findComponent( { name: 'cdx-button' } );
		expect( createButton.attributes( 'disabled' ) ).not.toBeDefined();
	} );

	it( 'shows warning message if abstract page already exists', async () => {
		getMock = vi.fn().mockResolvedValue( mockPageExists );

		const wrapper = renderAbstractTitle();

		const lookup = wrapper.findComponent( { name: 'wl-wikidata-entity-selector' } );
		lookup.vm.$emit( 'select-wikidata-entity', 'Q42' );

		// Wait till promises resolve and status is no longer loading

		await Promise.resolve();
		await waitFor( () => {
			expect( wrapper.vm.isLoading ).toBe( false );
		} );

		const createButton = wrapper.findComponent( { name: 'cdx-button' } );
		expect( createButton.attributes( 'disabled' ) ).toBeDefined();

		const warningMessage = wrapper.findComponent( { name: 'cdx-message' } );
		expect( warningMessage.exists() ).toBe( true );
		expect( warningMessage.text() ).toBe(
			'There is already an Abstract Article for that Wikidata Item:  (Q42)' );
		expect( warningMessage.find( 'a' ).attributes( 'href' ) ).toBe( '/wiki/Abstract Wikipedia:Q42' );
	} );

	it( 'sets new Abstract Wiki content Id when clicking create', async () => {
		getMock = vi.fn().mockResolvedValue( mockPageMissing );

		const wrapper = renderAbstractTitle();

		const lookup = wrapper.findComponent( { name: 'wl-wikidata-entity-selector' } );
		lookup.vm.$emit( 'select-wikidata-entity', 'Q42' );

		// Wait till promises resolve and status is no longer loading

		await Promise.resolve();
		await waitFor( () => {
			expect( wrapper.vm.isLoading ).toBe( false );
		} );

		wrapper.findComponent( { name: 'cdx-button' } ).trigger( 'click' );
		expect( store.setAbstractWikiId ).toHaveBeenCalledWith( 'Q42' );
	} );

	it( 'emits create event with the topic_selected subtype when clicking create', async () => {
		getMock = vi.fn().mockResolvedValue( mockPageMissing );

		const wrapper = renderAbstractTitle();

		const lookup = wrapper.findComponent( { name: 'wl-wikidata-entity-selector' } );
		lookup.vm.$emit( 'select-wikidata-entity', 'Q42' );

		await Promise.resolve();
		await waitFor( () => {
			expect( wrapper.vm.isLoading ).toBe( false );
		} );

		wrapper.findComponent( { name: 'cdx-button' } ).trigger( 'click' );

		const interactionData = {
			zobjectid: 'Q42',
			zobjecttype: 'abstractwiki',
			zlang: 'Z1002',
			action_source: 'abstractwiki',
			action_subtype: 'topic_selected'
		};
		expect( mw.testKitchen.getInstrument().send )
			.toHaveBeenCalledWith( 'create', interactionData );
	} );

	it( 'shows the copy notice of the create page', () => {
		const wrapper = renderAbstractTitle();

		expect( wrapper.findComponent( { name: 'wl-abstract-clone-create-notice' } ).exists() ).toBe( true );
	} );

	describe( 'when the new article is a copy of another article', () => {
		beforeEach( () => {
			store.getAbstractCloneSource = 'Q2';
		} );

		it( 'changes the topic in the fragments, then sets the new topic, when clicking create', async () => {
			getMock = vi.fn().mockResolvedValue( mockPageMissing );
			let resolveCloneTopic;
			store.setAbstractCloneTopic = vi.fn().mockReturnValue( new Promise( ( resolve ) => {
				resolveCloneTopic = resolve;
			} ) );

			const wrapper = renderAbstractTitle();

			const lookup = wrapper.findComponent( { name: 'wl-wikidata-entity-selector' } );
			lookup.vm.$emit( 'select-wikidata-entity', 'Q42' );

			// Wait till promises resolve and status is no longer loading
			await Promise.resolve();
			await waitFor( () => {
				expect( wrapper.vm.isLoading ).toBe( false );
			} );

			wrapper.findComponent( { name: 'cdx-button' } ).trigger( 'click' );
			expect( store.setAbstractCloneTopic ).toHaveBeenCalledWith( 'Q42' );
			// The editor opens only after the fragments changed
			expect( store.setAbstractWikiId ).not.toHaveBeenCalled();

			resolveCloneTopic();
			await waitFor( () => expect( store.setAbstractWikiId ).toHaveBeenCalledWith( 'Q42' ) );
		} );
	} );

	it( 'does nothing when clicking create but creation is not allowed', async () => {
		getMock = vi.fn().mockResolvedValue( mockPageExists );

		const wrapper = renderAbstractTitle();

		const lookup = wrapper.findComponent( { name: 'wl-wikidata-entity-selector' } );
		lookup.vm.$emit( 'select-wikidata-entity', 'Q42' );

		// Wait till promises resolve and status is no longer loading

		await Promise.resolve();
		await waitFor( () => {
			expect( wrapper.vm.isLoading ).toBe( false );
		} );

		wrapper.findComponent( { name: 'cdx-button' } ).trigger( 'click' );
		expect( store.setAbstractWikiId ).not.toHaveBeenCalled();
	} );

} );
