/*!
 * WikiLambda unit test suite function viewer helper.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { render } from '@testing-library/vue';
import { createPinia } from 'pinia';
import * as vueTestUtils from '@vue/test-utils';

import ApiMock from './apiMock.js';
import * as apiGetMock from './apiGetMock.js';
import mockMWConfigGet from './mwConfigMock.js';
import App from '../../../../resources/ext.wikilambda.app/components/App.vue';
import Constants from '../../../../resources/ext.wikilambda.app/Constants.js';
import existingFunctionFromApi from '../objects/existingFunctionFromApi.js';
import { buildUrl } from '../../helpers/urlHelpers.js';
import { mockWindowLocation, restoreWindowLocation } from '../../fixtures/location.js';

const initializeRootZObject =
	new ApiMock( apiGetMock.loadZObjectsRequest, apiGetMock.loadZObjectsResponse, apiGetMock.loadZObjectsMatcher );
const fetchZImplementations =
	new ApiMock( apiGetMock.fetchZImplementationsRequest,
		apiGetMock.zObjectSearchResponse, apiGetMock.zObjectSearchMatcher );
const fetchZTesters =
	new ApiMock( apiGetMock.fetchZTestersRequest, apiGetMock.zObjectSearchResponse, apiGetMock.zObjectSearchMatcher );
const performTest =
	new ApiMock( apiGetMock.performTestRequest, apiGetMock.performTestResponse, apiGetMock.actionMatcher );

const functionZid = existingFunctionFromApi[ Constants.Z_PERSISTENTOBJECT_ID ][ Constants.Z_STRING_VALUE ];
// Revision of the function that the view page loads
const functionRevisionId = 12345;

const runSetup = function () {
	vi.useFakeTimers();

	// Create a real Pinia store or a testing one
	global.store = createPinia();
	// Configure the Vue test utils to use our store
	vueTestUtils.config.global.plugins = [ global.store ];

	const apiPostWithEditTokenMock = vi.fn( () => Promise.resolve( {
		wikilambda_edit: {
			page: 'newPage',
			revisionId: functionRevisionId + 1
		}
	} ) );
	mw.Api = vi.fn( function () {
		return {
			postWithEditToken: apiPostWithEditTokenMock,
			get: apiGetMock.createMockApi( [
				initializeRootZObject,
				fetchZImplementations,
				fetchZTesters,
				performTest
			] )
		};
	} );

	// Set the URL to the function viewer page with the necessary query parameters
	const url = buildUrl( new window.mw.Title( functionZid ).getUrl(), { zid: Constants.Z_FUNCTION } );
	mockWindowLocation( url );

	global.mw.config.get = mockMWConfigGet( {
		wgRevisionId: functionRevisionId,
		wgCurRevisionId: functionRevisionId,
		wgWikiLambda: {
			createNewPage: false,
			viewmode: true,
			zId: functionZid,
			zlang: 'en',
			zlangZid: Constants.Z_NATURAL_LANGUAGE_ENGLISH
		}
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

// By default, `render` mounts the app on a <div> element which is a child of document.body. For some reason
// this causes CdxTabs to throw an error when a new tab is navigated to on the functon viewer page. To avoid this,
// we pass `render` a parentless <div> to mount on.
//
// TODO (T370509): fix the error ' [Vue warn]: App already provides property with key "store". It will be overwritten with the new value.
// because we already have a store in the global object in vi.config.js
const renderForFunctionViewer = () => render(
	App,
	{ container: document.createElement( 'div' ) }
);

export {
	functionRevisionId,
	runSetup,
	runTeardown,
	renderForFunctionViewer
};
