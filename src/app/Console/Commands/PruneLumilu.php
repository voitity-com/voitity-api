<?php

namespace App\Console\Commands;

use App\Support\Lumilu\Avatars;
use App\Support\Lumilu\Store;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneLumilu extends Command
{
    protected $signature = 'lumilu:prune';

    protected $description = 'Remove expired Lumilu sessions, jobs and private originals';

    public function handle(Avatars $avatars): int
    {
        DB::table(Store::table('avatars'))->where('status', 'CREATING')->where('created_at', '<', now()->subMinutes(16))->orderBy('id')->chunk(100, function ($jobs) use ($avatars) {
            foreach ($jobs as $job) {
                $avatars->fail($job->id);
            }
        });
        DB::table(Store::table('avatars'))->where('expires_at', '<=', now())->orderBy('id')->chunk(100, function ($jobs) use ($avatars) {
            foreach ($jobs as $job) {
                $avatars->remove($job);
            }
        });
        foreach (['sessions', 'codes', 'rates'] as $table) {
            DB::table(Store::table($table))->where('expires_at', '<=', now())->delete();
        }
        $this->info('Lumilu retention check completed.');

        return self::SUCCESS;
    }
}
