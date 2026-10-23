<!--
	WikiLambda Vue component for the warning in the editor of a new Abstract Article
	that is a copy of another article (T442013). It names the new topic, says that
	other facts may still be about the topic of the copied article, and asks the user
	to check each fragment. The user cannot dismiss it, so that it stays until they publish.

	@copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
	@license MIT
-->
<template>
	<cdx-message
		v-if="cloneSource"
		type="warning"
		class="ext-wikilambda-app-abstract-clone-notice"
	>
		<span
			v-i18n-html:wikilambda-abstract-clone-notice="[
				cloneSourceTitle, cloneSourceLabel, topicLabel
			]"
		></span>
	</cdx-message>
</template>

<script>
const { computed, defineComponent } = require( 'vue' );

const useCloneSource = require( '../../composables/useCloneSource.js' );
const useMainStore = require( '../../store/index.js' );
// Codex components
const { CdxMessage } = require( '../../../codex.js' );

module.exports = exports = defineComponent( {
	name: 'wl-abstract-clone-notice',
	components: {
		'cdx-message': CdxMessage
	},
	setup() {
		const store = useMainStore();
		const { cloneSource, cloneSourceLabel, cloneSourceTitle } = useCloneSource();

		/**
		 * Returns the label of the topic of this article, or its Qid
		 * if there is no label.
		 *
		 * @return {string}
		 */
		const topicLabel = computed( () => {
			const labelData = store.getItemLabelData( store.getAbstractWikiId );
			return labelData ? labelData.label : '';
		} );

		return {
			cloneSource,
			cloneSourceLabel,
			cloneSourceTitle,
			topicLabel
		};
	}
} );
</script>

<style lang="less">
@import '../../ext.wikilambda.app.variables.less';

.ext-wikilambda-app-abstract-clone-notice {
	margin-bottom: @spacing-100;
}
</style>
