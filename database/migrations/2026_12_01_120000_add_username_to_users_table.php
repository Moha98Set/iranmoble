<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Users sign in with a username instead of an email address. Email stays as
 * an optional column (unique when present) so nothing that reads it breaks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->after('name');
        });

        $this->backfillUsernames();

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable(false)->change();
            $table->unique('username');
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }

    /**
     * Existing users get the part of their email before the @, made unique
     * with a numeric suffix, so they can still sign in after this runs.
     */
    private function backfillUsernames(): void
    {
        $taken = [];

        DB::table('users')->orderBy('id')->each(function (object $user) use (&$taken): void {
            $base = Str::of((string) Str::before((string) $user->email, '@'))
                ->lower()
                ->replaceMatches('/[^a-z0-9_.]/', '')
                ->limit(40, '')
                ->toString();

            if (strlen($base) < 3) {
                $base = 'user'.$user->id;
            }

            $username = $base;

            for ($i = 2; in_array($username, $taken, true); $i++) {
                $username = $base.$i;
            }

            $taken[] = $username;

            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        });
    }
};
