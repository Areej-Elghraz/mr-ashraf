<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Serializes security-sensitive work for one account with a row lock on its `users` row.
 *
 * Canonical lock order: users row FIRST, then personal_access_tokens / OTP state. Every
 * OTP issue / verify / grant consumption and every token rotation / revocation for an
 * account runs under this lock, so they never interleave.
 *
 * Correctness does not depend on the cache sharing this transaction: OTP state is only read
 * and written while the lock is held, and every cache store makes a write visible before the
 * lock is released (same-connection database cache commits with the transaction; any other
 * store writes immediately). Never send mail or do other slow I/O inside the callback.
 *
 * Re-entrant: inside an outer transaction that already holds the lock it just nests.
 */
final class AccountLock
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(User|int $user, Closure $callback): mixed
    {
        $id = $user instanceof User ? $user->getKey() : $user;

        return DB::transaction(function () use ($id, $callback) {
            User::query()->whereKey($id)->lockForUpdate()->first(['id']);

            return $callback();
        });
    }
}
