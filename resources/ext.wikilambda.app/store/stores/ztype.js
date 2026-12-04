/*!
 * WikiLambda Vue editor: Pinia store module for advanced type features.
 * Handles parsers and renderers.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const Constants = require( '../../Constants.js' );
const { performFunctionCall } = require( '../../utils/apiUtils.js' );
const {
	getZObjectType,
	createParserCall,
	createRendererCall
} = require( '../../utils/zobjectUtils.js' );
const storeUtils = require( '../../utils/storeUtils.js' );

module.exports = {
	state: {
		/**
		 * Collection of renderers indexed by type,
		 * with null for a type which has no renderer
		 */
		renderers: {},
		/**
		 * Collection of parsers indexed by type,
		 * with null for a type which has no parser
		 */
		parsers: {},
		/**
		 * Collection of renderer examples indexed by
		 * rendererZid and testerZid
		 * {
		 *  <rendererZid>: {
		 *    <testerZid>: <exampleResult>,
		 *    <testerZid>: <exampleResult>
		 *  }
		 * }
		 */
		rendererExamples: {},
		/**
		 * Array of promises of pending running parser
		 * functions
		 */
		parserPromises: [],
		/**
		 * Cache of renderer data indexed by cache key.
		 * Cache key format: `${JSON.stringify(canonicalZobject)}|${rendererZid}|${zlang}`
		 * {
		 *  <cacheKey>: <dataObject>
		 *  // Full data object returned from performFunctionCall
		 *  // with data.response.Z_RESPONSEENVELOPE_VALUE
		 *  // and data.response.Z_RESPONSEENVELOPE_METADATA
		 * }
		 */
		rendererData: {},
		/**
		 * Map of in-flight renderer requests. Written only by
		 * `storeUtils.doDeduplicatedFetch`.
		 * Key: `${JSON.stringify(canonicalZobject)}|${rendererZid}|${zlang}`
		 * Value: Promise resolving to the renderer data
		 *
		 * @type {Map<string, Promise>}
		 */
		rendererPromises: new Map()
	},

	getters: {
		/**
		 * Returns the renderer Zid for a given type, null if the type
		 * has no renderer, or undefined if the type has not been fetched yet.
		 *
		 * @param {Object} state
		 * @return {Function}
		 */
		getRendererZid: function ( state ) {
			/**
			 * @param {string} type
			 * @return {string|null|undefined}
			 */
			const findRendererZid = ( type ) => state.renderers[ type ];
			return findRendererZid;
		},

		/**
		 * Returns the parser Zid for a given type, null if the type
		 * has no parser, or undefined if the type has not been fetched yet.
		 *
		 * @param {Object} state
		 * @return {Function}
		 */
		getParserZid: function ( state ) {
			/**
			 * @param {string} type
			 * @return {string|null|undefined}
			 */
			const findParserZid = ( type ) => state.parsers[ type ];
			return findParserZid;
		},

		/**
		 * Returns whether the given type has a renderer in storage
		 *
		 * @param {Object} state
		 * @return {Function}
		 */
		hasRenderer: function ( state ) {
			/**
			 * @param {string} type
			 * @return {boolean}
			 */
			const checkRenderer = ( type ) => type in state.renderers && !!state.renderers[ type ];
			return checkRenderer;
		},
		/**
		 * Returns whether the given type has a parser in storage
		 *
		 * @param {Object} state
		 * @return {Function}
		 */
		hasParser: function ( state ) {
			/**
			 * @param {string} type
			 * @return {boolean}
			 */
			const checkParser = ( type ) => type in state.parsers && !!state.parsers[ type ];
			return checkParser;
		},

		/**
		 * Returns the generated examples for a given renderer, in the order of its
		 * connected tests rather than the order they were loaded.
		 * If testZid is present as an argument, filters the results to return only that value.
		 *
		 * @param {Object} state
		 * @return {Function}
		 */
		getRendererExamples: function ( state ) {
			/**
			 * @param {string} rendererZid
			 * @param {string|undefined} testZid
			 * @return {Array}
			 */
			const findRendererExamples = ( rendererZid, testZid = undefined ) => {
				const filteredExamples = [];
				const examples = state.rendererExamples[ rendererZid ];
				if ( examples ) {
					const connectedTestZids = this.getConnectedObjects( rendererZid, Constants.Z_FUNCTION_TESTERS );
					const testPosition = ( zid ) => {
						const index = connectedTestZids.indexOf( zid );
						return index === -1 ? connectedTestZids.length : index;
					};
					const orderedTestZids = Object.keys( examples )
						.sort( ( a, b ) => testPosition( a ) - testPosition( b ) );
					for ( const key of orderedTestZids ) {
						if ( examples[ key ] ) {
							filteredExamples.push( { testZid: key, result: examples[ key ] } );
						}
					}
				}
				return testZid ?
					filteredExamples.filter( ( item ) => item.testZid === testZid ) :
					filteredExamples;
			};
			return findRendererExamples;
		},

		/**
		 * Returns a Promise that will be resolved when all pending
		 * parsers will finish running. Those which run successfully will
		 * be resolved once the parser response is persisted in the state.
		 * The ones which fail will be resolved immediately, as nothing is
		 * persisted in the state.
		 *
		 * @param {Object} state
		 * @return {Promise}
		 */
		waitForRunningParsers: function ( state ) {
			return Promise.all( state.parserPromises );
		},

		/**
		 * Returns the cached rendered value data for a given zobject, rendererZid, and zlang.
		 * Returns undefined if not cached.
		 *
		 * @param {Object} state
		 * @return {Function}
		 */
		getRendererData: function ( state ) {
			/**
			 * @param {string} cacheKey
			 * @return {Object|undefined} Full data object with data.response.Z_RESPONSEENVELOPE_VALUE
			 */
			const findRendererData = ( cacheKey ) => state.rendererData[ cacheKey ];
			return findRendererData;
		}
	},

	actions: {
		/**
		 * Add a running parser promise into the parserPromises
		 * state array.
		 *
		 * @param {Promise} promise
		 */
		addParserPromise: function ( promise ) {
			this.parserPromises.push( promise );
		},

		/**
		 * Add renderer to the renderer collection
		 *
		 * @param {Object} payload
		 * @param {string} payload.type
		 * @param {string|null} payload.renderer null if the type has no renderer
		 */
		setRenderer: function ( payload ) {
			this.renderers[ payload.type ] = payload.renderer;
		},

		/**
		 * Add parser to the parser collection
		 *
		 * @param {Object} payload
		 * @param {string} payload.type
		 * @param {string|null} payload.parser null if the type has no parser
		 */
		setParser: function ( payload ) {
			this.parsers[ payload.type ] = payload.parser;
		},

		/**
		 * Sets the value of a renderer example result
		 *
		 * @param {Object} payload
		 * @param {string} payload.rendererZid
		 * @param {string} payload.testZid
		 * @param {Promise|string} payload.example
		 */
		setRendererExample: function ( payload ) {
			if ( !( payload.rendererZid in this.rendererExamples ) ) {
				this.rendererExamples[ payload.rendererZid ] = {};
			}
			this.rendererExamples[ payload.rendererZid ][ payload.testZid ] = payload.example;
		},

		/**
		 * Stores a rendered value data in the cache.
		 *
		 * @param {Object} payload
		 * @param {string} payload.cacheKey
		 * @param {Object} payload.data Full data object returned from performFunctionCall
		 */
		setRendererData: function ( payload ) {
			this.rendererData[ payload.cacheKey ] = payload.data;
		},

		/**
		 * Returns the cache key for a given renderer.
		 *
		 * @param {Object} payload
		 * @param {Object|Array|string} payload.zobject
		 * @param {string} payload.rendererZid
		 * @param {string} payload.zlang
		 * @return {string}
		 */
		getRendererCacheKey: function ( payload ) {
			return `${ JSON.stringify( payload.zobject ) }|${ payload.rendererZid }|${ payload.zlang }`;
		},

		/**
		 * Given any Object/Z1 and a Language/Z60, it runs
		 * its renderer and returns the resulting Object.
		 * TODO (T406160): currently this will return a String/Z6 object,
		 * but in the future this can return other types)
		 *
		 * @param {Object} payload
		 * @param {string} payload.rendererZid
		 * @param {Object|Array|string} payload.zobject
		 * @param {string} payload.zlang
		 * @param {AbortSignal} payload.signal optional signal to abort the request
		 * @return {Promise}
		 */
		runRenderer: function ( payload ) {
			// Run each object once for each renderer and language. Fields that
			// show the same value wait for the request that the first one made.
			return storeUtils.doDeduplicatedFetch( {
				inFlight: this.rendererPromises,
				key: this.getRendererCacheKey( payload ),
				getCached: ( key ) => this.getRendererData( key ),
				setCached: ( key, data ) => this.setRendererData( { cacheKey: key, data } ),
				run: () => {
					// Build the call now, because `payload.zobject` can change
					// while the job waits in the queue.
					const rendererCall = createRendererCall( payload );
					return this.enqueue( () => performFunctionCall( {
						functionCall: rendererCall,
						language: this.getUserLangCode,
						signal: payload.signal
					} ) ).promise;
				}
			} );
		},

		/**
		 * Given any Object/Z1 and a Language/Z60, it runs
		 * its parser and returns the resulting Object.
		 *
		 * Sometimes the response of the parser should be persisted in the
		 * store before other actions (like submission or call function)
		 * take place. The flag wait indicates whether the response of
		 * this parser function should be waited for.
		 *
		 * TODO (T406160): currently this will accept a String/Z6 object,
		 * but in the future it may accept other types)
		 *
		 * @param {Object} payload
		 * @param {string} payload.parserZid
		 * @param {Object|Array|string} payload.zobject
		 * @param {string} payload.zlang
		 * @param {boolean} payload.wait whether this parser should block API calls
		 * @param {AbortSignal} payload.signal optional signal to abort the request
		 * @return {Promise}
		 */
		runParser: function ( payload ) {
			// 1. Create a function call
			const parserCall = createParserCall( payload );

			// 2. Add the parser promise to the parserPromises state array
			// and keep the resolver function to be returned back to the caller.
			let resolver;
			const parserPromise = new Promise( ( resolve, reject ) => {
				resolver = { resolve, reject };
			} );

			// If we want this parser to block other API calls, we add to the parserPromise array
			if ( payload.wait ) {
				this.addParserPromise( parserPromise );
			}

			// 3. Run this function call by calling wikilambda_function_call_zobject
			// and return the response and the Promise resolver function
			const run = () => performFunctionCall( {
				functionCall: parserCall,
				language: this.getUserLangCode,
				signal: payload.signal
			} ).then( ( response ) => {
				response.resolver = resolver;
				return response;
			} ).catch( ( e ) => {
				resolver.resolve();
				throw e;
			} );

			const job = this.enqueue( run );
			return job.promise;
		},

		/**
		 * Generates a renderer example by running its test with the
		 * current user language and saves it in the store for other
		 * similar fields to access it without re-running the same functions
		 * multiple times.
		 *
		 * @param {Object} payload
		 * @param {string} payload.rendererZid
		 * @param {string} payload.testZid
		 * @param {Object} payload.test
		 * @param {string} payload.zlang
		 * @return {Promise}
		 */
		runRendererTest: function ( payload ) {
			// 1. If example is already rendered, ignore this
			if ( this.getRendererExamples( payload.rendererZid, payload.testZid ).length > 0 ) {
				return Promise.resolve();
			}

			// 2. Build test object with current user lang Zid
			const rendererCall = payload.test[ Constants.Z_TESTER_CALL ];
			rendererCall[ `${ payload.rendererZid }K2` ] = payload.zlang;

			// 3. Save empty value in the store under the rendererZid.testZid
			// to avoid re-running the same example multiple times
			this.setRendererExample( {
				rendererZid: payload.rendererZid,
				testZid: payload.testZid,
				example: undefined
			} );

			// 4. Run renderer function
			return performFunctionCall( {
				functionCall: rendererCall,
				language: this.getUserLangCode
			} ).then( ( data ) => {
				const response = data.response[ Constants.Z_RESPONSEENVELOPE_VALUE ];
				if ( response !== Constants.Z_VOID && getZObjectType( response ) === Constants.Z_STRING ) {
					// If rendered value from the test is valid, save in examples
					this.setRendererExample( {
						rendererZid: payload.rendererZid,
						testZid: payload.testZid,
						example: response
					} );
				}
			} );
		}
	}
};
