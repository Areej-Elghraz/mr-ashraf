<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supplier catalog PDF generation (App\Services\CatalogGenerationService).
 *
 * supplier_catalogs — at most ONE row per Supplier (unique supplier_id); the single source of
 * truth for both the work state and the currently published PDF. Removed with the Supplier
 * (force delete); its PDF file then becomes unreferenced and catalogs:clean deletes it.
 *
 *   pdf_*         the published PDF (immutable private file on the `catalogs` disk) and the
 *                 content key it was rendered from. Never proof of freshness: a reader compares
 *                 pdf_content_hash with a freshly computed content key first.
 *   status        idle | queued | generating | failed
 *   request_seq   incremented by every request; claimed_seq = the request_seq a claim covers
 *   requested_key content key hash of the latest request (null = not given)
 *   attempts      counted attempts of the current request (max: catalog.generation.max_attempts)
 *   churn         renders discarded because the content changed meanwhile
 *   next_attempt_at  queued: not claimable before; failed: no new request before (cooldown)
 *   lease_*       the claim of a `generating` row: lease_token is incremented by every claim
 *                 (fencing token), lease_owner is random per claim; every write of the worker
 *                 is conditional on both, so an expired worker can never overwrite a newer one.
 *   last_error_code  a short code only (never a response body, a token or supplier data)
 *   warnings      non-blocking warnings of the published render (contexts and reason codes)
 *
 * catalog_render_usage — Cloudflare browser time reserved per UTC day (local budget). Rows are
 * written under SELECT ... FOR UPDATE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_catalogs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->unique()->constrained()->cascadeOnDelete();

            $table->string('pdf_path', 255)->nullable();
            $table->char('pdf_content_hash', 64)->nullable();
            $table->unsignedSmallInteger('pdf_schema')->nullable();
            $table->unsignedBigInteger('pdf_bytes')->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->unsignedInteger('pdf_pages')->nullable();
            $table->dateTime('pdf_valid_until')->nullable();
            $table->dateTime('published_at')->nullable();

            $table->string('status', 16)->default('idle');
            $table->char('requested_key', 64)->nullable();
            $table->dateTime('requested_at')->nullable();
            $table->unsignedBigInteger('request_seq')->default(0);
            $table->unsignedBigInteger('claimed_seq')->default(0);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('churn')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->dateTime('last_error_at')->nullable();

            $table->unsignedBigInteger('lease_token')->default(0);
            $table->string('lease_owner', 64)->nullable();
            $table->dateTime('lease_expires_at')->nullable();
            $table->dateTime('generation_started_at')->nullable();

            $table->json('warnings')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            // Claim candidates (status = queued, due) and lease recovery (status = generating).
            $table->index(['status', 'next_attempt_at']);
            $table->index(['status', 'lease_expires_at']);
        });

        Schema::create('catalog_render_usage', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedBigInteger('reserved_ms')->default(0);
            $table->unsignedInteger('requests')->default(0);
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_render_usage');
        Schema::dropIfExists('supplier_catalogs');
    }
};
