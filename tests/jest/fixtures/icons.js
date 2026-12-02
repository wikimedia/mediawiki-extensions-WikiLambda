/*!
 * Mock icon fixture for the unit tests.
 * Uses a Proxy so any icon key returns a unique, testable SVG string — no manual updates needed when icons are added.
 */
export default new Proxy( {}, {
	get( target, key ) {
		return `<path data-testid="mock-icon-${ key }"/>`;
	}
} );
