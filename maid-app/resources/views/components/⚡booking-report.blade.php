<?php

use App\Models\Booking;
use App\Models\Report;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    /** Booking statuses in which a report can be filed. */
    public const REPORTABLE_STATUSES = ['accepted', 'in_progress', 'payment_pending', 'completed'];

    #[Locked]
    public int $bookingId;

    public bool $showForm = false;

    public string $reason = '';

    public string $description = '';

    /** Uploaded evidence photos (Livewire keeps them in a temp folder until submit). */
    public array $photos = [];

    public function mount(int $bookingId): void
    {
        $this->bookingId = $bookingId;

        abort_unless($this->booking->involves(Auth::user()), 403);
    }

    #[Computed]
    public function booking(): Booking
    {
        return Booking::with('maid')->findOrFail($this->bookingId);
    }

    #[Computed]
    public function myReports()
    {
        return $this->booking
            ->reports()
            ->where('reporter_id', Auth::id())
            ->with('photos')
            ->latest()
            ->get();
    }

    #[Computed]
    public function canReport(): bool
    {
        return $this->booking->maid_id !== null
            && in_array($this->booking->status, self::REPORTABLE_STATUSES, true)
            && ! $this->myReports->contains('status', 'open');
    }

    public function toggleForm(): void
    {
        $this->showForm = ! $this->showForm;
        $this->resetValidation();
    }

    public function submit(): void
    {
        abort_unless($this->booking->involves(Auth::user()), 403);

        if (! $this->canReport) {
            $this->addError('reason', __('You cannot file a report on this booking right now.'));

            return;
        }

        $validated = $this->validate([
            'reason' => ['required', Rule::in(array_keys(Report::REASONS))],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'photos' => ['array', 'max:4'],
            'photos.*' => ['image', 'max:5120'],
        ], [
            'photos.max' => __('You can attach up to 4 photos.'),
            'photos.*.image' => __('Evidence must be an image file.'),
            'photos.*.max' => __('Each photo must be 5 MB or smaller.'),
        ]);

        DB::transaction(function () use ($validated): void {
            $report = $this->booking->reports()->create([
                'reporter_id' => Auth::id(),
                'reason' => $validated['reason'],
                'description' => $validated['description'],
                'status' => 'open',
            ]);

            foreach ($this->photos as $photo) {
                $path = $photo->store("reports/{$report->id}", config('filesystems.report_photos_disk'));

                $report->photos()->create([
                    'booking_id' => $this->booking->id,
                    'uploaded_by' => Auth::id(),
                    'photo_url' => $path,
                    'stage' => 'report',
                    'uploaded_at' => now(),
                ]);
            }
        });

        $this->reset('reason', 'description', 'photos', 'showForm');
        unset($this->myReports, $this->canReport);

        Flux::toast(variant: 'success', text: __('Report submitted. An admin will review it.'));
    }
}; ?>

<div class="flex flex-col gap-2">
    @foreach ($this->myReports as $report)
        <div class="rounded-md border p-3 text-xs {{ $report->status === 'open' ? 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200' : 'border-zinc-200 bg-zinc-50 text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-200' }}" wire:key="my-report-{{ $report->id }}">
            <div class="flex items-center justify-between gap-2">
                <strong>{{ __('Your report:') }} {{ $report->reasonLabel() }}</strong>
                <flux:badge size="sm" color="{{ match ($report->status) { 'open' => 'amber', 'resolved' => 'green', default => 'zinc' } }}">
                    {{ $report->status === 'open' ? __('Under Review') : ucfirst($report->status) }}
                </flux:badge>
            </div>
            <div class="mt-1 whitespace-pre-line">{{ $report->description }}</div>
            @if ($report->photos->isNotEmpty())
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($report->photos as $photo)
                        <a href="{{ $photo->url() }}" target="_blank" rel="noopener noreferrer">
                            <img src="{{ $photo->url() }}" alt="{{ __('Evidence photo') }}" class="h-14 w-14 rounded object-cover">
                        </a>
                    @endforeach
                </div>
            @endif
            @if ($report->status !== 'open')
                <div class="mt-2 border-t border-zinc-200 pt-2 dark:border-zinc-700">
                    <strong>{{ __('Admin decision:') }}</strong> {{ \App\Models\Report::OUTCOMES[$report->outcome] ?? '-' }}
                    @if ($report->admin_notes)
                        <div class="mt-1 whitespace-pre-line">{{ $report->admin_notes }}</div>
                    @endif
                </div>
            @endif
        </div>
    @endforeach

    @if ($this->canReport)
        @if (! $showForm)
            <div class="flex justify-end">
                <flux:button size="xs" variant="ghost" icon="flag" wire:click="toggleForm">{{ __('Report a Problem') }}</flux:button>
            </div>
        @else
            <form wire:submit="submit" class="flex flex-col gap-3 rounded-md border border-red-200 bg-red-50/50 p-3 dark:border-red-900 dark:bg-red-950/20">
                <flux:heading size="sm">{{ __('Report a Problem') }}</flux:heading>
                <flux:text class="text-xs">{{ __('Describe what went wrong and attach photo evidence if you have any. An admin will review both sides and decide.') }}</flux:text>

                <flux:select wire:model="reason" :label="__('Reason')" size="sm">
                    <flux:select.option value="">{{ __('Select a reason...') }}</flux:select.option>
                    @foreach (\App\Models\Report::REASONS as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:textarea wire:model="description" :label="__('What happened?')" rows="3" />

                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium">{{ __('Photo evidence (optional, up to 4)') }}</label>
                    <input type="file" wire:model="photos" multiple accept="image/*" class="text-xs">
                    <div wire:loading wire:target="photos" class="text-xs text-zinc-500">{{ __('Uploading...') }}</div>
                    <flux:error name="photos" />
                    @error('photos.*')
                        <flux:text class="text-xs text-red-500">{{ $message }}</flux:text>
                    @enderror
                </div>

                <div class="flex justify-end gap-2">
                    <flux:button size="sm" variant="ghost" wire:click="toggleForm">{{ __('Cancel') }}</flux:button>
                    <flux:button size="sm" type="submit" variant="danger" wire:loading.attr="disabled" wire:target="photos,submit">{{ __('Submit Report') }}</flux:button>
                </div>
            </form>
        @endif
    @endif
</div>
