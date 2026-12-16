/*!
 * WikiLambda unit test suite for the ModeSelector component and related files.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { waitFor } from '@testing-library/vue';
import { mount, shallowMount } from '@vue/test-utils';
import { ref } from 'vue';
import { createGettersWithFunctionsMock, createLabelDataMock } from '../../helpers/getterHelpers.js';
import Constants from '../../../../resources/ext.wikilambda.app/Constants.js';
import LabelData from '../../../../resources/ext.wikilambda.app/store/classes/LabelData.js';
import useMainStore from '../../../../resources/ext.wikilambda.app/store/index.js';
import ModeSelector from '../../../../resources/ext.wikilambda.app/components/base/ModeSelector.vue';

const mockLabels = {
	Z18: 'Argument reference',
	Z7: 'Function call',
	Z11: 'Monolingual text',
	Z60: 'Natural language',
	Z1: 'Object',
	Z9: 'Reference',
	Z6: 'String'
};

describe( 'ModeSelector', () => {
	let store,
		keyPath,
		objectValue;

	// ZObjectKeyValue provides the label of the key that the menu belongs to
	const globalOptions = { provide: { keyLabel: ref( LabelData.fromString( 'Item 1' ) ) } };

	/**
	 * Helper function to render ModeSelector component
	 *
	 * @param {Object} props - Props to pass to the component
	 * @param {Object} options - Additional mount options
	 * @return {Object} Mounted wrapper
	 */
	function renderModeSelector( props = {}, options = {} ) {
		const defaultProps = {
			edit: true
		};
		return shallowMount( ModeSelector, { props: { ...defaultProps, ...props }, global: globalOptions, ...options } );
	}

	/**
	 * Helper function to fully render ModeSelector component (not shallow)
	 *
	 * @param {Object} props - Props to pass to the component
	 * @param {Object} options - Additional mount options
	 * @return {Object} Mounted wrapper
	 */
	function renderModeSelectorFull( props = {}, options = {} ) {
		const defaultProps = {
			edit: true
		};
		return mount( ModeSelector, { props: { ...defaultProps, ...props }, global: globalOptions, ...options } );
	}

	beforeEach( () => {
		// reset props
		keyPath = undefined;
		objectValue = undefined;
		store = useMainStore();
		// Getters
		store.getLabelData = createLabelDataMock( mockLabels );
		store.getParentListCount = createGettersWithFunctionsMock( 1 );
		store.isCustomEnum = createGettersWithFunctionsMock( false );
	} );

	describe( 'basic rendering', () => {
		beforeEach( () => {
			keyPath = 'main.Z2K2';
			objectValue = { Z1K1: 'Z9', Z9K1: 'Z11' };
		} );

		it( 'renders without errors', () => {
			const wrapper = renderModeSelector( {
				keyPath,
				objectValue
			} );

			expect( wrapper.find( 'div' ).exists() ).toBe( true );
		} );

		it( 'renders the menu button', () => {
			const wrapper = renderModeSelectorFull( {
				keyPath,
				objectValue
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu' } );
			const toggleButton = wrapper.findComponent( { name: 'cdx-button' } );

			expect( menu.exists() ).toBe( true );
			expect( toggleButton.exists() ).toBe( true );
		} );

		it( 'names the menu button after its key', () => {
			const wrapper = renderModeSelectorFull( {
				keyPath,
				objectValue
			} );

			const toggleButton = wrapper.findComponent( { name: 'cdx-button' } );
			expect( toggleButton.attributes( 'aria-label' ) ).toBe( 'Change what kind of Object "Item 1" is: ' +
				'a reference to an existing Object, an inline literal definition, or a function call' );
		} );

		it( 'names the menu button without a key label outside a key', () => {
			// No ZObjectKeyValue provides a key label
			const wrapper = renderModeSelectorFull( { keyPath, objectValue }, { global: {} } );

			const toggleButton = wrapper.findComponent( { name: 'cdx-button' } );
			expect( toggleButton.attributes( 'aria-label' ) ).toBe( 'Change what kind of Object this is: ' +
				'a reference to an existing Object, an inline literal definition, or a function call' );
		} );

		it( 'opens the menu when button is clicked', async () => {
			// isVisible() reads the computed style, which needs the element in the document
			const wrapper = renderModeSelectorFull( {
				keyPath,
				objectValue
			}, { attachTo: document.body } );

			const menu = wrapper.get( '.cdx-menu' );
			expect( menu.exists() ).toBe( true );
			expect( menu.isVisible() ).toBe( false );

			const button = wrapper.findComponent( { name: 'cdx-button' } );
			button.trigger( 'click' );

			// Wait for the next tick to ensure the menu is updated
			await wrapper.vm.$nextTick();

			// Wait for the menu to become visible
			await waitFor( () => {
				expect( menu.exists() ).toBe( true );
				expect( menu.isVisible() ).toBe( true );
			} );

			wrapper.unmount();
		} );
	} );

	describe( 'it displays the correct options in the selector dropdown', () => {
		it( 'if a literal type is selected and its type is bound', () => {
			keyPath = 'main.Z2K2.Z11K2';
			objectValue = { Z1K1: 'Z6', Z6K1: 'some string' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_STRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems[ 0 ].items.length ).toBe( 3 );
			expect( menu.vm.menuItems[ 0 ].items[ 0 ].value ).toBe( 'Z7' );
			expect( menu.vm.menuItems[ 0 ].items[ 1 ].value ).toBe( 'Z6' );
			expect( menu.vm.menuItems[ 0 ].items[ 2 ].value ).toBe( 'Z9' );
		} );

		it( 'if a literal type is selected and its type is unbound', () => {
			keyPath = 'main.Z2K2';
			objectValue = { Z1K1: 'Z6', Z6K1: 'some string' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_OBJECT
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems[ 0 ].items.length ).toBe( 4 );
			expect( menu.vm.menuItems[ 0 ].items[ 0 ].value ).toBe( 'Z7' );
			expect( menu.vm.menuItems[ 0 ].items[ 1 ].value ).toBe( 'Z1' );
			expect( menu.vm.menuItems[ 0 ].items[ 2 ].value ).toBe( 'Z6' );
			expect( menu.vm.menuItems[ 0 ].items[ 3 ].value ).toBe( 'Z9' );
		} );

		it( 'if the type selector is inside a composition', () => {
			keyPath = 'main.Z2K2.Z14K2.Z10001K1.Z11K2';
			objectValue = { Z1K1: 'Z6', Z6K1: 'some string' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_STRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems[ 0 ].items.length ).toBe( 4 );
			expect( menu.vm.menuItems[ 0 ].items[ 0 ].value ).toBe( 'Z18' );
			expect( menu.vm.menuItems[ 0 ].items[ 1 ].value ).toBe( 'Z7' );
			expect( menu.vm.menuItems[ 0 ].items[ 2 ].value ).toBe( 'Z6' );
			expect( menu.vm.menuItems[ 0 ].items[ 3 ].value ).toBe( 'Z9' );
		} );

		it( 'if the type selected is a resolver type, shows the bound type if there is one', () => {
			keyPath = 'main.Z2K2.Z11K2';
			objectValue = { Z1K1: 'Z9', Z9K1: '' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_STRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems[ 0 ].items.length ).toBe( 3 );
			expect( menu.vm.menuItems[ 0 ].items[ 0 ].value ).toBe( 'Z7' );
			expect( menu.vm.menuItems[ 0 ].items[ 1 ].value ).toBe( 'Z6' );
			expect( menu.vm.menuItems[ 0 ].items[ 2 ].value ).toBe( 'Z9' );
		} );

		it( 'displays no literal option for wikidata entities, only function call', () => {
			keyPath = 'main.Z2K2.Z10001K1';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6825' },
				Z6825K1: {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6095' },
					Z6095K1: { Z1K1: 'Z6', Z6K1: 'L42' }
				}
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_WIKIDATA_LEXEME
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 2 );
			expect( menu.vm.menuItems[ 0 ].items.length ).toBe( 1 );
			expect( menu.vm.menuItems[ 0 ].items[ 0 ].value ).toBe( 'Z7' );
		} );

		it( 'displays no literal option for wikidata entities, only function call or argument reference if applicable', () => {
			keyPath = 'main.Z2K2.Z14K2.Z10001K1';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6825' },
				Z6825K1: {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6095' },
					Z6095K1: { Z1K1: 'Z6', Z6K1: 'L42' }
				}
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_WIKIDATA_LEXEME
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 2 );
			expect( menu.vm.menuItems[ 0 ].items.length ).toBe( 2 );
			expect( menu.vm.menuItems[ 0 ].items[ 0 ].value ).toBe( 'Z18' );
			expect( menu.vm.menuItems[ 0 ].items[ 1 ].value ).toBe( 'Z7' );
		} );

		it( 'displays function call and literal for wikidata references', () => {
			keyPath = 'main.Z2K2.Z10001K1';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6095' },
				Z6095K1: { Z1K1: 'Z6', Z6K1: 'L42' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_WIKIDATA_REFERENCE_LEXEME
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems[ 0 ].items.length ).toBe( 2 );
			expect( menu.vm.menuItems[ 0 ].items[ 0 ].value ).toBe( 'Z7' );
			expect( menu.vm.menuItems[ 0 ].items[ 1 ].value ).toBe( Constants.Z_WIKIDATA_REFERENCE_LEXEME );
		} );

		it( 'displays literals and resolvers for wikidata entity with unbound parent type', () => {
			keyPath = 'main.Z2K2';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: 'Z6825' },
				Z6825K1: {
					Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6095' },
					Z6095K1: { Z1K1: 'Z6', Z6K1: 'L42' }
				}
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_OBJECT
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems[ 0 ].items.length ).toBe( 3 );
			expect( menu.vm.menuItems[ 0 ].items[ 0 ].value ).toBe( 'Z7' );
			expect( menu.vm.menuItems[ 0 ].items[ 1 ].value ).toBe( 'Z1' );
			expect( menu.vm.menuItems[ 0 ].items[ 2 ].value ).toBe( 'Z9' );
		} );

		it( 'displays literals and resolvers for wikidata reference with unbound parent type', () => {
			keyPath = 'main.Z2K2';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z6095' },
				Z6095K1: { Z1K1: 'Z6', Z6K1: 'L42' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_OBJECT
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems[ 0 ].items.length ).toBe( 4 );
			expect( menu.vm.menuItems[ 0 ].items[ 0 ].value ).toBe( 'Z7' );
			expect( menu.vm.menuItems[ 0 ].items[ 1 ].value ).toBe( 'Z1' );
			expect( menu.vm.menuItems[ 0 ].items[ 2 ].value ).toBe( Constants.Z_WIKIDATA_REFERENCE_LEXEME );
			expect( menu.vm.menuItems[ 0 ].items[ 3 ].value ).toBe( 'Z9' );
			expect( menu.vm.menuItems[ 0 ].items[ 3 ].value ).toBe( 'Z9' );
		} );

		it( 'does not display types in EXCLUDE_FROM_LITERAL_MODE_SELECTION in the literal options', () => {
			keyPath = 'main.Z2K2';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z8' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			const literalOptions = menu.vm.menuItems[ 0 ].items.filter( ( item ) => item.type === Constants.Z_FUNCTION );
			expect( literalOptions.length ).toBe( 0 );
		} );
	} );

	describe( 'set mode', () => {
		it( 'does not emit set-type when selected is same as current', async () => {
			keyPath = 'main.Z2K2.Z11K2';
			objectValue = { Z1K1: 'Z9', Z9K1: '' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_STRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.Z_REFERENCE );
			await waitFor( () => expect( wrapper.emitted() ).not.toHaveProperty( 'set-type' ) );
		} );

		it( 'emit set-type when selected is not same as current', async () => {
			keyPath = 'main.Z2K2.Z11K2';
			objectValue = { Z1K1: 'Z9', Z9K1: '' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_STRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.Z_STRING );
			await waitFor( () => expect( wrapper.emitted() ).toHaveProperty( 'set-type' ) );
		} );
	} );

	describe( 'for list items', () => {
		beforeEach( () => {
			store.getParentListCount = createGettersWithFunctionsMock( 3 );
		} );

		it( 'shows delete action as the last item', () => {
			keyPath = 'main.Z2K2.Z31K1.2';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
				Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
				Z11K2: { Z1K1: 'Z6', Z6K1: 'second' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 4 );
			expect( menu.vm.menuItems.at( -1 ).items[ 0 ].value ).toEqual( Constants.LIST_MENU_OPTIONS.DELETE_ITEM );
		} );

		it( 'emits delete-list-item event when selecting delete menu option', async () => {
			keyPath = 'main.Z2K2.Z31K1.2';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
				Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
				Z11K2: { Z1K1: 'Z6', Z6K1: 'second' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.DELETE_ITEM );
			await waitFor( () => expect( wrapper.emitted() ).toHaveProperty( 'delete-list-item' ) );
		} );

		it( 'shows enabled move-before and move-after menu options', () => {
			keyPath = 'main.Z2K2.Z31K1.2';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
				Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
				Z11K2: { Z1K1: 'Z6', Z6K1: 'second' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 4 );
			expect( menu.vm.menuItems[ 1 ].items[ 0 ].value ).toEqual( Constants.LIST_MENU_OPTIONS.MOVE_BEFORE );
			expect( menu.vm.menuItems[ 1 ].items[ 0 ].disabled ).toBe( false );
			expect( menu.vm.menuItems[ 1 ].items[ 1 ].value ).toEqual( Constants.LIST_MENU_OPTIONS.MOVE_AFTER );
			expect( menu.vm.menuItems[ 1 ].items[ 1 ].disabled ).toBe( false );
		} );

		it( 'shows disabled move-before for the first item', () => {
			keyPath = 'main.Z2K2.Z31K1.1';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
				Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
				Z11K2: { Z1K1: 'Z6', Z6K1: 'first' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 4 );
			expect( menu.vm.menuItems[ 1 ].items[ 0 ].value ).toEqual( Constants.LIST_MENU_OPTIONS.MOVE_BEFORE );
			expect( menu.vm.menuItems[ 1 ].items[ 0 ].disabled ).toBe( true );
			expect( menu.vm.menuItems[ 1 ].items[ 1 ].value ).toEqual( Constants.LIST_MENU_OPTIONS.MOVE_AFTER );
			expect( menu.vm.menuItems[ 1 ].items[ 1 ].disabled ).toBe( false );
		} );

		it( 'shows disabled move-after for the last item', () => {
			keyPath = 'main.Z2K2.Z31K1.3';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
				Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
				Z11K2: { Z1K1: 'Z6', Z6K1: 'third' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 4 );
			expect( menu.vm.menuItems[ 1 ].items[ 0 ].value ).toEqual( Constants.LIST_MENU_OPTIONS.MOVE_BEFORE );
			expect( menu.vm.menuItems[ 1 ].items[ 0 ].disabled ).toBe( false );
			expect( menu.vm.menuItems[ 1 ].items[ 1 ].value ).toEqual( Constants.LIST_MENU_OPTIONS.MOVE_AFTER );
			expect( menu.vm.menuItems[ 1 ].items[ 1 ].disabled ).toBe( true );
		} );

		it( 'emits move-before event when selecting move-before menu option', async () => {
			keyPath = 'main.Z2K2.Z31K1.2';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
				Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
				Z11K2: { Z1K1: 'Z6', Z6K1: 'second' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.MOVE_BEFORE );
			await waitFor( () => expect( wrapper.emitted() ).toHaveProperty( 'move-before' ) );
		} );

		it( 'emits move-after event when selecting move-after menu option', async () => {
			keyPath = 'main.Z2K2.Z31K1.2';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
				Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
				Z11K2: { Z1K1: 'Z6', Z6K1: 'second' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.MOVE_AFTER );
			await waitFor( () => expect( wrapper.emitted() ).toHaveProperty( 'move-after' ) );
		} );

		it( 'does only show delete menu option if list is a multilingual string list', () => {
			keyPath = 'main.Z2K2.Z12K1.2';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z11' },
				Z11K1: { Z1K1: 'Z9', Z9K1: 'Z1002' },
				Z11K2: { Z1K1: 'Z6', Z6K1: 'second' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 2 );
			expect( menu.vm.menuItems.at( -1 ).items[ 0 ].value ).toEqual( Constants.LIST_MENU_OPTIONS.DELETE_ITEM );
		} );
	} );

	describe( 'clipboard options', () => {
		beforeEach( () => {
			keyPath = 'main.Z2K2.Z20K3';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: 'Z801' },
				Z801K1: { Z1K1: 'Z6', Z6K1: 'foo' }
			};
		} );

		it( 'shows copy and paste clipboard options', () => {
			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_FUNCTION_CALL
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 2 );

			const clipboadGroup = menu.vm.menuItems[ 1 ];

			expect( clipboadGroup.items.length ).toBe( 2 );
			expect( clipboadGroup.items[ 0 ] ).toEqual( {
				icon: '<path data-testid="mock-icon-cdxIconCopy"/>',
				label: 'Copy to clipboard',
				value: 'copy'
			} );
			expect( clipboadGroup.items[ 1 ] ).toEqual( {
				icon: '<path data-testid="mock-icon-cdxIconPaste"/>',
				label: 'Paste from clipboard',
				value: 'paste'
			} );
		} );

		it( 'emits copy event when selecting copy menu option', async () => {
			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_FUNCTION_CALL
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.COPY_CLIPBOARD );
			await waitFor( () => expect( wrapper.emitted() ).toHaveProperty( 'copy' ) );
		} );

		it( 'shows clipboard dialog when selecting paste menu option', async () => {
			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_FUNCTION_CALL
			} );

			const dialog = wrapper.findComponent( { name: 'wl-clipboard-dialog' } );
			expect( dialog.props( 'open' ) ).toBe( false );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.PASTE_CLIPBOARD );

			await waitFor( () => expect( dialog.props( 'open' ) ).toBe( true ) );
		} );

		it( 'closes clipboard dialog when it emits close-dialog event', async () => {
			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_FUNCTION_CALL
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			const dialog = wrapper.findComponent( { name: 'wl-clipboard-dialog' } );

			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.PASTE_CLIPBOARD );

			await waitFor( () => expect( dialog.props( 'open' ) ).toBe( true ) );

			dialog.vm.$emit( 'close-dialog' );

			await waitFor( () => expect( dialog.props( 'open' ) ).toBe( false ) );
		} );

		it( 'cleans the value and throws set-value event when clipboard dialog emits paste event', async () => {
			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_FUNCTION_CALL
			} );

			const clipboardItem = { Z1K1: 'Z6', Z6K1: 'some dirty value' };
			const cleanItem = { Z1K1: 'Z6', Z6K1: 'some clean value' };

			store.cleanClipboardItem = vi.fn().mockReturnValue( cleanItem );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			const dialog = wrapper.findComponent( { name: 'wl-clipboard-dialog' } );

			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.PASTE_CLIPBOARD );

			await waitFor( () => expect( dialog.props( 'open' ) ).toBe( true ) );

			dialog.vm.$emit( 'paste', { value: clipboardItem } );

			await waitFor( () => expect( dialog.props( 'open' ) ).toBe( false ) );
			expect( store.cleanClipboardItem ).toHaveBeenCalledWith( clipboardItem, keyPath );
			expect( wrapper.emitted() ).toHaveProperty( 'set-value', [ [ {
				keyPath: [],
				value: cleanItem
			} ] ] );
		} );
	} );

	describe( 'add local argument to function call', () => {
		it( 'does not show add argument option if function call function is referenced', () => {
			keyPath = 'main.Z2K2.Z7K1';
			objectValue = { Z1K1: 'Z9', Z9K1: 'Z10000' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 2 );
		} );

		it( 'shows add argument option if function call function is a function call', () => {
			keyPath = 'main.Z2K2.Z7K1';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems[ 1 ].items.at( -1 ).value ).toBe( 'add-arg' );
		} );

		it( 'shows add argument option if function call function is an argument reference', () => {
			keyPath = 'main.Z2K2.Z7K1';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z18' },
				Z18K1: { Z1K1: 'Z6', Z6K1: 'Z10000K1' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems[ 1 ].items.at( -1 ).value ).toBe( 'add-arg' );
		} );

		it( 'emits add-arg event when selecting add-arg menu option', async () => {
			keyPath = 'main.Z2K2.Z7K1';
			objectValue = {
				Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
				Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' }
			};

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.ADD_ARG );
			await waitFor( () => expect( wrapper.emitted() ).toHaveProperty( 'add-arg' ) );
		} );
	} );

	describe( 'delete local argument from function call', () => {
		it( 'does not show delete argument option if key is global', () => {
			keyPath = 'main.Z2K2.Z10000K1';
			objectValue = { Z1K1: 'Z6', Z6K1: 'some arg' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.length ).toBe( 2 );
		} );

		it( 'shows delete argument option if key is local', () => {
			keyPath = 'main.Z2K2.K1';
			objectValue = { Z1K1: 'Z6', Z6K1: 'some arg' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			expect( menu.vm.menuItems.at( -1 ).items.at( -1 ).value ).toBe( 'delete-arg' );
		} );

		it( 'emits add-arg event when selecting add-arg menu option', async () => {
			keyPath = 'main.Z2K2.K1';
			objectValue = { Z1K1: 'Z6', Z6K1: 'some arg' };

			const wrapper = renderModeSelector( {
				keyPath,
				objectValue,
				expectedType: Constants.Z_MONOLINGUALSTRING
			} );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.DELETE_ARG );
			await waitFor( () => expect( wrapper.emitted() ).toHaveProperty( 'delete-arg' ) );
		} );
	} );

	describe( 'try function call on Wikifunctions', () => {
		const fragmentPath = 'abstractwiki.sections.Q8776414.fragments.1';
		const callLink = '/view/en/Z10000?call=%7B%7D';
		const functionCall = {
			Z1K1: { Z1K1: 'Z9', Z9K1: 'Z7' },
			Z7K1: { Z1K1: 'Z9', Z9K1: 'Z10000' }
		};

		function getMenuItems( wrapper ) {
			return wrapper.findComponent( { name: 'cdx-menu-button' } ).vm.menuItems;
		}

		function findTryItem( wrapper ) {
			const items = getMenuItems( wrapper ).flatMap( ( group ) => group.items );
			return items.find( ( item ) => item.value === Constants.LIST_MENU_OPTIONS.TRY_FUNCTION_CALL );
		}

		async function openMenu( wrapper, event = 'click' ) {
			await wrapper.find( '[data-testid="mode-selector-button"]' ).trigger( event );
		}

		/**
		 * Opens the menu and checks that it has no try option and that
		 * it does not build the link.
		 *
		 * @param {Object} wrapper
		 */
		async function expectNoTryItem( wrapper ) {
			await openMenu( wrapper );

			expect( findTryItem( wrapper ) ).toBeUndefined();
			expect( store.getFunctionCallLink ).not.toHaveBeenCalled();
		}

		beforeEach( () => {
			keyPath = `${ fragmentPath }.Z444K1`;
			objectValue = functionCall;
			store.getFunctionCallLink = vi.fn().mockReturnValue( callLink );
		} );

		it( 'does not build the link before the menu opens', () => {
			const wrapper = renderModeSelector( { keyPath, objectValue } );

			expect( findTryItem( wrapper ) ).toBeUndefined();
			expect( store.getFunctionCallLink ).not.toHaveBeenCalled();
		} );

		it( 'shows the try option after paste in the clipboard group when the menu opens and there is a link', async () => {
			const wrapper = renderModeSelector( { keyPath, objectValue } );

			await openMenu( wrapper );

			const clipboardGroup = getMenuItems( wrapper ).at( -1 );
			expect( clipboardGroup.label ).toBe( 'Clipboard options' );
			expect( clipboardGroup.items.map( ( item ) => item.value ) ).toEqual( [
				Constants.LIST_MENU_OPTIONS.COPY_CLIPBOARD,
				Constants.LIST_MENU_OPTIONS.PASTE_CLIPBOARD,
				Constants.LIST_MENU_OPTIONS.TRY_FUNCTION_CALL
			] );

			const tryItem = clipboardGroup.items.at( -1 );
			expect( tryItem.value ).toBe( Constants.LIST_MENU_OPTIONS.TRY_FUNCTION_CALL );
			expect( tryItem.label ).toBe( 'Try on Wikifunctions' );
			expect( tryItem.icon ).toBe( '<path data-testid="mock-icon-cdxIconLinkExternal"/>' );
			expect( tryItem.url ).toBeUndefined();
			expect( tryItem.disabled ).toBeUndefined();
			expect( store.getFunctionCallLink ).toHaveBeenCalledWith( keyPath );
		} );

		it( 'keeps the delete option last for a function call in a list', async () => {
			store.getParentListCount = createGettersWithFunctionsMock( 3 );
			keyPath = `${ fragmentPath }.Z444K2.2`;
			const wrapper = renderModeSelector( { keyPath, objectValue } );

			await openMenu( wrapper );

			const groups = getMenuItems( wrapper );
			expect( groups.at( -2 ).items.at( -1 ).value ).toBe( Constants.LIST_MENU_OPTIONS.TRY_FUNCTION_CALL );
			expect( groups.at( -1 ).items.map( ( item ) => item.value ) ).toEqual( [
				Constants.LIST_MENU_OPTIONS.DELETE_ITEM
			] );
		} );

		it( 'checks the link when the menu opens with the keyboard', async () => {
			const wrapper = renderModeSelector( { keyPath, objectValue } );

			await openMenu( wrapper, 'keydown' );

			expect( findTryItem( wrapper ) ).toBeDefined();
			expect( store.getFunctionCallLink ).toHaveBeenCalledWith( keyPath );
		} );

		it( 'does not show the try option when there is no link', async () => {
			store.getFunctionCallLink = vi.fn().mockReturnValue( null );
			const wrapper = renderModeSelector( { keyPath, objectValue } );

			await openMenu( wrapper );

			expect( findTryItem( wrapper ) ).toBeUndefined();
			expect( store.getFunctionCallLink ).toHaveBeenCalledWith( keyPath );
		} );

		it( 'does not show the try option outside of an abstract fragment', async () => {
			const wrapper = renderModeSelector( { keyPath: 'main.Z2K2.Z444K1', objectValue } );

			await expectNoTryItem( wrapper );
		} );

		it( 'does not show the try option for a string', async () => {
			const wrapper = renderModeSelector( {
				keyPath,
				objectValue: { Z1K1: 'Z6', Z6K1: 'some string' }
			} );

			await expectNoTryItem( wrapper );
		} );

		it( 'does not show the try option for a reference', async () => {
			const wrapper = renderModeSelector( {
				keyPath,
				objectValue: { Z1K1: 'Z9', Z9K1: 'Z10000' }
			} );

			await expectNoTryItem( wrapper );
		} );

		it( 'does not show the try option for a function call in an object type key', async () => {
			const wrapper = renderModeSelector( { keyPath: `${ fragmentPath }.Z444K1.Z1K1`, objectValue } );

			await expectNoTryItem( wrapper );
		} );

		it( 'does not show the try option for a function call in a typed list type key', async () => {
			const wrapper = renderModeSelector( { keyPath: `${ fragmentPath }.Z444K2.0`, objectValue } );

			await expectNoTryItem( wrapper );
		} );

		it( 'does not show the try option for a function call inside a type', async () => {
			const wrapper = renderModeSelector( { keyPath: `${ fragmentPath }.Z444K1.Z1K1.Z882K1`, objectValue } );

			await expectNoTryItem( wrapper );
		} );

		it( 'does not show the try option for a call that fetches a Wikidata entity', async () => {
			const wrapper = renderModeSelector( {
				keyPath,
				objectValue: {
					Z1K1: { Z1K1: 'Z9', Z9K1: Constants.Z_FUNCTION_CALL },
					Z7K1: { Z1K1: 'Z9', Z9K1: Constants.Z_WIKIDATA_FETCH_ITEM },
					[ Constants.Z_WIKIDATA_FETCH_ITEM_ID ]: {
						Z1K1: { Z1K1: 'Z9', Z9K1: Constants.Z_WIKIDATA_REFERENCE_ITEM },
						[ Constants.Z_WIKIDATA_REFERENCE_ITEM_ID ]: { Z1K1: 'Z6', Z6K1: 'Q42' }
					}
				},
				expectedType: Constants.Z_WIKIDATA_ITEM
			} );

			await expectNoTryItem( wrapper );
		} );

		it( 'checks the link again each time the menu opens', async () => {
			const wrapper = renderModeSelector( { keyPath, objectValue } );
			await openMenu( wrapper );
			expect( findTryItem( wrapper ) ).toBeDefined();

			// The editor changes the function call, so there is no link now
			store.getFunctionCallLink.mockReturnValue( null );
			await openMenu( wrapper );

			expect( findTryItem( wrapper ) ).toBeUndefined();
		} );

		it( 'emits try-function-call and does not emit set-type when the try option is selected', async () => {
			const wrapper = renderModeSelector( { keyPath, objectValue } );
			await openMenu( wrapper );

			const menu = wrapper.findComponent( { name: 'cdx-menu-button' } );
			menu.vm.$emit( 'update:selected', Constants.LIST_MENU_OPTIONS.TRY_FUNCTION_CALL );

			expect( wrapper.emitted( 'try-function-call' ) ).toHaveLength( 1 );
			expect( wrapper.emitted() ).not.toHaveProperty( 'set-type' );
		} );
	} );
} );
