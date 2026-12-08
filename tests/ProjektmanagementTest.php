<?php

declare(strict_types=1);

use Addons\Projektmanagement\Models\Activity;
use Addons\Projektmanagement\Models\Card;
use Addons\Projektmanagement\Models\Dependency;
use Addons\Projektmanagement\Models\Milestone;
use Addons\Projektmanagement\Models\ProjectLink;
use Addons\Projektmanagement\Models\Template;
use Addons\Projektmanagement\Tools\ListProjects;
use Addons\Projektmanagement\Workspace;
use App\Actions\Transfer\ExportNotes;
use App\Actions\Transfer\ImportNotes;
use App\Mcp\Servers\NotesServer;
use App\Models\Note;
use App\Models\User;
use Illuminate\Validation\ValidationException;

// Läuft mit `php artisan test --testsuite=Addons` in Notes.

function pmProject(User $user, string $title = 'GearTrack'): Note
{
    return Note::factory()->for($user)->create(['custom_title' => $title, 'type' => 'project', 'properties' => ['status' => 'Aktiv']]);
}

/** @param  array<string, mixed>  $props */
function pmTask(User $user, ?Note $project, string $title, array $props = []): Note
{
    return Note::factory()->for($user)->create([
        'custom_title' => $title,
        'type' => 'task',
        'properties' => array_filter(['status' => 'Offen', 'project' => $project?->id, ...$props]),
    ]);
}

it('shows all pages only to accounts that switched the addon on', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    useAddon('projektmanagement', $user);
    $project = pmProject($user);

    foreach (['/projektmanagement', '/projektmanagement/aufgaben', '/projektmanagement/meilensteine', '/projektmanagement/aktivitaet', '/projektmanagement/vorlagen', "/projektmanagement/projekte/{$project->id}"] as $url) {
        $this->actingAs($user)->get($url)->assertOk();
        $this->actingAs($other)->get($url)->assertNotFound();
    }
});

it('uses the Notes types: a project note and its task notes, without copies', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);

    $this->actingAs($user)->post('/projektmanagement/projekte', ['title' => 'Website', 'start' => '2026-12-01'])->assertRedirect();
    $project = $user->notes()->where('type', 'project')->sole();
    expect($project->title)->toBe('Website')->and($project->properties['start'])->toBe('2026-12-01');

    $this->actingAs($user)->post("/projektmanagement/projekte/{$project->id}/aufgaben", ['title' => 'Texte schreiben', 'priority' => 'Hoch', 'column' => 'in_arbeit'])->assertRedirect();
    $task = $user->notes()->where('type', 'task')->sole();
    expect($task->properties)->toMatchArray(['status' => 'In Arbeit', 'priority' => 'Hoch', 'project' => $project->id]);

    // Eine vorhandene Aufgabe zuordnen: dieselbe Notiz, nur das Feld „Projekt“.
    $loose = pmTask($user, null, 'Lose Aufgabe');
    $this->actingAs($user)->post("/projektmanagement/projekte/{$project->id}/aufgaben", ['note_id' => $loose->id])->assertRedirect();
    expect($loose->fresh()->properties['project'])->toBe($project->id)
        ->and($user->notes()->count())->toBe(3);

    $this->actingAs($user)->delete("/projektmanagement/aufgaben/{$loose->id}/projekt")->assertRedirect();
    expect($loose->fresh()->properties)->not->toHaveKey('project');
});

it('moves cards on the board and keeps the Notes status in step', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);
    $project = pmProject($user);
    $a = pmTask($user, $project, 'A');
    $b = pmTask($user, $project, 'B');

    $this->actingAs($user)->patch("/projektmanagement/aufgaben/{$a->id}", ['column' => 'pruefung', 'position' => 0])->assertRedirect();
    expect($a->fresh()->properties['status'])->toBe('In Arbeit');
    $this->actingAs($user)->patch("/projektmanagement/aufgaben/{$b->id}", ['column' => 'pruefung', 'position' => 0])->assertRedirect();

    $ws = new Workspace($user);
    $column = collect($ws->tasksOf($project->id))->where('column', 'pruefung')->pluck('title')->all();
    expect($column)->toBe(['B', 'A']);

    // In Notes auf „Erledigt“ gesetzt → Spalte Erledigt, ohne dass das Addon etwas speichert.
    $a->properties = [...$a->fresh()->properties, 'status' => 'Erledigt'];
    $a->save();
    expect((new Workspace($user))->task($a->fresh())['column'])->toBe('erledigt');

    $this->actingAs($user)->patch("/projektmanagement/aufgaben/{$a->id}", ['column' => 'offen'])->assertRedirect();
    expect($a->fresh()->properties['status'])->toBe('Offen');
    $this->actingAs($user)->patch("/projektmanagement/aufgaben/{$a->id}", ['column' => 'gibtsnicht'])->assertSessionHasErrors('column');
});

it('computes progress, overdue, blocked and statistics', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);
    $project = pmProject($user);
    $ws = new Workspace($user);
    expect($ws->project($project)['progress'])->toBeNull();

    $done = pmTask($user, $project, 'Fertig', ['status' => 'Erledigt', 'due' => '2000-01-01']);
    $late = pmTask($user, $project, 'Spät', ['due' => '2000-01-01', 'priority' => 'Hoch']);
    $waiting = pmTask($user, $project, 'Wartet');
    Dependency::makeFor($user, ['blocker_note_id' => $late->id, 'task_note_id' => $waiting->id]);
    Dependency::makeFor($user, ['blocker_note_id' => $done->id, 'task_note_id' => $late->id]);

    $ws = new Workspace($user);
    $rows = collect($ws->tasksOf($project->id))->keyBy('title');
    expect($rows['Fertig']['overdue'])->toBeFalse()
        ->and($rows['Spät']['overdue'])->toBeTrue()
        ->and($rows['Spät']['blocked'])->toBeFalse() // Vorgänger erledigt
        ->and($rows['Wartet']['blocked'])->toBeTrue();

    $stats = $ws->stats($project->id);
    expect($stats)->toMatchArray(['total' => 3, 'done' => 1, 'open' => 2, 'overdue' => 1, 'blocked' => 1, 'progress' => 33]);
    expect(collect($stats['by_priority'])->firstWhere('label', 'Hoch')['count'])->toBe(1);
});

it('tracks milestones and their progress, overdue only computed', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);
    $project = pmProject($user);
    $task = pmTask($user, $project, 'A');

    $this->actingAs($user)->post("/projektmanagement/projekte/{$project->id}/meilensteine", ['title' => 'Beta', 'due' => '2000-01-01'])->assertRedirect();
    $milestone = Milestone::of($user)->sole();
    $this->actingAs($user)->patch("/projektmanagement/aufgaben/{$task->id}", ['milestone_id' => $milestone->id])->assertRedirect();

    $row = (new Workspace($user))->milestone($milestone);
    expect($row)->toMatchArray(['total' => 1, 'done' => 0, 'progress' => 0, 'overdue' => true, 'status' => 'Geplant']);

    $this->actingAs($user)->patch("/projektmanagement/meilensteine/{$milestone->id}", ['status' => 'Erreicht'])->assertRedirect();
    expect((new Workspace($user))->milestone($milestone->fresh())['overdue'])->toBeFalse()
        ->and(Activity::of($user)->where('event', 'meilenstein_erreicht')->exists())->toBeTrue();
});

it('refuses dependency cycles and self edges', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);
    $project = pmProject($user);
    [$a, $b, $c] = [pmTask($user, $project, 'A'), pmTask($user, $project, 'B'), pmTask($user, $project, 'C')];

    $this->actingAs($user)->post("/projektmanagement/aufgaben/{$b->id}/abhaengigkeiten", ['blocker_id' => $a->id])->assertSessionHasNoErrors();
    $this->actingAs($user)->post("/projektmanagement/aufgaben/{$c->id}/abhaengigkeiten", ['blocker_id' => $b->id])->assertSessionHasNoErrors();
    $this->actingAs($user)->post("/projektmanagement/aufgaben/{$a->id}/abhaengigkeiten", ['blocker_id' => $c->id])->assertSessionHasErrors('blocker_id');
    $this->actingAs($user)->post("/projektmanagement/aufgaben/{$a->id}/abhaengigkeiten", ['blocker_id' => $a->id])->assertSessionHasErrors('blocker_id');
    expect(Dependency::of($user)->count())->toBe(2);

    $this->actingAs($user)->delete('/projektmanagement/abhaengigkeiten/'.Dependency::of($user)->first()->id)->assertRedirect();
    expect(Dependency::of($user)->count())->toBe(1);
});

it('never lets one account see or touch the projects of another', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    useAddon('projektmanagement', $owner, $other);
    $project = pmProject($owner);
    $task = pmTask($owner, $project, 'Geheim');
    $own = pmTask($other, null, 'Meins');
    $milestone = Milestone::makeFor($owner, ['project_note_id' => $project->id, 'title' => 'M', 'status' => 'Geplant']);
    $dependency = Dependency::makeFor($owner, ['blocker_note_id' => $task->id, 'task_note_id' => pmTask($owner, $project, 'B')->id]);
    $link = ProjectLink::makeFor($owner, ['project_note_id' => $project->id, 'note_id' => $task->id]);
    $template = Template::makeFor($owner, ['name' => 'T', 'data' => ['tasks' => [], 'milestones' => [], 'dependencies' => []]]);

    $this->actingAs($other)->get("/projektmanagement/projekte/{$project->id}")->assertNotFound();
    $this->actingAs($other)->post("/projektmanagement/projekte/{$project->id}/aufgaben", ['title' => 'x'])->assertNotFound();
    $this->actingAs($other)->post("/projektmanagement/projekte/{$project->id}/meilensteine", ['title' => 'x'])->assertNotFound();
    $this->actingAs($other)->post("/projektmanagement/projekte/{$project->id}/notizen", ['note_id' => $own->id])->assertNotFound();
    $this->actingAs($other)->patch("/projektmanagement/aufgaben/{$task->id}", ['column' => 'erledigt'])->assertNotFound();
    $this->actingAs($other)->delete("/projektmanagement/aufgaben/{$task->id}/projekt")->assertNotFound();
    $this->actingAs($other)->post("/projektmanagement/aufgaben/{$own->id}/abhaengigkeiten", ['blocker_id' => $task->id])->assertNotFound();
    $this->actingAs($other)->delete("/projektmanagement/abhaengigkeiten/{$dependency->id}")->assertNotFound();
    $this->actingAs($other)->patch("/projektmanagement/meilensteine/{$milestone->id}", ['title' => 'x'])->assertNotFound();
    $this->actingAs($other)->delete("/projektmanagement/meilensteine/{$milestone->id}")->assertNotFound();
    $this->actingAs($other)->delete("/projektmanagement/notizen/{$link->id}")->assertNotFound();
    $this->actingAs($other)->post('/projektmanagement/vorlagen', ['project_id' => $project->id, 'name' => 'x'])->assertNotFound();
    $this->actingAs($other)->delete("/projektmanagement/vorlagen/{$template->id}")->assertNotFound();
    // Eigene Aufgabe einem fremden Meilenstein zuordnen geht nicht.
    $this->actingAs($other)->patch("/projektmanagement/aufgaben/{$own->id}", ['milestone_id' => $milestone->id])->assertNotFound();

    $this->actingAs($other)->get('/projektmanagement/aufgaben')
        ->assertInertia(fn ($page) => $page->where('tasks', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Meins']));
    $this->actingAs($other)->getJson('/projektmanagement/notizsuche?q=Geheim')->assertExactJson([]);

    expect($task->fresh()->properties['status'])->toBe('Offen')
        ->and($milestone->fresh()->title)->toBe('M')
        ->and($dependency->fresh())->not->toBeNull();
});

it('lists unassigned tasks in the global overview', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);
    $project = pmProject($user);
    pmTask($user, $project, 'Im Projekt');
    pmTask($user, null, 'Ohne Projekt');

    $this->actingAs($user)->get('/projektmanagement/aufgaben')->assertInertia(fn ($page) => $page
        ->component('projektmanagement::Tasks', false)
        ->has('tasks', 2));
});

it('records safe activity metadata, never note text', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);
    $project = pmProject($user);
    $task = pmTask($user, $project, 'Geheimer Titel');
    $task->body = '<p>Geheimer Inhalt</p>';
    $task->save(); // nur Text: kein Eintrag
    $task->properties = [...$task->properties, 'status' => 'Erledigt'];
    $task->save();

    $events = Activity::of($user)->orderBy('id')->pluck('event')->all();
    expect($events)->toBe(['projekt_erstellt', 'aufgabe_erstellt', 'aufgabe_erledigt']);
    expect(Activity::of($user)->get()->toJson())->not->toContain('Geheim');
});

it('cleans up its data when notes are deleted', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);
    $project = pmProject($user);
    $a = pmTask($user, $project, 'A');
    $b = pmTask($user, $project, 'B');
    Dependency::makeFor($user, ['blocker_note_id' => $a->id, 'task_note_id' => $b->id]);
    Card::makeFor($user, ['task_note_id' => $a->id, 'column' => 'offen']);
    Milestone::makeFor($user, ['project_note_id' => $project->id, 'title' => 'M', 'status' => 'Geplant']);
    ProjectLink::makeFor($user, ['project_note_id' => $project->id, 'note_id' => $b->id]);

    $a->delete();
    expect(Dependency::of($user)->count())->toBe(0)->and(Card::of($user)->count())->toBe(0);
    $project->delete();
    expect(Milestone::of($user)->count())->toBe(0)->and(ProjectLink::of($user)->count())->toBe(0);
});

it('creates projects from templates and saves projects as templates', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);

    $this->actingAs($user)->post('/projektmanagement/projekte', ['title' => 'App', 'start' => '2026-12-01', 'template' => 'software'])->assertRedirect();
    $project = $user->notes()->where('type', 'project')->sole();
    $ws = new Workspace($user);
    expect($ws->tasksOf($project->id))->toHaveCount(6)
        ->and($ws->milestonesOf($project->id))->toHaveCount(3)
        ->and(Dependency::of($user)->count())->toBe(5)
        ->and(collect($ws->tasksOf($project->id))->firstWhere('title', 'Anforderungen sammeln')['due'])->toBe('2026-12-04');

    $this->actingAs($user)->post('/projektmanagement/vorlagen', ['project_id' => $project->id, 'name' => 'Meine Vorlage'])->assertRedirect();
    $template = Template::of($user)->sole();
    expect($template->data['tasks'])->toHaveCount(6)->and($template->data['dependencies'])->toHaveCount(5);

    $this->actingAs($user)->post('/projektmanagement/projekte', ['title' => 'Kopie', 'start' => '2027-01-01', 'template' => (string) $template->id])->assertRedirect();
    expect($user->notes()->where('type', 'task')->count())->toBe(12)
        ->and(Template::of($user)->sole()->data)->toBe($template->data); // Vorlage bleibt unverändert

    $this->actingAs($user)->post('/projektmanagement/projekte', ['title' => 'X', 'template' => 'gibtsnicht'])->assertSessionHasErrors('template');
});

it('links notes to a project', function () {
    $user = User::factory()->create();
    useAddon('projektmanagement', $user);
    $project = pmProject($user);
    $doc = Note::factory()->for($user)->create(['custom_title' => 'API-Dokumentation']);

    $this->actingAs($user)->post("/projektmanagement/projekte/{$project->id}/notizen", ['note_id' => $doc->id])->assertRedirect();
    $this->actingAs($user)->post("/projektmanagement/projekte/{$project->id}/notizen", ['note_id' => $project->id])->assertSessionHasErrors('note_id');
    $this->actingAs($user)->get("/projektmanagement/projekte/{$project->id}")
        ->assertInertia(fn ($page) => $page->where('links.0.title', 'API-Dokumentation'));
    $this->actingAs($user)->getJson('/projektmanagement/notizsuche?q=API')->assertJsonPath('0.id', $doc->id);
});

it('exports its data and imports it into another account', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    useAddon('projektmanagement', $user, $other);
    $this->actingAs($user)->post('/projektmanagement/projekte', ['title' => 'App', 'template' => 'software']);
    $project = $user->notes()->where('type', 'project')->sole();
    $this->actingAs($user)->post('/projektmanagement/vorlagen', ['project_id' => $project->id, 'name' => 'V']);

    $data = json_decode(json_encode(app(ExportNotes::class)->handle($user)), true);
    expect($data['addons']['projektmanagement']['dependencies'])->toHaveCount(5);

    app(ImportNotes::class)->handle($other, $data);
    $ws = new Workspace($other);
    $imported = $ws->projects->sole();
    expect($ws->tasksOf($imported->id))->toHaveCount(6)
        ->and(Dependency::of($other)->count())->toBe(5)
        ->and(collect($ws->milestonesOf($imported->id))->sum('total'))->toBe(6)
        ->and(Template::of($other)->count())->toBe(1);

    // Ein kaputter Block bricht den ganzen Import ab.
    $data['addons']['projektmanagement']['cards'][0]['column'] = 'kaputt';
    expect(fn () => app(ImportNotes::class)->handle($other, $data))->toThrow(ValidationException::class);
    expect($other->notes()->where('type', 'project')->count())->toBe(1);
});

it('lets Claude read the projects of the account only', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    useAddon('projektmanagement', $user, $other);
    $project = pmProject($user, 'GearTrack');
    $blocker = pmTask($user, $project, 'Datenmodell', ['status' => 'In Arbeit']);
    $task = pmTask($user, $project, 'Login bauen', ['due' => '2000-01-01']);
    Dependency::makeFor($user, ['blocker_note_id' => $blocker->id, 'task_note_id' => $task->id]);
    pmProject($other, 'Geheimprojekt');

    NotesServer::actingAs($user)->tool(ListProjects::class, [])
        ->assertOk()->assertSee('GearTrack')->assertSee('0/2 Aufgaben erledigt')->assertDontSee('Geheimprojekt');
    NotesServer::actingAs($user)->tool(ListProjects::class, ['query' => 'gear'])
        ->assertOk()->assertSee('In Arbeit:')->assertSee('Login bauen')->assertSee('überfällig')->assertSee('blockiert durch: Datenmodell');
    NotesServer::actingAs($user)->tool(ListProjects::class, ['query' => 'Geheim'])->assertSee('Kein Projekt passt.');
});
