<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ELT Society app - visitor live photo storage (v2).
 *
 * NO image data in MySQL: the pictures are files on the private disk
 * (storage/app/private/visitor-photos/{society}/{YYYY}/{MM}/{uuid}.jpg + {uuid}_t.jpg thumbnail).
 * MySQL keeps only the reference + metadata, the society-wise retention settings and a photo-view log.
 * Additive only: three new tables and two new indexes on gate_visitors. Nothing existing is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('gate_visitor_photos')) {
            Schema::create('gate_visitor_photos', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->unsignedBigInteger('visitor_id')->unique('uq_vphoto_visitor');   // gate_visitors.id (one photo per entry)
                $t->integer('society_id');                                           // = users.id of the Society login
                $t->integer('flat_id');                                              // members.id (the flat visited)
                $t->string('photo_path', 191)->nullable();                           // relative path on the private disk (null once deleted)
                $t->string('thumb_path', 191)->nullable();
                $t->string('photo_mime_type', 30)->nullable();                       // image/jpeg | image/png | image/webp
                $t->unsignedInteger('photo_size')->nullable();                       // bytes
                $t->unsignedInteger('thumb_size')->nullable();
                $t->unsignedSmallInteger('width')->nullable();
                $t->unsignedSmallInteger('height')->nullable();
                $t->string('status', 12)->default('active');                         // active | deleted
                $t->string('deleted_reason', 30)->nullable();                        // retention_approved | retention_rejected | admin
                $t->dateTime('deleted_at')->nullable();
                $t->unsignedBigInteger('guard_id')->nullable();                      // guard who took it
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'created_at'], 'idx_vphoto_society_date');
                $t->index(['status', 'created_at'], 'idx_vphoto_status_date');
                $t->index(['flat_id'], 'idx_vphoto_flat');
            });
        }

        if (!Schema::hasTable('gate_photo_settings')) {
            Schema::create('gate_photo_settings', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->integer('society_id')->primary();
                $t->unsignedSmallInteger('approved_days')->default(30);  // allowed / inside / out
                $t->unsignedSmallInteger('rejected_days')->default(7);   // denied / cancelled
                $t->unsignedSmallInteger('max_kb')->default(150);        // target upload size for the app
                $t->dateTime('updated_at')->nullable();
            });
        }

        if (!Schema::hasTable('gate_photo_access_log')) {
            Schema::create('gate_photo_access_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->unsignedBigInteger('photo_id');
                $t->unsignedBigInteger('visitor_id');
                $t->integer('society_id');
                $t->string('viewer_role', 12);                           // guard | admin | member | website
                $t->unsignedBigInteger('viewer_id')->nullable();
                $t->string('ip', 45)->nullable();
                $t->dateTime('created_at')->nullable();
                $t->index(['society_id', 'created_at'], 'idx_vphotolog_society_date');
                $t->index(['photo_id'], 'idx_vphotolog_photo');
            });
        }

        // visitor history filters: by society + entry time, and by flat + date
        if (Schema::hasTable('gate_visitors')) {
            if (!Schema::hasIndex('gate_visitors', 'idx_visitors_society_in')) {
                Schema::table('gate_visitors', fn (Blueprint $t) => $t->index(['society_id', 'in_at'], 'idx_visitors_society_in'));
            }
            if (!Schema::hasIndex('gate_visitors', 'idx_visitors_flat_date')) {
                Schema::table('gate_visitors', fn (Blueprint $t) => $t->index(['member_id', 'created_at'], 'idx_visitors_flat_date'));
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_photo_access_log');
        Schema::dropIfExists('gate_photo_settings');
        Schema::dropIfExists('gate_visitor_photos');
        if (Schema::hasTable('gate_visitors')) {
            foreach (['idx_visitors_society_in', 'idx_visitors_flat_date'] as $ix) {
                if (Schema::hasIndex('gate_visitors', $ix)) {
                    Schema::table('gate_visitors', fn (Blueprint $t) => $t->dropIndex($ix));
                }
            }
        }
    }
};
