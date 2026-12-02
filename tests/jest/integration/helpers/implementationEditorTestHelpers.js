/*!
 * WikiLambda unit test suite implementation editor helper.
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
import existingFunctionFromApi from '../objects/existingFunctionFromApi.js';
import { buildUrl } from '../../helpers/urlHelpers.js';
import { mockWindowLocation, restoreWindowLocation } from '../../fixtures/location.js';

const initializeRootZObject =
	new ApiMock( apiGetMock.loadZObjectsRequest, apiGetMock.loadZObjectsResponse, apiGetMock.loadZObjectsMatcher );
const lookupZObjectTypeLabels =
	new ApiMock( apiGetMock.functionLabelsRequest, apiGetMock.labelsResponse, apiGetMock.labelsMatcher );
const performTest =
	new ApiMock( apiGetMock.performTestRequest, apiGetMock.performTestResponse, apiGetMock.actionMatcher );
const functionZid = existingFunctionFromApi[ Constants.Z_PERSISTENTOBJECT_ID ][ Constants.Z_STRING_VALUE ];

const runSetup = function () {
	vi.useFakeTimers();

	// Create a real Pinia store or a testing one
	global.store = createPinia();
	// Configure the Vue test utils to use our store
	vueTestUtils.config.global.plugins = [ global.store ];

	const queryParams = {
		title: Constants.PATHS.CREATE_OBJECT_TITLE,
		zid: Constants.Z_IMPLEMENTATION,
		[ Constants.Z_IMPLEMENTATION_FUNCTION ]: functionZid
	};
	// Set the URL to the create object page with the necessary query parameters
	const url = buildUrl( new window.mw.Title( Constants.PATHS.CREATE_OBJECT_TITLE ).getUrl( queryParams ) );
	mockWindowLocation( url );

	global.mw.config.get = mockMWConfigGet( {
		wgCanonicalSpecialPageName: Constants.SPECIAL_PAGES.CREATE_OBJECT,
		wgWikiLambda: {
			zlangZid: Constants.Z_NATURAL_LANGUAGE_ENGLISH,
			zlang: 'en',
			createNewPage: true,
			viewmode: false,
			zId: Constants.Z_IMPLEMENTATION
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
				performTest
			] )
		};
	} );

	return {
		apiPostWithEditTokenMock: apiPostWithEditTokenMock
	};
};

const runTeardown = () => {
	restoreWindowLocation();
	vi.runOnlyPendingTimers();
	vi.useRealTimers();
};

export {
	runSetup,
	runTeardown
};
