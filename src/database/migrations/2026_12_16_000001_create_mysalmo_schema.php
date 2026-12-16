<?php

use App\Support\MySalmo\Storage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE SCHEMA IF NOT EXISTS mysalmo');
        }

        Schema::create(Storage::table('accounts'), function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 254)->unique();
            $table->string('phone', 16);
            $table->char('country', 2);
            $table->string('password');
            $table->timestamps();
        });

        Schema::create(Storage::table('sessions'), function (Blueprint $table) {
            $table->char('token_hash', 64)->primary();
            $table->foreignId('account_id')->constrained(Storage::table('accounts'))->cascadeOnDelete();
            $table->timestampTz('expires_at')->index();
        });

        Schema::create(Storage::table('favorites'), function (Blueprint $table) {
            $table->foreignId('account_id')->constrained(Storage::table('accounts'))->cascadeOnDelete();
            $table->unsignedSmallInteger('psalm');
            $table->timestampTz('created_at');
            $table->primary(['account_id', 'psalm']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Storage::table('favorites'));
        Schema::dropIfExists(Storage::table('sessions'));
        Schema::dropIfExists(Storage::table('accounts'));
    }
};
