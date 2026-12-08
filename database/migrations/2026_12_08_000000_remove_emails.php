<?php

use App\Support\Attributes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Staff emails were taken out: emails are now sent by hand from an email app, with addresses copied from the
 * Users page. Removes what the old email migration made, where it had been run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('email_recipients');
        Schema::dropIfExists('emails');
        Attributes::remove('send emails');
    }

    public function down(): void
    {
        // Not brought back
    }
};
