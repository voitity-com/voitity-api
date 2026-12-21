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
            $table->unsignedSmallInteger('provider_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table(Store::table('avatars'), fn (Blueprint $table) => $table->dropColumn('provider_attempts'));
    }
};
