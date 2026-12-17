<?php

use App\Support\MySalmo\Storage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Storage::table('password_resets'), function (Blueprint $table) {
            $table->foreignId('account_id')->primary()->constrained(Storage::table('accounts'))->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Storage::table('password_resets'));
    }
};
