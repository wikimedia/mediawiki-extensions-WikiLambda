/*!
 * WikiLambda unit test suite function viewer helper.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
// const { render } = require( '@testing-library/vue' );
import { createPinia } from 'pinia';
import * as vueTestUtils from '@vue/test-utils';

import ApiMock from './apiMock.js';
import * as apiGetMock from './apiGetMock.js';
import mockMWConfigGet from './mwConfigMock.js';
import Constants from '../../../../resources/ext.wikilambda.app/Constants.js';
import { wikidataMock, resetWikidataMock } from './wikidataMock.js';
import { buildUrl } from '../../helpers/urlHelpers.js';
import { mockWindowLocation, restoreWindowLocation } from '../../fixtures/location.js';

const initializeRootZObject =
	new ApiMock( apiGetMock.loadZObjectsRequest, apiGetMock.loadZObjectsResponse, apiGetMock.loadZObjectsMatcher );
const lookupZObjectTypeLabels =
	new ApiMock( apiGetMock.typeLabelsDefaultView, apiGetMock.labelsResponse, apiGetMock.labelsMatcher );
const lookupZObjectFunctionLabels =
	new ApiMock( apiGetMock.functionLabelsRequest, apiGetMock.labelsResponse, apiGetMock.labelsMatcher );

const runSetup = function () {
	// Remove or comment out this line:
	vi.useFakeTimers();

	// Create a real Pinia store or a testing one
	global.store = createPinia();
	// Configure the Vue test utils to use our store
	vueTestUtils.config.global.plugins = [ global.store ];

	const queryParams = {
		title: Constants.PATHS.CREATE_OBJECT_TITLE
	};

	// Set the URL to the create object page with the necessary query parameters
	const url = buildUrl( new window.mw.Title( Constants.PATHS.CREATE_OBJECT_TITLE ).getUrl( queryParams ) );
	mockWindowLocation( url );

	global.mw.config.get = mockMWConfigGet( {
		wgCanonicalSpecialPageName: Constants.SPECIAL_PAGES.CREATE_OBJECT,
		wgWikiLambda: {
			createNewPage: true,
			viewmode: false,
			zlang: 'en',
			zlangZid: Constants.Z_NATURAL_LANGUAGE_ENGLISH
		}
	} );

	const apiPostWithEditTokenMock = vi.fn( () => Promise.resolve( {
		wikilambda_edit: {
			page: 'newPage'
		}
	} ) );

	mw.Api = vi.fn( function () {
		return {
			postWithEditToken: apiPostWithEditTokenMock,
			get: apiGetMock.createMockApi( [
				initializeRootZObject,
				lookupZObjectTypeLabels,
				lookupZObjectFunctionLabels
			] )
		};
	} );

	// Mock mw.ForeignApi for Wikidata API calls
	mw.ForeignApi = vi.fn( function () {
		return {
			get: vi.fn( ( params ) => wikidataMock( params ) )
		};
	} );

	// Mock #firstHeading for tests that expect it
	const heading = document.createElement( 'h1' );
	heading.id = 'firstHeading';
	document.body.appendChild( heading );

	return {
		apiPostWithEditTokenMock: apiPostWithEditTokenMock
	};

};

const runTeardown = function () {
	restoreWindowLocation();
	// Remove or comment out these lines:
	vi.runOnlyPendingTimers();
	vi.useRealTimers();
	// Reset Wikidata mock label cache
	resetWikidataMock();

	// Clean up #firstHeading after each test
	const heading = document.getElementById( 'firstHeading' );
	if ( heading ) {
		heading.remove();
	}
};

export {
	runSetup,
	runTeardown
};
