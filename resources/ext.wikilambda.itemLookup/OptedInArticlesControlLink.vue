<template>
	<!-- Codex has no link component, so the link uses the CSS-only button classes. -->
	<a
		class="ext-wikilambda-opted-in-articles-control-link cdx-button cdx-button--fake-button
			cdx-button--weight-quiet cdx-button--icon-only"
		:class="href ? 'cdx-button--fake-button--enabled' : 'cdx-button--fake-button--disabled'"
		:href="href"
		:aria-disabled="!href || null"
		target="_blank"
		rel="noopener"
		:title="label"
		:aria-label="label"
	>
		<cdx-icon :icon="iconLinkExternal"></cdx-icon>
	</a>
</template>

<script>
/**
 * WikiLambda icon link that opens a page in a new tab, beside a field of the opted-in articles
 * control. A link with nowhere to go stays in place, disabled, so that every row has the same
 * layout.
 *
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */
const { CdxIcon } = require( './codex.js' );
const { cdxIconLinkExternal } = require( './icons.json' );

// @vue/component
module.exports = exports = {
	name: 'wl-opted-in-articles-control-link',
	components: {
		CdxIcon
	},
	props: {
		href: {
			type: String,
			default: null
		},
		label: {
			type: String,
			required: true
		}
	},
	setup() {
		return {
			iconLinkExternal: cdxIconLinkExternal
		};
	}
};
</script>
