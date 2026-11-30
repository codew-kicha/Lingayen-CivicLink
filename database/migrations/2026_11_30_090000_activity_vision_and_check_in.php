<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Free emerging-tech verification (after the pre-final defense):
// - on-device AI: the office's browser runs an image model on each activity photo (does it show
//   the activity, how many people) and saves the result here (activity_photos.vision);
// - live on-site check-in: during the activity the representative's phone records its location and
//   a photo taken with the camera, stamped with the server's clock (activities.checked_in_at).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_photos', function (Blueprint $table) {
            $table->json('vision')->nullable()->after('metadata');      // {match, label, people}
            $table->timestamp('vision_at')->nullable()->after('vision');
            $table->boolean('captured_live')->default(false)->after('vision_at');
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->timestamp('checked_in_at')->nullable()->after('evidence_phash');
            $table->decimal('check_in_lat', 9, 6)->nullable()->after('checked_in_at');
            $table->decimal('check_in_lng', 9, 6)->nullable()->after('check_in_lat');
            $table->unsignedSmallInteger('check_in_accuracy')->nullable()->after('check_in_lng');   // metres
        });
    }

    public function down(): void
    {
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn(['checked_in_at', 'check_in_lat', 'check_in_lng', 'check_in_accuracy']));
        Schema::table('activity_photos', fn (Blueprint $table) => $table->dropColumn(['vision', 'vision_at', 'captured_live']));
    }
};
