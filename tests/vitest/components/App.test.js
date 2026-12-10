/*!
 * WikiLambda unit test suite for the App component and related files.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { shallowMount } from '@vue/test-utils';
import { waitFor } from '@testing-library/vue';

import useMainStore from '../../../resources/ext.wikilambda.app/store/index.js';
import App from '../../../resources/ext.wikilambda.app/components/App.vue';
import { mockWindowLocation } from '../fixtures/location.js';

describe( 'App.vue', () => {
	let store;

	function renderApp( props = {}, options = {} ) {
		const defaultOptions = {
			provide: {
				viewmode: true
			}
		};
		return shallowMount( App, {
			props,
			...defaultOptions,
			...options
		} );
	}

	beforeEach( () => {
		store = useMainStore();
		store.initializeView.mockResolvedValue();
		store.prefetchData.mockResolvedValue();
		store.isInitialized = true;
		store.isCreateNewPage = false;
		store.getCurrentView = 'function-editor-view';
	} );

	it( 'Initializes the app on load', async () => {
		renderApp();

		await waitFor( () => expect( store.initializeView ).toHaveBeenCalled() );
	} );

	it( 'Renders a polite live region for copy announcements', () => {
		const wrapper = renderApp();

		const copyStatus = wrapper.find( '.ext-wikilambda-app__copy-status' );
		expect( copyStatus.exists() ).toBe( true );
		expect( copyStatus.attributes( 'aria-live' ) ).toBe( 'polite' );
	} );

	it( 'Handles popstate event correctly when there is a hash in the URL', async () => {
		mockWindowLocation( 'http://example.com#some-hash' );

		renderApp();

		const popstateEvent = new PopStateEvent( 'popstate', { state: null } );
		window.dispatchEvent( popstateEvent );

		expect( store.initializeView ).not.toHaveBeenCalled();
		expect( store.evaluateUri ).not.toHaveBeenCalled();
		expect( window.history.replaceState ).toHaveBeenCalled();
	} );

	it( 'Reinitializes view when isCreateNewPage is true and popstate event is triggered', async () => {
		mockWindowLocation( 'http://example.com' );

		store.isCreateNewPage = true;

		renderApp();

		const popstateEvent = new PopStateEvent( 'popstate' );
		window.dispatchEvent( popstateEvent );

		expect( store.initializeView ).toHaveBeenCalled();
		await waitFor( () => expect( store.evaluateUri ).toHaveBeenCalled() );
	} );

	it( 'Calls evaluateUri when popstate event is triggered and no hash is present', () => {
		renderApp();

		const popstateEvent = new PopStateEvent( 'popstate' );
		window.dispatchEvent( popstateEvent );

		expect( store.evaluateUri ).toHaveBeenCalled();
	} );

	it( 'Renders progress indicator when isInitialized and `isAppSetup`(data property) is false', () => {
		store.$patch( {
			isInitialized: false
		} );

		const wrapper = renderApp();

		expect( wrapper.componentVM.isAppSetup ).toBe( false );
		expect( wrapper.findComponent( { name: 'wl-function-editor-view' } ).exists() ).toBe( false );
		expect( wrapper.findComponent( { name: 'cdx-progress-indicator' } ).exists() ).toBe( true );
	} );

	it( 'Does not render the router view when isInitialized is true but initializeView has not yet completed', () => {
		store.$patch( {
			isInitialized: false
		} );
		const wrapper = renderApp();

		expect( wrapper.componentVM.isAppSetup ).toBe( false );
		expect( wrapper.findComponent( { name: 'wl-function-editor-view' } ).exists() ).toBe( false );
	} );

	it( 'Renders the router view when isInitialized is true and initializeView has completed', async () => {
		const wrapper = renderApp();

		await waitFor( () => {
			expect( wrapper.componentVM.isAppSetup ).toBe( true );
			expect( wrapper.findComponent( { name: 'wl-function-editor-view' } ).exists() ).toBe( true );
		} );
	} );

	it( 'Shows the error message and does not load the view when prefetching data fails', async () => {
		store.prefetchData.mockRejectedValue( 'API error' );

		const wrapper = renderApp();

		await waitFor( () => {
			expect( wrapper.findComponent( { name: 'cdx-message' } ).exists() ).toBe( true );
		} );
		expect( store.initializeView ).not.toHaveBeenCalled();
		expect( wrapper.componentVM.isAppSetup ).toBe( false );
	} );

	it( 'Shows the error message and does not evaluate the URL when initializing the view fails', async () => {
		store.initializeView.mockRejectedValue( 'API error' );

		const wrapper = renderApp();

		await waitFor( () => {
			expect( wrapper.findComponent( { name: 'cdx-message' } ).exists() ).toBe( true );
		} );
		expect( store.evaluateUri ).not.toHaveBeenCalled();
		expect( wrapper.componentVM.isAppSetup ).toBe( false );
	} );
} );
