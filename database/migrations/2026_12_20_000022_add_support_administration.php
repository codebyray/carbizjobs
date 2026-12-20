<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->foreignId('related_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('related_company_id')->nullable()->constrained('employers')->nullOnDelete();
            $table->foreignId('related_job_id')->nullable()->constrained('job_listings')->nullOnDelete();
        });

        Schema::create('support_replies', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100)->unique();
            $table->string('category', 32)->nullable();
            $table->text('body');
            $table->boolean('active')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        foreach ([
            ['Request more information', null, 'Could you send the page link and describe what happened just before the issue appeared? A screenshot would help. Please hide any personal information first.'],
            ['Sign-in help', 'account', 'Select “Forgot password” on the sign-in page and enter the email address you used to register. Check your spam folder if the reset email doesn’t arrive. Please don’t share your password, reset link or recovery codes with us.'],
            ['Check an application', 'applications', 'Applications go directly to the employer. Please contact their hiring team for a status update. If the application link isn’t working, send us the job URL so we can investigate.'],
            ['Listing review', 'listing', 'Please send the job title and company name so we can check the listing and follow up with you.'],
        ] as [$title, $category, $text]) {
            DB::table('support_replies')->insert([
                'title' => $title, 'category' => $category, 'body' => "Hi [first_name],\n\n".$text,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_replies');
        Schema::table('support_tickets', function (Blueprint $table) {
            foreach (['related_user_id', 'related_company_id', 'related_job_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
        });
    }
};
