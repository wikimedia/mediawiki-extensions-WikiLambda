/*!
 * Configuration for the WikiLambda browser Vitest UX unit testing suite
 *
 * Based on the ReadingLists set-up (T424307). It is copied rather than shared for now; once more
 * repositories use Vitest, the common parts should move into a shared preset.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import MagicString from 'magic-string';
import { defineConfig } from 'vitest/config';
import { resolve } from 'node:path';
import vue from '@vitejs/plugin-vue';

// ResourceLoader code uses CommonJS `require()`, which Vite does not resolve. The plugins below
// turn each `require( '<name>' )` into an import, so that the code under test and the test files
// share one copy of each module, and `vi.mock()` reaches it. They edit through MagicString and
// return its source map, so that coverage and stack traces point at the original lines.

const requireCall = /\brequire\(\s*(['"])([^'"]+)\1\s*\)/g;

// A namespace import of a module that sets `module.exports` has the value under `default`.
// Packages such as vue and pinia are ES modules without a default export.
const interop = 'function __wlRequire( ns ) {\n\treturn \'default\' in ns ? ns.default : ns;\n}';

/**
 * Replace each `require( '<name>' )` with a read of a namespace import of the same module. The
 * read stays where the call was, so a require inside a function still runs only when called;
 * the recursive components rely on that to break their import cycle.
 *
 * @param {MagicString} s
 * @param {string} code
 * @return {string|null} The import statements and helper to add, or null if there were none
 */
function replaceRequires( s, code ) {
	const names = new Map();
	for ( const match of code.matchAll( requireCall ) ) {
		const specifier = match[ 2 ];
		if ( !names.has( specifier ) ) {
			names.set( specifier, `__wlModule${ names.size }` );
		}
		s.overwrite(
			match.index,
			match.index + match[ 0 ].length,
			`__wlRequire( ${ names.get( specifier ) } )`
		);
	}
	if ( !names.size ) {
		return null;
	}
	const imports = [ ...names ].map(
		( [ specifier, name ] ) => `import * as ${ name } from '${ specifier }';`
	);
	return imports.join( '\n' ) + '\n' + interop + '\n';
}

function toResult( s, id ) {
	return { code: s.toString(), map: s.generateMap( { hires: true, source: id } ) };
}

// Plain JS resource files. Their `module.exports` needs no change: Vitest gives every module a
// CommonJS `module` object, and an assignment to `module.exports` becomes the default export.
const resourceRequires = {
	name: 'wikilambda-resource-requires',
	enforce: 'pre',
	transform: {
		filter: { id: /\/resources\/.+\.js$/, code: 'require(' },
		handler( code, id ) {
			const s = new MagicString( code );
			const header = replaceRequires( s, code );
			if ( !header ) {
				return;
			}
			s.prepend( header );
			return toResult( s, id );
		}
	}
};

// Vue single-file components, before @vitejs/plugin-vue compiles them. The plugin finds the
// component through `export default`, and has no Less compiler for the style blocks.
const resourceComponents = {
	name: 'wikilambda-resource-components',
	enforce: 'pre',
	transform: {
		filter: { id: /\.vue$/ },
		handler( code, id ) {
			const s = new MagicString( code );
			for ( const style of code.matchAll( /<style[\s\S]*?<\/style>/g ) ) {
				s.remove( style.index, style.index + style[ 0 ].length );
			}
			for ( const exported of code.matchAll( /module\.exports\s*=\s*exports\s*=/g ) ) {
				s.overwrite( exported.index, exported.index + exported[ 0 ].length, 'export default' );
			}
			const header = replaceRequires( s, code );
			const scriptTag = /<script[^>]*>/.exec( code );
			if ( header && scriptTag ) {
				s.appendLeft( scriptTag.index + scriptTag[ 0 ].length, '\n' + header );
			}
			return toResult( s, id );
		}
	}
};

const testPath = ( path ) => resolve( import.meta.dirname, 'tests/vitest', path );

export default defineConfig( {
	plugins: [ resourceRequires, resourceComponents, vue() ],

	resolve: {
		// Stand-ins for ResourceLoader modules and virtual files that are not on disk.
		alias: [
			{
				find: /^ext\.communityConfiguration\.Editor\.controls$/,
				replacement: testPath( 'helpers/communityConfigurationControls.js' )
			},
			{
				find: /^mediawiki\.DateFormatter$/,
				replacement: testPath( 'helpers/mockDateFormatter.js' )
			},
			// The full-string matches below drop the relative path in front of the file name.
			{
				find: /^[\w./]*\/codex\.js$/,
				replacement: testPath( 'helpers/loadCodexComponents.js' )
			},
			{
				find: /^[\w./]*\/icons\.json$/,
				replacement: testPath( 'fixtures/icons.js' )
			},
			{
				find: /^[\w./]*\/itemLookupConfig\.json$/,
				replacement: testPath( 'fixtures/itemLookupConfig.js' )
			}
		]
	},

	test: {
		environment: 'jsdom',
		// Keep Jest's ambient `describe`, `it`, `expect`; `vi` takes the place of `jest`.
		globals: true,
		clearMocks: true,
		// The integration tests start the whole app, and they run slowly on CI.
		testTimeout: 20000,
		include: [ 'tests/vitest/**/*.test.js' ],
		setupFiles: [ './vitest.setup.js' ],
		// On a warm cache, components in the ZObjectKeyValue import cycle get the Codex
		// stand-in before it has run, so their Codex components are undefined.
		fsModuleCache: false,

		coverage: {
			enabled: true,
			provider: 'v8',
			reportsDirectory: 'coverage',
			// Jest's default reporters, so that the coverage output stays the same.
			reporter: [ 'clover', 'json', 'lcov', 'text' ],
			include: [ 'resources/**/*.{js,vue}' ],
			exclude: [
				// Initialization scripts
				'resources/ext.wikilambda.app/index.js',
				'resources/ext.wikilambda.app/components/index.js',
				'resources/ext.wikilambda.app/Constants.js',
				'resources/ext.wikilambda.content/index.js',
				'resources/ext.wikilambda.languageselector/index.js',
				'resources/ext.wikilambda.functionLookup/index.js',
				'resources/ext.wikilambda.itemLookup/index.js',
				'resources/ext.wikilambda.visualeditor/**',
				'resources/ext.wikilambda.references/init.js',
				'resources/ext.wikilambda.references/vue.js',
				'resources/ext.wikilambda.search/index.js',
				'resources/ext.wikilambda.image/init.js',
				'resources/ext.wikilambda.abstractpreview/init.js'
			],
			// Vitest maps v8 coverage onto the source like Istanbul does, so it counts each
			// fallback of `||` and each template expression of a .vue file. The same tests
			// measure lower than they did under Jest, and some floors below are lower for that.
			thresholds: {
				// Every other folder. This was Jest's global threshold, which only applied to the
				// files no folder below covers; Vitest's global threshold applies to every file.
				'resources/!(ext.wikilambda.functionLookup|ext.wikilambda.itemLookup|ext.wikilambda.languageselector|ext.wikilambda.app)/**': {
					branches: 83,
					lines: 90,
					functions: 90,
					statements: 90
				},
				'resources/ext.wikilambda.functionLookup/**': {
					branches: 90,
					lines: 94,
					functions: 90,
					statements: 94
				},
				'resources/ext.wikilambda.itemLookup/**': {
					// The branch floor is lower than elsewhere because the control guards every
					// callback against a row that a removal took away while a search was in
					// flight, and those guards are hard to reach on purpose.
					branches: 80,
					lines: 96,
					functions: 95,
					statements: 96
				},
				'resources/ext.wikilambda.languageselector/**': {
					branches: 93,
					lines: 98,
					functions: 94,
					statements: 98
				},
				'resources/ext.wikilambda.app/**': {
					branches: 85,
					lines: 95,
					functions: 94,
					statements: 95
				},
				'resources/ext.wikilambda.app/composables/**': {
					branches: 82,
					lines: 88,
					functions: 98,
					statements: 88
				},
				'resources/ext.wikilambda.app/utils/**': {
					branches: 82,
					lines: 88,
					functions: 98,
					statements: 88
				},
				'resources/ext.wikilambda.app/store/**': {
					branches: 84,
					lines: 94,
					functions: 97,
					statements: 94
				}
			}
		}
	}
} );
