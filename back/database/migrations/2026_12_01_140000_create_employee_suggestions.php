<?php

declare(strict_types=1);

use App\Support\Authorization;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->uuid('client_token');
            $table->text('body');
            $table->string('status')->default('new')->index();
            $table->timestamp('last_reply_at')->nullable();
            $table->timestamp('author_read_at')->nullable();
            $table->unsignedBigInteger('last_reply_id')->default(0);
            $table->unsignedBigInteger('author_read_reply_id')->default(0);
            $table->timestamps();
            $table->unique(['author_id', 'client_token']);
            $table->index(['author_id', 'created_at']);
        });
        Schema::create('suggestion_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('suggestion_id')->constrained('employee_suggestions')->cascadeOnDelete();
            $table->string('disk');
            $table->string('path');
            $table->string('name');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
        Schema::create('suggestion_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('suggestion_id')->constrained('employee_suggestions')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->uuid('client_token');
            $table->text('body')->nullable();
            $table->string('status');
            $table->timestamps();
            $table->unique(['suggestion_id', 'client_token']);
        });
        Permission::findOrCreate('suggestions.review', Authorization::GUARD);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('suggestion_replies');
        Schema::dropIfExists('suggestion_attachments');
        Schema::dropIfExists('employee_suggestions');
        Permission::where('name', 'suggestions.review')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
