/*!
 * WikiLambda unit test suite for the FunctionViewer component.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import { waitFor } from '@testing-library/vue';
import useMainStore from '../../../resources/ext.wikilambda.app/store/index.js';
import { buildUrl } from '../helpers/urlHelpers.js';
import Constants from '../../../resources/ext.wikilambda.app/Constants.js';
import { mockWindowLocation, restoreWindowLocation } from '../fixtures/location.js';
import About from '../../../resources/ext.wikilambda.app/components/widgets/about/About.vue';
import FunctionViewer from '../../../resources/ext.wikilambda.app/views/FunctionViewer.vue';

const mockToast = vi.hoisted( () => ( {
	success: vi.fn(),
	error: vi.fn(),
	info: vi.fn(),
	warning: vi.fn(),
	dismiss: vi.fn()
} ) );

// The component takes useToast() from Codex when it loads, so replace it in the module.
vi.mock( '../helpers/loadCodexComponents.js', async ( importOriginal ) => {
	const codex = ( await importOriginal() ).default;
	return { default: { ...codex, useToast: () => mockToast } };
} );

describe( 'FunctionViewer', () => {
	const functionZid = 'Z12345';
	let store;

	function renderFunctionViewer( props = {}, options = {} ) {
		return shallowMount( FunctionViewer, {
			props,
			...options
		} );
	}

	beforeEach( () => {
		vi.clearAllMocks();
		store = useMainStore();
		store.getCurrentZObjectId = functionZid;
		store.getUserLangZid = 'Z1002';
		store.isCreateNewPage = false;
		mockWindowLocation( buildUrl( `${ Constants.PATHS.ROUTE_FORMAT_TWO }${ functionZid }` ) );
		// Clear sessionStorage before each test
		delete mockSessionStorage[ `wikilambda-publish-success-${ functionZid }` ];
	} );

	afterEach( () => {
		restoreWindowLocation();
	} );

	it( 'renders without errors', () => {
		const wrapper = renderFunctionViewer();

		expect( wrapper.find( '.ext-wikilambda-app-function-viewer-view' ).exists() ).toBe( true );
	} );

	it( 'renders the usage widget for the current function', () => {
		const wrapper = renderFunctionViewer();

		const usageWidget = wrapper.findComponent( { name: 'wl-function-usage-widget' } );
		expect( usageWidget.exists() ).toBe( true );
		expect( usageWidget.props( 'functionZid' ) ).toBe( functionZid );
	} );

	it( 'does not show success toast by default', () => {
		renderFunctionViewer();

		expect( mockToast.success ).not.toHaveBeenCalled();
	} );

	it( 'calls checkPublishSuccess on mount with current zid', () => {
		renderFunctionViewer();

		expect( store.checkPublishSuccess ).toHaveBeenCalledWith( functionZid );
	} );

	it( 'dispatches edit event when About widget emits edit-multilingual-data', async () => {
		const wrapper = renderFunctionViewer();

		// The view is shallow-mounted, so About is a stub that would happily emit any name.
		// Assert against the real component that this is an event it actually declares,
		// or a listener for an event nobody emits would still pass here.
		expect( About.emits ).toContain( 'edit-multilingual-data' );

		const aboutWidget = wrapper.findComponent( { name: 'wl-about-widget' } );
		aboutWidget.vm.$emit( 'edit-multilingual-data' );

		await waitFor( () => {
			expect( mw.testKitchen.getInstrument().send ).toHaveBeenCalledWith(
				'edit',
				expect.objectContaining( {
					zobjecttype: Constants.Z_FUNCTION,
					zobjectid: functionZid,
					zlang: 'Z1002'
				} )
			);
		} );
	} );

	it( 'displays success toast when publish success flag is set in store', async () => {
		store.showPublishSuccess = true;
		renderFunctionViewer();

		await waitFor( () => {
			expect( mockToast.success ).toHaveBeenCalledWith(
				expect.any( String ),
				expect.objectContaining( {
					autoDismiss: true,
					onUserDismissed: expect.any( Function ),
					onAutoDismissed: expect.any( Function )
				} )
			);
		} );
	} );

	it( 'calls clearShowPublishSuccess when toast is dismissed', () => {
		store.showPublishSuccess = true;
		store.checkPublishSuccess = vi.fn();
		renderFunctionViewer();

		const onDismissSuccessToast = mockToast.success.mock.calls[ 0 ][ 1 ].onUserDismissed;
		onDismissSuccessToast();

		expect( store.clearShowPublishSuccess ).toHaveBeenCalled();
	} );

	it( 'dismisses success toast when pageshow fires with persisted (bfcache restore)', () => {
		store.showPublishSuccess = true;
		store.checkPublishSuccess = vi.fn();
		mockToast.success.mockReturnValue( 'toast-123' );
		renderFunctionViewer();

		window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) );

		expect( mockToast.dismiss ).toHaveBeenCalledWith( 'toast-123' );
	} );

	it( 'removes pageshow listener on unmount', () => {
		const removeSpy = vi.spyOn( window, 'removeEventListener' );
		const wrapper = renderFunctionViewer();

		wrapper.unmount();

		expect( removeSpy ).toHaveBeenCalledWith( 'pageshow', expect.any( Function ) );
		removeSpy.mockRestore();
	} );
} );
