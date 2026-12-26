<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('max_branches')->default(1);
            $table->unsignedInteger('max_members')->default(500);
            $table->unsignedInteger('max_staff')->default(10);
            $table->decimal('monthly_price', 12, 2)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('gyms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->string('website')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('currency', 8)->default('PKR');
            $table->string('timezone')->default('Asia/Karachi');
            $table->string('whatsapp_number')->nullable();
            $table->boolean('lock_defaulters')->default(true);
            $table->boolean('is_active')->default(true);
            $table->date('license_starts_at')->nullable();
            $table->date('license_ends_at')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('short_address')->nullable();
            $table->string('domain')->nullable();
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->decimal('visitor_fee', 12, 2)->default(0);
            $table->boolean('lock_defaulters')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('invoice_name')->nullable();
            $table->string('invoice_phone')->nullable();
            $table->string('invoice_address')->nullable();
            $table->unsignedInteger('member_seq')->default(1000);
            $table->unsignedInteger('receipt_seq')->default(1000);
            $table->timestamps();
        });

        Schema::create('gym_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('active');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('amount', 12, 2)->default(0);
            $table->date('paid_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('group_name');
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('sees_all_branches')->default(false);
            $table->timestamps();
            $table->unique(['gym_id', 'slug']);
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('gym_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->after('gym_id')->constrained()->nullOnDelete();
            $table->foreignId('role_id')->nullable()->after('branch_id')->constrained()->nullOnDelete();
            $table->string('username')->nullable()->unique()->after('name');
            $table->string('phone')->nullable()->after('email');
            $table->string('gender', 16)->nullable();
            $table->string('photo_path')->nullable();
            $table->unsignedInteger('user_code')->nullable();
            $table->string('staff_type')->default('staff');
            $table->decimal('salary', 12, 2)->nullable();
            $table->string('salary_type')->nullable();
            $table->decimal('gym_share_percent', 5, 2)->nullable();
            $table->decimal('trainer_share_percent', 5, 2)->nullable();
            $table->boolean('has_petty_cash')->default(false);
            $table->decimal('petty_cash_balance', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_platform')->default(false);
            $table->string('card_no')->nullable();
            $table->string('external_id')->nullable();
            $table->timestamp('last_login_at')->nullable();
        });

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('color', 16)->default('#1f6a4a');
            $table->string('package_type')->default('membership');
            $table->string('duration_type')->default('months');
            $table->unsignedInteger('duration_value')->default(1);
            $table->decimal('fee', 12, 2)->default(0);
            $table->decimal('registration_fee', 12, 2)->default(0);
            $table->unsignedInteger('freezing_days')->default(0);
            $table->unsignedInteger('member_limit')->default(1);
            $table->boolean('is_active')->default(true);
            $table->string('external_id')->nullable();
            $table->timestamps();
            $table->unique(['gym_id', 'external_id']);
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('membership_no');
            $table->string('name');
            $table->string('gender', 16)->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('cnic')->nullable();
            $table->string('blood_group', 8)->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('photo_path')->nullable();
            $table->date('joining_date')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->boolean('is_defaulter')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->boolean('is_synced')->default(false);
            $table->string('device_state')->default('unknown');
            $table->boolean('bio_fingerprint')->default(false);
            $table->boolean('bio_face')->default(false);
            $table->boolean('bio_palm_left')->default(false);
            $table->boolean('bio_palm_right')->default(false);
            $table->string('card_no')->nullable();
            $table->string('emergency_name')->nullable();
            $table->string('emergency_phone')->nullable();
            $table->text('medical_notes')->nullable();
            $table->foreignId('trainer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('registration_fee', 12, 2)->default(0);
            $table->decimal('monthly_fee', 12, 2)->default(0);
            $table->string('referral')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('waiver_accepted')->default(false);
            $table->date('freeze_starts_on')->nullable();
            $table->date('freeze_ends_on')->nullable();
            $table->unsignedInteger('freeze_days_total')->default(0);
            $table->string('pay_token', 64)->unique();
            $table->string('external_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['gym_id', 'membership_no']);
            $table->unique(['gym_id', 'external_id']);
            $table->index(['gym_id', 'status']);
            $table->index(['gym_id', 'due_date']);
        });

        Schema::create('member_package_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('package_name');
            $table->date('started_on');
            $table->date('ended_on')->nullable();
            $table->timestamps();
        });

        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('bank_name');
            $table->string('account_title');
            $table->string('account_number');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('visitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('gender', 16)->nullable();
            $table->date('visited_on');
            $table->string('visitor_type')->default('Day pass');
            $table->decimal('fee', 12, 2)->default(0);
            $table->string('payment_mode')->default('cash');
            $table->string('status')->default('visited');
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('external_id')->nullable();
            $table->timestamps();
        });

        Schema::create('fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('visitor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind')->default('subscription');
            $table->unsignedTinyInteger('period_month')->nullable();
            $table->unsignedSmallInteger('period_year')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->string('payment_mode')->default('cash');
            $table->string('status')->default('paid');
            $table->timestamp('paid_at')->nullable();
            $table->date('due_on')->nullable();
            $table->string('receipt_no')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('proof_path')->nullable();
            $table->string('external_id')->nullable();
            $table->timestamps();
            $table->index(['gym_id', 'paid_at']);
            $table->unique(['gym_id', 'external_id']);
        });

        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('source')->nullable();
            $table->string('interest')->nullable();
            $table->string('status')->default('new');
            $table->date('follow_up_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('external_id')->nullable();
            $table->timestamps();
        });

        Schema::create('member_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->foreignId('member_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->json('payload')->nullable();
            $table->string('proof_path')->nullable();
            $table->string('status')->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamps();
        });

        Schema::create('training_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type')->default('personal');
            $table->boolean('is_active')->default(true);
            $table->string('external_id')->nullable();
            $table->timestamps();
        });

        Schema::create('training_service_user', function (Blueprint $table) {
            $table->foreignId('training_service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['training_service_id', 'user_id']);
        });

        Schema::create('training_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trainer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('scheduled_at');
            $table->string('status')->default('scheduled');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('serial_number')->unique();
            $table->string('vendor')->default('zkteco');
            $table->string('protocol')->default('adms');
            $table->string('ip_address')->nullable();
            $table->string('status')->default('unknown');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('device_commands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('person_type')->default('unknown');
            $table->unsignedBigInteger('person_id')->nullable();
            $table->dateTime('punched_at');
            $table->string('direction')->default('in');
            $table->string('source')->default('device');
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('raw_pin')->nullable();
            $table->string('external_id')->nullable();
            $table->timestamps();
            $table->unique(['device_id', 'raw_pin', 'punched_at']);
            $table->index(['gym_id', 'punched_at']);
        });

        Schema::create('petty_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('direction');
            $table->string('category')->default('general');
            $table->decimal('amount', 12, 2);
            $table->text('note')->nullable();
            $table->date('spent_on');
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('description');
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source');
            $table->string('status')->default('completed');
            $table->json('summary')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('petty_entries');
        Schema::dropIfExists('attendance_logs');
        Schema::dropIfExists('device_commands');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('training_sessions');
        Schema::dropIfExists('training_service_user');
        Schema::dropIfExists('training_services');
        Schema::dropIfExists('member_requests');
        Schema::dropIfExists('enquiries');
        Schema::dropIfExists('fees');
        Schema::dropIfExists('visitors');
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('member_package_histories');
        Schema::dropIfExists('members');
        Schema::dropIfExists('packages');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gym_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn([
                'username', 'phone', 'gender', 'photo_path', 'user_code', 'staff_type',
                'salary', 'salary_type', 'gym_share_percent', 'trainer_share_percent',
                'has_petty_cash', 'petty_cash_balance', 'is_active', 'is_platform',
                'card_no', 'external_id', 'last_login_at',
            ]);
        });

        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('gym_subscriptions');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('gyms');
        Schema::dropIfExists('plans');
    }
};
