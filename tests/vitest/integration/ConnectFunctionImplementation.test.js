/**
 * WikiLambda integration test for connecting a function implementation.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

import { fireEvent, waitFor } from '@testing-library/vue';
import { within } from '@testing-library/dom';
import Constants from '../../../resources/ext.wikilambda.app/Constants.js';
import existingFunctionFromApi from './objects/existingFunctionFromApi.js';
import existingImplementationByCompositionFromApi from './objects/existingImplementationByCompositionFromApi.js';
import existingImplementationInCodeFromApi from './objects/existingImplementationInCodeFromApi.js';
import * as existingTesterFromApi from './objects/existingTesterFromApi.js';
import * as expected from './objects/expectedZFunctionWithImplementationsAndTesters.js';
import { functionRevisionId, renderForFunctionViewer, runSetup, runTeardown } from './helpers/functionViewerDetailsTestHelpers.js';

const functionZid = existingFunctionFromApi[ Constants.Z_PERSISTENTOBJECT_ID ][ Constants.Z_STRING_VALUE ];
const implementationInCodeZid =
	existingImplementationInCodeFromApi[ Constants.Z_PERSISTENTOBJECT_ID ][ Constants.Z_STRING_VALUE ];
const implementationByCompositionZid =
	existingImplementationByCompositionFromApi[ Constants.Z_PERSISTENTOBJECT_ID ][ Constants.Z_STRING_VALUE ];
const existingFailedTesterZid = existingTesterFromApi.failedTesterZid;

describe( 'WikiLambda frontend, function viewer details tab', () => {
	let apiPostWithEditTokenMock;
	beforeEach( () => {
		const setupResult = runSetup();
		apiPostWithEditTokenMock = setupResult.apiPostWithEditTokenMock;
	} );

	afterEach( () => {
		runTeardown();
	} );

	it( 'allows connecting a function implementation', async () => {
		const { findByLabelText } = renderForFunctionViewer();

		// ASSERT: The "disconnected" implementation is shown in the table.
		const implementationsTable = await findByLabelText( 'Implementations' );
		await waitFor( () => expect( within( implementationsTable ).getAllByRole( 'row' ) ).toHaveLength( 3 ) );
		const secondImplementationRow = within( implementationsTable ).getAllByRole( 'row' )[ 2 ];
		await waitFor(
			() => expect( secondImplementationRow ).toHaveTextContent( 'Implementation in code, in English' ) );

		// ASSERT: The "disconnected" implementation is shown as deactivated.
		expect( secondImplementationRow ).toHaveTextContent( 'Disconnected' );

		// ACT: Select the "disconnected" implementation in the table.
		await fireEvent.update( within( secondImplementationRow ).getByRole( 'checkbox' ), true );

		// ACT: Click connect button.
		await fireEvent.click( within( implementationsTable ).getByText( 'Connect' ) );

		// ASSERT: Correct ZObject was posted to the API.
		await waitFor( () => expect( apiPostWithEditTokenMock ).toHaveBeenCalledWith( {
			action: 'wikilambda_edit',
			format: 'json',
			formatversion: '2',
			uselang: 'en',
			summary: 'Added list to the approved list of implementations',
			zid: functionZid,
			baserevid: functionRevisionId,
			zobject:
				JSON.stringify(
					expected.zFunctionWithImplementationsAndTesters(
						[ implementationByCompositionZid, implementationInCodeZid ], [ existingFailedTesterZid ]
					)
				)
		}, { signal: undefined } ) );
	} );
} );
