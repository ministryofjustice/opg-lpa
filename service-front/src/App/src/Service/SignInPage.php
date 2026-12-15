<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Where a signed-out user is sent to sign in again: the One Login start page.
 */
final class SignInPage
{
    /**
     * @param string|null $state 'timeout' or 'internal-system-error', to explain why they were signed out
     */
    public static function path(?string $state = null): string
    {
        return $state === null ? '/home' : '/home/' . $state;
    }
}
