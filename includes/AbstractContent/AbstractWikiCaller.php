<?php
/**
 * Abstract Wikipedia caller of a fragment render
 *
 * @file
 * @ingroup Extensions
 * @copyright 2020– Abstract Wikipedia team; see AUTHORS.txt
 * @license MIT
 */

namespace MediaWiki\Extension\WikiLambda\AbstractContent;

use MediaWiki\User\User;

/**
 * The named user who caused a fragment render, so that Wikifunctions charges the call to them,
 * and not to the job runner (T449037). A logged-out user or a temporary account has none.
 */
class AbstractWikiCaller {

	/** Seconds that Wikifunctions accepts a signature for, to allow for clock skew and a retry */
	public const SIGNATURE_MAX_AGE = 300;

	/**
	 * Sign a call with the secret that both wikis share, so that the secret is never sent.
	 *
	 * The signature covers the call and whether it asks for a fresh result, so a captured one
	 * cannot charge another call to the caller, nor turn a render into a fresh request.
	 *
	 * @param string $secret
	 * @param int $timestamp UNIX time of the signature
	 * @param string $callerName Empty for a logged-out user
	 * @param bool $isNewbie
	 * @param bool $isFreshResult Whether the call asks for a fresh result
	 * @param string $functionCall The function call JSON, as sent
	 * @return string
	 */
	public static function makeSignature(
		string $secret, int $timestamp, string $callerName, bool $isNewbie, bool $isFreshResult, string $functionCall
	): string {
		// A user name, a number or a flag cannot contain a newline, so the message is not ambiguous.
		return hash_hmac(
			'sha256',
			implode( "\n", [ $timestamp, $callerName, (int)$isNewbie, (int)$isFreshResult, $functionCall ] ),
			$secret
		);
	}

	public function __construct(
		public readonly string $name,
		public readonly bool $isNewbie
	) {
	}

	public static function newFromUser( User $user ): ?self {
		return $user->isNamed() ? new self( $user->getName(), $user->isNewbie() ) : null;
	}

	/**
	 * @param array{name:string,isNewbie:bool} $jobParams
	 * @return self
	 */
	public static function newFromArray( array $jobParams ): self {
		return new self( $jobParams['name'], $jobParams['isNewbie'] );
	}

	/**
	 * @return array{name:string,isNewbie:bool}
	 */
	public function toArray(): array {
		return [ 'name' => $this->name, 'isNewbie' => $this->isNewbie ];
	}
}
