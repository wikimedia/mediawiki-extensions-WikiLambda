/*!
 * Rigging for the WikiLambda browser Vitest UX unit testing suite
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

/* global mockLocalStorage, mockSessionStorage */
// Assign things to "global" here if you want them to be globally available during tests
import '@testing-library/jest-dom/vitest';
import { configure } from '@testing-library/dom';
import { config } from '@vue/test-utils';
import { createTestingPinia } from '@pinia/testing';
// eslint-disable-next-line n/no-unsupported-features/node-builtins
import { webcrypto } from 'node:crypto';
import { setImmediate } from 'node:timers';
import $ from 'jquery';
import Constants from './resources/ext.wikilambda.app/Constants.js';
import { mockWindowLocation, restoreWindowLocation } from './tests/vitest/fixtures/location.js';
import { mockAbortController, restoreAbortController } from './tests/vitest/fixtures/abortController.js';
import baseEnglishMessages from './i18n/en.json';
import englishVeMessages from './i18n/ve/en.json';
import englishAbstractMessages from './i18n/abstract/en.json';
import englishApiMessages from './i18n/api/en.json';
import englishApiAbstractMessages from './i18n/api/abstract/en.json';

// Use Node's webcrypto for Web Crypto API in tests
// jsdom provides crypto but without subtle, so we replace it with webcrypto
Object.defineProperty( global, 'crypto', { value: webcrypto, writable: true, configurable: true } );

global.$ = $;

global.mockLocalStorage = {};
global.mockSessionStorage = {};

global.toQueryParam = function ( param ) {
	return Object.keys( param )
		.map( ( key ) => key + '=' + param[ key ] )
		.join( '&' );
};

function Api() {}
Api.prototype.get = vi.fn().mockReturnValue( $.Deferred().resolve().promise() );
Api.prototype.postWithToken = vi.fn().mockReturnValue( $.Deferred().resolve().promise() );

function ForeignApi() {}
ForeignApi.prototype.get = vi.fn().mockReturnValue( $.Deferred().resolve().promise() );

// jsdom is an incomplete mock of the browser API, including no scrollIntoView()
// that is used by Codex; make sure it doesn't trigger fatals.
// eslint-disable-next-line no-undef
Element.prototype.scrollIntoView = vi.fn();

class Title {
	constructor( page ) {
		this.page = page;
	}

	getUrl( param ) {
		if ( param && Object.keys( param ).length > 0 ) {
			param.title = this.page;
			return Constants.PATHS.ROUTE_FORMAT_ONE + '?' + global.toQueryParam( param );
		}

		return Constants.PATHS.ROUTE_FORMAT_TWO + this.page;
	}
}

const upstreami18n = {
	cancel: 'Cancel',
	'colon-separator': ': ',
	'comma-separator': ', ',
	'communityconfiguration-editor-array-remove-element-label-screen-reader': 'Remove Element',
	missingsummary: '<strong>Reminder:</strong> You have not provided an edit summary.\nIf you click "$1" again, your edit will be published without one.',
	parentheses: '($1)',
	'quotation-marks': '"$1"'
};
const englishMessages = Object.assign(
	{},
	baseEnglishMessages,
	englishVeMessages,
	englishAbstractMessages,
	englishApiMessages,
	englishApiAbstractMessages,
	upstreami18n
);

class Mocki18n {
	constructor( string, ...params ) {
		this.string = string;
		this.paramsList = params;
	}

	interpolate( str ) {
		if ( !str ) {
			return '';
		}
		if ( this.paramsList.length ) {
			let interpolated = str;
			this.paramsList.forEach( ( param, index ) => {
				interpolated = interpolated.replace( new RegExp( `\\$${ index + 1 }`, 'g' ), param );
			} );
			return interpolated;
		}
		return str;
	}

	text() {
		return this.interpolate( englishMessages[ this.string ] );
	}

	escaped() {
		return this.interpolate( englishMessages[ this.string ] ).replace( /"/g, '&quot;' );
	}

	toString() {
		return this.text();
	}

	params( params = [] ) {
		this.paramsList = params;
		return this;
	}

	parse() {
		return this.text();
	}

	exists() {
		return Object.prototype.hasOwnProperty.call( englishMessages, this.string );
	}
}

// Stable Test Kitchen instrument stub, shared across getInstrument() calls so
// tests can assert on the same submitInteraction mock.
const testKitchenInstrument = {
	submitInteraction: vi.fn( ( action, interactionData ) => {

		console.log( 'Test Kitchen event emitted using submitInteraction: ' + action + ' - ' + JSON.stringify( interactionData ) );
	} ),
	send: vi.fn(),
	// Real InstrumentInterface#setSchema is chainable (returns the instrument).
	setSchema: vi.fn( () => testKitchenInstrument )
};

// Mock MW object
global.mw = {
	Api: Api,
	ForeignApi: ForeignApi,
	config: {
		get: vi.fn( ( endpoint ) => {
			switch ( endpoint ) {
				case 'wgWikiLambda':
					return {
						createNewPage: true,
						viewmode: true,
						zobject: { Z1K1: 'Z2', Z2K1: 'Z0' },
						zlangZid: 'Z1002',
						zlang: 'en'
					};
				case 'wgWikifunctionsBaseUrl':
					return null;
				case 'wgWikiLambdaAbstractPrimaryNamespace':
					return 'Abstract_Wikipedia';
				case 'wgWikiLambdaSuggestedFunctions':
				case 'wgWikiLambdaAbstractSuggestions':
					return [];
				case 'wgUserLanguage':
					return 'en';
				case 'wgPageContentLanguage':
					return 'en';
				default:
					return null;
			}
		} ),
		values: {
			wgUserName: 'username'
		}
	},
	loader: {
		// No extra ResourceLoader module is registered by default, so the app
		// falls back to the editor that WikiLambda bundles.
		getState: vi.fn().mockReturnValue( null ),
		using: vi.fn().mockResolvedValue( vi.fn() )
	},
	log: {
		error: vi.fn(),
		warn: vi.fn(),
		deprecate: vi.fn()
	},
	user: {
		isAnon: vi.fn().mockReturnValue( true ),
		options: {
			// Core defaults for the preferences that the app reads
			get: vi.fn( ( key ) => ( { forceeditsummary: 0, useeditwarning: 1 } )[ key ] ?? null )
		},
		getRights: vi.fn().mockReturnValue( {
			then: vi.fn().mockReturnValue( [] )
		} )
	},
	language: {
		getFallbackLanguageChain: function () {
			return [ 'en' ];
		},
		listToText: function () {
			return 'list';
		},
		convertNumber: function ( num ) {
			// Simple mock implementation: format numbers with comma separators
			return new Intl.NumberFormat( 'en-US' ).format( num );
		}
	},
	storage: {
		get: vi.fn( ( key ) => mockLocalStorage[ key ] ),
		set: vi.fn( ( key, value ) => {
			mockLocalStorage[ key ] = value;
		} ),
		session: {
			get: vi.fn( ( key ) => mockSessionStorage[ key ] || null ),
			set: vi.fn( ( key, value ) => {
				mockSessionStorage[ key ] = value;
			} ),
			remove: vi.fn( ( key ) => {
				delete mockSessionStorage[ key ];
			} )
		}
	},
	track: vi.fn( ( trackkey, trackmessage ) => {

		console.log( 'Log emitted: ' + trackkey + ' - ' + trackmessage );
	} ),
	testKitchen: {
		getInstrument: vi.fn( () => testKitchenInstrument )
	},
	message: vi.fn( ( str, ...params ) => new Mocki18n( str, ...params ) ),
	msg: vi.fn( ( str, ...params ) => new Mocki18n( str, ...params ) ),
	Uri: vi.fn().mockReturnValue( {
		path: vi.fn(),
		query: vi.fn()
	} ),
	Title: Title

	// other mw properties as needed...
};

// Mock i18n & store for all tests
global.$i18n = vi.fn( ( str, ...params ) => new Mocki18n( str, ...params ) );

config.global.mocks = {
	$i18n: global.$i18n
};

config.global.provide = {
	i18n: global.$i18n // This makes inject('i18n') work in Composition API tests
};

config.global.directives = {
	'i18n-html': ( el, binding ) => {
		el.innerHTML = global.mw.message( binding.arg, binding.value ).parse();
	}
};

global.store = createTestingPinia();
config.global.plugins = [ global.store ];

// Suppress Test Kitchen event logs
const originalLog = console.log;
console.log = function ( ...args ) {
	if (
		typeof args[ 0 ] === 'string' &&
			args[ 0 ].startsWith( 'Test Kitchen event emitted using submitInteraction' )
	) {
		return; // Suppress this log
	}
	originalLog.apply( console, args );
};

// Testing Library's waitFor() only steps through fake timers when it finds Jest's global.
// https://github.com/testing-library/dom-testing-library/issues/987
global.jest = {
	advanceTimersByTime: ( ms ) => vi.advanceTimersByTime( ms )
};

// With fake timers, each waitFor() step lets only a few promise steps run.
// Wait for a real macrotask, so that all pending promises complete.
configure( {
	// eslint-disable-next-line camelcase
	unstable_advanceTimersWrapper: async ( callback ) => {
		callback();
		await new Promise( ( resolve ) => {
			setImmediate( resolve );
		} );
	}
} );

beforeEach( () => {
	mockWindowLocation( 'http://localhost/' );
	mockAbortController();
} );

afterEach( () => {
	restoreWindowLocation();
	restoreAbortController();
} );
