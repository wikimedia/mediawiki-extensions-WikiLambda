/*!
 * WikiLambda Pinia store: Wikidata Entities module
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

const { searchWikidataEntities, fetchWikidataEntities } = require( '../../../utils/apiUtils.js' );
const Constants = require( '../../../Constants.js' );

module.exports = {
	state: {
		failedEntities: {}
	},
	getters: {
		/**
		 * Returns the batch size for Wikidata API requests
		 *
		 * @return {number}
		 */
		getWikidataBatchSize: function () {
			return Constants.API_LIMIT_WIKIDATA;
		},
		/**
		 * Returns whether the last request for a Wikidata entity failed.
		 * This is only true when the request itself failed; an entity that
		 * Wikidata reports as missing is not a failure.
		 *
		 * @param {Object} state
		 * @return {Function}
		 */
		getWikidataEntityFetchFailed: function ( state ) {
			/**
			 * @param {string} id
			 * @return {boolean}
			 */
			const findWikidataEntityFetchFailed = ( id ) => !!state.failedEntities[ id ];
			return findWikidataEntityFetchFailed;
		},
		/**
		 * Returns the label data for a Wikidata entity by type and id.
		 *
		 * @param {string} type - The Wikidata entity type.
		 * @param {string} id - The Wikidata entity id.
		 * @return {LabelData|undefined} The label data object, or undefined if not found.
		 */
		getWikidataEntityLabelData: function () {
			/**
			 * @param {string} type
			 * @param {string} id
			 * @return {LabelData|undefined}
			 */
			const findWikidataEntityLabelData = ( type, id ) => {
				switch ( type ) {
					case Constants.Z_WIKIDATA_LEXEME:
					case Constants.Z_WIKIDATA_REFERENCE_LEXEME:
						return this.getLexemeLabelData( id );

					case Constants.Z_WIKIDATA_LEXEME_FORM:
					case Constants.Z_WIKIDATA_REFERENCE_LEXEME_FORM:
						return this.getLexemeFormLabelData( id );

					case Constants.Z_WIKIDATA_LEXEME_SENSE:
					case Constants.Z_WIKIDATA_REFERENCE_LEXEME_SENSE:
						return this.getLexemeSenseLabelData( id );

					case Constants.Z_WIKIDATA_ITEM:
					case Constants.Z_WIKIDATA_REFERENCE_ITEM:
						return this.getItemLabelData( id );

					case Constants.Z_WIKIDATA_PROPERTY:
					case Constants.Z_WIKIDATA_REFERENCE_PROPERTY:
						return this.getPropertyLabelData( id );

					default:
						return undefined;
				}
			};
			return findWikidataEntityLabelData;
		},

		/**
		 * Returns the URL for a Wikidata entity by type and id.
		 *
		 * @return {Function}
		 */
		getWikidataEntityUrl: function () {
			/**
			 * @param {string} type
			 * @param {string} id
			 * @return {LabelData|undefined}
			 */
			const findWikidataEntityUrl = ( type, id ) => {
				switch ( type ) {
					case Constants.Z_WIKIDATA_LEXEME:
					case Constants.Z_WIKIDATA_REFERENCE_LEXEME:
						return this.getLexemeUrl( id );

					case Constants.Z_WIKIDATA_LEXEME_FORM:
					case Constants.Z_WIKIDATA_REFERENCE_LEXEME_FORM:
						return this.getLexemeFormUrl( id );

					case Constants.Z_WIKIDATA_LEXEME_SENSE:
					case Constants.Z_WIKIDATA_REFERENCE_LEXEME_SENSE:
						return this.getLexemeSenseUrl( id );

					case Constants.Z_WIKIDATA_ITEM:
					case Constants.Z_WIKIDATA_REFERENCE_ITEM:
						return this.getItemUrl( id );

					case Constants.Z_WIKIDATA_PROPERTY:
					case Constants.Z_WIKIDATA_REFERENCE_PROPERTY:
						return this.getPropertyUrl( id );

					default:
						return undefined;
				}
			};
			return findWikidataEntityUrl;
		},

		/**
		 * Returns a promise that resolves to the Wikidata entity data by type and id.
		 * If the entity is already cached, returns a resolved promise.
		 * If the entity is being fetched, returns the existing promise.
		 * If the entity hasn't been requested, returns a rejected promise.
		 *
		 * @return {Function}
		 */
		getWikidataEntityDataAsync: function () {
			/**
			 * @param {string} type
			 * @param {string} id
			 * @return {Promise<Object>}
			 */
			const findWikidataEntityDataAsync = ( type, id ) => {
				switch ( type ) {
					case Constants.Z_WIKIDATA_LEXEME:
					case Constants.Z_WIKIDATA_REFERENCE_LEXEME: {
						return this.getLexemeDataAsync( id );
					}

					case Constants.Z_WIKIDATA_LEXEME_FORM:
					case Constants.Z_WIKIDATA_REFERENCE_LEXEME_FORM: {
						const [ lexemeId ] = id.split( '-' );
						return this.getLexemeDataAsync( lexemeId ).then( () => {
							const lexemeData = this.getLexemeData( lexemeId );

							if ( lexemeData && lexemeData.forms ) {
								const formData = lexemeData.forms.find( ( item ) => item.id === id );
								if ( formData ) {
									return formData;
								}
							}
							throw new Error( `Lexeme form ${ id } not found` );
						} );
					}

					case Constants.Z_WIKIDATA_LEXEME_SENSE:
					case Constants.Z_WIKIDATA_REFERENCE_LEXEME_SENSE: {
						const [ lexemeId ] = id.split( '-' );
						return this.getLexemeSensesDataAsync( lexemeId ).then( () => {
							const sensesData = this.getLexemeSensesData( lexemeId );

							if ( sensesData && Array.isArray( sensesData ) ) {
								const senseData = sensesData.find( ( item ) => item.id === id );
								if ( senseData ) {
									return senseData;
								}
							}
							throw new Error( `Lexeme sense ${ id } not found` );
						} );
					}

					case Constants.Z_WIKIDATA_ITEM:
					case Constants.Z_WIKIDATA_REFERENCE_ITEM: {
						return this.getItemDataAsync( id );
					}

					case Constants.Z_WIKIDATA_PROPERTY:
					case Constants.Z_WIKIDATA_REFERENCE_PROPERTY: {
						return this.getPropertyDataAsync( id );
					}
					default:
						return Promise.reject( new Error( `Unknown entity type: ${ type }` ) );
				}
			};
			return findWikidataEntityDataAsync;
		}
	},

	actions: {
		/**
		 * Marks the given entity IDs as having failed to fetch.
		 *
		 * @param {Object} payload
		 * @param {Array<string>} payload.ids - An array of Wikidata entity IDs
		 */
		setWikidataEntityFetchFailed: function ( payload ) {
			payload.ids.forEach( ( id ) => {
				this.failedEntities[ id ] = true;
			} );
		},

		/**
		 * Clears the failed state of the given entity IDs.
		 *
		 * @param {Object} payload
		 * @param {Array<string>} payload.ids - An array of Wikidata entity IDs
		 */
		clearWikidataEntityFetchFailed: function ( payload ) {
			payload.ids.forEach( ( id ) => delete this.failedEntities[ id ] );
		},

		/**
		 * Generic batching method for Wikidata entity fetching.
		 * Splits IDs into batches and makes parallel requests.
		 *
		 * @param {Object} payload
		 * @param {Array<string>} payload.ids - Array of Wikidata entity IDs to fetch
		 * @return {Promise<Object>} - Resolves with the entity data indexed by ID,
		 *   with null for an ID which Wikidata has no entity for
		 */
		fetchWikidataEntitiesBatched: function ( { ids } ) {
			// Clear the failed state so that a retry is not stuck on the previous failure
			this.clearWikidataEntityFetchFailed( { ids } );

			// Split into batches of up to Wikidata API limit
			const BATCH_SIZE = this.getWikidataBatchSize;
			const batches = [];
			for ( let i = 0; i < ids.length; i += BATCH_SIZE ) {
				batches.push( ids.slice( i, i + BATCH_SIZE ) );
			}

			const batchRequests = batches.map( ( batchIds ) => fetchWikidataEntities( {
				language: this.getUserLangCode,
				ids: batchIds.join( '|' )
			} )
				.then( ( data ) => {
					// It might return an error for invalid IDs
					if ( data.error ) {
						this.setWikidataEntityFetchFailed( { ids: batchIds } );
						return {};
					}
					if ( !data.entities ) {
						return {};
					}
					const entities = {};
					Object.keys( data.entities ).forEach( ( id ) => {
						const entity = data.entities[ id ];
						if ( !entity ) {
							return;
						}
						// An entity with a 'missing' property does not exist on Wikidata.
						// Return null for it, so that it is cached and not asked for again.
						entities[ id ] = ( typeof entity === 'object' && 'missing' in entity ) ? null : entity;
					} );
					return entities;
				} )
				// A batch which fails contributes no entities. Nothing is
				// cached for its IDs, so a later call asks for them again.
				.catch( () => {
					this.setWikidataEntityFetchFailed( { ids: batchIds } );
					return {};
				} ) );

			return Promise.all( batchRequests )
				.then( ( results ) => Object.assign( {}, ...results ) );
		},

		/**
		 * Fetches Wikidata entities by type.
		 *
		 * For lexeme forms, transforms form IDs into lexeme IDs before fetching.
		 * Dispatches to the appropriate fetch action based on the entity type.
		 *
		 * @param {Object} payload
		 * @param {string} payload.type - The Wikidata entity type.
		 * @param {Array} payload.ids - The list of entity IDs to fetch.
		 * @return {Promise|undefined} A promise resolving to the fetched entities, or undefined for unknown types.
		 */
		fetchWikidataEntitiesByType: function ( payload ) {
			switch ( payload.type ) {
				case Constants.Z_WIKIDATA_LEXEME:
				case Constants.Z_WIKIDATA_REFERENCE_LEXEME:
					return this.fetchLexemes( payload );

				case Constants.Z_WIKIDATA_LEXEME_FORM:
				case Constants.Z_WIKIDATA_REFERENCE_LEXEME_FORM:
					// Transform lexeme form IDs into lexeme IDs:
					payload.ids = payload.ids
						.filter( ( id ) => typeof id === 'string' )
						.map( ( id ) => id.split( '-' )[ 0 ] );
					return this.fetchLexemes( payload );

				case Constants.Z_WIKIDATA_LEXEME_SENSE:
				case Constants.Z_WIKIDATA_REFERENCE_LEXEME_SENSE:
					// Transform lexeme sense IDs into lexeme IDs:
					payload.ids = payload.ids
						.filter( ( id ) => typeof id === 'string' )
						.map( ( id ) => id.split( '-' )[ 0 ] );
					this.fetchLexemes( payload );
					return this.fetchLexemeSenses( { lexemeIds: payload.ids } );

				case Constants.Z_WIKIDATA_ITEM:
				case Constants.Z_WIKIDATA_REFERENCE_ITEM:
					return this.fetchItems( payload );

				case Constants.Z_WIKIDATA_PROPERTY:
				case Constants.Z_WIKIDATA_REFERENCE_PROPERTY:
					return this.fetchProperties( payload );

				default:
					return undefined;
			}
		},

		/**
		 * Calls Wikidata Action API to search entities by
		 * matching the given searchTerm and entity type.
		 *
		 * @param {Object} payload
		 * @param {string} search
		 * @param {number} searchContinue
		 * @param {string|undefined} type
		 * @param {AbortSignal} [signal] Optional AbortSignal to cancel the request
		 * @return {Promise}
		 */
		lookupWikidataEntities: function ( payload ) {
			const request = Object.assign(
				{},
				payload,
				{ language: this.getUserLangCode }
			);
			return searchWikidataEntities( request );
		}
	}
};
