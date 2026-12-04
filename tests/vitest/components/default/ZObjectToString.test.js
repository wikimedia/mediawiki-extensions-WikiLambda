/*!
 * WikiLambda unit test suite for the default ZString component.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { waitFor } from '@testing-library/vue';
import { mount } from '@vue/test-utils';
import Constants from '../../../../resources/ext.wikilambda.app/Constants.js';
import { createGettersWithFunctionsMock } from '../../helpers/getterHelpers.js';
import { createLabelDataMock } from '../../helpers/getterHelpers.js';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import { canonicalToHybrid } from '../../../../resources/ext.wikilambda.app/utils/schemata.js';
import ZObjectToString from '../../../../resources/ext.wikilambda.app/components/types/ZObjectToString.vue';

describe( 'ZObjectToString', () => {
	let store,
		keyPath,
		objectValue;

	/**
	 * Helper function to render ZObjectToString component
	 *
	 * @param {Object} props - Props to pass to the component
	 * @param {Object} options - Additional mount options
	 * @return {Object} Mounted wrapper
	 */
	function renderZObjectToString( props = {}, options = {} ) {
		return mount( ZObjectToString, {
			props: {
				keyPath,
				objectValue,
				edit: false,
				...props
			},
			...options
		} );
	}

	beforeEach( () => {
		// reset props
		keyPath = undefined;
		objectValue = undefined;

		store = useMainStore();
		// Getters
		store.getUserLangCode = 'en';
		store.getUserLangZid = 'Z1002';
		store.getExpectedTypeOfKey = vi.fn().mockImplementation( ( key ) => {
			const types = { Z11K1: 'Z60', Z7K1: 'Z8' };
			return types[ key ] || 'Z1';
		} );
		store.getRendererZid = createGettersWithFunctionsMock( undefined );
		store.getWikidataEntityLabelData = createGettersWithFunctionsMock();
		store.getLabelData = createLabelDataMock( {
			Z42: 'False',
			Z8: 'Function',
			Z60: 'Language',
			Z7K1: 'function',
			Z11: 'Monolingual text',
			Z801: 'Echo',
			Z1002: 'English',
			Z10001: 'And',
			Z999K1: 'argument label',
			Z89: 'HTML Fragment',
			Z6821: 'Fetch Wikidata item'
		} );
	} );

	describe( 'in view and edit mode', () => {
		describe( 'for a terminal string', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z801K1';
				objectValue = { Z1K1: 'Z6', Z6K1: 'the final stringdown' };
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.find( 'span[data-testid=object-to-string-text]' ).exists() ).toBe( true );
				expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).exists() ).toBe( false );
			} );

			it( 'renders the string terminal value', () => {
				const wrapper = renderZObjectToString();
				const stringElement = wrapper.find( 'span[data-testid=object-to-string-text]' );
				expect( stringElement.text() ).toBe( '"the final stringdown"' );
			} );

			it( 'does not labelize the string terminal value if it has a Zid', () => {
				const stringId = { Z1K1: 'Z6', Z6K1: 'Z10001' };
				const wrapper = renderZObjectToString( { objectValue: stringId } );
				const stringElement = wrapper.find( 'span[data-testid=object-to-string-text]' );
				expect( stringElement.text() ).toBe( '"Z10001"' );
			} );

			it( 'renders invalid-zid-shaped strings (e.g. Z0, Z01234) as strings, not links', () => {
				for ( const invalidZid of [ 'Z0', 'Z01234' ] ) {
					const stringId = { Z1K1: 'Z6', Z6K1: invalidZid };
					const wrapper = renderZObjectToString( { objectValue: stringId } );
					expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).exists() ).toBe( false );
					const stringElement = wrapper.find( 'span[data-testid=object-to-string-text]' );
					expect( stringElement.text() ).toBe( `"${ invalidZid }"` );
				}
			} );
		} );

		describe( 'for a terminal reference', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z801K1';
				objectValue = { Z1K1: 'Z9', Z9K1: 'Z42' };
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).exists() ).toBe( true );
				expect( wrapper.find( 'span[data-testid=object-to-string-text]' ).exists() ).toBe( false );
			} );

			it( 'renders the link to referred zobject', () => {
				const wrapper = renderZObjectToString();
				const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
				expect( referenceLink.attributes().href ).toBe( '/view/en/Z42' );
				expect( referenceLink.text() ).toBe( 'False' );
				expect( wrapper.find( '[title]' ).exists() ).toBe( false );
			} );
		} );

		describe( 'for a terminal html fragment', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z801K1';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z89' },
					Z89K1: { Z1K1: 'Z6', Z6K1: '<b>hello</b>' }
				};
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.find( 'span[data-testid=object-to-string-text]' ).exists() ).toBe( false );
				expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).exists() ).toBe( true );
			} );

			it( 'renders the HTML fragment terminal value', () => {
				const wrapper = renderZObjectToString();
				const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
				expect( referenceLink.attributes().href ).toBe( '/view/en/Z89' );
				expect( referenceLink.text() ).toBe( 'HTML Fragment' );
			} );

			it( 'renders the markup icon', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.vm.icon ).toBe( '<path data-testid="mock-icon-cdxIconMarkup"/>' );
			} );
		} );

		describe( 'for a function call with zero arguments', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z801K1';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10001' }
				};
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).exists() ).toBe( true );
				expect( wrapper.find( 'span[data-testid=object-to-string-text]' ).exists() ).toBe( false );
			} );

			it( 'renders the link to called function', () => {
				const wrapper = renderZObjectToString();
				const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
				expect( referenceLink.attributes().href ).toBe( '/view/en/Z10001' );
				expect( referenceLink.text() ).toBe( 'And' );
			} );
		} );

		describe( 'for a function call with arguments', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z801K1';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10001' },
					Z10001K1: { Z1K1: 'Z6', Z6K1: 'first arg' },
					Z10001K2: { Z1K1: 'Z6', Z6K1: 'second arg' }
				};
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).exists() ).toBe( true );
				expect( wrapper.findAll( 'span[data-testid=object-to-string-text]' ) ).toHaveLength( 2 );
			} );

			it( 'renders the link to called function', () => {
				const wrapper = renderZObjectToString();
				const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
				expect( referenceLink.attributes().href ).toBe( '/view/en/Z10001' );
				expect( referenceLink.text() ).toBe( 'And' );
			} );

			it( 'renders comma separated arguments', () => {
				const wrapper = renderZObjectToString();

				const childElements = wrapper.findAllComponents( { name: 'wl-z-object-to-string' } );
				const openParen = wrapper.find( '.ext-wikilambda-app-object-to-string__open-paren' );
				const commaToken = wrapper.find( '.ext-wikilambda-app-object-to-string__comma-token' );
				const closeParen = wrapper.find( '.ext-wikilambda-app-object-to-string__close-paren' );

				expect( childElements.length ).toBe( 3 );
				expect( childElements[ 0 ].text() ).toBe( 'And' );
				expect( childElements[ 1 ].text() ).toBe( '"first arg"' );
				expect( childElements[ 2 ].text() ).toBe( '"second arg"' );

				expect( openParen.exists() ).toBe( true );
				expect( openParen.text() ).toBe( '(' );
				expect( commaToken.element.textContent ).toBe( ', ' );
				expect( closeParen.text() ).toBe( ')' );
			} );

			it( 'renders tokenized wrappers for stable spacing', () => {
				const wrapper = renderZObjectToString();

				expect( wrapper.find( '.ext-wikilambda-app-object-to-string__base-token' ).exists() ).toBe( true );
				expect( wrapper.findAll( '.ext-wikilambda-app-object-to-string__argument-token' ) ).toHaveLength( 2 );
				expect( wrapper.findAll( '.ext-wikilambda-app-object-to-string__comma-token' ) ).toHaveLength( 1 );
			} );

			it( 'preserves separator tokens', () => {
				const wrapper = renderZObjectToString();
				const openParen = wrapper.find( '.ext-wikilambda-app-object-to-string__open-paren' );
				const commaToken = wrapper.find( '.ext-wikilambda-app-object-to-string__comma-token' );
				const closeParen = wrapper.find( '.ext-wikilambda-app-object-to-string__close-paren' );

				expect( openParen.element.textContent ).toBe( '\u00a0( ' );
				expect( commaToken.element.textContent ).toBe( ', ' );
				expect( closeParen.element.textContent ).toBe( '\u00a0)' );
			} );
		} );

		describe( 'for a function call with function id given by a nested function call', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2';
				// Echo( And )( "first arg", "second arg" )
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z801' },
						Z801K1: { Z1K1: 'Z9', Z9K1: 'Z10001' }
					},
					K1: { Z1K1: 'Z6', Z6K1: 'first arg' },
					K2: { Z1K1: 'Z6', Z6K1: 'second arg' }
				};
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.findAll( 'a[data-testid=object-to-string-link]' ) ).toHaveLength( 2 );
				expect( wrapper.findAll( 'span[data-testid=object-to-string-text]' ) ).toHaveLength( 2 );
			} );

			it( 'renders heading function call', () => {
				const wrapper = renderZObjectToString();
				const heading = wrapper.find( '.ext-wikilambda-app-object-to-string__parent' );

				const parentElement = heading.find( '.ext-wikilambda-app-object-to-string__parent' );
				const childElements = heading.findAll( '.ext-wikilambda-app-object-to-string__child' );
				const openParen = heading.find( '.ext-wikilambda-app-object-to-string__open-paren' );
				const closeParen = heading.find( '.ext-wikilambda-app-object-to-string__close-paren' );

				expect( parentElement.text() ).toBe( 'Echo' );
				expect( childElements.length ).toBe( 1 );
				expect( childElements[ 0 ].text() ).toBe( 'And' );
				expect( openParen.text() ).toBe( '(' );
				expect( closeParen.text() ).toBe( ')' );
			} );

			it( 'renders children function call arguments', () => {
				const wrapper = renderZObjectToString();
				const children = wrapper.findAll( '.ext-wikilambda-app-object-to-string__children' );

				expect( children.length ).toBe( 2 );
				const args = children[ 1 ];

				const childElements = args.findAll( '.ext-wikilambda-app-object-to-string__child' );
				const openParen = args.find( '.ext-wikilambda-app-object-to-string__open-paren' );
				const commaToken = args.find( '.ext-wikilambda-app-object-to-string__comma-token' );
				const closeParen = args.find( '.ext-wikilambda-app-object-to-string__close-paren' );

				expect( childElements.length ).toBe( 2 );
				expect( childElements[ 0 ].text() ).toBe( '"first arg"' );
				expect( childElements[ 1 ].text() ).toBe( '"second arg"' );
				expect( openParen.text() ).toBe( '(' );
				expect( commaToken.element.textContent ).toBe( ', ' );
				expect( closeParen.text() ).toBe( ')' );
			} );
		} );

		describe( 'for a function call with function id given by an argument reference', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2';
				// →argument label( "first arg", "second arg" )
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
						Z18K1: { Z1K1: 'Z6', Z6K1: 'Z999K1' }
					},
					K1: { Z1K1: 'Z6', Z6K1: 'first arg' },
					K2: { Z1K1: 'Z6', Z6K1: 'second arg' }
				};
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.findAll( 'a[data-testid=object-to-string-link]' ) ).toHaveLength( 0 );
				expect( wrapper.findAll( 'span[data-testid=object-to-string-text]' ) ).toHaveLength( 3 );
			} );

			it( 'renders heading argument reference', () => {
				const wrapper = renderZObjectToString();
				const heading = wrapper.find( '.ext-wikilambda-app-object-to-string__parent' );

				const stringElement = heading.find( 'span[data-testid=object-to-string-text]' );
				expect( heading.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
				expect( stringElement.text() ).toBe( 'argument label' );
			} );

			it( 'renders children function call arguments', () => {
				const wrapper = renderZObjectToString();
				const children = wrapper.findAll( '.ext-wikilambda-app-object-to-string__children' );

				expect( children.length ).toBe( 1 );
				const args = children[ 0 ];

				const childElements = args.findAll( '.ext-wikilambda-app-object-to-string__child' );
				const openParen = args.find( '.ext-wikilambda-app-object-to-string__open-paren' );
				const commaToken = args.find( '.ext-wikilambda-app-object-to-string__comma-token' );
				const closeParen = args.find( '.ext-wikilambda-app-object-to-string__close-paren' );

				expect( childElements.length ).toBe( 2 );
				expect( childElements[ 0 ].text() ).toBe( '"first arg"' );
				expect( childElements[ 1 ].text() ).toBe( '"second arg"' );
				expect( openParen.text() ).toBe( '(' );
				expect( commaToken.element.textContent ).toBe( ', ' );
				expect( closeParen.text() ).toBe( ')' );
			} );
		} );

		describe( 'for an argument reference', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z801K1';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
					Z18K1: { Z1K1: 'Z6', Z6K1: 'Z999K1' }
				};
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).exists() ).toBe( false );
				expect( wrapper.find( 'span[data-testid=object-to-string-text]' ).exists() ).toBe( true );
			} );

			it( 'renders the link to type', () => {
				const wrapper = renderZObjectToString();
				const stringElement = wrapper.find( 'span[data-testid=object-to-string-text]' );
				expect( stringElement.text() ).toBe( 'argument label' );
			} );

			it( 'renders an icon for an argument reference type with the terminal value', () => {
				const wrapper = renderZObjectToString();
				const stringElement = wrapper.find( 'span[data-testid=object-to-string-text]' );
				expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
				expect( wrapper.vm.icon ).toBe( '<path data-testid="mock-icon-cdxIconFunctionArgument"/>' );
				expect( stringElement.text() ).toBe( 'argument label' );
			} );
		} );

		describe( 'for Wikidata entities', () => {
			let wdReference, wdFetchFunction;

			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z801K1';
				store.getWikidataEntityLabelData = vi.fn().mockImplementation( ( _, id ) => {
					const testLabels = {
						Q42: 'The Answer To The Question',
						L42: 'answer',
						'L42-F1': 'answered',
						P42: 'is answer to'
					};
					return { zid: id, label: ( testLabels[ id ] || id ) };
				} );
			} );

			describe( 'Wikidata items', () => {
				beforeEach( () => {
					wdReference = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6091' },
						Z6091K1: { Z1K1: 'Z6', Z6K1: 'Q42' }
					};
					wdFetchFunction = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6821' },
						Z6821K1: wdReference
					};
				} );

				it( 'renders a link to a Wikidata item', () => {
					objectValue = wdReference;

					const wrapper = renderZObjectToString();
					const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
					expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					expect( referenceLink.attributes().href ).toBe( 'https://www.wikidata.org/wiki/Q42' );
					expect( referenceLink.text() ).toBe( 'The Answer To The Question' );
				} );

				it( 'shows the item ID as a title on the wrapper, not on the link', () => {
					objectValue = wdReference;

					const wrapper = renderZObjectToString();
					const baseToken = wrapper.find( '.ext-wikilambda-app-object-to-string__base-token' );
					const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
					expect( baseToken.attributes().title ).toBe( 'Q42' );
					expect( referenceLink.attributes().title ).toBeUndefined();
					expect( wrapper.find( '.cdx-tooltip' ).exists() ).toBe( false );
				} );

				it( 'renders a fetch function to a Wikidata item', () => {
					objectValue = wdFetchFunction;

					const wrapper = renderZObjectToString();
					const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
					expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					expect( referenceLink.attributes().href ).toBe( 'https://www.wikidata.org/wiki/Q42' );
					expect( referenceLink.text() ).toBe( 'The Answer To The Question' );
				} );
			} );

			describe( 'Wikidata lexemes', () => {
				beforeEach( () => {
					wdReference = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6095' },
						Z6095K1: { Z1K1: 'Z6', Z6K1: 'L42' }
					};
					wdFetchFunction = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6825' },
						Z6825K1: wdReference
					};
				} );

				it( 'renders a link to a Wikidata lexeme', () => {
					objectValue = wdReference;

					const wrapper = renderZObjectToString();
					const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
					expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					expect( referenceLink.attributes().href ).toBe( 'https://www.wikidata.org/wiki/Lexeme:L42' );
					expect( referenceLink.text() ).toBe( 'answer' );
				} );

				it( 'renders a fetch function to a Wikidata lexeme', () => {
					objectValue = wdFetchFunction;

					const wrapper = renderZObjectToString();
					const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
					expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					expect( referenceLink.attributes().href ).toBe( 'https://www.wikidata.org/wiki/Lexeme:L42' );
					expect( referenceLink.text() ).toBe( 'answer' );
				} );
			} );

			describe( 'Wikidata lexeme forms', () => {
				beforeEach( () => {
					wdReference = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6094' },
						Z6094K1: { Z1K1: 'Z6', Z6K1: 'L42-F1' }
					};
					wdFetchFunction = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6824' },
						Z6824K1: wdReference
					};
				} );

				it( 'renders a link to a Wikidata lexeme form', () => {
					objectValue = wdReference;

					const wrapper = renderZObjectToString();
					const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
					expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					expect( referenceLink.attributes().href ).toBe( 'https://www.wikidata.org/wiki/Lexeme:L42#F1' );
					expect( referenceLink.text() ).toBe( 'answered' );
				} );

				it( 'renders a fetch function to a Wikidata lexeme form', () => {
					objectValue = wdFetchFunction;

					const wrapper = renderZObjectToString();
					const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
					expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					expect( referenceLink.attributes().href ).toBe( 'https://www.wikidata.org/wiki/Lexeme:L42#F1' );
					expect( referenceLink.text() ).toBe( 'answered' );
				} );
			} );

			describe( 'Wikidata properties', () => {
				beforeEach( () => {
					wdReference = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6092' },
						Z6092K1: { Z1K1: 'Z6', Z6K1: 'P42' }
					};
					wdFetchFunction = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6822' },
						Z6822K1: wdReference
					};
				} );

				it( 'renders a link to a Wikidata property', () => {
					objectValue = wdReference;

					const wrapper = renderZObjectToString();
					const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
					expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					expect( referenceLink.attributes().href ).toBe( 'https://www.wikidata.org/wiki/Property:P42' );
					expect( referenceLink.text() ).toBe( 'is answer to' );
				} );

				it( 'renders a fetch function to a Wikidata property', () => {
					objectValue = wdFetchFunction;

					const wrapper = renderZObjectToString();
					const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
					expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					expect( referenceLink.attributes().href ).toBe( 'https://www.wikidata.org/wiki/Property:P42' );
					expect( referenceLink.text() ).toBe( 'is answer to' );
				} );
			} );

			describe( 'non-terminal Wikidata entities', () => {
				it( 'falls back to z-object-to-string when reference is non-terminal', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6821' },
						Z6821K1: {
							Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
							Z18K1: { Z1K1: 'Z6', Z6K1: 'Z999K1' }
						}
					};

					const wrapper = renderZObjectToString();

					const parentElement = wrapper.find( '.ext-wikilambda-app-object-to-string__parent' );
					const childElement = wrapper.findAll( '.ext-wikilambda-app-object-to-string__child' )[ 0 ];

					expect( parentElement.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					const functionLink = parentElement.find( 'a[data-testid=object-to-string-link]' );
					expect( functionLink.attributes().href ).toBe( '/view/en/Z6821' );
					expect( functionLink.text() ).toBe( 'Fetch Wikidata item' );

					expect( childElement.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					const argText = childElement.find( 'span[data-testid=object-to-string-text]' );
					expect( argText.exists() ).toBe( true );
					expect( argText.text() ).toBe( 'argument label' );
				} );
			} );

			describe( 'wikidata entities with non-valid ID', () => {
				it( 'shows no link when entity ID is not valid', () => {
					objectValue = {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6821' },
						Z6821K1: {
							Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6091' },
							Z6091K1: { Z1K1: 'Z6', Z6K1: 'bad QID' }
						}
					};

					const wrapper = renderZObjectToString();
					expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
					expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).exists() ).toBe( false );
					const text = wrapper.find( 'span[data-testid=object-to-string-text]' );
					expect( text.exists() ).toBe( true );
					expect( text.text() ).toBe( 'bad QID' );
				} );
			} );
		} );

		describe( 'for a Wikidata statement', () => {
			let wrapper;

			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z42100K1';
				store.getWikidataEntityLabelData = vi.fn().mockImplementation( ( _, id ) => {
					const testLabels = { Q42: 'Douglas Adams', P31: 'instance of', Q5: 'human' };
					return { zid: id, label: testLabels[ id ] };
				} );
				objectValue = canonicalToHybrid( {
					Z1K1: 'Z6003',
					Z6003K1: { Z1K1: 'Z6091', Z6091K1: 'Q42' },
					Z6003K2: { Z1K1: 'Z6092', Z6092K1: 'P31' },
					Z6003K3: { Z1K1: 'Z6091', Z6091K1: 'Q5' },
					Z6003K4: 'Z6042',
					Z6003K5: [ 'Z6007' ],
					Z6003K6: [ 'Z6008' ],
					Z6003K7: 'Z6021'
				} );
			} );

			// A statement left mounted re-renders when a later test changes the store mocks
			afterEach( () => {
				wrapper.unmount();
			} );

			it( 'renders subject, predicate and value separated by dashes', () => {
				wrapper = renderZObjectToString();
				const links = wrapper.findAll( 'a[data-testid=object-to-string-link]' );
				expect( links.map( ( link ) => link.text() ) ).toEqual( [ 'Douglas Adams', 'instance of', 'human' ] );
				expect( links[ 0 ].attributes().href ).toBe( 'https://www.wikidata.org/wiki/Q42' );
				const separators = wrapper.findAll( '.ext-wikilambda-app-object-to-string__statement-separator' );
				expect( separators ).toHaveLength( 2 );
				expect( separators[ 0 ].text() ).toBe( '-' );
			} );

			it( 'does not render the rank, qualifiers, references or claim subtype', () => {
				wrapper = renderZObjectToString();
				expect( wrapper.find( '.ext-wikilambda-app-object-to-string__children' ).exists() ).toBe( false );
				expect( wrapper.findAll( '.ext-wikilambda-app-object-to-string__base-token' ) ).toHaveLength( 3 );
			} );

			it( 'does not fetch the statement as a Wikidata entity', () => {
				wrapper = renderZObjectToString();
				expect( store.fetchZids ).not.toHaveBeenCalledWith( { zids: [ undefined ] } );
			} );

			it( 'renders the rendered value if the statement type has a renderer', async () => {
				store.getRendererZid = vi.fn().mockImplementation( ( type ) => ( type === 'Z6003' ? 'Z123' : undefined ) );
				store.runRenderer = vi.fn().mockResolvedValue( {
					response: {
						[ Constants.Z_RESPONSEENVELOPE_VALUE ]: 'Douglas Adams is a human'
					}
				} );

				wrapper = renderZObjectToString();

				await waitFor( () => {
					const textElement = wrapper.find( 'span[data-testid=object-to-string-text]' );
					expect( textElement.text() ).toBe( 'Douglas Adams is a human' );
				} );
				expect( wrapper.find( '.ext-wikilambda-app-object-to-string__statement-separator' ).exists() ).toBe( false );
			} );
		} );

		describe( 'for Wikifunctions object references', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z40327K2';
				store.getLabelData = createLabelDataMock( {
					Z96: 'Wikifunctions object reference',
					Z801: 'Echo',
					Z802: 'If',
					Z28231: 'ZID of a function'
				} );
			} );

			it( 'renders the logo and a link to the referenced object', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z96' },
					Z96K1: { Z1K1: 'Z6', Z6K1: 'Z802' }
				};

				const wrapper = renderZObjectToString();
				const link = wrapper.find( 'a[data-testid=object-to-string-link]' );
				expect( wrapper.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );
				expect( link.attributes().href ).toBe( '/view/en/Z802' );
				expect( link.text() ).toBe( 'If' );
				expect( wrapper.find( '.ext-wikilambda-app-object-to-string__children' ).exists() ).toBe( false );
			} );

			it( 'fetches the label of the referenced object', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z96' },
					Z96K1: { Z1K1: 'Z6', Z6K1: 'Z802' }
				};

				renderZObjectToString();
				expect( store.fetchZids ).toHaveBeenCalledWith( { zids: [ 'Z802' ] } );
			} );

			it( 'fetches the label again when the referenced object changes', async () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z96' },
					Z96K1: { Z1K1: 'Z6', Z6K1: 'Z802' }
				};

				const wrapper = renderZObjectToString();
				await wrapper.setProps( { objectValue: {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z96' },
					Z96K1: { Z1K1: 'Z6', Z6K1: 'Z801' }
				} } );
				expect( store.fetchZids ).toHaveBeenLastCalledWith( { zids: [ 'Z801' ] } );
			} );

			it( 'does not run the renderer of the type', async () => {
				store.getRendererZid = createGettersWithFunctionsMock( 'Z40974' );
				store.runRenderer = vi.fn().mockResolvedValue( {
					response: { [ Constants.Z_RESPONSEENVELOPE_VALUE ]: 'rendered' }
				} );
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z96' },
					Z96K1: { Z1K1: 'Z6', Z6K1: 'Z802' }
				};

				const wrapper = renderZObjectToString();
				await waitFor( () => expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).text() ).toBe( 'If' ) );
				expect( store.runRenderer ).not.toHaveBeenCalledWith( expect.objectContaining( {
					zobject: expect.objectContaining( { Z1K1: 'Z96' } )
				} ) );
			} );

			it( 'renders no link when the value is not a valid ZID', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z96' },
					Z96K1: { Z1K1: 'Z6', Z6K1: 'not a ZID' }
				};

				const wrapper = renderZObjectToString();
				expect( wrapper.find( 'a[data-testid=object-to-string-link]' ).exists() ).toBe( false );
				expect( wrapper.find( 'span[data-testid=object-to-string-text]' ).text() ).toBe( 'not a ZID' );
				expect( store.fetchZids ).not.toHaveBeenCalled();
			} );

			it( 'renders a call to action when the value is empty, in edit mode', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z96' },
					Z96K1: { Z1K1: 'Z6', Z6K1: '' }
				};

				const wrapper = renderZObjectToString( { edit: true } );
				const button = wrapper.find( 'button[data-testid=object-to-string-link]' );
				expect( button.text() ).toBe( 'Select Wikifunctions object reference' );
			} );

			it( 'renders the logo and the function call that returns the ZID, without the type', () => {
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z96' },
					Z96K1: {
						Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
						Z7K1: { Z1K1: 'Z9', Z9K1: 'Z28231' },
						Z28231K1: { Z1K1: 'Z9', Z9K1: 'Z801' }
					}
				};

				const wrapper = renderZObjectToString();
				const parentElement = wrapper.find( '.ext-wikilambda-app-object-to-string__parent' );
				expect( parentElement.findComponent( { name: 'cdx-icon' } ).exists() ).toBe( true );

				const functionLink = parentElement.find( 'a[data-testid=object-to-string-link]' );
				expect( functionLink.attributes().href ).toBe( '/view/en/Z28231' );
				expect( functionLink.text() ).toBe( 'ZID of a function' );
				expect( wrapper.text() ).toContain( 'Echo' );
				expect( wrapper.find( 'a[href="/view/en/Z96"]' ).exists() ).toBe( false );
			} );
		} );

		describe( 'for any other type', () => {
			beforeEach( () => {
				// Example for fallback behavior: ZMonolingual string object
				keyPath = 'main.Z2K2.Z20K2.Z801K1';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
					Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
					Z11K2: { Z1K1: 'Z6', Z6K1: 'string value' }
				};
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.findAll( 'a[data-testid=object-to-string-link]' ) ).toHaveLength( 2 );
				expect( wrapper.findAll( 'span[data-testid=object-to-string-text]' ) ).toHaveLength( 1 );
			} );

			it( 'renders the link to type', () => {
				const wrapper = renderZObjectToString();
				const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
				expect( referenceLink.attributes().href ).toBe( '/view/en/Z11' );
				expect( referenceLink.text() ).toBe( 'Monolingual text' );
			} );

			it( 'renders the link to referenced argument', () => {
				const wrapper = renderZObjectToString();

				const childElements = wrapper.findAllComponents( { name: 'wl-z-object-to-string' } );
				expect( childElements.length ).toBe( 2 );

				const referenceLink = childElements[ 0 ].find( 'a[data-testid=object-to-string-link]' );
				expect( referenceLink.attributes().href ).toBe( '/view/en/Z1002' );
				expect( referenceLink.text() ).toBe( 'English' );
			} );

			it( 'renders comma separated arguments', () => {
				const wrapper = renderZObjectToString();

				const parentElement = wrapper.find( '.ext-wikilambda-app-object-to-string__parent' );
				const childElements = wrapper.findAll( '.ext-wikilambda-app-object-to-string__child' );
				const openParen = wrapper.find( '.ext-wikilambda-app-object-to-string__open-paren' );
				const commaToken = wrapper.find( '.ext-wikilambda-app-object-to-string__comma-token' );
				const closeParen = wrapper.find( '.ext-wikilambda-app-object-to-string__close-paren' );

				expect( parentElement.text() ).toBe( 'Monolingual text' );
				expect( childElements[ 0 ].text() ).toBe( 'English' );
				expect( childElements[ 1 ].text() ).toBe( '"string value"' );

				expect( openParen.text() ).toBe( '(' );
				expect( commaToken.element.textContent ).toBe( ', ' );
				expect( closeParen.text() ).toBe( ')' );
			} );

			it( 'renders each argument with another ZObjectToString component', () => {
				const wrapper = renderZObjectToString();
				expect( wrapper.findAllComponents( ZObjectToString ) ).toHaveLength( 2 );
			} );

			it( 'renders the rendered value if it has a renderer that succeeds', async () => {
				store.getRendererZid = createGettersWithFunctionsMock( 'Z123' );
				store.runRenderer = vi.fn().mockResolvedValue( {
					response: {
						[ Constants.Z_RESPONSEENVELOPE_VALUE ]: 'Rendered Value'
					}
				} );

				const wrapper = renderZObjectToString();

				expect( store.runRenderer ).toHaveBeenCalled();

				// Wait for renderer to complete and display the rendered value
				await waitFor( () => {
					const textElement = wrapper.find( 'span[data-testid=object-to-string-text]' );
					expect( textElement.text() ).toBe( 'Rendered Value' );
				} );

			} );

			it( 'renders each argument with another ZObjectToString component if the renderer API call fails', async () => {
				store.getRendererZid = createGettersWithFunctionsMock( 'Z123' );
				store.runRenderer = vi.fn().mockRejectedValue( new Error( 'Renderer failed' ) );

				const wrapper = renderZObjectToString();

				// Renderer should have been called
				expect( store.runRenderer ).toHaveBeenCalled();

				// When renderer fails, should fall back to rendering child components
				await waitFor( () => {
					expect( wrapper.findAllComponents( ZObjectToString ) ).toHaveLength( 2 );
				} );

			} );

			it( 'renders each argument with another ZObjectToString component if it has a renderer that returns an invalid response', async () => {
				store.getRendererZid = createGettersWithFunctionsMock( 'Z123' );
				store.runRenderer = vi.fn().mockResolvedValue( {
					response: {
						[ Constants.Z_RESPONSEENVELOPE_VALUE ]: Constants.Z_VOID
					}
				} );

				const wrapper = renderZObjectToString();

				// Renderer should have been called
				expect( store.runRenderer ).toHaveBeenCalled();
				// When renderer returns invalid response, should fall back to rendering child components
				await waitFor( () => {
					expect( wrapper.findAllComponents( ZObjectToString ) ).toHaveLength( 2 );
				} );
			} );
		} );
	} );

	describe( 'with empty values', () => {
		describe( 'for a terminal empty reference language', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z801K1.Z11K1';
				objectValue = { Z1K1: 'Z9', Z9K1: '' };
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();

				expect( wrapper.find( 'button[data-testid=object-to-string-link]' ).exists() ).toBe( true );
				expect( wrapper.find( 'span[data-testid=object-to-string-text]' ).exists() ).toBe( false );
			} );

			it( 'in edit mode: renders the call to action button to select the referred zobject', () => {
				const wrapper = renderZObjectToString( { edit: true } );

				const referenceButton = wrapper.find( 'button[data-testid=object-to-string-link]' );
				const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
				expect( referenceButton.text() ).toEqual( 'Select Language' );
				expect( referenceLink.exists() ).toBe( false );
			} );

			it( 'in read mode: renders the button to the referred zobject', () => {
				const wrapper = renderZObjectToString();

				const referenceButton = wrapper.find( 'button[data-testid=object-to-string-link]' );
				const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );
				expect( referenceButton.text() ).toEqual( 'Language' );
				expect( referenceLink.exists() ).toBe( false );
			} );

			it( 'triggers an expand event when clicking the link', async () => {
				const wrapper = renderZObjectToString( { edit: true } );

				const link = wrapper.find( '.ext-wikilambda-app-object-to-string__blank' );
				link.trigger( 'click' );
				await waitFor( () => expect( wrapper.emitted( 'expand' ) ).toBeTruthy() );
			} );
		} );

		describe( 'for a function call with an empty function', () => {
			beforeEach( () => {
				keyPath = 'main.Z2K2.Z20K2.Z801K1';
				objectValue = {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
					Z7K1: { Z1K1: 'Z9', Z9K1: '' }
				};
			} );

			it( 'renders without errors', () => {
				const wrapper = renderZObjectToString();

				expect( wrapper.find( 'button[data-testid=object-to-string-link]' ).exists() ).toBe( true );
				expect( wrapper.find( 'span[data-testid=object-to-string-text]' ).exists() ).toBe( false );
			} );

			it( 'in edit mode: renders the call to action button to select a function', () => {
				const wrapper = renderZObjectToString( { edit: true } );

				const referenceButton = wrapper.find( 'button[data-testid=object-to-string-link]' );
				const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );

				expect( referenceButton.text() ).toEqual( 'Select Function' );
				expect( referenceLink.exists() ).toBe( false );
			} );

			it( 'in read mode: renders the button to function', () => {
				const wrapper = renderZObjectToString();

				const referenceButton = wrapper.find( 'button[data-testid=object-to-string-link]' );
				const referenceLink = wrapper.find( 'a[data-testid=object-to-string-link]' );

				expect( referenceButton.text() ).toEqual( 'Function' );
				expect( referenceLink.exists() ).toBe( false );
			} );

			it( 'triggers an expand event when clicking the link', async () => {
				const wrapper = renderZObjectToString();

				const link = wrapper.find( '.ext-wikilambda-app-object-to-string__blank' );
				link.trigger( 'click' );
				await waitFor( () => expect( wrapper.emitted( 'expand' ) ).toBeTruthy() );
			} );
		} );
	} );

	describe( 'in plain mode', () => {
		beforeEach( () => {
			keyPath = 'main.Z2K2.Z20K2.Z801K1';
		} );

		it( 'shows the function and its arguments as text, without links', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10001' },
				Z10001K1: { Z1K1: 'Z9', Z9K1: 'Z42' },
				Z10001K2: { Z1K1: 'Z6', Z6K1: 'second arg' }
			};

			const wrapper = renderZObjectToString( { plain: true } );

			expect( wrapper.find( 'a' ).exists() ).toBe( false );
			const labels = wrapper.findAll( '.ext-wikilambda-app-object-to-string__label' );
			expect( labels.map( ( label ) => label.text() ) ).toEqual( [ 'And', 'False' ] );
			expect( wrapper.text() ).toContain( '"second arg"' );
		} );

		it( 'shows an empty value as text, not as a button', () => {
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: '' }
			};

			const wrapper = renderZObjectToString( { plain: true } );

			expect( wrapper.find( 'button' ).exists() ).toBe( false );
			const label = wrapper.find( '.ext-wikilambda-app-object-to-string__label--blank' );
			expect( label.text() ).toBe( 'Function' );
		} );
	} );
} );
