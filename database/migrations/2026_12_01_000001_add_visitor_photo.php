<?php

use Illuminate\Database\Migrations\Migration;

/**
 * SUPERSEDED - intentionally does nothing.
 * The first visitor-photo design (3 columns on gate_visitors) was replaced before it ever ran on live by
 * 2026_12_02_000001_create_visitor_photos (separate gate_visitor_photos table, files on the private disk).
 * Kept as a no-op so an environment that already lists it stays consistent.
 */
return new class extends Migration
{
    public function up(): void
    {
    }

    public function down(): void
    {
    }
};
