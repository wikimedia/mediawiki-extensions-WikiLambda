<?php
/**
 * WikiLambda function call payer
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\ActionAPI;

use MediaWiki\Permissions\RateLimitSubject;
use MediaWiki\User\User;

/**
 * The rate limit and the PoolCounter key that a function call is charged to.
 *
 * Usually this is the user who makes the request. For a call that Abstract Wikipedia
 * makes for a reader, it is that reader (T449037).
 */
class FunctionCallPayer {

	/**
	 * @param string $poolKey Key of the PoolCounter work
	 * @param RateLimitSubject $rateLimitSubject
	 * @param string $rateLimitAction Key in $wgRateLimits
	 */
	public function __construct(
		public readonly string $poolKey,
		public readonly RateLimitSubject $rateLimitSubject,
		public readonly string $rateLimitAction
	) {
	}

	public static function newFromUser( User $user, string $rateLimitAction ): self {
		return new self( $user->getName(), $user->toRateLimitSubject(), $rateLimitAction );
	}
}
