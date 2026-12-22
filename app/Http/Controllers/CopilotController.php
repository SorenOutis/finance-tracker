<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Services\Ai\FinancialCopilotService;
use App\Services\Finance\FinancialSnapshotService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CopilotController extends Controller
{
    public function __construct(
        private readonly FinancialCopilotService $copilot,
        private readonly FinancialSnapshotService $snapshots,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $conversations = AiConversation::where('user_id', $user->id)
            ->with(['messages' => fn ($query) => $query->latest('id')->limit(1)])
            ->orderByDesc('updated_at')
            ->limit(30)
            ->get()
            ->map(fn (AiConversation $conversation) => [
                'id' => $conversation->id,
                'title' => $conversation->title ?: 'New conversation',
                'updated_at' => $conversation->updated_at?->toISOString(),
                'preview' => $conversation->messages->first()?->content,
            ]);

        $active = null;
        if ($request->filled('conversation')) {
            $conversation = AiConversation::where('user_id', $user->id)
                ->where('id', (int) $request->query('conversation'))
                ->first();
            if ($conversation) {
                $active = [
                    'id' => $conversation->id,
                    'title' => $conversation->title,
                    'messages' => $conversation->messages()->get()->map(fn ($message) => [
                        'id' => $message->id,
                        'role' => $message->role,
                        'content' => $message->content,
                        'metadata' => $message->metadata,
                        'created_at' => $message->created_at?->toISOString(),
                    ])->all(),
                ];
            }
        }

        $snapshot = $this->snapshots->build($user, Carbon::now());

        return Inertia::render('Copilot', [
            'conversations' => $conversations,
            'activeConversation' => $active,
            'suggestedQuestions' => $this->copilot->suggestedQuestions(),
            'aiEnabled' => $this->copilot->isAiConfigured(),
            'overview' => [
                'balance' => $snapshot['balance']['total'],
                'month_net' => $snapshot['month']['net'],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'conversation_id' => ['nullable', 'integer'],
        ]);

        $conversation = null;
        if (! empty($validated['conversation_id'])) {
            $conversation = AiConversation::where('user_id', $user->id)
                ->where('id', $validated['conversation_id'])
                ->firstOrFail();
        }

        $result = $this->copilot->ask($user, $validated['message'], $conversation);

        return redirect()->route('copilot', ['conversation' => $result['conversation']->id]);
    }

    public function destroy(Request $request, AiConversation $conversation)
    {
        if ($conversation->user_id !== $request->user()->id) {
            abort(403);
        }

        $conversation->delete();

        return redirect()->route('copilot');
    }
}
