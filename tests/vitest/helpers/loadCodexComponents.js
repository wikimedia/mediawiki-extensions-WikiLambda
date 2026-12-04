/*!
 * WikiLambda unit test setup loadCodexComponents helper.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
import * as codexPackage from '@wikimedia/codex';
import extensionJson from '../../../extension.json';

function loadCodexComponents() {
	const modules = [
		'ext.wikilambda.app',
		'ext.wikilambda.languageselector',
		'ext.wikilambda.references.vue'
	];

	// Collect all unique Codex components from all modules
	const allComponents = new Set(
		// The CommunityConfiguration control modules register in ClientHooks rather than in
		// extension.json, because they depend on a module of CommunityConfiguration, which is a
		// soft dependency. Their components therefore have to be named here.
		[
			'CdxButton',
			'CdxCheckbox',
			'CdxChipInput',
			'CdxField',
			'CdxIcon',
			'CdxLookup',
			'CdxMultiselectLookup',
			'CdxPopover',
			'CdxTextInput'
		]
	);
	modules.forEach( ( moduleName ) => {
		const module = extensionJson.ResourceModules[ moduleName ];
		if ( module && module.codexComponents ) {
			module.codexComponents.forEach( ( component ) => {
				allComponents.add( component );
			} );
		}
	} );

	return Array.from( allComponents );
}

const codexComponents = loadCodexComponents();
const codex = codexComponents.reduce( ( acc, component ) => {
	acc[ component ] = codexPackage[ component ];
	return acc;
}, {} );
codex.useToast = codexPackage.useToast;

export default codex;
