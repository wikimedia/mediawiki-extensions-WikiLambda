/*!
 * WikiLambda unit test suite for the useReorderMode composable.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const loadComposable = require( '../helpers/loadComposable.js' );
const useMainStore = require( '../../../resources/ext.wikilambda.app/store/index.js' );
const useReorderMode = require( '../../../resources/ext.wikilambda.app/composables/useReorderMode.js' );

describe( 'useReorderMode', () => {
	const fragmentsPath = 'abstractwiki.sections.Q8776414.fragments';
	const benjaminType = { Z1K1: 'Z9', Z9K1: 'Z89' };
	const fragment = { Z1K1: 'Z7' };
	const threeFragments = {
		fragments: [ benjaminType, fragment, fragment, fragment ],
		fragmentsPath
	};

	let store;
	let moveTo;

	/**
	 * @param {Object} [section]
	 * @param {boolean} [available]
	 * @return {Array} the composable result and the test wrapper
	 */
	function loadReorderMode( section = threeFragments, available = true ) {
		return loadComposable( () => useReorderMode( {
			getSection: () => section,
			isAvailable: () => available,
			moveTo
		} ) );
	}

	beforeEach( () => {
		store = useMainStore();
		store.reorderingSection = undefined;
		store.setReorderingSection.mockImplementation( ( path ) => {
			store.reorderingSection = path;
		} );
		moveTo = jest.fn();
	} );

	describe( 'when the mode is offered', () => {
		it( 'offers the mode for a section with more than one fragment', () => {
			const [ mode ] = loadReorderMode();

			expect( mode.canReorder.value ).toBe( true );
			expect( mode.canStartReorder.value ).toBe( true );
		} );

		it( 'does not offer the mode where it is not available', () => {
			const [ mode ] = loadReorderMode( threeFragments, false );

			expect( mode.canReorder.value ).toBe( false );
			expect( mode.canStartReorder.value ).toBe( false );
		} );

		it( 'does not offer the mode for one fragment', () => {
			const [ mode ] = loadReorderMode( { fragments: [ benjaminType, fragment ], fragmentsPath } );

			expect( mode.canReorder.value ).toBe( false );
		} );

		it( 'does not start the mode while another section is in it', () => {
			store.reorderingSection = 'abstractwiki.sections.Q42.fragments';
			const [ mode ] = loadReorderMode();

			expect( mode.canReorder.value ).toBe( true );
			expect( mode.canStartReorder.value ).toBe( false );
			expect( mode.isReordering.value ).toBe( false );
		} );
	} );

	it( 'starts with the cards in the order of the fragments', () => {
		const [ mode ] = loadReorderMode();

		mode.startReorder();

		expect( store.setReorderingSection ).toHaveBeenCalledWith( fragmentsPath );
		expect( mode.isReordering.value ).toBe( true );
		expect( mode.cardOrder.value ).toEqual( [ 1, 2, 3 ] );
	} );

	it( 'keeps the old order when the user cancels', () => {
		const [ mode ] = loadReorderMode();
		mode.startReorder();
		mode.cardOrder.value = [ 3, 1, 2 ];

		mode.cancelReorder();

		expect( moveTo ).not.toHaveBeenCalled();
		expect( mode.isReordering.value ).toBe( false );
		expect( mode.cardOrder.value ).toEqual( [] );
	} );

	describe( 'when the user finishes', () => {
		it( 'moves the fragment of a card to its new place', () => {
			const [ mode ] = loadReorderMode();
			mode.startReorder();
			mode.cardOrder.value = [ 3, 1, 2 ];

			mode.finishReorder();

			expect( moveTo.mock.calls ).toEqual( [ [ `${ fragmentsPath }.3`, 1 ] ] );
			expect( mode.isReordering.value ).toBe( false );
		} );

		it( 'moves each fragment from where the move before left it', () => {
			const [ mode ] = loadReorderMode();
			mode.startReorder();
			mode.cardOrder.value = [ 3, 2, 1 ];

			mode.finishReorder();

			expect( moveTo.mock.calls ).toEqual( [
				[ `${ fragmentsPath }.3`, 1 ],
				[ `${ fragmentsPath }.3`, 2 ]
			] );
		} );

		it( 'moves nothing when the order did not change', () => {
			const [ mode ] = loadReorderMode();
			mode.startReorder();

			mode.finishReorder();

			expect( moveTo ).not.toHaveBeenCalled();
			expect( mode.isReordering.value ).toBe( false );
		} );
	} );

	describe( 'when the section goes away', () => {
		it( 'ends its reorder mode', () => {
			const [ mode, wrapper ] = loadReorderMode();
			mode.startReorder();

			wrapper.unmount();

			expect( store.reorderingSection ).toBeUndefined();
		} );

		it( 'leaves the reorder mode of another section', () => {
			const otherPath = 'abstractwiki.sections.Q42.fragments';
			store.reorderingSection = otherPath;
			const [ , wrapper ] = loadReorderMode();

			wrapper.unmount();

			expect( store.reorderingSection ).toBe( otherPath );
		} );
	} );
} );
