<!--
	WikiLambda Vue component for the notice on the create page, when the new
	Abstract Article is a copy of another article (T442013). It names the article
	to copy, says that the new topic replaces its topic but other facts stay the
	same, and links to the create page without an article to copy.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<cdx-message
		v-if="cloneSource"
		class="ext-wikilambda-app-abstract-clone-create-notice"
	>
		<p
			v-i18n-html:wikilambda-abstract-special-create-clone-notice="[
				cloneSourceTitle, cloneSourceLabel
			]"
		></p>
		<p>
			<a :href="createEmptyUrl">
				{{ i18n( 'wikilambda-abstract-special-create-clone-cancel' ).text() }}
			</a>
		</p>
	</cdx-message>
</template>

<script>
const { defineComponent, inject } = require( 'vue' );

const Constants = require( '../../Constants.js' );
const useCloneSource = require( '../../composables/useCloneSource.js' );
// Codex components
const { CdxMessage } = require( '../../../codex.js' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-clone-create-notice',
	components: {
		'cdx-message': CdxMessage
	},
	setup() {
		const i18n = inject( 'i18n' );
		const { cloneSource, cloneSourceLabel, cloneSourceTitle } = useCloneSource();

		// The URL of the create page without an article to copy
		const createEmptyUrl = new mw.Title( Constants.PATHS.CREATE_ABSTRACT_TITLE ).getUrl();

		return {
			cloneSource,
			cloneSourceLabel,
			cloneSourceTitle,
			createEmptyUrl,
			i18n
		};
	}
} );
</script>

<style lang="less">
@import '../../ext.wikilambda.app.variables.less';

.ext-wikilambda-app-abstract-clone-create-notice {
	margin-bottom: @spacing-150;

	p {
		margin: 0;
	}
}
</style>
