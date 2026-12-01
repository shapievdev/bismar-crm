<?php

declare(strict_types=1);

use App\Support\Authorization;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_programs', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(true);
            $table->string('title')->default('Приведи друга');
            $table->unsignedSmallInteger('months')->default(3);
            $table->decimal('bonus_amount', 12, 2)->default(10000);
            $table->foreignId('achievement_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('require_employed_referrer')->default(true);
            $table->text('employee_message');
            $table->text('hr_message');
            $table->jsonb('hr_user_ids')->default('[]');
            $table->jsonb('hr_department_ids')->default('[]');
            $table->timestamps();
        });
        Schema::create('employee_referrals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('referrer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('achievement_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('months');
            $table->decimal('bonus_amount', 12, 2);
            $table->boolean('require_employed_referrer');
            $table->text('employee_message');
            $table->text('hr_message');
            $table->date('due_on')->nullable()->index();
            $table->string('status')->default('waiting')->index();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('payment_note')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        $title = 'Привёл друга';
        $badge = DB::table('achievements')->where('title', $title)->whereNull('deleted_at')->value('id');
        if ($badge === null) {
            $suffix = 2;
            while (DB::table('achievements')->where('title', $title)->exists()) {
                $title = 'Привёл друга '.$suffix++;
            }
            $badge = DB::table('achievements')->insertGetId([
                'title' => $title, 'description' => 'Помог другу стать частью команды.',
                'position' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('referral_programs')->insert([
            'id' => 1, 'achievement_id' => $badge,
            'employee_message' => 'Спасибо, что привели в команду {employee}! Сотрудник отработал {months} мес. Вы получаете премию {bonus} ₽. HR оформит выплату.',
            'hr_message' => 'Пора оформить премию {bonus} ₽ сотруднику {referrer}: приглашённый сотрудник {employee} отработал {months} мес.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['referrals.manage', 'referrals.configure'] as $name) {
            Permission::findOrCreate($name, Authorization::GUARD);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_referrals');
        Schema::dropIfExists('referral_programs');
        Permission::whereIn('name', ['referrals.manage', 'referrals.configure'])->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
