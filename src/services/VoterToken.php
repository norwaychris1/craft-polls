<?php

namespace urgesta\polls\services;

use yii\base\Component;

/**
 * The random browser token that stops a repeat vote.
 *
 * The browser keeps the token in a cookie. The database keeps only a keyed
 * hash of it, per poll, so the stored value cannot be turned back into the
 * cookie and cannot be matched across two polls. No IP address, user id or
 * user agent is involved.
 */
class VoterToken extends Component
{
    public const COOKIE = 'urgesta_polls_voter';

    /** Secret used for hashing. Plugin::init() sets it from Craft's security key. */
    public string $secret = '';

    public function generate(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function isWellFormed(?string $token): bool
    {
        return is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token) === 1;
    }

    public function hash(string $token, int $pollId): string
    {
        return hash_hmac('sha256', $pollId . ':' . $token, $this->secret);
    }
}
