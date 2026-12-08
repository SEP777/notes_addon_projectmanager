<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Projekte und Aufgaben sind Notizen des Kerns (Typ „project“ bzw. „task“).
// Hier liegen nur die Zusatzdaten. Notiz-IDs ohne Fremdschlüssel auf die
// Kerntabelle (nicht Teil der Schnittstelle) – aufgeräumt wird über NoteDeleted.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projektmanagement_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('project_note_id')->index();
            $table->string('title', 200);
            $table->string('description', 2000)->nullable();
            $table->date('due')->nullable();
            $table->string('status', 20)->default('Geplant');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // Board-Daten einer Aufgabe: Spalte, Reihenfolge, Meilenstein.
        Schema::create('projektmanagement_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('task_note_id')->unique();
            $table->string('column', 20)->default('offen');
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('milestone_id')->nullable()->index()->constrained('projektmanagement_milestones')->nullOnDelete();
            $table->timestamps();
        });

        // „Aufgabe B wird blockiert durch Aufgabe A“.
        Schema::create('projektmanagement_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('blocker_note_id')->index();
            $table->unsignedBigInteger('task_note_id')->index();
            $table->timestamps();
            $table->unique(['blocker_note_id', 'task_note_id']);
        });

        // Mit einem Projekt verknüpfte Notizen (Dokumentation, Protokolle …).
        Schema::create('projektmanagement_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('project_note_id')->index();
            $table->unsignedBigInteger('note_id')->index();
            $table->timestamps();
            $table->unique(['project_note_id', 'note_id']);
        });

        // Nur Ereignis, Objekt-ID und kurze Werte (Status, Spalte) – nie Notiztexte oder Titel.
        Schema::create('projektmanagement_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('project_note_id')->nullable()->index();
            $table->string('event', 40);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('projektmanagement_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->json('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['templates', 'activities', 'links', 'dependencies', 'cards', 'milestones'] as $table) {
            Schema::dropIfExists('projektmanagement_'.$table);
        }
    }
};
