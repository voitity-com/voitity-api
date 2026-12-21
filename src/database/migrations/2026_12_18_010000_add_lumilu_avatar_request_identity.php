<?php

use App\Support\Lumilu\Store;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(Store::table('avatars'), function (Blueprint $table) {
            $table->uuid('request_id')->nullable();
            $table->char('input_hash', 64)->nullable();
            $table->unique(['owner', 'request_id'], 'lumilu_avatar_owner_request_unique');
        });
    }

    public function down(): void
    {
        Schema::table(Store::table('avatars'), function (Blueprint $table) {
            $table->dropUnique('lumilu_avatar_owner_request_unique');
            $table->dropColumn(['request_id', 'input_hash']);
        });
    }
};
