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
 * makes for a reader, it is that reader (T449037). Abstract Wikipedia decides whether
 * the reader may ask for a fresh result; as a sanity check, Wikifunctions refuses a fresh
 * request that names no reader (T449755).
 */
class FunctionCallPayer {

	/**
	 * @param string $poolKey Key of the PoolCounter work
	 * @param RateLimitSubject $rateLimitSubject
	 * @param string $rateLimitAction Key in $wgRateLimits
	 * @param ?string $abstractCallerName For a call that Abstract Wikipedia signed, the reader it
	 *  names, or '' for a logged-out reader or a temporary account; null for any other call
	 */
	public function __construct(
		public readonly string $poolKey,
		public readonly RateLimitSubject $rateLimitSubject,
		public readonly string $rateLimitAction,
		public readonly ?string $abstractCallerName = null
	) {
	}

	public static function newFromUser( User $user, string $rateLimitAction ): self {
		return new self( $user->getName(), $user->toRateLimitSubject(), $rateLimitAction );
	}
}
