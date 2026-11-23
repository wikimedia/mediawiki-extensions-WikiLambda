/*!
 * WikiLambda unit test suite mock metadata objects.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
const convertSetToMap = function ( set ) {
	const map = {
		Z1K1: { Z1K1: "Z7", Z7K1: "Z883", Z883K1: "Z6", Z883K2: "Z1" },
		K1: [
			{ Z1K1: "Z7", Z7K1: "Z882", Z882K1: "Z6", Z882K2: "Z1" }
		]
	};
	for ( const key in set ) {
		const pair = {
			Z1K1: { Z1K1: "Z7", Z7K1: "Z882", Z882K1: "Z6", Z882K2: "Z1" },
			K1: key,
			K2: set[ key ]
		};
		map.K1.push( pair );
	}
	return map;
};

const metadataBasic = convertSetToMap( {
	implementationId: { Z1K1: "Z6", Z6K1: "Z902" },
	implementationType: 'Evaluated',
	// duration:
	orchestrationDuration: "70 ms",
	orchestrationStartTime: "2024-02-16T12:25:19.230Z",
	orchestrationEndTime: "2024-02-16T12:25:19.300Z",
	evaluationDuration: "10 ms",
	evaluationStartTime: "2024-02-16T12:25:19.240Z",
	evaluationEndTime: "2024-02-16T12:25:19.250Z",
	// cpu usage:
	orchestrationCpuUsage: "85.790 ms",
	evaluationCpuUsage: "45.110 ms",
	executionCpuUsage: "<50 μs",
	// memory usage:
	orchestrationMemoryUsage: "115.43 MiB",
	evaluationMemoryUsage: "15.57 MiB",
	executionMemoryUsage: "1 MiB",
	// hostnames:
	orchestrationHostname: "function-orchestrator",
	evaluationHostname: "function-evaluator-javascript",
	// programming language
	programmingLanguageVersion: "QuickJS v0.5.0-alpha"
} );


const metadataChild1 = convertSetToMap( {
	zObjectKey: 'Z801(Z41)',
	implementationId: { Z1K1: "Z6", Z6K1: "Z901" },
	implementationType: 'Evaluated',
	// duration:
	orchestrationDuration: "20 ms",
	orchestrationStartTime: "2024-02-16T12:25:19.240Z",
	orchestrationEndTime: "2024-02-16T12:25:19.260Z",
	evaluationDuration: "5 ms",
	evaluationStartTime: "2024-02-16T12:25:19.240Z",
	evaluationEndTime: "2024-02-16T12:25:19.245Z",
} );

const metadataChild2 = convertSetToMap( {
	// zObjectKey is missing
	implementationId: { Z1K1: "Z6", Z6K1: "Z901" },
	implementationType: 'Evaluated',
	// errors:
	errors: {
		Z1K1: "Z5",
		Z5K1: "Z500",
		Z5K2: {
			Z1K1: {
				Z1K1: "Z7",
				Z7K1: "Z885",
				Z885K1: "Z500"
			},
			Z500K1: "some error in child function call: <button onmouseover=\"window.location = '//www.example.com'\">",
		}
	},
	// duration:
	orchestrationDuration: "20 ms",
	orchestrationStartTime: "2024-02-16T12:25:19.270Z",
	orchestrationEndTime: "2024-02-16T12:25:19.290Z",
	evaluationDuration: "2 ms",
	evaluationStartTime: "2024-02-16T12:25:19.250Z",
	evaluationEndTime: "2024-02-16T12:25:19.252Z",
} );

const metadataChild4 = convertSetToMap( {
	zObjectKey: 'Z801("warned")',
	implementationId: { Z1K1: "Z6", Z6K1: "Z901" },
	implementationType: 'Evaluated',
	// warnings:
	warnings: [
		"Z5",
		{
			Z1K1: "Z5",
			Z5K1: "Z590",
			Z5K2: {
				Z1K1: {
					Z1K1: "Z7",
					Z7K1: "Z885",
					Z885K1: "Z590"
				},
				Z590K1: "900000",
				Z590K2: "1000000"
			}
		}
	]
} );

const metadataChild3 = convertSetToMap( {
	zObjectKey: 'Z42',
	// incomplete metadata to test how the system handles minimal data
	// This could represent a partially implemented function or an incomplete condition
} );

const metadataNested = convertSetToMap( {
	zObjectKey: 'Z802(Z801(Z41),Z801("is true"),"is false")',
	implementationId: { Z1K1: "Z6", Z6K1: "Z902" },
	implementationType: 'Evaluated',
	// nestedMetadata:
	nestedMetadata: [
		{ Z1K1: "Z7", Z7K1: "Z883", Z883K1: "Z6", Z883K2: "Z1" }, // Represents Typed Map
		metadataChild1, // Represents Z801(Z41)
		metadataChild2, // Represents some error in child function call
		metadataChild3 // Represents incomplete metadata
	],
	// duration:
	orchestrationDuration: "70 ms",
	orchestrationStartTime: "2024-02-16T12:25:19.230Z",
	orchestrationEndTime: "2024-02-16T12:25:19.300Z",
	evaluationDuration: "10 ms",
	evaluationStartTime: "2024-02-16T12:25:19.240Z",
	evaluationEndTime: "2024-02-16T12:25:19.250Z",
} );

const metadataChild5 = convertSetToMap( {
	zObjectKey: 'Z801("failed")',
	// errors, alongside warnings raised before the failure:
	errors: {
		Z1K1: "Z5",
		Z5K1: "Z500",
		Z5K2: {
			Z1K1: {
				Z1K1: "Z7",
				Z7K1: "Z885",
				Z885K1: "Z500"
			},
			Z500K1: "some error in child function call"
		}
	},
	warnings: [
		"Z5",
		{
			Z1K1: "Z5",
			Z5K1: "Z590",
			Z5K2: {
				Z1K1: {
					Z1K1: "Z7",
					Z7K1: "Z885",
					Z885K1: "Z590"
				},
				Z590K1: "900000",
				Z590K2: "1000000"
			}
		}
	]
} );

const metadataNestedWarnings = convertSetToMap( {
	zObjectKey: 'Z802(Z801("warned"),Z801("failed"))',
	implementationId: { Z1K1: "Z6", Z6K1: "Z902" },
	implementationType: 'Evaluated',
	// nestedMetadata:
	nestedMetadata: [
		{ Z1K1: "Z7", Z7K1: "Z883", Z883K1: "Z6", Z883K2: "Z1" }, // Represents Typed Map
		metadataChild4, // Represents a child function call which raised warnings
		metadataChild5 // Represents a child function call which failed after a warning
	]
} );

const metadataEmpty = convertSetToMap( {
	orchestrationDuration: "70 ms",
} );

const metadataErrors = convertSetToMap( {
	errors: {
		Z1K1: "Z5",
		Z5K1: "Z502",
		Z5K2: {
			Z1K1: {
				Z1K1: "Z7",
				Z7K1: "Z885",
				Z885K1: "Z502"
			},
			Z502K1: "Z523",
			Z502K2: {
				Z1K1: "Z5",
				Z5K1: "Z523",
				Z5K2: {
					Z1K1: {
						Z1K1: "Z7",
						Z7K1: "Z885",
						Z885K1: "Z523"
					},
					Z523K1: {
						Z1K1: "Z99",
						Z99K1: {
							Z6K1: "test"
						}
					}
				}
			}
		}
	},
	validateErrors: {
		Z1K1: "Z5",
		Z5K1: "Z526",
		Z5K2: {
			Z1K1: "Z526",
			Z526K1: "Z11K2",
			Z526K2: {
				Z1K1: "Z5",
				Z5K1: "Z521",
				Z5K2: {
					Z1K1: "Z521",
					Z521K1: {
						Z1K1: "Z99",
						Z99K1: false
					}
				}
			}
		}
	},
	expectedTestResult: 'ABC',
	actualTestResult: 'CBA'
} );

const metadataMaliciousError = convertSetToMap( {
	errors: {
		Z1K1: "Z5",
		Z5K1: "Z500",
		Z5K2: {
			Z1K1: {
				Z1K1: "Z7",
				Z7K1: "Z885",
				Z885K1: "Z500"
			},
			Z500K1: "<button onmouseover=\"window.location = '//www.example.com'\">"
		}
	}
} );

// A sub-error whose type is not a Zid, so that it cannot become a link.
const metadataMaliciousChildError = convertSetToMap( {
	errors: {
		Z1K1: "Z5",
		Z5K1: "Z502",
		Z5K2: {
			Z1K1: {
				Z1K1: "Z7",
				Z7K1: "Z885",
				Z885K1: "Z502"
			},
			Z502K1: "Z523",
			Z502K2: {
				Z1K1: "Z5",
				Z5K1: "\" onmouseover=\"window.location = '//www.example.com'",
				Z5K2: {
					Z1K1: {
						Z1K1: "Z7",
						Z7K1: "Z885",
						Z885K1: "Z523"
					}
				}
			}
		}
	}
} );

const metadataDifferButNoErrors = convertSetToMap( {
	expectedTestResult: 'ABC',
	actualTestResult: 'CBA'
} );

const metadataDebugLogs = convertSetToMap( {
	executorDebugLogs: [
		'Z6',
		'first log',
		'second log',
		'<b>html log</b>',
		{ Z1K1: 'Z60', Z60K1: 'en' },
		{ Z1K1: 'Z6', Z6K1: 'content of Z6' }
	]
} );

// The two warnings show the two forms of the keys of an error value: the
// orchestrator sends local keys (K1, K2…), but it can also send global keys
// (Z591K1, Z591K2…), so both must give the same labels.
const metadataWarnings = convertSetToMap( {
	warnings: [
		"Z5",
		{
			Z1K1: "Z5",
			Z5K1: "Z591",
			Z5K2: {
				Z1K1: {
					Z1K1: "Z7",
					Z7K1: "Z885",
					Z885K1: "Z591"
				},
				K1: "480 MiB",
				K2: "512 MiB"
			}
		},
		{
			Z1K1: "Z5",
			Z5K1: "Z593",
			Z5K2: {
				Z1K1: {
					Z1K1: "Z7",
					Z7K1: "Z885",
					Z885K1: "Z593"
				},
				Z593K1: "1024",
				Z593K2: "<button onmouseover=\"window.location = '//www.example.com'\">"
			}
		}
	]
} );

const metadataEmptyWarnings = convertSetToMap( {
	warnings: [ "Z5" ]
} );

const metadataOddWarnings = convertSetToMap( {
	// The value of the warnings key is not a list, and the type of the
	// only warning is a literal error type instead of a reference
	warnings: {
		Z1K1: "Z5",
		Z5K1: {
			Z1K1: "Z50",
			Z50K2: "Z591"
		},
		Z5K2: {
			Z1K1: {
				Z1K1: "Z7",
				Z7K1: "Z885",
				Z885K1: "Z591"
			}
		}
	}
} );

const metadataCachedTest = convertSetToMap( {
	testCallCachedOn: '2026-06-02T00:00:00Z',
	validationCallCachedOn: '2026-06-03T00:00:00Z',
	testResultCachedOn: '2026-06-04T00:00:00Z',
	testResultCacheKey: 'Z10000#10:Z10001#11:Z10002#12'
} );

// A cache key with a part which is not a Zid, so that it cannot become a link.
const metadataCachedTestOddKey = convertSetToMap( {
	testResultCachedOn: '2026-06-04T00:00:00Z',
	testResultCacheKey: 'Z10000#10:not a zid#11'
} );

const metadataCachedCall = convertSetToMap( {
	cachedWikidataEntities: [ 'Z6', 'Q111', 'L222', 'P333', 'L222-F1', 'L222-S2' ],
	functionCallCachedOn: '2026-06-04T00:00:00Z',
} );

const metadataFreshCall = convertSetToMap( {
	functionCallFreshResult: '2026-06-04T00:00:00Z',
} );

// A new call which used cached Wikidata entities: it has no cache timestamp.
const metadataFreshCallCachedEntities = convertSetToMap( {
	cachedWikidataEntities: [ 'Z6', 'L512' ]
} );

// A test which used cached Wikidata entities: the test calls came from the cache.
const metadataCachedTestCachedEntities = convertSetToMap( {
	testCallCachedOn: '2026-06-02T00:00:00Z',
	validationCallCachedOn: '2026-06-03T00:00:00Z',
	cachedWikidataEntities: [ 'Z6', 'L512' ]
} );

// (T445782) A test whose two calls were both newly generated with the latest data
const metadataFreshTest = convertSetToMap( {
	testCallFreshResult: '2026-06-05T23:56:00Z',
	validationCallFreshResult: '2026-06-05T23:57:00Z'
} );

// (T445782) A test whose test call used cached Wikidata entities, and so is not marked as
// newly generated with the latest data, while its validation call is
const metadataFreshTestCachedEntities = convertSetToMap( {
	validationCallFreshResult: '2026-06-05T23:57:00Z',
	cachedWikidataEntities: [ 'Z6', 'Q42' ]
} );

// (T445782) A test whose validation call was not stamped as newly generated with the
// latest data, e.g. because it used cached Wikidata entities
const metadataPartlyFreshTest = convertSetToMap( {
	testCallFreshResult: '2026-06-05T23:56:00Z'
} );

// (T445782) The same test result, later read from the test results table
const metadataStoredFreshTest = convertSetToMap( {
	testCallFreshResult: '2026-06-05T23:56:00Z',
	validationCallFreshResult: '2026-06-05T23:57:00Z',
	testResultCachedOn: '2026-06-05T23:58:00Z'
} );

const metadataFunctionCalls = convertSetToMap( {
	functionCallCounts: [ 'Z6', 'Z802: 2', 'Z10000: 1' ],
	functionCallPairCounts: [ 'Z6', 'Z10000 → Z802: 2', '(top level) → Z10000: 1' ],
	functionCallTotal: '3',
	functionCallDistinctFunctions: '2',
	cachedFunctionCalls: '1',
	cachedFunctionCallPairCounts: [ 'Z6', '(top level) → Z10000: 1' ]
} );

module.exports = {
	metadataBasic,
	metadataErrors,
	metadataMaliciousError,
	metadataMaliciousChildError,
	metadataEmpty,
	metadataNested,
	metadataNestedWarnings,
	metadataDifferButNoErrors,
	metadataDebugLogs,
	metadataWarnings,
	metadataEmptyWarnings,
	metadataOddWarnings,
	metadataCachedTest,
	metadataCachedTestOddKey,
	metadataCachedCall,
	metadataFreshCall,
	metadataFreshCallCachedEntities,
	metadataCachedTestCachedEntities,
	metadataFreshTest,
	metadataFreshTestCachedEntities,
	metadataPartlyFreshTest,
	metadataStoredFreshTest,
	metadataFunctionCalls,
	convertSetToMap
};
