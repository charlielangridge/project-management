<?php

namespace App\Http\Controllers\RoadMap;

use App\Http\Controllers\Controller;
use App\Models\Epic;
use App\Models\Project;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class DataController extends Controller
{

    /**
     * Get project epics data
     *
     * @param Project $project
     * @return JsonResponse
     */
    public function data(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);
        $epics = $project->epics()->get();
        return response()->json($this->formatResponse($epics, $project));
    }

    /**
     * Format epics to JSON data
     *
     * @param Collection $epics
     * @return Collection
     */
    private function formatResponse(Collection $epics, Project $project): Collection
    {
        $results = collect();
        foreach ($epics->sortBy('id') as $epic) {
            $results->push(collect($this->epicObj($epic)));
            foreach ($epic->tickets()->where('project_id', $project->id)->visibleTo(auth()->user())->get() as $ticket) {
                $results->push(collect($this->ticketObj($epic, $ticket)));
            }
        }
        $tickets = $project->tickets()->visibleTo(auth()->user())->whereNull('epic_id')
            ->orderBy('epic_id')->orderBy('id')->get();
        foreach ($tickets as $ticket) {
            $results->push(collect($this->ticketObj(null, $ticket)));
        }
        return $results;
    }

    /**
     * Format Epic object
     *
     * @param Epic $epic
     * @return array
     */
    private function epicObj(Epic $epic)
    {
        return [
            "pID" => $epic->id,
            "pName" => e($epic->name),
            "pStart" => $epic->starts_at->format('Y-m-d'),
            "pEnd" => $epic->ends_at->format('Y-m-d') . " 23:59:59",
            "pClass" => "g-custom-task",
            "pLink" => "",
            "pMile" => 0,
            "pRes" => "",
            "pComp" => "",
            "pGroup" => 1,
            "pParent" => 0,
            "pOpen" => 1,
            "pDepend" => $epic->parent_id ?? "",
            "pCaption" => "",
            "pNotes" => "",
            "pBarText" => "",
            "meta" => [
                "id" => $epic->id,
                "epic" => true,
                "parent" => null,
                "slug" => null
            ]
        ];
    }

    /**
     * Format Ticket object
     *
     * @param Epic $epic
     * @param Ticket $ticket
     * @return array
     */
    private function ticketObj(Epic|null $epic, Ticket $ticket)
    {
        $pComp = round($ticket->completudePercentage, 0);
        return [
            "pID" => ($epic?->id ?? "N") . $ticket->id,
            "pName" => e($ticket->name),
            "pStart" => "",
            "pEnd" => "",
            "pClass" => "g-custom-task",
            "pLink" => "",
            "pMile" => 0,
            "pRes" => e($ticket->responsible?->name ?? ""),
            "pComp" => min($pComp, 100),
            "pGroup" => 0,
            "pParent" => $epic?->id ?? "",
            "pOpen" => 1,
            "pDepend" => "",
            "pCaption" => "",
            "pNotes" => "",
            "pBarText" => "",
            "meta" => [
                "id" => $ticket->id,
                "epic" => false,
                "parent" => $epic?->id ?? null,
                "slug" => $ticket->code
            ]
        ];
    }

}
