<?php

use App\Models\Booking;
use App\Models\MaidProfile;
use App\Models\Report;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Admin Dashboard')] class extends Component {
    public string $tab = 'reports';

    public string $reportFilter = 'open';

    public string $userSearch = '';

    public string $userRole = '';

    public string $bookingStatus = '';

    public ?int $selectedUserId = null;

    /** @var array<int, string> */
    public array $outcomes = [];

    /** @var array<int, string> */
    public array $adminNotes = [];

    /** @var array<int, bool> */
    public array $revokeMaid = [];

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['reports', 'maids', 'users', 'bookings'], true)) {
            $this->tab = $tab;
            $this->selectedUserId = null;
        }
    }

    #[Computed]
    public function stats(): array
    {
        return [
            'customers' => User::where('role', 'customer')->count(),
            'maids' => User::where('role', 'maid')->count(),
            'pendingVerifications' => MaidProfile::where('is_verified', false)->where('background_check_status', '!=', 'rejected')->count(),
            'bookings' => Booking::count(),
            'openReports' => Report::where('status', 'open')->count(),
        ];
    }

    #[Computed]
    public function reports()
    {
        return Report::query()
            ->when($this->reportFilter === 'open', fn ($q) => $q->where('status', 'open'))
            ->when($this->reportFilter === 'closed', fn ($q) => $q->where('status', '!=', 'open'))
            ->with([
                'reporter',
                'resolver',
                'photos',
                'booking.customer',
                'booking.maid.user',
                'booking.services',
                'booking.tasks',
                'booking.messages.sender',
            ])
            ->latest()
            ->get();
    }

    #[Computed]
    public function maids()
    {
        return MaidProfile::query()
            ->with('user')
            ->withCount([
                'bookings as completed_jobs_count' => fn ($q) => $q->where('status', 'completed'),
            ])
            ->orderBy('is_verified')
            ->latest()
            ->get();
    }

    #[Computed]
    public function users()
    {
        return User::query()
            ->when($this->userRole !== '', fn ($q) => $q->where('role', $this->userRole))
            ->when(trim($this->userSearch) !== '', function ($q): void {
                $term = '%'.trim($this->userSearch).'%';
                $q->where(fn ($q) => $q->where('name', 'like', $term)
                    ->orWhere('full_name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            })
            ->with(['maidProfile' => fn ($q) => $q->withCount('bookings')])
            ->withCount(['bookings', 'reports'])
            ->latest()
            ->get();
    }

    #[Computed]
    public function selectedUser(): ?User
    {
        if ($this->selectedUserId === null) {
            return null;
        }

        return User::with(['maidProfile', 'reports.booking'])->find($this->selectedUserId);
    }

    #[Computed]
    public function selectedUserBookings()
    {
        $user = $this->selectedUser;

        if (! $user) {
            return collect();
        }

        $query = $user->role === 'maid'
            ? Booking::where('maid_id', $user->maidProfile?->id ?? 0)
            : Booking::where('customer_id', $user->id);

        return $query->with(['services', 'service', 'customer', 'maid.user', 'payment', 'review'])->latest()->get();
    }

    #[Computed]
    public function bookings()
    {
        return Booking::query()
            ->when($this->bookingStatus !== '', fn ($q) => $q->where('status', $this->bookingStatus))
            ->with(['customer', 'maid.user', 'services', 'service', 'payment', 'review'])
            ->withCount(['reports'])
            ->latest()
            ->get();
    }

    public function viewUser(int $userId): void
    {
        $this->selectedUserId = $userId;
        $this->tab = 'users';
        unset($this->selectedUser, $this->selectedUserBookings);
    }

    public function closeUser(): void
    {
        $this->selectedUserId = null;
    }

    public function verifyMaid(int $profileId): void
    {
        MaidProfile::findOrFail($profileId)->update([
            'is_verified' => true,
            'background_check_status' => 'approved',
        ]);

        unset($this->maids, $this->stats);
        Flux::toast(variant: 'success', text: __('Maid verified.'));
    }

    public function rejectMaid(int $profileId): void
    {
        MaidProfile::findOrFail($profileId)->update([
            'is_verified' => false,
            'background_check_status' => 'rejected',
        ]);

        unset($this->maids, $this->stats);
        Flux::toast(variant: 'success', text: __('Maid rejected.'));
    }

    public function revokeVerification(int $profileId): void
    {
        MaidProfile::findOrFail($profileId)->update([
            'is_verified' => false,
            'background_check_status' => 'pending',
        ]);

        unset($this->maids, $this->stats);
        Flux::toast(variant: 'success', text: __('Verification revoked.'));
    }

    /**
     * Resolve one report: change the booking if needed, then save the decision.
     */
    public function resolveReport(int $reportId): void
    {
        $this->validate([
            "outcomes.$reportId" => ['required', Rule::in(array_keys(Report::OUTCOMES))],
            "adminNotes.$reportId" => ['required', 'string', 'min:5', 'max:2000'],
        ], [], [
            "outcomes.$reportId" => 'decision',
            "adminNotes.$reportId" => 'notes',
        ]);

        $report = Report::with('booking.maid')->where('status', 'open')->findOrFail($reportId);
        $outcome = $this->outcomes[$reportId];
        $booking = $report->booking;

        DB::transaction(function () use ($report, $outcome, $booking, $reportId): void {
            if ($outcome === 'favour_customer' && $booking->status !== 'completed') {
                $booking->update(['status' => 'cancelled']);
            } elseif ($outcome === 'favour_maid' && in_array($booking->status, ['accepted', 'in_progress'], true)) {
                $booking->update([
                    'status' => 'payment_pending',
                    'completed_at' => $booking->completed_at ?? now(),
                ]);
            }

            if (! empty($this->revokeMaid[$reportId]) && $booking->maid) {
                $booking->maid->update([
                    'is_verified' => false,
                    'background_check_status' => 'pending',
                ]);
            }

            $report->update([
                'status' => $outcome === 'dismissed' ? 'dismissed' : 'resolved',
                'outcome' => $outcome,
                'admin_notes' => trim($this->adminNotes[$reportId]),
                'resolved_by' => Auth::id(),
                'resolved_at' => now(),
            ]);
        });

        unset($this->outcomes[$reportId], $this->adminNotes[$reportId], $this->revokeMaid[$reportId]);
        unset($this->reports, $this->stats, $this->maids);

        Flux::toast(variant: 'success', text: __('Report resolved.'));
    }

    public function statusColor(string $status): string
    {
        return match ($status) {
            'accepted', 'completed' => 'green',
            'counter_offered', 'pending_maid', 'in_progress', 'payment_pending' => 'amber',
            'cancelled' => 'red',
            default => 'zinc',
        };
    }

    public function servicesLabel(Booking $booking): string
    {
        return $booking->services->isNotEmpty()
            ? $booking->services->map(fn ($s) => $s->name.' ×'.$s->pivot->quantity)->implode(', ')
            : (string) $booking->service?->name;
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div class="flex flex-col gap-1">
        <flux:heading size="xl">{{ __('Admin Dashboard') }}</flux:heading>
        <flux:text>{{ __('Monitor users, verify maid profiles, and review bookings and reports.') }}</flux:text>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 md:grid-cols-5">
        @foreach ([
            ['label' => __('Customers'), 'value' => $this->stats['customers']],
            ['label' => __('Maids'), 'value' => $this->stats['maids']],
            ['label' => __('Pending Verifications'), 'value' => $this->stats['pendingVerifications']],
            ['label' => __('Total Bookings'), 'value' => $this->stats['bookings']],
            ['label' => __('Open Reports'), 'value' => $this->stats['openReports']],
        ] as $stat)
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ $stat['label'] }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $stat['value'] }}</flux:heading>
            </div>
        @endforeach
    </div>

    {{-- Tabs --}}
    <div class="flex flex-wrap gap-2 border-b border-zinc-200 pb-2 dark:border-zinc-700">
        @foreach ([
            'reports' => __('Reports & Disputes').($this->stats['openReports'] ? ' ('.$this->stats['openReports'].')' : ''),
            'maids' => __('Maid Verification').($this->stats['pendingVerifications'] ? ' ('.$this->stats['pendingVerifications'].')' : ''),
            'users' => __('Users & History'),
            'bookings' => __('All Bookings'),
        ] as $key => $label)
            <flux:button size="sm" :variant="$tab === $key ? 'primary' : 'ghost'" wire:click="setTab('{{ $key }}')">{{ $label }}</flux:button>
        @endforeach
    </div>

    {{-- Reports --}}
    @if ($tab === 'reports')
        <div class="flex flex-col gap-4">
            <div class="flex items-center gap-2">
                <flux:select wire:model.live="reportFilter" size="sm" class="max-w-48">
                    <flux:select.option value="open">{{ __('Open reports') }}</flux:select.option>
                    <flux:select.option value="closed">{{ __('Resolved / dismissed') }}</flux:select.option>
                    <flux:select.option value="all">{{ __('All reports') }}</flux:select.option>
                </flux:select>
            </div>

            @forelse ($this->reports as $report)
                @php
                    $booking = $report->booking;
                    $reporterIsCustomer = $report->reporter_id === $booking->customer_id;
                    $maidUser = $booking->maid?->user;
                @endphp
                <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" wire:key="admin-report-{{ $report->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <flux:heading size="sm">#{{ $report->id }} · {{ $report->reasonLabel() }}</flux:heading>
                            <flux:text class="text-xs">
                                {{ __('Filed by') }}
                                <button type="button" class="font-medium underline" wire:click="viewUser({{ $report->reporter_id }})">{{ $report->reporter->full_name ?? $report->reporter->name }}</button>
                                ({{ $reporterIsCustomer ? __('customer') : __('maid') }}) · {{ $report->created_at->format('M d, Y h:i A') }}
                            </flux:text>
                        </div>
                        <flux:badge color="{{ match ($report->status) { 'open' => 'amber', 'resolved' => 'green', default => 'zinc' } }}">{{ ucfirst($report->status) }}</flux:badge>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2">
                        <div class="flex flex-col gap-2 rounded-md bg-zinc-50 p-3 text-xs dark:bg-zinc-800/60">
                            <div><strong>{{ __('Booking') }} #{{ $booking->id }}:</strong> {{ $this->servicesLabel($booking) }}</div>
                            <div>
                                <strong>{{ __('Status:') }}</strong>
                                <flux:badge size="sm" color="{{ $this->statusColor($booking->status) }}">{{ str($booking->status)->replace('_', ' ')->title() }}</flux:badge>
                                · {{ number_format((float) $booking->total_price, 2) }}
                            </div>
                            <div>
                                <strong>{{ __('Customer:') }}</strong>
                                <button type="button" class="underline" wire:click="viewUser({{ $booking->customer_id }})">{{ $booking->customer->full_name ?? $booking->customer->name }}</button>
                            </div>
                            <div>
                                <strong>{{ __('Maid:') }}</strong>
                                @if ($maidUser)
                                    <button type="button" class="underline" wire:click="viewUser({{ $maidUser->id }})">{{ $maidUser->full_name ?? $maidUser->name }}</button>
                                    ({{ __('rating') }} {{ number_format((float) $booking->maid->rating, 2) }})
                                @else
                                    -
                                @endif
                            </div>
                            @if ($booking->tasks->isNotEmpty())
                                <div>
                                    <strong>{{ __('Checklist:') }}</strong>
                                    <ul class="mt-1 list-disc ps-5">
                                        @foreach ($booking->tasks as $task)
                                            <li @class(['line-through text-zinc-400' => $task->is_completed])>{{ $task->description }} {{ $task->is_completed ? '✓' : '' }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-col gap-2 rounded-md bg-zinc-50 p-3 text-xs dark:bg-zinc-800/60">
                            <strong>{{ __('Description') }}</strong>
                            <div class="whitespace-pre-line">{{ $report->description }}</div>
                            @if ($report->photos->isNotEmpty())
                                <strong class="mt-1">{{ __('Evidence') }}</strong>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($report->photos as $photo)
                                        <a href="{{ $photo->url() }}" target="_blank" rel="noopener noreferrer">
                                            <img src="{{ $photo->url() }}" alt="{{ __('Evidence photo') }}" class="h-20 w-20 rounded object-cover">
                                        </a>
                                    @endforeach
                                </div>
                            @else
                                <flux:text class="text-xs text-zinc-500">{{ __('No photos attached.') }}</flux:text>
                            @endif
                        </div>
                    </div>

                    <details class="rounded-md border border-zinc-200 p-3 text-xs dark:border-zinc-700">
                        <summary class="cursor-pointer font-medium">{{ __('Chat transcript (:count messages)', ['count' => $booking->messages->count()]) }}</summary>
                        <div class="mt-2 flex max-h-60 flex-col gap-1 overflow-y-auto">
                            @forelse ($booking->messages as $message)
                                <div>
                                    <span class="text-zinc-500">{{ $message->created_at->format('M d, h:i A') }}</span>
                                    <strong>{{ $message->sender->full_name ?? $message->sender->name }}:</strong>
                                    {{ $message->body }}
                                </div>
                            @empty
                                <flux:text class="text-xs text-zinc-500">{{ __('No messages.') }}</flux:text>
                            @endforelse
                        </div>
                    </details>

                    @if ($report->status === 'open')
                        <form wire:submit="resolveReport({{ $report->id }})" class="flex flex-col gap-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                            <div class="grid gap-3 md:grid-cols-2">
                                <div>
                                    <flux:select wire:model="outcomes.{{ $report->id }}" :label="__('Decision')" size="sm">
                                        <flux:select.option value="">{{ __('Choose a decision...') }}</flux:select.option>
                                        @foreach (\App\Models\Report::OUTCOMES as $value => $label)
                                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:error name="outcomes.{{ $report->id }}" />
                                </div>
                                <div>
                                    <flux:textarea wire:model="adminNotes.{{ $report->id }}" :label="__('Notes to both parties')" rows="2" />
                                    <flux:error name="adminNotes.{{ $report->id }}" />
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                @if ($booking->maid)
                                    <flux:checkbox wire:model="revokeMaid.{{ $report->id }}" :label="__('Also revoke this maid\'s verification')" />
                                @else
                                    <span></span>
                                @endif
                                <flux:button type="submit" size="sm" variant="primary">{{ __('Resolve Report') }}</flux:button>
                            </div>
                        </form>
                    @else
                        <div class="border-t border-zinc-200 pt-3 text-xs dark:border-zinc-700">
                            <strong>{{ __('Decision:') }}</strong> {{ \App\Models\Report::OUTCOMES[$report->outcome] ?? '-' }}
                            · {{ __('by') }} {{ $report->resolver?->name ?? '-' }} {{ $report->resolved_at?->format('M d, Y h:i A') }}
                            @if ($report->admin_notes)
                                <div class="mt-1 whitespace-pre-line">{{ $report->admin_notes }}</div>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <flux:text class="text-sm text-zinc-500">{{ __('No reports to show.') }}</flux:text>
            @endforelse
        </div>
    @endif

    {{-- Maid verification --}}
    @if ($tab === 'maids')
        <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <table class="w-full text-start text-sm">
                <thead class="border-b border-zinc-200 text-xs uppercase text-zinc-500 dark:border-zinc-700">
                    <tr>
                        <th class="p-3 text-start">{{ __('Maid') }}</th>
                        <th class="p-3 text-start">{{ __('Contact') }}</th>
                        <th class="p-3 text-start">{{ __('Background') }}</th>
                        <th class="p-3 text-start">{{ __('Rating') }}</th>
                        <th class="p-3 text-start">{{ __('Completed') }}</th>
                        <th class="p-3 text-end">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->maids as $profile)
                        <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800" wire:key="maid-row-{{ $profile->id }}">
                            <td class="p-3">
                                <button type="button" class="font-medium underline" wire:click="viewUser({{ $profile->user_id }})">{{ $profile->user->full_name ?? $profile->user->name }}</button>
                                <div class="text-xs text-zinc-500">{{ __('Joined') }} {{ $profile->user->created_at->format('M d, Y') }}</div>
                            </td>
                            <td class="p-3 text-xs">{{ $profile->user->email }}<br>{{ $profile->user->phone }}</td>
                            <td class="p-3">
                                <flux:badge size="sm" color="{{ $profile->is_verified ? 'green' : ($profile->background_check_status === 'rejected' ? 'red' : 'amber') }}">
                                    {{ $profile->is_verified ? __('Verified') : ucfirst($profile->background_check_status) }}
                                </flux:badge>
                            </td>
                            <td class="p-3">{{ number_format((float) $profile->rating, 2) }}</td>
                            <td class="p-3">{{ $profile->completed_jobs_count }}</td>
                            <td class="p-3 text-end">
                                <div class="flex justify-end gap-1">
                                    @if (! $profile->is_verified)
                                        <flux:button size="xs" variant="primary" wire:click="verifyMaid({{ $profile->id }})">{{ __('Verify') }}</flux:button>
                                        @if ($profile->background_check_status !== 'rejected')
                                            <flux:button size="xs" variant="danger" wire:click="rejectMaid({{ $profile->id }})" wire:confirm="{{ __('Reject this maid?') }}">{{ __('Reject') }}</flux:button>
                                        @endif
                                    @else
                                        <flux:button size="xs" variant="ghost" wire:click="revokeVerification({{ $profile->id }})" wire:confirm="{{ __('Revoke this maid\'s verification?') }}">{{ __('Revoke') }}</flux:button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-4 text-center text-sm text-zinc-500">{{ __('No maids registered yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- Users & history --}}
    @if ($tab === 'users')
        @if ($this->selectedUser)
            @php $u = $this->selectedUser; @endphp
            <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <flux:heading size="lg">{{ $u->full_name ?? $u->name }}</flux:heading>
                        <flux:text class="text-xs">{{ ucfirst($u->role) }} · {{ $u->email }} · {{ $u->phone ?? '-' }} · {{ __('Joined') }} {{ $u->created_at->format('M d, Y') }}</flux:text>
                        @if ($u->maidProfile)
                            <flux:text class="text-xs">
                                {{ $u->maidProfile->is_verified ? __('Verified') : __('Not verified') }} · {{ __('Background:') }} {{ ucfirst($u->maidProfile->background_check_status) }} · {{ __('Rating') }} {{ number_format((float) $u->maidProfile->rating, 2) }}
                            </flux:text>
                        @endif
                    </div>
                    <flux:button size="sm" variant="ghost" wire:click="closeUser">{{ __('← Back to users') }}</flux:button>
                </div>

                <div>
                    <flux:heading size="sm" class="mb-2">{{ __('Booking history (:count)', ['count' => $this->selectedUserBookings->count()]) }}</flux:heading>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="border-b border-zinc-200 text-xs uppercase text-zinc-500 dark:border-zinc-700">
                                <tr>
                                    <th class="p-2 text-start">#</th>
                                    <th class="p-2 text-start">{{ __('Services') }}</th>
                                    <th class="p-2 text-start">{{ $u->role === 'maid' ? __('Customer') : __('Maid') }}</th>
                                    <th class="p-2 text-start">{{ __('Scheduled') }}</th>
                                    <th class="p-2 text-start">{{ __('Price') }}</th>
                                    <th class="p-2 text-start">{{ __('Status') }}</th>
                                    <th class="p-2 text-start">{{ __('Review') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->selectedUserBookings as $b)
                                    <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800" wire:key="hist-{{ $b->id }}">
                                        <td class="p-2">{{ $b->id }}</td>
                                        <td class="p-2 text-xs">{{ $this->servicesLabel($b) }}</td>
                                        <td class="p-2 text-xs">
                                            @if ($u->role === 'maid')
                                                {{ $b->customer->full_name ?? $b->customer->name }}
                                            @else
                                                {{ $b->maid?->user?->full_name ?? $b->maid?->user?->name ?? '-' }}
                                            @endif
                                        </td>
                                        <td class="p-2 text-xs">{{ $b->scheduled_for->format('M d, Y h:i A') }}</td>
                                        <td class="p-2 text-xs">{{ number_format((float) $b->total_price, 2) }}</td>
                                        <td class="p-2"><flux:badge size="sm" color="{{ $this->statusColor($b->status) }}">{{ str($b->status)->replace('_', ' ')->title() }}</flux:badge></td>
                                        <td class="p-2 text-xs text-amber-500">{{ $b->review ? str_repeat('★', $b->review->rating) : '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="p-3 text-center text-xs text-zinc-500">{{ __('No bookings.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    <flux:heading size="sm" class="mb-2">{{ __('Reports filed (:count)', ['count' => $u->reports->count()]) }}</flux:heading>
                    @forelse ($u->reports as $r)
                        <div class="text-xs">#{{ $r->id }} · {{ __('Booking') }} #{{ $r->booking_id }} · {{ $r->reasonLabel() }} · <strong>{{ ucfirst($r->status) }}</strong></div>
                    @empty
                        <flux:text class="text-xs text-zinc-500">{{ __('None.') }}</flux:text>
                    @endforelse
                </div>
            </div>
        @else
            <div class="flex flex-wrap gap-2">
                <flux:input wire:model.live.debounce.300ms="userSearch" size="sm" icon="magnifying-glass" placeholder="{{ __('Search name, email, phone...') }}" class="max-w-xs" />
                <flux:select wire:model.live="userRole" size="sm" class="max-w-40">
                    <flux:select.option value="">{{ __('All roles') }}</flux:select.option>
                    <flux:select.option value="customer">{{ __('Customers') }}</flux:select.option>
                    <flux:select.option value="maid">{{ __('Maids') }}</flux:select.option>
                    <flux:select.option value="admin">{{ __('Admins') }}</flux:select.option>
                </flux:select>
            </div>

            <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                <table class="w-full text-sm">
                    <thead class="border-b border-zinc-200 text-xs uppercase text-zinc-500 dark:border-zinc-700">
                        <tr>
                            <th class="p-3 text-start">{{ __('Name') }}</th>
                            <th class="p-3 text-start">{{ __('Email / Phone') }}</th>
                            <th class="p-3 text-start">{{ __('Role') }}</th>
                            <th class="p-3 text-start">{{ __('Bookings') }}</th>
                            <th class="p-3 text-start">{{ __('Reports') }}</th>
                            <th class="p-3 text-start">{{ __('Joined') }}</th>
                            <th class="p-3 text-end"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->users as $user)
                            <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800" wire:key="user-row-{{ $user->id }}">
                                <td class="p-3 font-medium">{{ $user->full_name ?? $user->name }}</td>
                                <td class="p-3 text-xs">{{ $user->email }}<br>{{ $user->phone }}</td>
                                <td class="p-3"><flux:badge size="sm" color="{{ match ($user->role) { 'admin' => 'purple', 'maid' => 'blue', default => 'zinc' } }}">{{ ucfirst($user->role) }}</flux:badge></td>
                                <td class="p-3">{{ $user->role === 'maid' ? ($user->maidProfile?->bookings_count ?? 0) : $user->bookings_count }}</td>
                                <td class="p-3">{{ $user->reports_count }}</td>
                                <td class="p-3 text-xs">{{ $user->created_at->format('M d, Y') }}</td>
                                <td class="p-3 text-end"><flux:button size="xs" wire:click="viewUser({{ $user->id }})">{{ __('View history') }}</flux:button></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-4 text-center text-sm text-zinc-500">{{ __('No users found.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    {{-- All bookings --}}
    @if ($tab === 'bookings')
        <div class="flex gap-2">
            <flux:select wire:model.live="bookingStatus" size="sm" class="max-w-48">
                <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
                @foreach (['pending', 'counter_offered', 'pending_maid', 'accepted', 'in_progress', 'payment_pending', 'completed', 'cancelled'] as $status)
                    <flux:select.option value="{{ $status }}">{{ str($status)->replace('_', ' ')->title() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <table class="w-full text-sm">
                <thead class="border-b border-zinc-200 text-xs uppercase text-zinc-500 dark:border-zinc-700">
                    <tr>
                        <th class="p-3 text-start">#</th>
                        <th class="p-3 text-start">{{ __('Services') }}</th>
                        <th class="p-3 text-start">{{ __('Customer') }}</th>
                        <th class="p-3 text-start">{{ __('Maid') }}</th>
                        <th class="p-3 text-start">{{ __('Scheduled') }}</th>
                        <th class="p-3 text-start">{{ __('Price') }}</th>
                        <th class="p-3 text-start">{{ __('Status') }}</th>
                        <th class="p-3 text-start">{{ __('Payment') }}</th>
                        <th class="p-3 text-start">{{ __('Review') }}</th>
                        <th class="p-3 text-start">{{ __('Reports') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->bookings as $b)
                        <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800" wire:key="booking-row-{{ $b->id }}">
                            <td class="p-3">{{ $b->id }}</td>
                            <td class="p-3 text-xs">{{ $this->servicesLabel($b) }}</td>
                            <td class="p-3 text-xs"><button type="button" class="underline" wire:click="viewUser({{ $b->customer_id }})">{{ $b->customer->full_name ?? $b->customer->name }}</button></td>
                            <td class="p-3 text-xs">
                                @if ($b->maid?->user)
                                    <button type="button" class="underline" wire:click="viewUser({{ $b->maid->user_id }})">{{ $b->maid->user->full_name ?? $b->maid->user->name }}</button>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="p-3 text-xs">{{ $b->scheduled_for->format('M d, Y h:i A') }}</td>
                            <td class="p-3 text-xs">{{ number_format((float) $b->total_price, 2) }}</td>
                            <td class="p-3"><flux:badge size="sm" color="{{ $this->statusColor($b->status) }}">{{ str($b->status)->replace('_', ' ')->title() }}</flux:badge></td>
                            <td class="p-3 text-xs">{{ $b->payment ? ucfirst($b->payment->payment_method).' · '.ucfirst($b->payment->status) : '-' }}</td>
                            <td class="p-3 text-xs text-amber-500">{{ $b->review ? str_repeat('★', $b->review->rating) : '-' }}</td>
                            <td class="p-3 text-xs">{{ $b->reports_count ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="p-4 text-center text-sm text-zinc-500">{{ __('No bookings found.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
