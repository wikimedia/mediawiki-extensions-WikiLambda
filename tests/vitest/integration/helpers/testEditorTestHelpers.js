/*!
 * WikiLambda unit test suite test viewer helper.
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
		zid: Constants.Z_TESTER,
		[ Constants.Z_TESTER_FUNCTION ]: functionZid
	};

	const url = buildUrl( new window.mw.Title( Constants.PATHS.CREATE_OBJECT_TITLE ).getUrl( queryParams ) );
	mockWindowLocation( url );

	global.mw.config.get = mockMWConfigGet( {
		wgCanonicalSpecialPageName: Constants.SPECIAL_PAGES.CREATE_OBJECT,
		wgWikiLambda: {
			viewmode: false,
			createNewPage: true,
			zlangZid: Constants.Z_NATURAL_LANGUAGE_ENGLISH,
			zlang: 'en',
			zId: Constants.Z_TESTER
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
	vi.runOnlyPendingTimers();
	vi.useRealTimers();
	restoreWindowLocation();
};

export {
	runSetup,
	runTeardown
};
