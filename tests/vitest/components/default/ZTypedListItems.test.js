/*!
 * WikiLambda unit test suite for the default ZTypedListItems component.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import { ref } from 'vue';
import ZTypedListItems from '../../../../resources/ext.wikilambda.app/components/types/ZTypedListItems.vue';
import LabelData from '../../../../resources/ext.wikilambda.app/store/classes/LabelData.js';

// General use
const keyPath = 'main.Z2K2';
const objectValue = [
	{ Z1K1: 'Z9', Z9K1: 'Z6' },
	{ Z1K1: 'Z6', Z6K1: 'one' },
	{ Z1K1: 'Z6', Z6K1: 'two' }
];

describe( 'ZTypedListItems', () => {

	/**
	 * Helper function to render ZTypedListItems component
	 *
	 * @param {Object} props - Props to pass to the component
	 * @param {Object} options - Additional mount options
	 * @return {Object} Mounted wrapper
	 */
	function renderZTypedListItems( props = {}, options = {} ) {
		const defaultProps = {
			keyPath,
			objectValue,
			edit: false,
			expanded: false,
			listItemType: 'Z6'
		};
		const defaultOptions = {
			global: {
				provide: options?.provide ?? { keyLabel: ref( LabelData.fromString( 'Aliases' ) ) },
				stubs: {
					WlKeyValueBlock: false,
					...options?.stubs
				}
			}
		};
		return shallowMount( ZTypedListItems, { props: { ...defaultProps, ...props }, ...defaultOptions } );
	}

	describe( 'in view mode', () => {
		it( 'renders without errors', () => {
			const wrapper = renderZTypedListItems();

			expect( wrapper.find( '.ext-wikilambda-app-typed-list-items' ).exists() ).toBe( true );
		} );

		it( 'renders ZObjectKeyValue for each list item', () => {
			const wrapper = renderZTypedListItems();

			expect( wrapper.findAllComponents( { name: 'wl-z-object-key-value' } ).length ).toBe( 2 );
		} );

		it( 'renders list items label when expanded', () => {
			const wrapper = renderZTypedListItems( {
				expanded: true
			}, {
				stubs: { WlKeyBlock: false }
			} );

			const label = wrapper.findComponent( { name: 'wl-localized-label' } );
			expect( wrapper.findComponent( { name: 'wl-expanded-toggle' } ).exists() ).toBe( true );
			expect( label.exists() ).toBe( true );
			expect( label.vm.labelData.label ).toBe( 'Items' );
		} );

		it( 'does not render list items label when collapsed', () => {
			const wrapper = renderZTypedListItems();

			expect( wrapper.findComponent( { name: 'wl-expanded-toggle' } ).exists() ).toBe( false );
			expect( wrapper.findComponent( { name: 'wl-localized-label' } ).exists() ).toBe( false );
		} );

		it( 'shows empty state when no list items exist when collapsed', () => {
			const emptyObjectValue = [
				{ Z1K1: 'Z9', Z9K1: 'Z6' }
			];

			const wrapper = renderZTypedListItems( {
				objectValue: emptyObjectValue
			} );

			const emptyState = wrapper.find( '.ext-wikilambda-app-typed-list-items__empty-state' );
			expect( emptyState.exists() ).toBe( true );
			expect( emptyState.text() ).toBe( '0 items' );
		} );

		it( 'shows empty state when no list items exist when expanded', () => {
			const emptyObjectValue = [
				{ Z1K1: 'Z9', Z9K1: 'Z6' }
			];

			const wrapper = renderZTypedListItems( {
				objectValue: emptyObjectValue,
				expanded: true
			} );
			const emptyState = wrapper.find( '.ext-wikilambda-app-typed-list-items__empty-state' );
			expect( emptyState.exists() ).toBe( true );
			expect( emptyState.text() ).toBe( '0 items' );
		} );
	} );

	describe( 'list item keys (T431714)', () => {
		// A reorder must move the child instances (and their local state) with
		// their items, not reuse them positionally. Assert the Vue key tracks
		// item identity, so a swap relocates rather than recreates instances.
		it( 'keys items by identity so a reorder relocates instances', async () => {
			const itemA = { Z1K1: 'Z6', Z6K1: 'A' };
			const itemB = { Z1K1: 'Z6', Z6K1: 'B' };
			const benjamin = { Z1K1: 'Z9', Z9K1: 'Z6' };
			const wrapper = renderZTypedListItems( {
				objectValue: [ benjamin, itemA, itemB ]
			} );

			// Read the Vue key of the child rendering the item with the given value
			const keyOf = ( value ) => wrapper
				.findAllComponents( { name: 'wl-z-object-key-value' } )
				.find( ( child ) => child.props( 'objectValue' ).Z6K1 === value )
				.vm.$.vnode.key;

			const keyA = keyOf( 'A' );
			const keyB = keyOf( 'B' );
			expect( keyA ).not.toBe( keyB );

			// Swap the items, reusing the same references (as moveListItemByKeyPath does)
			await wrapper.setProps( { objectValue: [ benjamin, itemB, itemA ] } );

			// Keys followed the items to their new positions
			expect( keyOf( 'A' ) ).toBe( keyA );
			expect( keyOf( 'B' ) ).toBe( keyB );
		} );
	} );

	describe( 'in edit mode', () => {
		it( 'renders without errors', () => {
			const wrapper = renderZTypedListItems( { edit: true } );

			expect( wrapper.find( '.ext-wikilambda-app-typed-list-items' ).exists() ).toBe( true );
		} );

		it( 'names the add button after the list key', () => {
			const wrapper = renderZTypedListItems( { edit: true } );

			const addButton = wrapper.find( '[data-testid="typed-list-add-item"]' );
			expect( addButton.attributes( 'aria-label' ) ).toBe( 'Add an item to Aliases' );
		} );

		it( 'names the add button without a key label outside a key', () => {
			const wrapper = renderZTypedListItems( { edit: true }, { provide: {} } );

			const addButton = wrapper.find( '[data-testid="typed-list-add-item"]' );
			expect( addButton.attributes( 'aria-label' ) ).toBe( 'Add an item to this List' );
		} );

		it( 'shows empty state when no list items exist', () => {
			const emptyObjectValue = [
				{ Z1K1: 'Z9', Z9K1: 'Z6' }
			];

			// Test view mode
			const wrapper = renderZTypedListItems( {
				objectValue: emptyObjectValue
			} );

			const emptyState = wrapper.find( '.ext-wikilambda-app-typed-list-items__empty-state' );
			expect( emptyState.exists() ).toBe( true );
			expect( emptyState.text() ).toBe( '0 items' );
			expect( emptyState.classes() ).toContain( 'ext-wikilambda-app-typed-list-items__empty-state' );
		} );
	} );
} );
