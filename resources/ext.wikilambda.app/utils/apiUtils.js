/* eslint-disable camelcase */
/**
 * WikiLambda Vue editor: API calls util
 *
 * All mw.API calls are wrapped in a native Promise to make them easier to test
 * and to make them more predictable.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
'use strict';

const ApiError = require( '../store/classes/ApiError.js' );
const Constants = require( '../Constants.js' );
const { hybridToCanonical } = require( './schemata.js' );

const apiUtils = {
	/**
	 * Creates a new mw.Api object
	 *
	 * @return {mw.Api|mw.ForeignApi}
	 */
	newApi: function () {
		const foreignUrl = mw.config.get( 'wgWikifunctionsBaseUrl' );
		return foreignUrl ?
			new mw.ForeignApi( `${ foreignUrl }/w/api.php`, { anonymous: true } ) :
			new mw.Api();
	},

	/**
	 * Creates a new mw.ForeignApi object pointing at Wikidata.
	 *
	 * @return {mw.ForeignApi}
	 */
	newWikidataApi: function () {
		return new mw.ForeignApi( `${ Constants.WIKIDATA_BASE_URL }/w/api.php`, { anonymous: true } );
	},

	/**
	 * Creates a new mw.ForeignApi object pointing at Wikimedia Commons.
	 *
	 * @return {mw.ForeignApi}
	 */
	newCommonsApi: function () {
		return new mw.ForeignApi( `${ Constants.COMMONS_BASE_URL }/w/api.php`, { anonymous: true } );
	},

	/**
	 * Calls the wikilambdaload_zlanguages internal API
	 * to map language codes (BCP47 / MediaWiki) to ZLanguage ZIDs.
	 *
	 * @param {Object} payload
	 * @param {string[]} payload.codes Array of language codes
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise}
	 */
	fetchLanguageZids: function ( payload ) {
		const api = apiUtils.newApi();

		return new Promise( ( resolve, reject ) => {
			api.get( {
				action: 'query',
				list: 'wikilambdaload_zlanguages',
				format: 'json',
				formatversion: '2',
				wikilambdaload_zlanguages_codes: payload.codes
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( data.query.wikilambdaload_zlanguages ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wikilambda_function_call internal API
	 * https://www.mediawiki.org/wiki/Extension:WikiLambda/API#wikilambda_function_call
	 *
	 * Needs error handling.
	 *
	 * @param {Object} payload
	 * @param {Object} payload.functionCall
	 * @param {string} payload.language
	 * @param {boolean} payload.freshResult
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise}
	 */
	performFunctionCall: function ( payload ) {
		const api = apiUtils.newApi();
		const canonicalJson = JSON.stringify( hybridToCanonical( payload.functionCall ) );

		return new Promise( ( resolve, reject ) => {
			api.post( {
				action: 'wikilambda_function_call',
				format: 'json',
				formatversion: '2',
				wikilambda_function_call_zobject: canonicalJson,
				'wikilambda_function_call_fresh-result': payload.freshResult,
				uselang: payload.language
			}, {
				// The AbortSignal to cancel the request
				signal: payload.signal
			} )
				.then( ( data ) => {
					const maybeNormalResponse = JSON.parse( data.wikilambda_function_call.data );
					const response = hybridToCanonical( maybeNormalResponse );
					resolve( {
						response,
						result: response[ Constants.Z_RESPONSEENVELOPE_VALUE ],
						metadata: response[ Constants.Z_RESPONSEENVELOPE_METADATA ]
					} );
				} )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wikilambda_edit internal API
	 * https://www.mediawiki.org/wiki/Extension:WikiLambda/API#wikilambda_edit
	 *
	 * Needs error handling.
	 *
	 * @param {Object} payload
	 * @param {Object} payload.zobject The canonical ZObject to update
	 * @param {string} payload.zid The zid of the object to update or undefined if new object
	 * @param {string} payload.summary The update summary
	 * @param {string} payload.language The  user language code
	 * @param {number|undefined} payload.baseRevisionId The revision the edit is based on, if
	 *  the API should reject the edit when the object has a newer revision
	 * @param {number|undefined} payload.undo The newest revision that the edit undoes, if any
	 * @param {number|undefined} payload.undoAfter The revision that the undo restores, if any
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise}
	 */
	saveZObject: function ( payload ) {
		// Should never work with foreign API
		const api = new mw.Api();

		return new Promise( ( resolve, reject ) => {
			api.postWithEditToken( {
				action: 'wikilambda_edit',
				format: 'json',
				formatversion: '2',
				summary: payload.summary || '',
				zid: payload.zid,
				zobject: JSON.stringify( payload.zobject ),
				baserevid: payload.baseRevisionId,
				undo: payload.undo,
				undoafter: payload.undoAfter,
				uselang: payload.language
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( data.wikilambda_edit ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wikilambdaload_zobjects internal API
	 * https://www.mediawiki.org/wiki/Extension:WikiLambda/API#wikilambdaload_zobjects
	 *
	 * Doesn't need error handling.
	 *
	 * @param {Object} payload
	 * @param {string} payload.zids The zids to request, separated by pipes. E.g. 'Z1|Z2'
	 * @param {string|undefined} payload.revisions The revisions to request, separated by pipes. E.g. '100|101'
	 * @param {string|undefined} payload.language The preferred language code or none
	 * @param {boolean|undefined} payload.dependencies Whether to fetch their dependencies too
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise}
	 */
	fetchZObjects: function ( payload ) {
		const api = apiUtils.newApi();

		return new Promise( ( resolve, reject ) => {
			api.get( {
				action: 'query',
				list: 'wikilambdaload_zobjects',
				format: 'json',
				formatversion: '2',
				wikilambdaload_zids: payload.zids,
				wikilambdaload_revisions: payload.revisions,
				wikilambdaload_language: payload.language,
				wikilambdaload_get_dependencies: !!payload.dependencies
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( data.query.wikilambdaload_zobjects ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wikilambdasearch_labels internal API
	 * https://www.mediawiki.org/wiki/Extension:WikiLambda/API#wikilambdasearch_labels
	 *
	 * Doesn't need error handling.
	 *
	 * @param {Object} payload
	 * @param {string} payload.input Substring to search by
	 * @param {Array|undefined} payload.types Types of objects to retrieve, separated by pipes
	 * @param {Array|undefined} payload.returnTypes Return types to retrieve, separated by pipes
	 * @param {string} payload.language The user language code
	 * @param {number} payload.searchContinue When more results are available, use this to continue
	 * @param {boolean} payload.exact Search by exact match
	 * @param {number} payload.limit The maximum number of results to return
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise<Object>|undefined} Promise resolving to an object with 'labels' and 'continue'
	 */
	searchLabels: function ( payload ) {
		const api = apiUtils.newApi();

		return new Promise( ( resolve, reject ) => {
			api.get( {
				action: 'query',
				list: 'wikilambdasearch_labels',
				format: 'json',
				formatversion: '2',
				wikilambdasearch_search: payload.input,
				wikilambdasearch_type: payload.types ? payload.types.join( '|' ) : undefined,
				wikilambdasearch_return_type: payload.returnTypes ? payload.returnTypes.join( '|' ) : undefined,
				wikilambdasearch_language: payload.language,
				wikilambdasearch_exact: payload.exact || undefined,
				wikilambdasearch_limit: payload.limit,
				wikilambdasearch_continue: payload.searchContinue
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( {
					labels: data.query ? data.query.wikilambdasearch_labels : [],
					searchContinue: data.continue ? Number( data.continue.wikilambdasearch_continue ) : null
				} ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wikilambdasearch_functions internal API
	 * https://www.mediawiki.org/wiki/Extension:WikiLambda/API#wikilambdasearch_functions
	 *
	 * Doesn't need error handling.
	 *
	 * @param {Object} payload
	 * @param {string} payload.search Substring to search by
	 * @param {string} payload.language The user language code
	 * @param {boolean} payload.renderable
	 * @param {Array} payload.inputTypes
	 * @param {string} payload.outputType
	 * @param {number} payload.limit The maximum number of results to return
	 * @param {number} payload.searchContinue When more results are available, use this to continue
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise<Object>|undefined} Promise resolving to an object with 'objects' and 'continue'
	 */
	searchFunctions: function ( payload ) {
		const api = apiUtils.newApi();

		return new Promise( ( resolve, reject ) => {
			api.get( {
				action: 'query',
				list: 'wikilambdasearch_functions',
				format: 'json',
				formatversion: '2',
				wikilambdasearch_functions_search: payload.search,
				wikilambdasearch_functions_language: payload.language,
				wikilambdasearch_functions_renderable: payload.renderable,
				wikilambdasearch_functions_input_types: payload.inputTypes,
				wikilambdasearch_functions_output_type: payload.outputType,
				wikilambdasearch_functions_limit: payload.limit,
				wikilambdasearch_functions_continue: payload.searchContinue
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( {
					objects: data.query ? data.query.wikilambdasearch_functions : [],
					searchContinue: data.continue ?
						Number( data.continue.wikilambdasearch_functions_continue ) :
						null
				} ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wikilambda_perform_test internal API
	 * https://www.mediawiki.org/wiki/Extension:WikiLambda/API#wikilambda_perform_test
	 *
	 * @param {Object} payload
	 * @param {string} payload.functionZid Zid of the function to test
	 * @param {Array} payload.implementations List of implementations to test
	 * @param {Array} payload.testers List of tests to run
	 * @param {string} payload.language The user language code
	 * @param {boolean} [payload.fresh] Run the test again now with the latest data and store
	 *   the new result; needs exactly one saved implementation and one saved test (T445800)
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise}
	 */
	performTests: function ( payload ) {
		const api = apiUtils.newApi();
		const params = {
			action: 'wikilambda_perform_test',
			format: 'json',
			formatversion: '2',
			wikilambda_perform_test_zfunction: payload.functionZid,
			wikilambda_perform_test_zimplementations: payload.implementations.join( '|' ),
			wikilambda_perform_test_ztesters: payload.testers.join( '|' ),
			uselang: payload.language
		};

		// A fresh test result is a POST with a CSRF token. We set the token as
		// wikilambda_perform_test_token ourselves, because postWithToken would add
		// the token parameter without the prefix
		const options = { signal: payload.signal };
		const request = !payload.fresh ?
			api.get( params, options ) :
			api.getToken( 'csrf' ).then( ( token ) => {
				params.wikilambda_perform_test_fresh = true;
				params.wikilambda_perform_test_token = token;
				return api.post( params, options );
			} );

		return new Promise( ( resolve, reject ) => {
			request
				.then( ( data ) => {
					if ( data.query.wikilambda_perform_test ) {
						return resolve( data.query.wikilambda_perform_test );
					}
					// Successful call, but has no data:
					// Check for warnings or build undefined error
					return reject( ApiError.fromMwApiSuccess( data ) );
				} )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wikilambdafn_search internal API
	 * https://www.mediawiki.org/wiki/Extension:WikiLambda/API#wikilambdafn_search
	 *
	 * Doesn't need error handling.
	 *
	 * @param {Object} payload
	 * @param {string} payload.functionZid Zid of the function to test
	 * @param {string} payload.type What type of object to fetch (Z20 or Z14)
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise}
	 */
	fetchFunctionObjects: function ( payload ) {
		const api = apiUtils.newApi();

		return new Promise( ( resolve, reject ) => {
			api.get( {
				action: 'query',
				list: 'wikilambdafn_search',
				format: 'json',
				formatversion: '2',
				wikilambdafn_zfunction_id: payload.functionZid,
				wikilambdafn_type: payload.type,
				wikilambdafn_limit: Constants.API_LIMIT_MAX
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( data.query.wikilambdafn_search ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the Commons Action API to search for media files by keyword.
	 * Uses generator=search in File (namespace 6).
	 * https://www.mediawiki.org/wiki/API:Search
	 *
	 * @param {Object} payload
	 * @param {string} payload.search - Search term
	 * @param {number|null} [payload.searchContinue] - Offset for pagination
	 * @param {AbortSignal} [payload.signal] - Optional AbortSignal to cancel the request
	 * @return {Promise}
	 */
	searchCommonsMedia: function ( payload ) {
		const api = apiUtils.newCommonsApi();
		const params = {
			action: 'query',
			format: 'json',
			formatversion: '2',
			generator: 'search',
			gsrsearch: payload.search,
			gsrnamespace: '6',
			gsrlimit: '10',
			prop: 'imageinfo|pageimages',
			iiprop: 'url|mime',
			piprop: 'thumbnail',
			pithumbsize: '120'
		};
		if ( payload.searchContinue ) {
			params.gsroffset = payload.searchContinue;
		}
		return new Promise( ( resolve, reject ) => {
			api.get( params, {
				signal: payload.signal
			} )
				.then( ( data ) => {
					const rawPages = data.query ? data.query.pages : [];
					// generator=search returns an object keyed by pageid; normalise to array
					const pages = Array.isArray( rawPages ) ?
						rawPages :
						Object.values( rawPages );
					// Sort by index so results appear in search-relevance order
					pages.sort( ( a, b ) => ( a.index || 0 ) - ( b.index || 0 ) );
					const searchContinue = data.continue ? data.continue.gsroffset : null;
					resolve( { pages, searchContinue } );
				} )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the Commons Action API to fetch media metadata for specific page IDs.
	 * Used to load display data (title, thumbnail) for a known M-ID.
	 *
	 * @param {Object} payload
	 * @param {string} payload.ids - Page IDs joined by pipes (numeric, no "M" prefix)
	 * @param {AbortSignal} [payload.signal] - Optional AbortSignal to cancel the request
	 * @return {Promise<Object>}
	 */
	fetchCommonsMediaByIds: function ( payload ) {
		const api = apiUtils.newCommonsApi();
		return new Promise( ( resolve, reject ) => {
			api.get( {
				action: 'query',
				format: 'json',
				formatversion: '2',
				pageids: payload.ids,
				prop: 'imageinfo',
				iiprop: 'url',
				iiurlwidth: 250
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( data ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wbsearchentities Wikidata Action API
	 * https://www.wikidata.org/w/api.php?action=help&modules=wbsearchentities
	 *
	 * @param {Object} payload
	 * @param {string} payload.language user language code
	 * @param {string} payload.type type of Wikidata entity
	 * @param {string} payload.search search term
	 * @param {number} payload.searchContinue When more results are available, use this to continue
	 * @param {AbortSignal} [payload.signal] Optional AbortSignal to cancel the request
	 * @return {Promise}
	 */
	searchWikidataEntities: function ( payload ) {
		const api = apiUtils.newWikidataApi();
		const params = {
			action: 'wbsearchentities',
			format: 'json',
			formatversion: '2',
			language: payload.language,
			uselang: payload.language,
			search: payload.search,
			type: payload.type,
			limit: '10',
			props: 'url'
		};
		if ( payload.searchContinue ) {
			params.continue = payload.searchContinue;
		}
		return new Promise( ( resolve, reject ) => {
			api.get( params, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( {
					search: data.search ? data.search : [],
					searchContinue: data[ 'search-continue' ] ? Number( data[ 'search-continue' ] ) : null
				} ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wbgetentities Wikidata Action API
	 * https://www.wikidata.org/w/api.php?action=help&modules=wbgetentities
	 *
	 * @param {Object} payload
	 * @param {string} payload.language user language code
	 * @param {string} payload.ids entity Ids to fetch, separated by pipes and max 50 (API limit)
	 * @param {string} [payload.props] wbgetentities `props` value to restrict the response (e.g.
	 *  'labels'); when omitted, the API returns the full entity payload.
	 * @param {AbortSignal} [payload.signal] Optional AbortSignal to cancel the request
	 * @return {Promise}
	 */
	fetchWikidataEntities: function ( payload ) {
		const api = apiUtils.newWikidataApi();
		return new Promise( ( resolve, reject ) => {
			api.get( {
				action: 'wbgetentities',
				format: 'json',
				formatversion: '2',
				languages: payload.language,
				languagefallback: true,
				ids: payload.ids,
				props: payload.props || undefined
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( data ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wikifunctions_html_sanitiser internal API
	 * https://www.mediawiki.org/wiki/Extension:WikiLambda/API#wikifunctions_html_sanitiser
	 *
	 * Sanitises HTML fragments for safe user-facing display.
	 *
	 * @param {Object} payload
	 * @param {string} payload.html The HTML string to sanitise
	 * @param {AbortSignal} [payload.signal] Optional AbortSignal to cancel the request
	 * @return {Promise<string>} Promise resolving to the sanitised HTML string
	 */
	sanitiseHtmlFragment: function ( payload ) {
		// Always local, never the foreign API: postWithEditToken's CSRF-token fetch is
		// refused cross-origin (T426024). The sanitiser endpoint is registered on every
		// wiki where WikiLambda loads, so this works in both repo and client modes.
		const api = new mw.Api();

		return new Promise( ( resolve, reject ) => {
			api.postWithEditToken( {
				action: 'wikifunctions_html_sanitiser',
				format: 'json',
				formatversion: '2',
				html: payload.html
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( {
					html: data.wikifunctions_html_sanitiser ? data.wikifunctions_html_sanitiser.value : ''
				} ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls mediawiki query Action API go get basic page info given a list of Ids
	 * https://www.mediawiki.org/w/api.php?action=help&modules=query%2Binfo
	 *
	 * @param {Object} payload
	 * @param {Array} payload.titles page Ids to fetch
	 * @param {AbortSignal} [payload.signal] Optional AbortSignal to cancel the request
	 * @return {Promise<Array>}
	 */
	fetchPageInfo: function ( payload ) {
		// Should never work with foreign API
		const api = new mw.Api();

		return new Promise( ( resolve, reject ) => {
			api.get( {
				action: 'query',
				prop: 'info',
				titles: payload.titles,
				format: 'json',
				formatversion: '2'
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => resolve( data.query.pages ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the action=edit API for saving abstract wiki content.
	 *
	 * Needs error handling.
	 *
	 * @param {Object} payload
	 * @param {Object} payload.content
	 * @param {string} payload.title
	 * @param {string} payload.summary
	 * @param {Object|undefined} payload.undo The undo revisions ({ rev, after }), if the content
	 *  is the unchanged content of an undo request
	 * @param {Object|undefined} payload.captcha The CAPTCHA fields from ConfirmEdit's CaptchaWidget
	 * @param {string|undefined} payload.cloneFrom The title of the copied article, if the new
	 *  article is a copy of another article, for the copy tag (T442013)
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise}
	 */
	saveAbstractWikiContent: function ( payload ) {
		// Should never work with foreign API
		const api = new mw.Api();

		// Core makes the content of an undo itself, and marks the edit as an undo
		const contentParams = payload.undo ?
			{ undo: payload.undo.rev, undoafter: payload.undo.after } :
			{ text: JSON.stringify( payload.content, null, 4 ) };
		const cloneParams = payload.cloneFrom ? { abstractwikiclonefrom: payload.cloneFrom } : {};

		return new Promise( ( resolve, reject ) => {
			api.postWithEditToken( Object.assign( {
				action: 'edit',
				format: 'json',
				formatversion: '2',
				summary: payload.summary || '',
				title: payload.title
			}, contentParams, cloneParams, payload.captcha ), {
				signal: payload.signal
			} )
				.then( ( data ) => {
					// A CAPTCHA request is a failed edit, not an API error.
					if ( data.edit.result === 'Success' ) {
						resolve( data.edit );
					} else {
						reject( new ApiError( 'edit-failure', data ) );
					}
				} )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the action=abstractwiki_fetch_section API for retrieving the current
	 * stored fragments for a given topic/section/language.
	 *
	 * Needs error handling.
	 *
	 * @param {Object} payload
	 * @param {string} payload.topic
	 * @param {string} payload.section
	 * @param {string} payload.language
	 * @param {Array|undefined} payload.fragments
	 * @param {number|undefined} payload.revision Revision/id to read the persisted fragments from
	 *  or latest revision if undefined. Ignored when fragments given.
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise}
	 */
	fetchAbstractWikiSection: function ( payload ) {
		// Should never work with foreign API
		const api = new mw.Api();
		const params = {
			action: 'abstractwiki_fetch_section',
			format: 'json',
			formatversion: '2',
			abstractwiki_fetch_section_topic: payload.topic,
			abstractwiki_fetch_section_section: payload.section,
			abstractwiki_fetch_section_language: payload.language,
			abstractwiki_fetch_section_fragments: payload.fragments,
			abstractwiki_fetch_section_revision: payload.revision
		};
		const options = { signal: payload.signal };
		// Fetching a section's persisted fragments is an idempotent read served as
		// a cacheable GET, like the sibling abstractwiki_run_fragment API. Supplying
		// unsaved fragments flips the API to its POST-only render path.
		// We get csrf token, manually set it as abstractwiki_fetch_section_token,
		// because postWithToken would add the token parameter without the prefix
		const request = payload.fragments === undefined ?
			api.get( params, options ) :
			api.getToken( 'csrf' ).then( ( token ) => {
				params.abstractwiki_fetch_section_token = token;
				return api.post( params, options );
			} );
		return new Promise( ( resolve, reject ) => {
			request
				.then( ( data ) => resolve( data.abstractwiki_fetch_section ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the action=abstractwiki_run_fragment API for generating the sanitized
	 * preview of a given Abstract Wiki content fragment.
	 *
	 * Needs error handling.
	 *
	 * @param {Object} payload
	 * @param {string} payload.qid
	 * @param {string} payload.language
	 * @param {Object} payload.fragment
	 * @param {boolean} [payload.async] When true, the API only returns the stored value
	 *  (or pending), and a server job renders the fragment
	 * @param {boolean} [payload.fresh] When true, the API regenerates the fragment with
	 *  the latest data, bypassing the stored value and the caches (T441584).
	 * @param {AbortSignal} payload.signal The AbortSignal to cancel the request
	 * @return {Promise}
	 */
	runAbstractWikiFragment: function ( payload ) {
		// Should never work with foreign API
		const api = new mw.Api();
		const canonicalJson = JSON.stringify( hybridToCanonical( payload.fragment ) );
		const params = {
			action: 'abstractwiki_run_fragment',
			format: 'json',
			formatversion: '2',
			abstractwiki_run_fragment_qid: payload.qid,
			abstractwiki_run_fragment_language: payload.language,
			abstractwiki_run_fragment_fragment: canonicalJson
		};
		if ( payload.async ) {
			params.abstractwiki_run_fragment_async = true;
		}

		// A fresh render is a POST with a CSRF token. We set the token as
		// abstractwiki_run_fragment_token ourselves, because postWithToken would add
		// the token parameter without the prefix (as in fetchAbstractWikiSection)
		const options = { signal: payload.signal };
		const request = !payload.fresh ?
			api.get( params, options ) :
			api.getToken( 'csrf' ).then( ( token ) => {
				params.abstractwiki_run_fragment_fresh = true;
				params.abstractwiki_run_fragment_token = token;
				return api.post( params, options );
			} );

		return new Promise( ( resolve, reject ) => {
			request
				.then( ( data ) => resolve( data.abstractwiki_run_fragment ) )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	},

	/**
	 * Calls the wikilambdafn_usage query API to get how many pages use a given
	 * Function, and how many wikis they are on.
	 *
	 * The property is empty for a Function that nothing uses yet, so fall back to
	 * zeroes rather than making the caller handle a missing object.
	 *
	 * @param {Object} payload
	 * @param {string} payload.zid The Function's ZID
	 * @param {AbortSignal} [payload.signal] Optional AbortSignal to cancel the request
	 * @return {Promise<{pages: number, wikis: number, pagesLimited: boolean}>}
	 *   pagesLimited is true when the real page count is higher than the API counts to,
	 *   so pages is a floor rather than an exact figure.
	 */
	fetchFunctionUsage: function ( payload ) {
		// Only the repo stores usage, so this must never work with a foreign API
		const api = new mw.Api();

		return new Promise( ( resolve, reject ) => {
			api.get( {
				action: 'query',
				prop: 'wikilambdafn_usage',
				titles: payload.zid,
				format: 'json',
				formatversion: '2',
				// The counts are the same for everyone and are cached server-side anyway,
				// so let the CDN and the browser absorb repeat views. The Action API only
				// sends public cache headers when one of these is set.
				maxage: 300,
				smaxage: 300
			}, {
				signal: payload.signal
			} )
				.then( ( data ) => {
					const page = data.query.pages[ 0 ] || {};
					const usage = page.wikilambdafn_usage || {};
					resolve( {
						pages: usage.pages || 0,
						wikis: usage.wikis || 0,
						pagesLimited: !!usage.pagesLimited
					} );
				} )
				.catch( ( ...args ) => reject( ApiError.fromMwApiRejection( ...args ) ) );
		} );
	}
};
module.exports = apiUtils;
