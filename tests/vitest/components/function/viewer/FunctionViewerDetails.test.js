/*!
 * WikiLambda unit test suite for the FunctionViewerDetails component and related files.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import { waitFor } from '@testing-library/vue';
import { createGettersWithFunctionsMock } from '../../../helpers/getterHelpers.js';
import { createLabelDataMock } from '../../../helpers/getterHelpers.js';
import ApiError from '../../../../../resources/ext.wikilambda.app/store/classes/ApiError.js';
import useMainStore from '../../../../../resources/ext.wikilambda.app/store/index.js';
import FunctionViewerDetails from '../../../../../resources/ext.wikilambda.app/components/function/viewer/FunctionViewerDetails.vue';

const mockToast = vi.hoisted( () => ( {
	success: vi.fn(),
	error: vi.fn(),
	info: vi.fn(),
	warning: vi.fn(),
	dismiss: vi.fn()
} ) );

// The component takes useToast() from Codex when it loads, so replace it in the module.
vi.mock( '../../../helpers/loadCodexComponents.js', async ( importOriginal ) => {
	const codex = ( await importOriginal() ).default;
	return { default: { ...codex, useToast: () => mockToast } };
} );

const mockLanguages = {
	Z444: 'javascript',
	Z555: 'Z600'
};

const mockTypes = {
	Z333: 'Z14K2',
	Z444: 'Z14K3',
	Z555: 'Z14K3',
	Z600: 'Z61'
};

const mockLabels = {
	Z111: 'Z111 name',
	Z222: 'Z222 name',
	Z333: 'Z333 name',
	Z444: 'Z444 name',
	Z555: 'Z555 name',
	Z600: 'JavaScript'
};

describe( 'FunctionViewerDetails', () => {
	let store, actionsThrowError;

	/**
	 * Renders the FunctionViewerDetails component with default options
	 *
	 * @param {Object} props - Props to pass to the component
	 * @param {Object} options - Additional mount options
	 * @return {Object} Mounted wrapper
	 */
	function renderFunctionViewerDetails( props = {}, options = {} ) {
		return shallowMount( FunctionViewerDetails, { props, ...options } );
	}

	beforeEach( () => {
		vi.clearAllMocks();
		actionsThrowError = false;

		const createMockAction = () => vi.fn( () => actionsThrowError ?
			Promise.reject( new ApiError( 'code', { error: { message: 'error!' } } ) ) :
			Promise.resolve()
		);

		const allTests = [ 'Z111', 'Z222' ];
		const allImplementations = [ 'Z333', 'Z444', 'Z555' ];

		store = useMainStore();
		store.getConnectedTests = [ 'Z222' ];
		store.getConnectedImplementations = [ 'Z444' ];
		store.getUserLangCode = 'Z1002';
		store.getCurrentZObjectId = 'Z666';
		store.getLanguageOfImplementation = vi.fn( ( zid ) => mockLanguages[ zid ] );
		store.getTypeOfImplementation = vi.fn( ( zid ) => mockTypes[ zid ] );
		store.getLabelData = createLabelDataMock( mockLabels );
		store.getZTesterPercentage = createGettersWithFunctionsMock( {
			passing: 1,
			total: 1,
			percentage: 100
		} );
		store.connectImplementations.mockImplementation( createMockAction() );
		store.connectTests.mockImplementation( createMockAction() );
		store.disconnectImplementations.mockImplementation( createMockAction() );
		store.disconnectTests.mockImplementation( createMockAction() );
		store.fetchImplementations.mockResolvedValue( allImplementations );
		store.fetchTests.mockResolvedValue( allTests );

	} );

	it( 'renders without errors', () => {
		const wrapper = renderFunctionViewerDetails();
		expect( wrapper.find( '.ext-wikilambda-app-function-viewer-details' ).exists() ).toBe( true );
	} );

	it( 'loads child components', () => {
		const wrapper = renderFunctionViewerDetails();
		expect( wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } ) ).toHaveLength( 2 );
	} );

	it( 'passes implementations to table correctly', async () => {
		const wrapper = renderFunctionViewerDetails();

		// Wait for the implementations table to have data instead of checking internal state
		await waitFor( () => {
			const it = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 0 ];
			const itItems = it.props( 'data' );
			expect( itItems ).toHaveLength( 3 );
		} );

		const implTable = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 0 ];
		const implTableItems = implTable.props( 'data' );
		expect( implTableItems[ 0 ].checkbox.props.modelValue ).toBe( false );
		expect( implTableItems[ 0 ].checkbox.title ).toEqual( 'Select Z333 name' );
		expect( implTableItems[ 0 ].language.title ).toEqual( 'Composition' );
		expect( implTableItems[ 0 ].name.title ).toEqual( 'Z333 name' );
		expect( implTableItems[ 0 ].status.title ).toEqual( 'Disconnected' );
		expect( implTableItems[ 1 ].checkbox.props.modelValue ).toBe( false );
		expect( implTableItems[ 1 ].language.title ).toEqual( 'javascript' );
		expect( implTableItems[ 1 ].name.title ).toEqual( 'Z444 name' );
		expect( implTableItems[ 1 ].status.title ).toEqual( 'Connected' );
		expect( implTableItems[ 2 ].checkbox.props.modelValue ).toBe( false );
		expect( implTableItems[ 2 ].language.title ).toEqual( 'JavaScript' );
		expect( implTableItems[ 2 ].name.title ).toEqual( 'Z555 name' );
		expect( implTableItems[ 2 ].status.title ).toEqual( 'Disconnected' );
	} );

	it( 'passes testers to table correctly', async () => {
		const wrapper = renderFunctionViewerDetails();

		// Wait for the tests table to have data instead of checking internal state
		await waitFor( () => {
			const tt = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
			const ttItems = tt.props( 'data' );
			expect( ttItems ).toHaveLength( 2 );
		} );

		const testTable = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
		const testTableItems = testTable.props( 'data' );
		expect( testTableItems[ 0 ].checkbox.props.modelValue ).toBe( false );
		expect( testTableItems[ 0 ].checkbox.title ).toEqual( 'Select Z111 name' );
		expect( testTableItems[ 0 ].name.title ).toEqual( 'Z111 name' );
		expect( testTableItems[ 0 ].status.title ).toEqual( 'Disconnected' );
		expect( testTableItems[ 1 ].checkbox.props.modelValue ).toBe( false );
		expect( testTableItems[ 1 ].name.title ).toEqual( 'Z222 name' );
		expect( testTableItems[ 1 ].status.title ).toEqual( 'Connected' );
	} );

	it( 'runs the testers once both lists are fetched', async () => {
		renderFunctionViewerDetails();

		await waitFor( () => {
			expect( store.getTestResults ).toHaveBeenCalledWith( {
				zFunctionId: 'Z666',
				zImplementations: [ 'Z333', 'Z444', 'Z555' ],
				zTesters: [ 'Z111', 'Z222' ],
				clearPreviousResults: true
			} );
		} );
	} );

	describe( 'when a list fails to load', () => {
		const fetchError = new ApiError( 'http', { error: { message: 'error!' } } );

		it( 'shows an error in the implementations table and does not run the testers', async () => {
			store.fetchImplementations.mockRejectedValue( fetchError );
			const wrapper = renderFunctionViewerDetails();
			const [ implTable, testTable ] = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } );

			await waitFor( () => {
				expect( implTable.props( 'emptyText' ) ).toBe( 'Could not load the implementations. Reload the page to try again.' );
				expect( testTable.props( 'data' ) ).toHaveLength( 2 );
			} );
			expect( store.getTestResults ).not.toHaveBeenCalled();
		} );

		it( 'shows an error in the tests table and does not run the testers', async () => {
			store.fetchTests.mockRejectedValue( fetchError );
			const wrapper = renderFunctionViewerDetails();
			const [ implTable, testTable ] = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } );

			await waitFor( () => {
				expect( testTable.props( 'emptyText' ) ).toBe( 'Could not load the tests. Reload the page to try again.' );
				expect( implTable.props( 'data' ) ).toHaveLength( 3 );
			} );
			expect( store.getTestResults ).not.toHaveBeenCalled();
		} );
	} );

	describe( 'implementations without labels display the ZID', () => {
		beforeEach( () => {
			store.getLabelData = createLabelDataMock( { Z333: 'Z333 name' } );
		} );

		it( 'in the implementations table', async () => {
			const wrapper = renderFunctionViewerDetails();

			// Wait for implementations data to be available instead of checking internal state
			await waitFor( () => {
				const it = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 0 ];
				const itItems = it.props( 'data' );
				expect( itItems ).toHaveLength( 3 );
			} );

			const implTableItems = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 0 ].props( 'data' );

			expect( implTableItems[ 0 ].name.title ).toEqual( 'Z333 name' );
			expect( implTableItems[ 1 ].name.title ).toEqual( 'Z444' );
		} );

		it( 'in the tests table header', async () => {
			const wrapper = renderFunctionViewerDetails();

			// Wait for tests data to be available instead of checking internal state
			await waitFor( () => {
				const tt = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
				const ttItems = tt.props( 'columns' );
				expect( ttItems ).toHaveLength( 6 );
			} );

			const testTableHeaderItems = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ].props( 'columns' );

			expect( testTableHeaderItems.find( ( item ) => item.id === 'Z333' ).title ).toEqual( 'Z333 name' );
			expect( testTableHeaderItems.find( ( item ) => item.id === 'Z444' ).title ).toEqual( 'Z444' );
		} );
	} );

	describe( 'tests without labels display the ZID', () => {
		beforeEach( () => {
			store.getLabelData = createLabelDataMock( { Z222: 'Z222 name' } );
		} );

		it( 'in the tests table rows', async () => {
			const wrapper = renderFunctionViewerDetails();

			// Wait for tests data to be available instead of checking internal state
			await waitFor( () => {
				const tt = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
				const ttItems = tt.props( 'columns' );
				expect( ttItems ).toHaveLength( 6 );
			} );

			const testTableItems = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ].props( 'data' );

			expect( testTableItems[ 0 ].name.title ).toEqual( 'Z111' );
			expect( testTableItems[ 1 ].name.title ).toEqual( 'Z222 name' );
		} );
	} );

	describe( 'connect & disconnect buttons', () => {
		it( 'connect checked implementation, without error toast', async () => {
			const wrapper = renderFunctionViewerDetails();

			// Wait for implementations data to be available instead of checking internal state
			await waitFor( () => {
				const it = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 0 ];
				const itItems = it.props( 'data' );
				expect( itItems ).toHaveLength( 3 );
			} );

			const implTable = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 0 ];
			implTable.props( 'columns' ).find( ( item ) => item.id === 'checkbox' ).props[ 'onUpdate:modelValue' ]( true );

			implTable.vm.$emit( 'connect' );

			await waitFor( () => {
				expect( store.connectImplementations ).toHaveBeenCalledWith( {
					zids: [ 'Z333', 'Z555' ]
				} );
				expect( mockToast.error ).not.toHaveBeenCalled();
			} );
		} );

		it( 'disconnect checked implementation, without error toast', async () => {
			const wrapper = renderFunctionViewerDetails();

			// Wait for implementations data to be available instead of checking internal state
			await waitFor( () => {
				const it = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 0 ];
				const itItems = it.props( 'data' );
				expect( itItems ).toHaveLength( 3 );
			} );

			const implTable = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 0 ];
			implTable.props( 'columns' ).find( ( item ) => item.id === 'checkbox' ).props[ 'onUpdate:modelValue' ]( true );

			implTable.vm.$emit( 'disconnect' );

			await waitFor( () => {
				expect( store.disconnectImplementations ).toHaveBeenCalledWith( {
					zids: [ 'Z444' ]
				} );
				expect( mockToast.error ).not.toHaveBeenCalled();
			} );
		} );

		it( 'connect checked tester, without error toast', async () => {
			const wrapper = renderFunctionViewerDetails();

			// Wait for tests data to be available instead of checking internal state
			await waitFor( () => {
				const tt = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
				const ttItems = tt.props( 'columns' );
				expect( ttItems ).toHaveLength( 6 );
			} );

			const testTable = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
			testTable.props( 'columns' ).find( ( item ) => item.id === 'checkbox' ).props[ 'onUpdate:modelValue' ]( true );

			testTable.vm.$emit( 'connect' );

			await waitFor( () => {
				expect( store.connectTests ).toHaveBeenCalledWith( {
					zids: [ 'Z111' ]
				} );
				expect( mockToast.error ).not.toHaveBeenCalled();
			} );
		} );

		it( 'disconnect checked tester, without error toast', async () => {
			const wrapper = renderFunctionViewerDetails();

			// Wait for tests data to be available instead of checking internal state
			await waitFor( () => {
				const tt = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
				const ttItems = tt.props( 'columns' );
				expect( ttItems ).toHaveLength( 6 );
			} );

			const testTable = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
			testTable.props( 'columns' ).find( ( item ) => item.id === 'checkbox' ).props[ 'onUpdate:modelValue' ]( true );

			testTable.vm.$emit( 'disconnect' );

			await waitFor( () => {
				expect( store.disconnectTests ).toHaveBeenCalledWith( {
					zids: [ 'Z222' ]
				} );
				expect( mockToast.error ).not.toHaveBeenCalled();
			} );
		} );

		it( 'show error toast when an operation fails', async () => {
			const wrapper = renderFunctionViewerDetails();

			// Wait for tests data to be available instead of checking internal state
			await waitFor( () => {
				const tt = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
				const ttItems = tt.props( 'columns' );
				expect( ttItems ).toHaveLength( 6 );
			} );

			const testTable = wrapper.findAllComponents( { name: 'wl-function-viewer-details-table' } )[ 1 ];
			testTable.props( 'columns' ).find( ( item ) => item.id === 'checkbox' ).props[ 'onUpdate:modelValue' ]( true );

			// Force mock API to return error
			actionsThrowError = true;
			testTable.vm.$emit( 'disconnect' );

			await waitFor( () => {
				expect( mockToast.error ).toHaveBeenCalledWith( expect.any( String ) );
			} );
		} );
	} );
} );
