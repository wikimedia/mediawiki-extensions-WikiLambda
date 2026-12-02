/*!
 * WikiLambda unit test suite for the Pinia store
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import { createPinia, setActivePinia } from 'pinia';
import useMainStore from '../../../resources/ext.wikilambda.app/store/index.js';

describe( 'Pinia store (index.js)', () => {
	beforeEach( () => {
		setActivePinia( createPinia() );
	} );

	it( 'should export a function', () => {
		const store = useMainStore();
		expect( store ).toBeDefined();
	} );
} );
