<?php

use App\Models\Booking;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public int $bookingId;

    public bool $open = false;

    public string $body = '';

    public function mount(int $bookingId): void
    {
        $this->bookingId = $bookingId;

        abort_unless($this->booking->involves(Auth::user()), 403);
    }

    #[Computed]
    public function booking(): Booking
    {
        return Booking::with(['maid'])->findOrFail($this->bookingId);
    }

    /**
     * Only show messages between the customer and the currently assigned maid,
     * so a reopened offer does not leak an earlier maid's conversation.
     */
    #[Computed]
    public function messages()
    {
        $participantIds = array_filter([
            $this->booking->customer_id,
            $this->booking->maid?->user_id,
        ]);

        return $this->booking
            ->messages()
            ->whereIn('sender_id', $participantIds)
            ->with('sender')
            ->latest() // newest message on top
            ->get();
    }

    #[Computed]
    public function canSend(): bool
    {
        return $this->booking->maid_id !== null
            && ! in_array($this->booking->status, ['completed', 'cancelled'], true)
            && $this->booking->involves(Auth::user());
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function send(): void
    {
        abort_unless($this->canSend, 403);

        $validated = $this->validate([
            'body' => ['required', 'string', 'max:1000'],
        ], [], ['body' => 'message']);

        $this->booking->messages()->create([
            'sender_id' => Auth::id(),
            'body' => trim($validated['body']),
        ]);

        $this->reset('body');
        unset($this->messages);
    }
}; ?>

<div class="flex flex-col gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700" @if ($open) wire:poll.5s @endif>
    <button type="button" wire:click="toggle" class="flex items-center justify-between text-start text-xs font-medium text-zinc-700 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white">
        <span>💬 {{ __('Chat') }} ({{ $this->messages->count() }})</span>
        <span>{{ $open ? __('Hide') : __('Show') }}</span>
    </button>

    @if ($open)
        @if ($this->canSend)
            <form wire:submit="send" class="flex items-start gap-2">
                <div class="flex-1">
                    <flux:input wire:model="body" size="sm" placeholder="{{ __('Type a message...') }}" maxlength="1000" />
                    <flux:error name="body" />
                </div>
                <flux:button type="submit" size="sm" variant="primary">{{ __('Send') }}</flux:button>
            </form>
        @else
            <flux:text class="text-xs text-zinc-500">{{ __('Chat is closed for this booking.') }}</flux:text>
        @endif

        <div class="flex max-h-64 flex-col gap-2 overflow-y-auto rounded-md bg-zinc-50 p-3 dark:bg-zinc-800/60">
            @forelse ($this->messages as $message)
                @php $mine = $message->sender_id === auth()->id(); @endphp
                <div @class(['flex flex-col max-w-[80%]', 'self-end items-end' => $mine, 'self-start items-start' => ! $mine]) wire:key="msg-{{ $message->id }}">
                    <div @class([
                        'rounded-lg px-3 py-1.5 text-xs whitespace-pre-line break-words',
                        'bg-emerald-600 text-white' => $mine,
                        'bg-white text-zinc-800 border border-zinc-200 dark:bg-zinc-900 dark:text-zinc-100 dark:border-zinc-700' => ! $mine,
                    ])>{{ $message->body }}</div>
                    <span class="mt-0.5 text-[10px] text-zinc-500">
                        {{ $mine ? __('You') : ($message->sender->full_name ?? $message->sender->name) }} · {{ $message->created_at->format('M d, h:i A') }}
                    </span>
                </div>
            @empty
                <flux:text class="text-xs text-zinc-500">{{ __('No messages yet. Ask about room sizes, supplies, or anything else about the job.') }}</flux:text>
            @endforelse
        </div>
    @endif
</div>
