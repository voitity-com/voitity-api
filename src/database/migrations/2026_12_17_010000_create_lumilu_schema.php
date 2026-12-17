<?php

use App\Support\Lumilu\Store;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE SCHEMA IF NOT EXISTS lumilu');
        }
        Schema::create(Store::table('families'), function (Blueprint $table) {
            $table->id();
            $table->string('email', 254)->unique();
            $table->string('name', 80);
            $table->string('password');
            $table->timestampTz('verified_at')->nullable();
            $table->timestampsTz();
        });
        Schema::create(Store::table('sessions'), function (Blueprint $table) {
            $table->char('token_hash', 64)->primary();
            $table->string('kind', 12);
            $table->string('owner', 64)->index();
            $table->foreignId('family_id')->nullable()->constrained(Store::table('families'))->cascadeOnDelete();
            $table->timestampTz('expires_at')->index();
        });
        Schema::create(Store::table('codes'), function (Blueprint $table) {
            $table->foreignId('family_id')->constrained(Store::table('families'))->cascadeOnDelete();
            $table->string('purpose', 12);
            $table->string('code_hash');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('expires_at');
            $table->primary(['family_id', 'purpose']);
        });
        Schema::create(Store::table('avatars'), function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('owner', 64)->index();
            $table->json('profile');
            $table->string('status', 16);
            $table->string('photo_key');
            $table->string('image_key')->nullable();
            $table->string('provider_id')->nullable();
            $table->string('error')->nullable();
            $table->timestampsTz();
            $table->timestampTz('expires_at')->nullable()->index();
        });
        Schema::create(Store::table('rates'), function (Blueprint $table) {
            $table->char('key', 64)->primary();
            $table->unsignedInteger('count');
            $table->timestampTz('expires_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['rates', 'avatars', 'codes', 'sessions', 'families'] as $table) {
            Schema::dropIfExists(Store::table($table));
        }
    }
};
