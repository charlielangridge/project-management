<?php

namespace Tests\Feature;

use App\Filament\Pages\Kanban;
use App\Filament\Pages\Scrum;
use App\Livewire\RoadMap\IssueForm;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Database\Seeders\TicketPrioritySeeder;
use Database\Seeders\TicketTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BoardTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;
    private Project $project;
    private TicketStatus $todo;
    private TicketStatus $doing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([TicketTypeSeeder::class, TicketPrioritySeeder::class]);
        $this->editor = User::factory()->createQuietly();
        foreach (['View project', 'View ticket', 'Update ticket', 'Create ticket'] as $name) {
            $this->editor->givePermissionTo(Permission::findOrCreate($name));
        }
        $this->actingAs($this->editor);
        $this->project = $this->project('LOCAL', $this->editor);
        $this->todo = TicketStatus::createQuietly(['name' => 'Todo', 'order' => 1, 'is_default' => true]);
        $this->doing = TicketStatus::createQuietly(['name' => 'In progress', 'order' => 2]);
    }

    public function test_kanban_persists_column_and_position_on_a_fresh_load(): void
    {
        $moving = $this->ticket($this->project, $this->todo, 'Order signs', 11);
        $remaining = $this->ticket($this->project, $this->todo, 'Book loading bay', 30);
        $last = $this->ticket($this->project, $this->doing, 'Confirm move date', 8);
        $first = $this->ticket($this->project, $this->doing, 'Notify the team', 2);

        Livewire::test(Kanban::class, ['project' => $this->project])
            ->assertSeeInOrder([$first->name, $last->name])
            ->call('recordUpdated', $moving->id, 1, $this->doing->id)
            ->assertSeeInOrder([$first->name, $moving->name, $last->name]);

        $this->assertSame(0, $remaining->fresh()->order);
        $this->assertSame($this->doing->id, $moving->fresh()->status_id);
        $this->assertSame(1, $moving->fresh()->order);

        Livewire::test(Kanban::class, ['project' => $this->project])
            ->assertSeeInOrder([$first->name, $moving->name, $last->name])
            ->call('recordUpdated', $last->id, 0, $this->doing->id)
            ->assertSeeInOrder([$last->name, $first->name, $moving->name]);

        Livewire::test(Kanban::class, ['project' => $this->project])
            ->assertSeeInOrder([$last->name, $first->name, $moving->name]);
    }

    public function test_board_cannot_read_or_move_tickets_between_projects(): void
    {
        $other = $this->project('OTHER', User::factory()->createQuietly());
        $outside = $this->ticket($other, $this->todo, 'Other project ticket', 7);
        $inside = $this->ticket($this->project, $this->todo, 'Local project ticket', 3);
        $foreignStatus = TicketStatus::createQuietly(['name' => 'Other workflow', 'project_id' => $other->id]);

        $this->get(route('filament.admin.pages.kanban.{project}', $other))->assertForbidden();
        $this->get(route('filament.admin.pages.scrum.{project}', $other))->assertForbidden();

        Livewire::test(Kanban::class, ['project' => $this->project])
            ->assertSee($inside->name)
            ->assertDontSee($outside->name)
            ->call('recordUpdated', $outside->id, 0, $this->doing->id)
            ->assertStatus(404);
        Livewire::test(Kanban::class, ['project' => $this->project])
            ->call('recordUpdated', $inside->id, 0, $foreignStatus->id)
            ->assertStatus(404);
        Livewire::test(IssueForm::class, ['project' => $other])->assertForbidden();

        $this->assertSame($this->todo->id, $inside->fresh()->status_id);
        $this->assertSame(7, $outside->fresh()->order);
    }

    public function test_board_rechecks_membership_and_disables_sorting_for_filtered_and_read_only_views(): void
    {
        $ticket = $this->ticket($this->project, $this->todo, 'Book a van', 4);
        $member = $this->project('MEMBER', User::factory()->createQuietly());
        $member->users()->attach($this->editor, ['role' => config('system.projects.affectations.roles.can_manage')]);
        $openBoard = Livewire::test(Kanban::class, ['project' => $member]);
        $member->users()->detach($this->editor);
        $openBoard->call('filter')->assertForbidden();

        Livewire::test(Kanban::class, ['project' => $this->project])
            ->set('includeNotAffectedTickets', true)
            ->assertDontSeeHtml('wire:sort="recordUpdated"')
            ->call('recordUpdated', $ticket->id, 0, $this->doing->id)
            ->assertForbidden();

        $this->editor->revokePermissionTo('Update ticket');
        Livewire::test(Kanban::class, ['project' => $this->project])
            ->assertSee($ticket->name)
            ->assertDontSeeHtml('wire:sort="recordUpdated"')
            ->call('recordUpdated', $ticket->id, 0, $this->doing->id)
            ->assertForbidden();
        $this->assertSame($this->todo->id, $ticket->fresh()->status_id);
    }

    public function test_scrum_moves_only_tickets_from_the_active_sprint(): void
    {
        $this->project->update(['type' => 'scrum']);
        $sprint = $this->project->sprints()->create([
            'name' => 'Sprint one', 'starts_at' => today(), 'started_at' => today(), 'ends_at' => today()->addWeek(),
        ]);
        $active = $this->ticket($this->project, $this->todo, 'Run active workshop', 3);
        $active->updateQuietly(['sprint_id' => $sprint->id]);
        $backlog = $this->ticket($this->project, $this->todo, 'Plan backlog workshop', 7);

        Livewire::test(Scrum::class, ['project' => $this->project])
            ->assertSee($active->name)
            ->assertDontSee($backlog->name)
            ->call('recordUpdated', $backlog->id, 0, $this->doing->id)
            ->assertStatus(404);
        Livewire::test(Scrum::class, ['project' => $this->project])
            ->call('recordUpdated', $active->id, 0, $this->doing->id)
            ->assertOk();

        $this->assertSame($this->doing->id, $active->fresh()->status_id);
        $this->assertSame(7, $backlog->fresh()->order);
    }

    public function test_board_issue_form_saves_to_its_project_and_checks_status_options(): void
    {
        $this->project->update(['type' => 'scrum']);
        $other = $this->project('OTHER', $this->editor);
        $foreignStatus = TicketStatus::createQuietly(['name' => 'Other workflow', 'project_id' => $other->id]);

        Livewire::test(IssueForm::class, ['project' => $this->project])
            ->set('data.project_id', $other->id)
            ->set('data.name', 'Review checklist')
            ->set('data.content', '<p>Check the runbook</p>')
            ->set('data.status_id', $foreignStatus->id)
            ->call('submit')->assertHasErrors(['data.project_id', 'data.status_id'])
            ->set('data.project_id', $this->project->id)
            ->set('data.status_id', $this->todo->id)
            ->call('submit')->assertHasNoErrors();

        $this->assertDatabaseHas('tickets', [
            'name' => 'Review checklist', 'project_id' => $this->project->id, 'status_id' => $this->todo->id,
        ]);
    }

    private function project(string $prefix, User $owner): Project
    {
        return Project::create([
            'name' => "$prefix board", 'ticket_prefix' => $prefix, 'owner_id' => $owner->id,
            'status_id' => ProjectStatus::firstOrCreate(['name' => 'Open'])->id,
        ]);
    }

    private function ticket(Project $project, TicketStatus $status, string $name, int $order): Ticket
    {
        return $project->tickets()->createQuietly([
            'name' => $name, 'content' => $name, 'code' => "$project->ticket_prefix-$order",
            'owner_id' => $project->owner_id, 'status_id' => $status->id, 'order' => $order,
            'type_id' => 1, 'priority_id' => 2,
        ]);
    }
}
