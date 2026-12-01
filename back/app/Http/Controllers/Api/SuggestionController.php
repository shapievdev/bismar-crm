<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Suggestions\ReviewSuggestion;
use App\Actions\Suggestions\SubmitSuggestion;
use App\Enums\Permission;
use App\Enums\SuggestionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Suggestions\ReviewSuggestionRequest;
use App\Http\Requests\Suggestions\StoreSuggestionRequest;
use App\Http\Resources\Suggestions\SuggestionResource;
use App\Models\EmployeeSuggestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class SuggestionController extends Controller
{
    public function summary(Request $request): array
    {
        return ['data' => [
            'unread_replies' => EmployeeSuggestion::where('author_id', $request->user()->id)->whereColumn('last_reply_id', '>', 'author_read_reply_id')->count(),
            'new_suggestions' => $request->user()->can(Permission::ReviewSuggestions->value) ? EmployeeSuggestion::where('status', SuggestionStatus::New)->count() : null,
        ]];
    }

    public function index(Request $request): mixed
    {
        return $this->list($request, false);
    }

    public function inbox(Request $request): mixed
    {
        abort_unless($request->user()->can(Permission::ReviewSuggestions->value), 403);

        return $this->list($request, true);
    }

    private function list(Request $request, bool $inbox): mixed
    {
        $input = $request->validate(['status' => ['nullable', Rule::enum(SuggestionStatus::class)],
            'search' => ['nullable', 'string', 'max:200'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = EmployeeSuggestion::query()->with('author')->withCount('attachments', 'replies')
            ->when(! $inbox, fn ($q) => $q->where('author_id', $request->user()->id))
            ->when($input['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($input['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->matching($search)
                ->orWhereHas('author', fn ($q) => $q->matching($search))));

        return SuggestionResource::collection($query->latest('id')->paginate(20));
    }

    public function store(StoreSuggestionRequest $request, SubmitSuggestion $submit): mixed
    {
        $row = $submit->handle($request->user(), $request->validated('body'), $request->validated('client_token'), $request->file('attachments', []));

        return SuggestionResource::make($row->load('author', 'attachments', 'replies.author'))->response()->setStatusCode(201);
    }

    public function show(Request $request, EmployeeSuggestion $suggestion): SuggestionResource
    {
        Gate::authorize('view', $suggestion);
        $suggestion->load('author', 'attachments', 'replies.author');
        if ($request->user()->id === $suggestion->author_id) {
            $suggestion->update(['author_read_at' => now(), 'author_read_reply_id' => $suggestion->replies->max('id') ?? 0]);
        }

        return SuggestionResource::make($suggestion);
    }

    public function review(ReviewSuggestionRequest $request, EmployeeSuggestion $suggestion, ReviewSuggestion $review): SuggestionResource
    {
        $row = $review->handle($suggestion, $request->user(), SuggestionStatus::from($request->validated('status')), $request->validated('reply'), $request->validated('client_token'));

        return SuggestionResource::make($row->load('author', 'attachments', 'replies.author'));
    }
}
