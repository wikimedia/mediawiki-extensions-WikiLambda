/*!
 * WikiLambda unit test suite run function page helper.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { createPinia } from 'pinia';
import * as vueTestUtils from '@vue/test-utils';

import ApiMock from './apiMock.js';
import * as apiGetMock from './apiGetMock.js';
import mockMWConfigGet from './mwConfigMock.js';
import Constants from '../../../../resources/ext.wikilambda.app/Constants.js';
import functionCallResultFromApi from '../objects/functionCallResultFromApi.js';
import { buildUrl } from '../../helpers/urlHelpers.js';
import { mockWindowLocation, restoreWindowLocation } from '../../fixtures/location.js';

const lookupZObjectTypeLabels = new ApiMock(
	apiGetMock.functionLabelsRequest,
	apiGetMock.labelsResponse,
	apiGetMock.labelsMatcher
);

const initializeRootZObject = new ApiMock(
	apiGetMock.loadZObjectsRequest,
	apiGetMock.loadZObjectsResponse,
	apiGetMock.loadZObjectsMatcher
);

const runSetup = function () {
	// Needed because of the Teleported component.
	const el = document.createElement( 'div' );
	el.id = 'ext-wikilambda-app';
	document.body.appendChild( el );

	vi.useFakeTimers().setSystemTime( new Date( '2022-11-09T19:56:53Z' ) );

	// Create a real Pinia store or a testing one
	global.store = createPinia();
	// Configure the Vue test utils to use our store
	vueTestUtils.config.global.plugins = [ global.store ];

	// Set the URL to the run function page
	const url = buildUrl( new window.mw.Title( Constants.PATHS.RUN_FUNCTION_TITLE ).getUrl() );
	mockWindowLocation( url );

	// Set mw.config variables
	global.mw.config.get = mockMWConfigGet( {
		wgCanonicalSpecialPageName: Constants.SPECIAL_PAGES.RUN_FUNCTION,
		wgWikiLambda: {
			runFunction: true,
			viewmode: false,
			zlang: 'en',
			zlangZid: Constants.Z_NATURAL_LANGUAGE_ENGLISH
		}
	} );

	// Set wiki url encode mock
	mw.internalWikiUrlencode = vi.fn( ( u ) => u );

	// Set function call API mocks
	const apiPostWithFunctionCallMock = vi.fn( () => Promise.resolve( {
		wikilambda_function_call: {
			success: '',
			data: JSON.stringify( functionCallResultFromApi )
		}
	} ) );
	mw.Api = vi.fn( function () {
		return {
			post: apiPostWithFunctionCallMock,
			get: apiGetMock.createMockApi( [
				lookupZObjectTypeLabels,
				initializeRootZObject
			] )
		};
	} );

	return {
		apiPostWithFunctionCallMock: apiPostWithFunctionCallMock
	};
};

const runTeardown = () => {
	restoreWindowLocation();
	document.body.outerHTML = '';
	vi.runOnlyPendingTimers();
	vi.useRealTimers();
};

export {
	runSetup,
	runTeardown
};
