/*!
 * WikiLambda unit test suite function editor helper.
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
import { buildUrl } from '../../helpers/urlHelpers.js';
import { mockWindowLocation, restoreWindowLocation } from '../../fixtures/location.js';

const lookupZObjectTypeLabels = new ApiMock(
	apiGetMock.typeLabelsFunctionEditor,
	apiGetMock.labelsResponse,
	apiGetMock.labelsMatcher
);
const lookupZObjectLanguageLabels = new ApiMock(
	apiGetMock.languageLabelsRequest,
	apiGetMock.labelsResponse,
	apiGetMock.labelsMatcher
);
const initializeRootZObject = new ApiMock(
	apiGetMock.loadZObjectsRequest,
	apiGetMock.loadZObjectsResponse,
	apiGetMock.loadZObjectsMatcher
);
const fetchZImplementations = new ApiMock(
	apiGetMock.fetchZImplementationsRequest,
	apiGetMock.zObjectSearchResponse,
	apiGetMock.zObjectSearchMatcher
);
const fetchZTesters = new ApiMock(
	apiGetMock.fetchZTestersRequest,
	apiGetMock.zObjectSearchResponse,
	apiGetMock.zObjectSearchMatcher
);
const performTest = new ApiMock(
	apiGetMock.performTestRequest,
	apiGetMock.performTestResponse,
	apiGetMock.performTestMatcher
);

const runSetup = function ( pageConfig ) {
	// Needed because of the Teleported component.
	const el = document.createElement( 'div' );
	el.id = 'ext-wikilambda-app';
	document.body.appendChild( el );

	vi.useFakeTimers();

	const url = buildUrl( new window.mw.Title( pageConfig.title ).getUrl( pageConfig.queryParams ) );
	mockWindowLocation( url );

	// Create a real Pinia store or a testing one
	global.store = createPinia();
	// Configure the Vue test utils to use our store
	vueTestUtils.config.global.plugins = [ global.store ];

	const apiPostWithEditTokenMock = vi.fn( () => Promise.resolve( {
		wikilambda_edit: {
			page: 'newPage'
		}
	} ) );

	mw.Api = vi.fn( function () {
		return {
			postWithEditToken: apiPostWithEditTokenMock,
			get: apiGetMock.createMockApi( [
				lookupZObjectLanguageLabels,
				lookupZObjectTypeLabels,
				initializeRootZObject,
				fetchZImplementations,
				fetchZTesters,
				performTest
			] )
		};
	} );

	global.mw.config.get = mockMWConfigGet( {
		wgCanonicalSpecialPageName: pageConfig.createNewPage ? Constants.SPECIAL_PAGES.CREATE_OBJECT : null,
		wgWikiLambda: {
			createNewPage: pageConfig.createNewPage,
			viemode: false,
			zlang: 'en',
			zlangZid: Constants.Z_NATURAL_LANGUAGE_ENGLISH,
			zId: pageConfig.createNewPage ? 'Z0' : pageConfig.title
		}
	} );

	return {
		apiPostWithEditTokenMock: apiPostWithEditTokenMock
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
