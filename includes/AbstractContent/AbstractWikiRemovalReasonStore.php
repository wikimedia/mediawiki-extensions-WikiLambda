<?php
/**
 * WikiLambda store for the reasons why a user removes an article from the opted-in list
 *
 * The CommunityConfiguration form saves the list with an edit summary only, so the form sends
 * the reasons ahead of the save. They wait in MainStash, per user, until the save logs the
 * removal.
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\AbstractContent;

use MediaWiki\User\UserIdentity;
use Wikimedia\ObjectCache\BagOStuff;

class AbstractWikiRemovalReasonStore {

	/**
	 * The reasons that a user can give. Each one has a wikilambda-abstract-removal-reason-*
	 * message. A fixed list keeps the reasons comparable between wikis.
	 */
	public const REASONS = [
		'inaccurate',
		'unnatural-language',
		'incomplete',
		'references',
		'display',
		'local-article',
		'other',
	];

	/** Long enough for the user to finish the form and save it. */
	private const TTL = BagOStuff::TTL_DAY;

	public function __construct(
		private readonly BagOStuff $stash
	) {
	}

	/**
	 * Keep the reasons for the removal of one article until the user saves the list.
	 *
	 * @param UserIdentity $user
	 * @param string[] $titles The titles of the article, as the list stores them
	 * @param string[] $reasons Values of self::REASONS
	 * @param string $otherText What the user wrote for the 'other' reason
	 */
	public function setReasons( UserIdentity $user, array $titles, array $reasons, string $otherText ): void {
		$this->stash->merge(
			$this->makeKey( $user ),
			static function ( $stash, $key, $current ) use ( $titles, $reasons, $otherText ) {
				$reasonsByTitle = is_array( $current ) ? $current : [];
				foreach ( $titles as $title ) {
					$reasonsByTitle[ $title ] = [ 'reasons' => $reasons, 'other' => $otherText ];
				}
				return $reasonsByTitle;
			},
			self::TTL
		);
	}

	/**
	 * Take all the reasons that the user gave since they last saved the list. This drops the
	 * reasons for an article that the save keeps, so that they cannot reach a later save.
	 *
	 * @param UserIdentity $user
	 * @return array<string,array{reasons:string[],other:string}> The reasons, by title
	 */
	public function takeReasons( UserIdentity $user ): array {
		$key = $this->makeKey( $user );
		$reasonsByTitle = $this->stash->get( $key );
		if ( !is_array( $reasonsByTitle ) ) {
			return [];
		}
		$this->stash->delete( $key );
		return $reasonsByTitle;
	}

	private function makeKey( UserIdentity $user ): string {
		return $this->stash->makeKey( 'WikiLambdaAbstractRemovalReasons', $user->getId() );
	}
}
