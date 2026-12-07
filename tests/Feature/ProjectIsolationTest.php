<?php

namespace Tests\Feature;

use App\Filament\Pages\RoadMap;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Filament\Widgets\LatestComments;
use App\Livewire\RoadMap\EpicForm;
use App\Livewire\Ticket\Attachments;
use App\Livewire\Timesheet\TimeLogged;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $member;
    private User $owner;
    private Ticket $local;
    private Ticket $foreign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->member = User::factory()->createQuietly();
        $this->owner = User::factory()->createQuietly();
        $this->member->givePermissionTo(['View project', 'Update project', 'View ticket', 'Update ticket', 'List tickets', 'List timesheet data']);
        $this->local = $this->ticket('LOCAL', $this->owner);
        $this->foreign = $this->ticket('FOREIGN', $this->owner);
        $this->local->project->users()->attach($this->member, ['role' => 'employee']);
        $this->foreign->updateQuietly(['responsible_id' => $this->member->id]);
    }

    public function test_comments_are_scoped_to_the_ticket_and_editable_only_by_author_or_project_admin(): void
    {
        $other = $this->local->comments()->createQuietly(['user_id' => $this->owner->id, 'content' => '<p>Other author</p>']);
        $foreign = $this->foreign->comments()->createQuietly(['user_id' => $this->member->id, 'content' => '<p>Foreign comment</p>']);
        $this->actingAs($this->member);

        Livewire::test(ViewTicket::class, ['record' => $this->local->id])->call('editComment', $foreign->id)->assertStatus(404);
        Livewire::test(ViewTicket::class, ['record' => $this->local->id])->call('doDeleteComment', $foreign->id)->assertStatus(404);
        Livewire::test(ViewTicket::class, ['record' => $this->local->id])->call('editComment', $other->id)->assertForbidden();
        Livewire::test(ViewTicket::class, ['record' => $this->local->id])->call('doDeleteComment', $other->id)->assertForbidden();
        $this->assertNotSoftDeleted($foreign);
        $this->assertNotSoftDeleted($other);

        $view = Livewire::test(ViewTicket::class, ['record' => $this->local->id]);
        $view->fillForm(['comment' => '<p><strong>New comment</strong></p>'])->call('submitComment')->assertSee('New comment');
        $mine = $this->local->comments()->where('user_id', $this->member->id)->sole();
        $view->call('editComment', $mine->id)->fillForm(['comment' => '<p>Updated comment</p>'])->call('submitComment')->assertSee('Updated comment');
        $view->call('doDeleteComment', $mine->id)->assertDontSee('Updated comment');
        $this->assertSoftDeleted($mine);

        $this->local->project->users()->updateExistingPivot($this->member, ['role' => 'administrator']);
        $view->call('doDeleteComment', $other->id)->assertOk();
        $this->assertSoftDeleted($other);
        $this->local->project->users()->detach($this->member);
        $view->call('selectTab', 'comments')->assertForbidden();
    }

    public function test_attachments_use_the_private_disk_and_check_access_each_time(): void
    {
        config(['filesystems.disks.private' => ['driver' => 'local', 'visibility' => 'private']]);
        $disk = Storage::fake('private');
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $payload = 'Private attachment body';
        $this->actingAs($this->member);
        $component = Livewire::test(Attachments::class, ['ticket' => $this->local]);
        $component->set('data.attachments', [UploadedFile::fake()->createWithContent('notes.txt', $payload)])
            ->call('perform')->assertHasNoErrors();
        $media = $this->local->media()->sole();
        $this->assertSame('private', $media->disk);
        $this->assertSame('private', $disk->getVisibility($media->getPathRelativeToRoot()));
        $this->assertSame([], Storage::disk('public')->allFiles());
        $url = route('tickets.attachments.download', [$this->local, $media->uuid]);
        $component->assertSee($url);
        $this->get($url)->assertDownload('notes.txt')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertStreamedContent($payload);

        $wrong = $this->foreign->addMediaFromString('Other project')->usingFileName('other.txt')->toMediaCollection('default', 'private');
        $this->get(route('tickets.attachments.download', [$this->local, $wrong->uuid]))->assertNotFound();
        $this->get(route('tickets.attachments.download', [$this->foreign, $wrong->uuid]))->assertForbidden();
        Livewire::test(Attachments::class, ['ticket' => $this->foreign])->assertForbidden();
        Livewire::test(TimeLogged::class, ['ticket' => $this->foreign])->assertForbidden();
        $this->member->revokePermissionTo('Update ticket');
        $component->call('perform')->assertForbidden();
        Livewire::test(Attachments::class, ['ticket' => $this->local])
            ->assertDontSeeHtml('wire:submit.prevent="perform"');
        $this->get($url)->assertOk();
        $this->local->project->users()->detach($this->member);
        $this->get($url)->assertForbidden();
        auth()->logout();
        $this->get($url)->assertRedirect();
    }

    public function test_legacy_rich_text_is_sanitized_and_foreign_project_data_is_not_rendered(): void
    {
        $this->local->updateQuietly(['content' => '<p><strong>Ticket formatting</strong><img src="missing" onerror="console.log(1)"></p>']);
        $this->local->comments()->createQuietly(['user_id' => $this->owner->id, 'content' => '<p><em>Comment formatting</em><a href="javascript:void(0)">Link</a></p>']);
        $this->foreign->comments()->createQuietly(['user_id' => $this->owner->id, 'content' => 'Confidential comment']);
        $this->actingAs($this->member);

        Livewire::test(ViewTicket::class, ['record' => $this->local->id])
            ->assertSeeHtml('<strong>Ticket formatting</strong>')->assertSeeHtml('<em>Comment formatting</em>')
            ->assertDontSeeHtml('onerror="console.log(1)"')->assertDontSeeHtml('href="javascript:void(0)"');
        $this->get(route('filament.admin.resources.tickets.share', $this->foreign->code))->assertForbidden();
        Livewire::test(LatestComments::class)->assertSee($this->local->name)->assertDontSee($this->foreign->name);
        $this->get(route('road-map.data', $this->foreign->project))->assertForbidden();
    }

    public function test_road_map_does_not_open_an_epic_from_another_project(): void
    {
        $epic = $this->foreign->project->epics()->create(['name' => 'Hidden epic', 'starts_at' => today(), 'ends_at' => today()->addDay()]);
        $this->actingAs($this->member);
        Livewire::test(EpicForm::class, ['project' => $this->foreign->project, 'epic' => $epic])->assertForbidden();
        $this->local->project->users()->updateExistingPivot($this->member, ['role' => 'administrator']);
        Livewire::test(RoadMap::class)->call('updateEpic', $epic->id)->assertStatus(404);
        Livewire::test(EpicForm::class, ['project' => $this->local->project])->fillForm([
            'name' => 'Local epic', 'starts_at' => today()->toDateString(), 'ends_at' => today()->addDay()->toDateString(),
        ])->call('submit')->assertHasNoErrors();
        $this->assertDatabaseHas('epics', ['project_id' => $this->local->project_id, 'name' => 'Local epic']);
    }

    public function test_timesheet_routes_and_standalone_status_pages_exclude_foreign_project_records(): void
    {
        $privateStatus = TicketStatus::createQuietly(['name' => 'Private workflow', 'project_id' => $this->foreign->project_id]);
        $hour = $this->foreign->hours()->create(['user_id' => $this->member->id, 'value' => 1.5]);
        $this->member->givePermissionTo(['List ticket statuses', 'View ticket status']);
        $this->actingAs($this->member);

        $this->get(route('filament.admin.resources.ticket-statuses.view', $privateStatus))->assertNotFound();
        $this->get(route('filament.admin.resources.timesheets.edit', $hour))->assertNotFound();
        $this->member->revokePermissionTo('List timesheet data');
        $this->get(route('filament.admin.resources.timesheets.index'))->assertForbidden();
    }

    private function ticket(string $prefix, User $owner): Ticket
    {
        $project = Project::create(['name' => "$prefix project", 'ticket_prefix' => $prefix,
            'owner_id' => $owner->id, 'status_id' => ProjectStatus::firstOrCreate(['name' => 'Open'])->id]);

        return $project->tickets()->createQuietly(['name' => "$prefix ticket", 'content' => '<p>Details</p>',
            'owner_id' => $owner->id, 'status_id' => TicketStatus::first()->id, 'type_id' => 1, 'priority_id' => 1,
            'code' => "$prefix-1", 'order' => 1]);
    }
}
