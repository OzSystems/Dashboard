<?php

use App\Support\Attributes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emails', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->text('body'); // Markdown
            $table->json('role_ids')->nullable(); // null is everyone
            $table->boolean('essential')->default(false); // goes to people who turned announcements off too
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('sent_by')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('sent_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('email_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->string('status')->default('waiting'); // waiting, sent, skipped, failed
            $table->timestamps();

            $table->unique(['email_id', 'user_id']); // nobody is sent the same email twice
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Attributes::add('send emails', 'OzSystems', 'Write and send emails to users');
    }

    public function down(): void
    {
        Attributes::remove('send emails');
        Schema::dropIfExists('email_recipients');
        Schema::dropIfExists('emails');
    }
};
