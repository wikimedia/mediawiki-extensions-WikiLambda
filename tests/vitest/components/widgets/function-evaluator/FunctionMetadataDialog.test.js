/*!
 * WikiLambda unit test suite for the function-metadata-dialog component and related files.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { mount } from '@vue/test-utils';
import { waitFor } from '@testing-library/vue';
import { createGettersWithFunctionsMock } from '../../../helpers/getterHelpers.js';
import { createLabelDataMock } from '../../../helpers/getterHelpers.js';
import * as metadata from '../../../fixtures/metadata.js';
import { dialogGlobalStubs } from '../../../helpers/dialogTestHelpers.js';
import FunctionMetadataDialog from '../../../../../resources/ext.wikilambda.app/components/widgets/function-evaluator/FunctionMetadataDialog.vue';
import useMainStore from '../../../../../resources/ext.wikilambda.app/store/index.js';

describe( 'dialog', () => {
	let store;

	function renderFunctionMetadataDialog( props = {}, options = {} ) {
		const defaultProps = {
			open: true
		};
		const defaultOptions = {
			global: {
				stubs: {
					...options?.stubs
				}
			}
		};
		return mount( FunctionMetadataDialog, {
			props: { ...defaultProps, ...props },
			...defaultOptions
		} );
	}

	beforeEach( () => {
		store = useMainStore();

		store.sanitiseHtml.mockImplementation( ( html ) => Promise.resolve( html ) );
		store.getHtmlErrorMessage = vi.fn().mockReturnValue( null );
		store.getFunctionZidOfImplementation = createGettersWithFunctionsMock( 'Z801' );
		store.getUserLangCode = 'en';
		store.getLabelData = createLabelDataMock( {
			Z502: 'Not wellformed',
			Z502K1: 'subtype',
			Z523: 'Missing Z1K1',
			Z526: 'Key value not wellformed',
			Z801: 'Echo',
			Z802: 'If',
			Z41: 'true'
		} );
		mw.internalWikiUrlencode = vi.fn( ( url ) => url );
	} );

	it( 'renders without errors', () => {
		const wrapper = renderFunctionMetadataDialog(
			{ metadata: metadata.metadataBasic },
			{ stubs: dialogGlobalStubs }
		);

		expect( wrapper.find( '.ext-wikilambda-app-function-metadata-dialog' ).exists() ).toBe( true );
	} );

	describe( 'with basic metadata', () => {
		it( 'does not render function call selector correctly', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );

			const selector = wrapper.findComponent( { name: 'cdx-select' } );
			expect( selector.exists() ).toBe( false );
		} );

		it( 'does not compile sections if not open', () => {
			const wrapper = renderFunctionMetadataDialog( {
				open: false,
				metadata: metadata.metadataBasic
			} );

			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 0 );
			expect( wrapper.vm.sections.length ).toBe( 0 );
		} );

		it( 'renders an untitled implementation section', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );

			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 6 );

			const section = sections[ 0 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Implementation' );
			expect( section.find( '.cdx-accordion__header__description' ).text() ).toBe( 'Untitled' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );

			expect( keys[ 0 ].text() ).toContain( 'Name:' );
			expect( keys[ 0 ].find( 'a' ).text() ).toBe( 'Untitled' );
			expect( keys[ 0 ].find( 'a' ).attributes().href ).toContain( 'Z902' );

			expect( keys[ 1 ].text() ).toContain( 'Id:' );
			expect( keys[ 1 ].text() ).toContain( 'Z902' );

			expect( keys[ 2 ].text() ).toContain( 'Type:' );
			expect( keys[ 2 ].text() ).toContain( 'Evaluated' );
		} );

		it( 'renders a named implementation section', () => {
			store.getLabelData = createLabelDataMock( { Z902: 'Javascript implementation for If' } );
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			const section = sections[ 0 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Implementation' );
			expect( section.find( '.cdx-accordion__header__description' ).text() ).toBe( 'Javascript implementation for If' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );

			expect( keys[ 0 ].text() ).toContain( 'Name:' );
			expect( keys[ 0 ].find( 'a' ).text() ).toBe( 'Javascript implementation for If' );
			expect( keys[ 0 ].find( 'a' ).attributes().href ).toContain( 'Z902' );

			expect( keys[ 1 ].text() ).toContain( 'Id:' );
			expect( keys[ 1 ].text() ).toContain( 'Z902' );

			expect( keys[ 2 ].text() ).toContain( 'Type:' );
			expect( keys[ 2 ].text() ).toContain( 'Evaluated' );
		} );

		it( 'renders the implementation type as the label of its Z14 key', () => {
			store.getLabelData = createLabelDataMock( { Z14K3: 'code' } );
			const wrapper = renderFunctionMetadataDialog( {
				metadata: metadata.convertSetToMap( {
					implementationId: { Z1K1: 'Z6', Z6K1: 'Z902' },
					implementationType: 'Z14K3'
				} )
			} );
			const section = wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ];
			const keys = section.findAll( '.ext-wikilambda-app-function-metadata-item' );

			expect( keys[ 2 ].text() ).toContain( 'Type:' );
			const type = keys[ 2 ].find( 'bdi' );
			expect( type.text() ).toBe( 'code' );
			expect( type.attributes().lang ).toBe( 'en' );
		} );

		it( 'renders the duration section', () => {
			// Set fake timer
			vi.useFakeTimers().setSystemTime( new Date( '2024-02-16T12:30:00.000Z' ) );
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			const section = sections[ 1 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Duration' );
			expect( section.find( '.cdx-accordion__header__description' ).text() ).toBe( '70 ms' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-dialog__content > .ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 2 );
			let subkeys;
			// Orchestrator key:
			expect( keys[ 0 ].find( '.ext-wikilambda-app-function-metadata-item__title' ).text() ).toContain( 'Orchestration' );
			subkeys = keys[ 0 ].find( '.ext-wikilambda-app-function-metadata-item__content' ).findAll( 'li' );
			expect( subkeys[ 0 ].text() ).toContain( 'Duration:' );
			expect( subkeys[ 0 ].text() ).toContain( '70 ms' );
			expect( subkeys[ 1 ].text() ).toContain( 'Start time:' );
			expect( subkeys[ 1 ].text() ).toContain( '4 minutes ago' );
			expect( subkeys[ 2 ].text() ).toContain( 'End time:' );
			expect( subkeys[ 2 ].text() ).toContain( '4 minutes ago' );
			// Evaluation key:
			expect( keys[ 1 ].find( '.ext-wikilambda-app-function-metadata-item__title' ).text() ).toContain( 'Evaluation' );
			subkeys = keys[ 1 ].find( '.ext-wikilambda-app-function-metadata-item__content' ).findAll( 'li' );
			expect( subkeys[ 0 ].text() ).toContain( 'Duration:' );
			expect( subkeys[ 0 ].text() ).toContain( '10 ms' );
			expect( subkeys[ 1 ].text() ).toContain( 'Start time:' );
			expect( subkeys[ 1 ].text() ).toContain( '4 minutes ago' );
			expect( subkeys[ 2 ].text() ).toContain( 'End time:' );
			expect( subkeys[ 2 ].text() ).toContain( '4 minutes ago' );
		} );

		it( 'renders the CPU usage section', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			const section = sections[ 2 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'CPU usage' );
			expect( section.find( '.cdx-accordion__header__description bdi' ).text() ).toBe( '130.9 ms' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 3 );
			expect( keys[ 0 ].text() ).toContain( 'Orchestration:' );
			expect( keys[ 0 ].find( 'bdi' ).text() ).toBe( '85.790 ms' );

			expect( keys[ 1 ].text() ).toContain( 'Evaluation:' );
			expect( keys[ 1 ].find( 'bdi' ).text() ).toBe( '45.110 ms' );

			expect( keys[ 2 ].text() ).toContain( 'Execution:' );
			expect( keys[ 2 ].find( 'bdi' ).text() ).toBe( '<50 μs' );
		} );

		it( 'renders the memory usage section', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			const section = sections[ 3 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Memory usage' );
			expect( section.find( '.cdx-accordion__header__description bdi' ).text() ).toBe( '132.0 MiB' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 3 );
			expect( keys[ 0 ].text() ).toContain( 'Orchestration:' );
			expect( keys[ 0 ].find( 'bdi' ).text() ).toBe( '115.43 MiB' );

			expect( keys[ 1 ].text() ).toContain( 'Evaluation:' );
			expect( keys[ 1 ].find( 'bdi' ).text() ).toBe( '15.57 MiB' );

			expect( keys[ 2 ].text() ).toContain( 'Execution:' );
			expect( keys[ 2 ].find( 'bdi' ).text() ).toBe( '1 MiB' );
		} );

		it( 'renders the server section', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			const section = sections[ 4 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Server' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 2 );
			expect( keys[ 0 ].text() ).toContain( 'Orchestration:' );
			expect( keys[ 0 ].text() ).toContain( 'function-orchestrator' );

			expect( keys[ 1 ].text() ).toContain( 'Evaluation:' );
			expect( keys[ 1 ].text() ).toContain( 'function-evaluator-javascript' );
		} );

		it( 'renders the programming language section', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			const section = sections[ 5 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Programming language' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 1 );
			expect( keys[ 0 ].text() ).toContain( 'Version:' );
			expect( keys[ 0 ].text() ).toContain( 'QuickJS v0.5.0-alpha' );
		} );

		describe( 'Provenance', () => {
			it( 'renders the caching section for performed test', () => {
				// Set fake timer
				vi.useFakeTimers().setSystemTime( new Date( '2026-06-06T00:00:00.000Z' ) );

				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataCachedTest } );
				const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
				const section = sections[ 0 ];

				// Check header
				expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Provenance' );
				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.toBe( 'This response was retrieved from the cache' );

				// Check content
				const content = section.find( '.cdx-accordion__content' );
				const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );

				expect( keys[ 0 ].text() ).toContain( 'Cached test call:' );
				expect( keys[ 0 ].text() ).toContain( '4 minutes ago' );

				expect( keys[ 1 ].text() ).toContain( 'Cached validation call:' );
				expect( keys[ 1 ].text() ).toContain( '4 minutes ago' );

				expect( keys[ 2 ].text() ).toContain( 'Cached test result:' );
				expect( keys[ 2 ].text() ).toContain( '4 minutes ago' );

				expect( keys[ 3 ].text() ).toContain( 'Tested for (zids and revisions):' );
				const links = keys[ 3 ].findAll( 'a' );
				expect( links.length ).toBe( 3 );

				expect( links[ 0 ].text() ).toBe( 'Z10000 (revision 10)' );
				expect( links[ 0 ].attributes( 'href' ) ).toBe( '/view/en/Z10000?oldid=10' );
				expect( links[ 1 ].text() ).toBe( 'Z10001 (revision 11)' );
				expect( links[ 1 ].attributes( 'href' ) ).toBe( '/view/en/Z10001?oldid=11' );
				expect( links[ 2 ].text() ).toBe( 'Z10002 (revision 12)' );
				expect( links[ 2 ].attributes( 'href' ) ).toBe( '/view/en/Z10002?oldid=12' );

				// Does not render freshen button
				expect( section.findComponent( { name: 'cdx-button' } ).exists() ).toBe( false );

				// Renders help link
				expect( section.find( 'a.ext-wikilambda-app-function-metadata-dialog__link' ).exists() ).toBe( true );
			} );

			it( 'does not link a cache key part which is not a Zid', () => {
				vi.useFakeTimers().setSystemTime( new Date( '2026-06-06T00:00:00.000Z' ) );

				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataCachedTestOddKey } );
				const section = wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ];
				const content = section.find( '.cdx-accordion__content' );
				const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );

				const tested = keys[ 1 ];
				expect( tested.text() ).toContain( 'Tested for (zids and revisions):' );

				// The valid part links, the other part shows as text
				const links = tested.findAll( 'a' );
				expect( links.length ).toBe( 1 );
				expect( links[ 0 ].attributes( 'href' ) ).toBe( '/view/en/Z10000?oldid=10' );
				expect( tested.text() ).toContain( 'not a zid (revision 11)' );

				// Does not render freshen button
				expect( section.findComponent( { name: 'cdx-button' } ).exists() ).toBe( false );

				// Renders help link
				expect( section.find( 'a.ext-wikilambda-app-function-metadata-dialog__link' ).exists() ).toBe( true );
			} );

			it( 'renders the caching section with freshen button when user has rights', () => {
				store.userHasRight = createGettersWithFunctionsMock( true );

				// Set fake timer
				vi.useFakeTimers().setSystemTime( new Date( '2026-06-06T00:00:00.000Z' ) );

				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataCachedCall } );
				const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
				const section = sections[ 0 ];

				// Check header
				expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Provenance' );
				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.toBe( 'This response was retrieved from the cache' );

				// Check content
				const content = section.find( '.cdx-accordion__content' );
				const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );

				expect( keys[ 0 ].text() ).toContain( 'Cached function call:' );
				expect( keys[ 0 ].text() ).toContain( '4 minutes ago' );

				expect( keys[ 1 ].text() ).toContain( 'Cached Wikidata entities:' );

				const links = keys[ 1 ].findAll( 'a' );
				expect( links.length ).toBe( 5 );

				expect( links[ 0 ].text() ).toBe( 'Q111' );
				expect( links[ 0 ].attributes( 'href' ) ).toBe( 'https://www.wikidata.org/wiki/Q111' );
				expect( links[ 1 ].text() ).toBe( 'L222' );
				expect( links[ 1 ].attributes( 'href' ) ).toBe( 'https://www.wikidata.org/wiki/Lexeme:L222' );
				expect( links[ 2 ].text() ).toBe( 'P333' );
				expect( links[ 2 ].attributes( 'href' ) ).toBe( 'https://www.wikidata.org/wiki/Property:P333' );
				expect( links[ 3 ].text() ).toBe( 'L222-F1' );
				expect( links[ 3 ].attributes( 'href' ) ).toBe( 'https://www.wikidata.org/wiki/Lexeme:L222#F1' );
				expect( links[ 4 ].text() ).toBe( 'L222-S2' );
				expect( links[ 4 ].attributes( 'href' ) ).toBe( 'https://www.wikidata.org/wiki/Lexeme:L222#S2' );

				// Renders the freshen button and help link
				expect( section.findComponent( { name: 'cdx-button' } ).exists() ).toBe( true );
				expect( section.find( 'a.ext-wikilambda-app-function-metadata-dialog__link' ).exists() ).toBe( true );
			} );

			it( 'does not render the freshen button in the caching section if the user has no rights', () => {
				store.userHasRight = createGettersWithFunctionsMock( false );

				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataCachedCall } );
				const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
				const section = sections[ 0 ];

				// Check header
				expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Provenance' );
				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.toBe( 'This response was retrieved from the cache' );

				// Does not render the freshen button
				expect( section.findComponent( { name: 'cdx-button' } ).exists() ).toBe( false );

				// Renders help link
				expect( section.find( 'a.ext-wikilambda-app-function-metadata-dialog__link' ).exists() ).toBe( true );
			} );

			it( 'renders the caching section with no freshen button when the response is explicitly fresh', () => {
				store.userHasRight = createGettersWithFunctionsMock( true );

				// Set fake timer
				vi.useFakeTimers().setSystemTime( new Date( '2026-06-06T00:00:00.000Z' ) );

				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataFreshCall } );
				const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
				const section = sections[ 0 ];

				// Check header
				expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Provenance' );
				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.toBe( 'This response was newly generated' );

				// Check content
				const content = section.find( '.cdx-accordion__content' );
				const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );

				expect( keys[ 0 ].text() ).toContain( 'Response generated with latest data:' );
				expect( keys[ 0 ].text() ).toContain( '4 minutes ago' );

				// Does not render the freshen button
				expect( section.findComponent( { name: 'cdx-button' } ).exists() ).toBe( false );

				// Renders help link
				expect( section.find( 'a.ext-wikilambda-app-function-metadata-dialog__link' ).exists() ).toBe( true );
			} );

			it( 'renders the caching section for a newly generated result that used cached Wikidata entities', () => {
				store.userHasRight = createGettersWithFunctionsMock( true );

				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataFreshCallCachedEntities } );
				const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
				const section = sections[ 0 ];

				// Check header
				expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Provenance' );
				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.toBe( 'This response was newly generated, but used cached Wikidata entities' );

				// Check content
				const content = section.find( '.cdx-accordion__content' );
				const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
				expect( keys.length ).toBe( 1 );
				expect( keys[ 0 ].text() ).toContain( 'Cached Wikidata entities:' );
				expect( keys[ 0 ].text() ).toContain( 'L512' );

				// Renders the freshen button, because the Wikidata entities came from the cache
				expect( section.findComponent( { name: 'cdx-button' } ).exists() ).toBe( true );
			} );

			it( 'renders the caching section for a cached test that used cached Wikidata entities', () => {
				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataCachedTestCachedEntities } );
				const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
				const section = sections[ 0 ];

				// Check header
				expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Provenance' );
				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.toBe( 'This response was retrieved from the cache' );
			} );

			describe( 'Run with latest data for a test result (T445800)', () => {
				/**
				 * Metadata of a test result with the given keys
				 *
				 * @param {Object} keys
				 * @return {Object}
				 */
				const testMetadata = ( keys ) => ( {
					Z1K1: { Z1K1: 'Z7', Z7K1: 'Z883', Z883K1: 'Z6', Z883K2: 'Z1' },
					K1: [
						{ Z1K1: 'Z7', Z7K1: 'Z882', Z882K1: 'Z6', Z882K2: 'Z1' },
						...Object.keys( keys ).map( ( key ) => ( {
							Z1K1: { Z1K1: 'Z7', Z7K1: 'Z882', Z882K1: 'Z6', Z882K2: 'Z1' },
							K1: key,
							K2: keys[ key ]
						} ) )
					]
				} );
				/**
				 * Whether the Provenance section offers its button; no section offers none
				 *
				 * @param {Object} wrapper
				 * @return {boolean}
				 */
				const offersFreshenButton = ( wrapper ) => wrapper.findAllComponents( { name: 'cdx-accordion' } )
					.filter( ( section ) => section.find( '.cdx-accordion__header__title' ).text() === 'Provenance' )
					.some( ( section ) => section.findComponent( { name: 'cdx-button' } ).exists() );

				it( 'is offered for a stored test result that the parent can run again', async () => {
					store.userHasRight = createGettersWithFunctionsMock( true );
					const wrapper = renderFunctionMetadataDialog( {
						metadata: metadata.metadataCachedTest,
						canFreshenTest: true
					} );

					expect( offersFreshenButton( wrapper ) ).toBe( true );
					await wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ]
						.findComponent( { name: 'cdx-button' } ).trigger( 'click' );
					expect( wrapper.emitted( 'freshen-result' ) ).toHaveLength( 1 );
				} );

				it( 'is not offered where the parent cannot run the test again', () => {
					store.userHasRight = createGettersWithFunctionsMock( true );
					const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataCachedTest } );

					expect( offersFreshenButton( wrapper ) ).toBe( false );
				} );

				it( 'is not offered without the right', () => {
					store.userHasRight = createGettersWithFunctionsMock( false );
					const wrapper = renderFunctionMetadataDialog( {
						metadata: metadata.metadataCachedTest,
						canFreshenTest: true
					} );

					expect( offersFreshenButton( wrapper ) ).toBe( false );
				} );

				it( 'is not offered for a test result whose calls were both just newly generated', () => {
					store.userHasRight = createGettersWithFunctionsMock( true );
					const wrapper = renderFunctionMetadataDialog( {
						metadata: testMetadata( {
							testCallFreshResult: '2026-06-05T23:56:00Z',
							validationCallFreshResult: '2026-06-05T23:57:00Z'
						} ),
						canFreshenTest: true
					} );

					expect( offersFreshenButton( wrapper ) ).toBe( false );
				} );

				it( 'is offered again once that newly generated result has been stored', () => {
					store.userHasRight = createGettersWithFunctionsMock( true );
					const wrapper = renderFunctionMetadataDialog( {
						metadata: testMetadata( {
							testCallFreshResult: '2026-06-05T23:56:00Z',
							validationCallFreshResult: '2026-06-05T23:57:00Z',
							testResultCachedOn: '2026-06-05T23:58:00Z'
						} ),
						canFreshenTest: true
					} );

					expect( offersFreshenButton( wrapper ) ).toBe( true );
				} );
			} );

			it( 'renders the caching section for a test whose calls were both newly generated (T445782)', () => {
				vi.useFakeTimers().setSystemTime( new Date( '2026-06-06T00:00:00.000Z' ) );

				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataFreshTest } );
				const section = wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ];

				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.toBe( 'This response was newly generated' );
				const keys = section.find( '.cdx-accordion__content' )
					.findAll( '.ext-wikilambda-app-function-metadata-item' );
				expect( keys.map( ( key ) => key.text() ) ).toEqual( [
					expect.stringContaining( 'Test call run with latest data:' ),
					expect.stringContaining( 'Validation call run with latest data:' )
				] );
				expect( keys[ 0 ].text() ).toContain( '4 minutes ago' );
				vi.useRealTimers();
			} );

			it( 'says that a newly run test used cached Wikidata entities, when it did (T445782)', () => {
				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataFreshTestCachedEntities } );
				const section = wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ];

				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.toBe( 'This response was newly generated, but used cached Wikidata entities' );
			} );

			it( 'does not call a test result newly generated when only one of its calls was (T445782)', () => {
				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataPartlyFreshTest } );
				const section = wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ];

				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.not.toBe( 'This response was newly generated' );
			} );

			it( 'renders the caching section for a newly generated test result read from the results table (T445782)', () => {
				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataStoredFreshTest } );
				const section = wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ];

				// The result itself came from the table, so it is not newly generated now
				expect( section.find( '.cdx-accordion__header__description' ).text() )
					.toBe( 'This response was retrieved from the cache' );
				const keys = section.find( '.cdx-accordion__content' )
					.findAll( '.ext-wikilambda-app-function-metadata-item' );
				expect( keys.map( ( key ) => key.text() ) ).toEqual( [
					expect.stringContaining( 'Test call run with latest data:' ),
					expect.stringContaining( 'Validation call run with latest data:' ),
					expect.stringContaining( 'Cached test result:' )
				] );
			} );

			it( 'emits freshen-result when the freshen result button is clicked', async () => {
				store.userHasRight = createGettersWithFunctionsMock( true );

				const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataCachedCall } );
				const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
				const section = sections[ 0 ];

				const button = section.findComponent( { name: 'cdx-button' } );
				expect( button.exists() ).toBe( true );

				await button.trigger( 'click' );

				expect( wrapper.emitted( 'freshen-result' ) ).toHaveLength( 1 );
			} );
		} );
	} );

	describe( 'with incomplete metadata', () => {
		it( 'only renders sections with available keys', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataEmpty } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const section = sections[ 0 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Duration' );
			expect( section.find( '.cdx-accordion__header__description' ).text() ).toBe( '70 ms' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-dialog__content > .ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 1 );
			// Orchestrator key:
			expect( keys[ 0 ].find( '.ext-wikilambda-app-function-metadata-item__title' ).text() ).toContain( 'Orchestration' );
			const subkeys = keys[ 0 ].findAll( 'li' );
			expect( subkeys.length ).toBe( 1 );
			expect( subkeys[ 0 ].text() ).toContain( 'Duration:' );
			expect( subkeys[ 0 ].text() ).toContain( '70 ms' );
		} );
	} );

	describe( 'with error metadata', () => {
		it( 'renders the error section', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataErrors } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const section = sections[ 0 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( '{{PLURAL:$1|Error|Errors}}' );
			expect( section.find( '.cdx-accordion__header__description' ).text() ).toBe( 'Not wellformed' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 7 );

			// Error type (key=errors):
			expect( keys[ 0 ].text() ).toContain( 'Error type:' );
			expect( keys[ 0 ].find( 'a' ).text() ).toBe( 'Not wellformed' );
			expect( keys[ 0 ].find( 'a' ).attributes().href ).toContain( 'Z502' );
			// Error message (key=errors): no localised message, so the ad-hoc message
			expect( keys[ 1 ].text() ).toContain( 'Error message:' );
			expect( keys[ 1 ].text() ).toContain( 'Not wellformed (subtype: "Z523")' );
			// Error arguments (key=errors):
			expect( keys[ 2 ].text() ).toContain( 'subtype: "Z523"' );
			// Error stack trace (key=errors):
			expect( keys[ 3 ].text() ).toContain( 'Missing Z1K1' );
			expect( keys[ 3 ].find( 'a' ).attributes().href ).toContain( 'Z523' );

			// Validation error (key=validationErrors):
			expect( keys[ 4 ].text() ).toContain( 'Validation error type:' );
			expect( keys[ 4 ].find( 'a' ).text() ).toBe( 'Key value not wellformed' );
			expect( keys[ 4 ].find( 'a' ).attributes().href ).toContain( 'Z526' );

			// Expected result (key=expectedTestResult):
			expect( keys[ 5 ].text() ).toContain( 'Expected result:' );
			expect( keys[ 5 ].text() ).toContain( 'ABC' );
			// Actual result (key=actualTestResult):
			expect( keys[ 6 ].text() ).toContain( 'Actual result:' );
			expect( keys[ 6 ].text() ).toContain( 'CBA' );

			// Check Wikifunctions.Debug message
			const message = wrapper.findAllComponents( { name: 'cdx-message' } );
			expect( message[ 0 ].text() ).toContain( 'Something not working? Try Wikifunctions.Debug to trace your code.' );
		} );

		it( 'renders the error section, but escapes bad stuff', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataMaliciousError } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const section = sections[ 0 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( '{{PLURAL:$1|Error|Errors}}' );
			expect( section.find( '.cdx-accordion__header__description' ).text() ).toBe( 'Z500' );

			// Error message (key=errors): the ad-hoc message shows the argument as text
			const keys = section.findAll( '.cdx-accordion__content .ext-wikilambda-app-function-metadata-item' );
			const expectedMessage = 'Z500 (Z500K1: "<button onmouseover="window.location = \'//www.example.com\'">")';
			expect( keys[ 1 ].text() ).toContain( expectedMessage );
			expect( keys[ 1 ].find( 'button' ).exists() ).toBe( false );
		} );

		it( 'renders the localised error message as an item in the section body, not in the header', async () => {
			const htmlErrorMessage = 'Please <a href="/wiki/Special:NewLexeme">create a new lexeme</a>';
			store.getHtmlErrorMessage = vi.fn().mockReturnValue( htmlErrorMessage );

			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataErrors } );
			const section = wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ];

			// Check header: error type label only, without links
			const header = section.find( '.cdx-accordion__header__description' );
			expect( header.text() ).toBe( 'Not wellformed' );
			expect( header.find( 'a' ).exists() ).toBe( false );

			// Check content: sanitised localised message with its link
			const keys = section.findAll( '.cdx-accordion__content .ext-wikilambda-app-function-metadata-item' );
			const message = keys[ 1 ];
			await waitFor( () => expect( message.find( 'a' ).exists() ).toBe( true ) );
			expect( store.sanitiseHtml ).toHaveBeenCalledWith( htmlErrorMessage );
			expect( message.text() ).toContain( 'Error message:' );
			expect( message.text() ).toContain( 'Please create a new lexeme' );
			expect( message.find( 'a' ).attributes().href ).toBe( '/wiki/Special:NewLexeme' );
		} );

		it( 'does not link a sub-error whose type is not a Zid', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataMaliciousChildError } );
			const section = wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ];
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );

			// Error stack trace (key=errors): the sub-error type is not a Zid,
			// so it must render as plain text and not as a link.
			const stackTrace = keys[ 3 ];
			expect( stackTrace.text() ).toContain( 'Stack trace:' );

			const subError = stackTrace.element.querySelector( 'ul li' );
			expect( subError.querySelector( 'a' ) ).toBeNull();

			// The type shows as text, and it does not add an attribute
			expect( subError.querySelector( 'span' ).textContent )
				.toBe( '" onmouseover="window.location = \'//www.example.com\'' );
			expect( stackTrace.element.querySelector( '[onmouseover]' ) ).toBeNull();
		} );

		it( 'renders the expected/actual values and shows test failure message when results differ', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataDifferButNoErrors } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const section = sections[ 0 ];

			// Check header - should show test failure message
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( '{{PLURAL:$1|Error|Errors}}' );
			expect( section.find( '.cdx-accordion__header__description' ).text() ).toBe( 'Expected result and actual result are not equal.' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 2 );

			// Expected result (key=expectedTestResult):
			expect( keys[ 0 ].text() ).toContain( 'Expected result:' );
			expect( keys[ 0 ].text() ).toContain( 'ABC' );

			// Actual result (key=actualTestResult):
			expect( keys[ 1 ].text() ).toContain( 'Actual result:' );
			expect( keys[ 1 ].text() ).toContain( 'CBA' );

			// Should show Wikifunctions.Debug message since there's a test failure
			const message = wrapper.findAllComponents( { name: 'cdx-message' } );
			expect( message.length ).toBe( 1 );
			expect( message[ 0 ].text() ).toContain( 'Something not working? Try Wikifunctions.Debug to trace your code.' );
		} );

		it( 'renders the array of debug logs', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataDebugLogs } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const section = sections[ 0 ];

			// Check header - should show test failure message
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( '{{PLURAL:$1|Error|Errors}}' );
			expect( section.find( '.cdx-accordion__header__description' ).text() ).toBe( 'None' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 1 );

			// Execution debug logs (key=executorDebugLogs):
			expect( keys[ 0 ].text() ).toContain( 'Execution debug logs:' );

			const list = keys[ 0 ].findAll( 'ul > li' );
			expect( list.length ).toBe( 5 );

			const logs = list.map( ( li ) => li.text() );
			expect( logs ).toEqual( [
				'first log',
				'second log',
				'<b>html log</b>',
				'{"Z1K1":"Z60","Z60K1":"en"}',
				'content of Z6'
			] );
		} );
	} );

	describe( 'with function call metadata', () => {
		it( 'renders the function calls section', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataFunctionCalls } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const section = sections[ 0 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Function calls' );
			const summary = section.find( '.cdx-accordion__header__description' ).text();
			expect( summary ).toContain( '3 calls' );
			expect( summary ).toContain( '2 Functions' );

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 6 );

			expect( keys[ 0 ].text() ).toContain( 'Most-called Functions:' );
			const list = keys[ 0 ].findAll( 'ul > li' );
			expect( list.length ).toBe( 2 );
			expect( list[ 0 ].text() ).toBe( 'Z802: 2' );
			expect( list[ 1 ].text() ).toBe( 'Z10000: 1' );

			expect( keys[ 1 ].text() ).toContain( 'Most frequent calls (caller → called):' );
			const pairList = keys[ 1 ].findAll( 'ul > li' );
			expect( pairList.length ).toBe( 2 );
			expect( pairList[ 0 ].text() ).toBe( 'Z10000 → Z802: 2' );
			expect( pairList[ 1 ].text() ).toBe( '(top level) → Z10000: 1' );

			expect( keys[ 2 ].text() ).toContain( 'Number of calls:' );
			expect( keys[ 2 ].text() ).toContain( '3' );

			expect( keys[ 3 ].text() ).toContain( 'Number of Functions called:' );
			expect( keys[ 3 ].text() ).toContain( '2' );

			expect( keys[ 4 ].text() ).toContain( 'Calls answered from cache:' );
			expect( keys[ 4 ].text() ).toContain( '1' );

			expect( keys[ 5 ].text() ).toContain( 'Most frequent calls answered from cache (caller → called):' );
			const cachedPairList = keys[ 5 ].findAll( 'ul > li' );
			expect( cachedPairList.length ).toBe( 1 );
			expect( cachedPairList[ 0 ].text() ).toBe( '(top level) → Z10000: 1' );
		} );

		it( 'shows the function calls section with only the cached call count', () => {
			const wrapper = renderFunctionMetadataDialog( {
				metadata: metadata.convertSetToMap( { cachedFunctionCalls: '2' } )
			} );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			expect( sections[ 0 ].find( '.cdx-accordion__header__title' ).text() ).toBe( 'Function calls' );
			const keys = sections[ 0 ].findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 1 );
			expect( keys[ 0 ].text() ).toContain( 'Calls answered from cache:' );
		} );

		it( 'shows only the call count in the summary when the function count is missing', () => {
			const wrapper = renderFunctionMetadataDialog( {
				metadata: metadata.convertSetToMap( {
					functionCallTotal: '5'
				} )
			} );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const summary = sections[ 0 ].find( '.cdx-accordion__header__description' ).text();
			expect( summary ).toContain( '5 calls' );
			expect( summary ).not.toContain( 'Function' );
		} );

		it( 'shows only the function count in the summary when the call count is missing', () => {
			const wrapper = renderFunctionMetadataDialog( {
				metadata: metadata.convertSetToMap( {
					functionCallDistinctFunctions: '1'
				} )
			} );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const summary = sections[ 0 ].find( '.cdx-accordion__header__description' ).text();
			expect( summary ).toContain( '1 Function' );
			expect( summary ).not.toContain( 'call' );
		} );

		it( 'shows no summary when both counts are missing', () => {
			const wrapper = renderFunctionMetadataDialog( {
				metadata: metadata.convertSetToMap( {
					functionCallCounts: [ 'Z6', 'Z802: 2' ]
				} )
			} );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			expect( sections[ 0 ].find( '.cdx-accordion__header__title' ).text() ).toBe( 'Function calls' );
			expect( sections[ 0 ].find( '.cdx-accordion__header__description' ).text() ).toBe( '' );
		} );

		it( 'does not render the function calls section when there are no call counts', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );
			const titles = wrapper.findAll( '.cdx-accordion__header__title' ).map( ( title ) => title.text() );
			expect( titles ).not.toContain( 'Function calls' );
		} );
	} );

	describe( 'with warning metadata', () => {
		beforeEach( () => {
			store.getLabelData = createLabelDataMock( {
				Z591: 'Used a large portion of the available memory.',
				Z591K1: 'memory used',
				Z591K2: 'memory limit',
				Z593: 'Code output discarded: was not valid UTF-8',
				Z593K1: 'total bytes discarded across the run',
				Z593K2: 'first discarded line, lossily converted to UTF-8'
			} );
		} );

		it( 'does not render the warning section when there are no warnings', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataBasic } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			const titles = sections.map( ( section ) => section.find( '.cdx-accordion__header__title' ).text() );

			expect( titles ).not.toContain( 'Warnings' );
		} );

		it( 'does not render the warning section when the list of warnings is empty', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataEmptyWarnings } );

			expect( wrapper.findAllComponents( { name: 'cdx-accordion' } ).length ).toBe( 0 );
		} );

		it( 'renders the warning section', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataWarnings } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const section = sections[ 0 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Warnings' );
			expect( section.find( '.cdx-accordion__header__description' ).text() ).toBe(
				'Used a large portion of the available memory., Code output discarded: was not valid UTF-8'
			);

			// Check content
			const content = section.find( '.cdx-accordion__content' );
			const keys = content.findAll( '.ext-wikilambda-app-function-metadata-item' );
			expect( keys.length ).toBe( 1 );
			expect( keys[ 0 ].text() ).toContain( 'Warnings raised:' );

			// One item per raised warning, each linked to its type
			const warnings = keys[ 0 ].findAll( 'span > ul > li' );
			expect( warnings.length ).toBe( 2 );

			expect( warnings[ 0 ].find( 'a' ).text() ).toBe( 'Used a large portion of the available memory.' );
			expect( warnings[ 0 ].find( 'a' ).attributes().href ).toContain( 'Z591' );
			let args = warnings[ 0 ].findAll( 'ul > li' ).map( ( li ) => li.text() );
			expect( args ).toEqual( [ 'memory used: "480 MiB"', 'memory limit: "512 MiB"' ] );

			expect( warnings[ 1 ].find( 'a' ).text() ).toBe( 'Code output discarded: was not valid UTF-8' );
			expect( warnings[ 1 ].find( 'a' ).attributes().href ).toContain( 'Z593' );
			args = warnings[ 1 ].findAll( 'ul > li' ).map( ( li ) => li.text() );
			expect( args ).toEqual( [
				'total bytes discarded across the run: "1024"',
				'first discarded line, lossily converted to UTF-8: "<button onmouseover="window.location = \'//www.example.com\'">"'
			] );
		} );

		it( 'renders the warning section, but escapes bad stuff', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataWarnings } );
			const section = wrapper.findAllComponents( { name: 'cdx-accordion' } )[ 0 ];

			expect( section.find( '.cdx-accordion__content' ).html() ).not.toContain( '<button' );
		} );

		it( 'renders a warning which is neither in a list nor has a referenced type', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataOddWarnings } );
			const sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 1 );
			const section = sections[ 0 ];

			// Check header
			expect( section.find( '.cdx-accordion__header__title' ).text() ).toBe( 'Warnings' );

			// The warning type is not linked, and there are no arguments to show
			const content = section.find( '.cdx-accordion__content' );
			const warnings = content.findAll( 'span > ul > li' );
			expect( warnings.length ).toBe( 1 );
			expect( warnings[ 0 ].find( 'a' ).exists() ).toBe( false );
			expect( warnings[ 0 ].findAll( 'ul > li' ).length ).toBe( 0 );
		} );

		it( 'does not show the debug hint for warnings alone', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataWarnings } );

			expect( wrapper.findAllComponents( { name: 'cdx-message' } ).length ).toBe( 0 );
		} );
	} );

	describe( 'with nested metadata', () => {
		it( 'renders function call selector correctly', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataNested } );

			// Selector is rendered
			const selector = wrapper.findComponent( { name: 'cdx-select' } );
			expect( selector.exists() ).toBe( true );

			// Displays all nested metadata sets
			const menuItems = selector.vm.menuItems;
			expect( menuItems.length ).toBe( 3 );

			// Check labels from zObjectKey
			expect( menuItems[ 0 ].label ).toBe( 'If (Echo (true), Echo ("is true"), "is false")' );
			expect( menuItems[ 1 ].label ).toBe( 'Echo (true)' );
			// Check label from implementationId
			expect( menuItems[ 2 ].label ).toBe( 'Echo' );
			// Check values calculated from index path
			expect( menuItems[ 0 ].value ).toBe( '0' );
			expect( menuItems[ 1 ].value ).toBe( '0-0' );
			expect( menuItems[ 2 ].value ).toBe( '0-1' );
			// Check state
			expect( menuItems[ 0 ].state ).toBe( 'pass' );
			expect( menuItems[ 1 ].state ).toBe( 'pass' );
			expect( menuItems[ 2 ].state ).toBe( 'fail' );
			// Check icon
			expect( menuItems[ 0 ].icon ).toBe( '<path data-testid="mock-icon-cdxIconSuccess"/>' );
			expect( menuItems[ 1 ].icon ).toBe( '<path data-testid="mock-icon-cdxIconSuccess"/>' );
			expect( menuItems[ 2 ].icon ).toBe( '<path data-testid="mock-icon-cdxIconError"/>' );
			// Check style
			expect( menuItems[ 0 ].style ).toBe( '--menuItemLevel: 1;' );
			expect( menuItems[ 1 ].style ).toBe( '--menuItemLevel: 2;' );
			expect( menuItems[ 2 ].style ).toBe( '--menuItemLevel: 2;' );
		} );

		it( 'selects a child function call', async () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataNested } );
			// Check that the initial metadata path is set correctly
			expect( wrapper.findComponent( { name: 'cdx-select' } ).props( 'selected' ) ).toBe( '0' );

			let sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 2 );

			const selector = wrapper.findComponent( { name: 'cdx-select' } );
			expect( selector.html() ).toContain( 'ext-wikilambda-app-function-metadata-dialog__selected--pass' );
			expect( selector.html() ).not.toContain( 'ext-wikilambda-app-function-metadata-dialog__selected--fail' );
			expect( selector.html() ).toContain( '<bdi>If (Echo (true), Echo ("is true"), "is false")</bdi>' );

			// Select second child
			const selectedId = '0-1';
			selector.vm.$emit( 'update:selected', selectedId );

			// Selector class has changed from pass to fail
			await waitFor( () => {
				expect( selector.html() ).toContain( 'ext-wikilambda-app-function-metadata-dialog__selected--fail' );
			} );

			expect( selector.html() ).not.toContain( 'ext-wikilambda-app-function-metadata-dialog__selected--pass' );
			expect( selector.html() ).toContain( '<bdi>Echo</bdi>' );

			// Metadata body is now reflecting a different metadata set
			sections = wrapper.findAllComponents( { name: 'cdx-accordion' } );
			expect( sections.length ).toBe( 3 );

			// The error message renders as plain text (not HTML), so the text value should show raw characters.
			const errorMessage = sections[ 0 ].findAll( '.ext-wikilambda-app-function-metadata-item' )[ 1 ];
			expect( errorMessage.text() )
				.toContain( '"some error in child function call: <button onmouseover="window.location = \'//www.example.com\'">"' );
			expect( errorMessage.find( 'button' ).exists() ).toBe( false );
		} );

		it( 'flags the function calls which raised warnings in the selector', () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataNestedWarnings } );
			const menuItems = wrapper.findComponent( { name: 'cdx-select' } ).vm.menuItems;
			expect( menuItems.length ).toBe( 3 );

			// The parent function call raised no warnings of its own
			expect( menuItems[ 0 ].state ).toBe( 'pass' );
			expect( menuItems[ 0 ].icon ).toBe( '<path data-testid="mock-icon-cdxIconSuccess"/>' );

			// The first child only raised warnings
			expect( menuItems[ 1 ].state ).toBe( 'warn' );
			expect( menuItems[ 1 ].icon ).toBe( '<path data-testid="mock-icon-cdxIconAlert"/>' );
			expect( menuItems[ 1 ].class ).toContain( 'ext-wikilambda-app-function-metadata-dialog__menu-item--warn' );

			// The second child raised a warning and then failed, so errors take precedence
			expect( menuItems[ 2 ].state ).toBe( 'fail' );
			expect( menuItems[ 2 ].icon ).toBe( '<path data-testid="mock-icon-cdxIconError"/>' );
		} );

		it( 'flags the selected function call which raised warnings', async () => {
			const wrapper = renderFunctionMetadataDialog( { metadata: metadata.metadataNestedWarnings } );
			const selector = wrapper.findComponent( { name: 'cdx-select' } );
			expect( selector.html() ).toContain( 'ext-wikilambda-app-function-metadata-dialog__selected--pass' );

			// Select the child which raised warnings
			selector.vm.$emit( 'update:selected', '0-0' );

			await waitFor( () => {
				expect( selector.html() ).toContain( 'ext-wikilambda-app-function-metadata-dialog__selected--warn' );
			} );
			expect( selector.html() ).not.toContain( 'ext-wikilambda-app-function-metadata-dialog__selected--pass' );
		} );
	} );
} );
