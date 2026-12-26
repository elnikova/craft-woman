<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * E-mails are stored in lower case from now on (App\Support\EmailAddress); this brings older accounts in line.
 * Accounts that differ only by case are not merged: the migration stops and changes nothing, a person has to decide.
 * Run it in maintenance mode, before the new code serves users: accounts still in mixed case can't sign in with it.
 */
return new class extends Migration
{
    private const NORMALIZED = 'lower(trim(email))';

    public function up(): void
    {
        DB::transaction(function () {
            $this->refuseCollisions();

            DB::table('users')
                ->whereRaw('email <> '.self::NORMALIZED)
                ->update(['email' => DB::raw(self::NORMALIZED)]);

            // These links can't match an account any more, and renaming them could hit the primary key.
            // They live 60 minutes; the user asks for a new one.
            DB::table('password_reset_tokens')
                ->whereRaw('email <> '.self::NORMALIZED)
                ->delete();
        });
    }

    public function down(): void
    {
        // The original spelling isn't kept anywhere, and lower-case addresses work with the older code too
    }

    private function refuseCollisions(): void
    {
        $groups = DB::table('users')
            ->selectRaw('count(*) as accounts')
            ->groupByRaw(self::NORMALIZED)
            ->havingRaw('count(*) > 1')
            ->get()
            ->count();

        if ($groups === 0) {
            return;
        }

        // No addresses here: the message ends up in deployment logs
        throw new RuntimeException(sprintf(
            'Cannot lowercase users.email: %d group(s) of accounts differ only by letter case or surrounding spaces. Nothing was changed. '
            .'Find them with: SELECT %2$s, count(*) FROM users GROUP BY %2$s HAVING count(*) > 1; '
            .'then change or remove the extra accounts and run the migration again.',
            $groups,
            self::NORMALIZED,
        ));
    }
};
