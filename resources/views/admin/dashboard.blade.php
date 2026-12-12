@extends('layouts.app')
@section('title', 'Claims – Apex')

@section('content')
@php
    $tz = config('claim_rates.timezone');
    $months = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
    $badge = [
        'pending' => 'bg-amber-100 text-amber-800 border-amber-300',
        'awaiting' => 'bg-sky-100 text-sky-800 border-sky-300',
        'approved' => 'bg-green-100 text-green-800 border-green-300',
        'rejected' => 'bg-red-100 text-red-800 border-red-300',
    ];
    $left = ['full_name' => 'Full Name', 'designation' => 'Designation', 'department' => 'Department', 'staff_no' => 'Staff No', 'bank_account' => 'Bank & Account No'];
    $right = ['vehicle_reg_no' => 'Vehicle registration no', 'vehicle_type' => 'Type', 'vehicle_model' => 'Vehicle Model', 'vehicle_capacity' => 'Capacity', 'vehicle_ownership' => 'Ownership'];
    // Display-only box (not an input): looks like the staff form's box but cannot be clicked or edited.
    $box = 'min-h-[2rem] border border-slate-400 bg-slate-100 px-2 py-1 text-slate-800';
@endphp

<div x-data="adminReview(@js($payload), '{{ url('/admin/claims') }}')"
     @keydown.escape.window="close()" class="mx-auto max-w-6xl space-y-6">

    @php
        $titles = ['pending' => 'FOR REVIEW', 'awaiting' => 'AWAITING APPROVAL', 'completed' => 'APPROVED CLAIMS', 'rejected' => 'REJECTED'];
    @endphp
    <x-page-title :bold="$titles[$tab]" />

    @if ($tab === 'pending')
        <p class="text-sm text-slate-600">New claims to check. Review each claim, decline lines if needed, then verify or reject it.</p>

    @elseif ($tab === 'awaiting')
            {{-- Signing panel: the Immediate Superior signs here; his signature previews on every ticked claim below.
                 Nothing is saved until Confirm is pressed, and the signature is not kept for later use. --}}
            <div class="rounded-lg border-2 border-[#263c76] bg-white p-4" @sig-change="sigData = $event.detail.data; signErr = ''">
                <div class="grid gap-4 md:grid-cols-[18rem_1fr] md:items-end">
                    <div x-data="signaturePad()">
                        <canvas x-ref="canvas" style="touch-action: none"
                                @pointerdown="start($event)" @pointermove="move($event)" @pointerup="end()" @pointerleave="end()" @pointercancel="end()"
                                class="h-20 w-full cursor-crosshair rounded border border-dashed border-slate-500 bg-white"></canvas>
                        <div class="mt-1 flex items-center justify-between">
                            <span class="text-xs font-bold">Signature of Immediate Superior</span>
                            <button type="button" @click="clear()" class="rounded-full border border-slate-500 px-2.5 py-0.5 text-[11px] font-bold hover:bg-slate-100">Clear</button>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <p x-show="signErr" x-cloak x-text="signErr" class="text-sm font-semibold text-red-700"></p>
                        <div class="flex justify-end">
                            <button type="button" @click="confirmSign()" :disabled="signing || !selected.length || !sigData"
                                    class="inline-flex items-center gap-2 rounded-lg bg-[#263c76] px-6 py-2 text-sm font-bold uppercase tracking-wide text-white hover:bg-[#1e3060] disabled:cursor-not-allowed disabled:opacity-40">
                                <x-heroicon-o-check-circle class="h-5 w-5" /> <span x-text="signing ? 'Saving…' : 'Confirm'">Confirm</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        <p class="text-sm text-slate-600">Claims you have verified. Tick the claims, let the Immediate Superior sign in the box, check the signature on each ticked claim, then press <strong>Confirm</strong>.</p>

    @else
        @if ($tab === 'rejected')
            <p class="text-sm text-slate-600">Claims that were rejected, with the reason given. Pick a month and year to look back.</p>
        @endif
    @endif

    {{-- Toolbar. Approved Claims / Rejected: search, then month, then year (no filters).
         For Review / Awaiting: one search bar with a Filters button inside it; filters start at their default. --}}
    @php
        $periodTab = in_array($tab, ['completed', 'rejected'], true);
        $filterCount = $sort !== 'newest' ? 1 : 0;
        // "Reset" / "Clear search" keep whatever else is set.
        $resetFilters = route('admin.dashboard', array_filter(['tab' => $tab, 'q' => $search !== '' ? $search : null]));
        $clearSearch = route('admin.dashboard', array_filter([
            'tab' => $tab,
            'sort' => (! $periodTab && $sort !== 'newest') ? $sort : null,
            'filtered' => $periodTab ? 1 : null,
            'month' => $periodTab ? $month : null,
            'year' => $periodTab ? $year : null,
        ]));
    @endphp
    <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-wrap items-center gap-3">
        <input type="hidden" name="tab" value="{{ $tab }}">

        @if ($periodTab)
            <input type="hidden" name="filtered" value="1">
            <div class="relative min-w-[14rem] flex-1 md:max-w-sm">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" />
                <input type="search" name="q" value="{{ $search }}" placeholder="Search"
                       class="w-full rounded-lg border-slate-300 pl-10 text-sm" aria-label="Search claims">
            </div>
            <select name="month" onchange="this.form.submit()" aria-label="Month" class="rounded-lg border-slate-300">
                @foreach ($months as $n => $name)
                    <option value="{{ $n }}" @selected($month == $n)>{{ $name }}</option>
                @endforeach
            </select>
            <select name="year" onchange="this.form.submit()" aria-label="Year" class="rounded-lg border-slate-300">
                @foreach ($years as $y)
                    <option value="{{ $y }}" @selected($year == $y)>{{ $y }}</option>
                @endforeach
            </select>

            @if ($search !== '')
                <a href="{{ $clearSearch }}" class="text-sm font-semibold text-slate-500 underline hover:text-slate-800">Clear search</a>
            @endif

            @if ($tab === 'completed')
                <a href="{{ route('admin.claims.export', ['month' => $month, 'year' => $year]) }}"
                   class="ml-auto inline-flex items-center gap-2 rounded-lg bg-green-700 px-4 py-2 text-sm font-bold uppercase tracking-wide text-white hover:bg-green-800"
                   title="Only fully approved claims are included">
                    <x-heroicon-o-arrow-down-tray class="h-5 w-5" /> Export to Excel
                </a>
            @endif
        @else
            {{-- Search bar with the Filters button inside it --}}
            <div class="relative w-full md:max-w-xl" x-data="{ filters: false, applied: '{{ $sort }}', pick: '{{ $sort }}' }" @click.outside="filters = false; pick = applied" @keydown.escape.window="filters = false; pick = applied">
                <input type="hidden" name="sort" :value="applied">
                <div class="flex items-center gap-2 rounded-xl bg-white py-1.5 pl-3 pr-1.5 shadow-sm ring-1 ring-slate-300 focus-within:ring-2 focus-within:ring-[#263c76]">
                    <x-heroicon-o-magnifying-glass class="h-5 w-5 shrink-0 text-slate-400" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Search"
                           class="min-w-0 flex-1 border-0 bg-transparent p-1 text-sm focus:ring-0" aria-label="Search claims">
                    @if ($search !== '')
                        <a href="{{ $clearSearch }}" class="shrink-0 text-xs font-semibold text-slate-500 underline hover:text-slate-800">Clear</a>
                    @endif
                    <button type="button" @click="filters = !filters" :aria-expanded="filters"
                            class="relative inline-flex shrink-0 items-center gap-2 rounded-lg bg-[#263c76] px-4 py-2 text-sm font-bold text-white hover:bg-[#1e3060]">
                        <x-heroicon-o-funnel class="h-4 w-4" /> Filters
                        @if ($filterCount)
                            <span class="absolute -right-1.5 -top-2 flex h-5 min-w-[1.25rem] items-center justify-center rounded-full bg-red-600 px-1 text-[11px] font-bold text-white ring-2 ring-white">{{ $filterCount }}</span>
                        @endif
                    </button>
                </div>

                <div x-show="filters" x-cloak x-transition.opacity
                     class="absolute right-0 z-30 mt-2 w-72 rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-xl">
                    <p class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">Sort by</p>
                    <div class="space-y-1">
                        @foreach ($sorts as $key => $label)
                            <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-slate-100">
                                <input type="radio" value="{{ $key }}" x-model="pick" class="text-[#263c76]">
                                <span>{{ $label }}@if ($key === 'newest') <span class="text-xs text-slate-400">(default)</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3">
                        <a href="{{ $resetFilters }}" class="text-sm font-semibold text-slate-500 underline hover:text-slate-800">Reset to default</a>
                        <button type="button" @click="applied = pick; $nextTick(() => $root.closest('form').requestSubmit())" class="rounded-lg bg-[#263c76] px-4 py-1.5 text-sm font-bold text-white hover:bg-[#1e3060]">Apply</button>
                    </div>
                </div>
            </div>
        @endif
    </form>

    {{-- List: one white card per claim (header card on top). Secondary actions live in the ⋯ menu. --}}
    @php
        $grid = [
            'pending' => 'md:grid-cols-[6rem_7rem_6rem_minmax(0,1fr)_8rem_8rem_10rem]',
            'awaiting' => 'md:grid-cols-[2rem_6rem_7rem_6rem_minmax(0,1fr)_8rem_9rem_8rem_3rem]',
            'completed' => 'md:grid-cols-[6rem_7rem_6rem_minmax(0,1fr)_8rem_8rem_7rem_3rem]',
            'rejected' => 'md:grid-cols-[6rem_7rem_6rem_minmax(0,1fr)_8rem_7rem_minmax(0,1.3fr)_3rem]',
        ][$tab];
        $pill = [
            'pending' => 'bg-amber-200 text-amber-900',
            'awaiting' => 'bg-sky-200 text-sky-900',
            'approved' => 'bg-emerald-200 text-emerald-900',
            'rejected' => 'bg-rose-300 text-rose-900',
        ];
    @endphp

    <div class="space-y-2.5">
        {{-- Column headings (desktop): plain text with a single line underneath --}}
        <div class="hidden gap-3 border-b-2 border-[#263c76] px-4 pb-2 text-xs font-bold uppercase tracking-wide text-[#263c76] md:grid md:items-end {{ $grid }}">
            @if ($tab === 'awaiting')
                <div>
                    <button type="button" role="checkbox" :aria-checked="({{ $claims->count() }} === 0 ? empty : (selected.length > 0 && selected.length === {{ $claims->count() }})) ? 'true' : 'false'" aria-label="Select all" x-data="{ empty: false }"
                            @click="{{ $claims->count() }} === 0 ? empty = !empty : toggleAll(@js($claims->pluck('id')->values()), !(selected.length > 0 && selected.length === {{ $claims->count() }}))"
                            :style="{ backgroundColor: '#ffffff', borderColor: (({{ $claims->count() }} === 0 ? empty : (selected.length > 0 && selected.length === {{ $claims->count() }}))) ? '#263c76' : '#94a3b8', boxShadow: (({{ $claims->count() }} === 0 ? empty : (selected.length > 0 && selected.length === {{ $claims->count() }}))) ? '0 0 0 2px #fff, 0 0 0 4px #2563eb' : 'none' }"
                            style="position:relative;top:1px;width:18px;height:18px;border-width:1.5px;border-style:solid;border-color:#94a3b8;background-color:#fff;border-radius:5px;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;outline:none">
                        <svg x-show="({{ $claims->count() }} === 0 ? empty : (selected.length > 0 && selected.length === {{ $claims->count() }}))" x-cloak viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="#263c76" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.2 3.2L13 4.5"/></svg>
                    </button>
                </div>
            @endif
            <div>Claim No</div>
            <div>Date Submitted</div>
            <div>Staff ID</div>
            <div>Staff Name</div>
            <div>Total Amount</div>
            @if ($tab === 'rejected')
                <div>Rejected On</div>
                <div>Reason</div>
            @else
                <div>Status</div>
            @endif
            @if ($tab === 'awaiting')
                <div>Immediate Superior</div>
            @endif
            @if ($tab === 'completed')
                <div>Signed On</div>
            @endif
            <div></div>
        </div>

        @forelse ($claims as $claim)
            <div class="grid gap-x-3 gap-y-1 rounded-xl bg-white px-4 py-3 text-sm shadow-sm ring-1 ring-slate-200 md:items-center {{ $grid }}">
                @if ($tab === 'awaiting')
                    <div>
                        <button type="button" role="checkbox" :aria-checked="selected.includes({{ $claim->id }}) ? 'true' : 'false'" aria-label="Select claim {{ $claim->claim_number }}" 
                            @click="selected = selected.includes({{ $claim->id }}) ? selected.filter(x => x !== {{ $claim->id }}) : [...selected, {{ $claim->id }}]"
                            :style="{ backgroundColor: '#ffffff', borderColor: (selected.includes({{ $claim->id }})) ? '#263c76' : '#94a3b8', boxShadow: (selected.includes({{ $claim->id }})) ? '0 0 0 2px #fff, 0 0 0 4px #2563eb' : 'none' }"
                            style="width:18px;height:18px;border-width:1.5px;border-style:solid;border-color:#94a3b8;background-color:#fff;border-radius:5px;display:flex;align-items:center;justify-content:center;padding:0;cursor:pointer;outline:none">
                        <svg x-show="selected.includes({{ $claim->id }})" x-cloak viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="#263c76" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.2 3.2L13 4.5"/></svg>
                    </button>
                    </div>
                @endif

                <div class="font-bold text-slate-900">{{ $claim->claim_number }}</div>

                <div class="leading-snug text-slate-700">
                    {{ $claim->submitted_at->timezone($tz)->format('d/m/Y') }}
                </div>

                <div class="truncate font-semibold text-slate-700">{{ $claim->staff_no }}</div>

                <div class="min-w-0 truncate font-semibold text-slate-900">{{ $claim->full_name }}</div>

                <div class="font-semibold text-slate-900">RM <span x-text="fmt(claimTotal({{ $claim->id }}))">{{ number_format($claim->total_amount, 2) }}</span></div>

                @if ($tab === 'rejected')
                    <div class="leading-snug text-slate-700">
                        @if ($claim->reviewed_at)
                            {{ $claim->reviewed_at->timezone($tz)->format('d/m/Y') }}
                        @else <span class="text-slate-300">—</span> @endif
                    </div>
                    <div class="min-w-0 text-sm leading-snug text-slate-700" title="{{ $claim->rejection_reason }}">
                        @if ($claim->rejection_reason)
                            <span class="line-clamp-2">{{ $claim->rejection_reason }}</span>
                        @else <span class="text-slate-400">No reason given</span> @endif
                    </div>
                @else
                    <div>
                        <span class="inline-flex min-w-[7rem] justify-center rounded-full px-3 py-1 text-xs font-bold {{ $pill[$claim->stage] }}">{{ $claim->stage_label }}</span>
                    </div>
                @endif

                @if ($tab === 'awaiting')
                    {{-- Live preview: appears on every ticked claim as soon as the superior has signed --}}
                    <div>
                        <img x-show="selected.includes({{ $claim->id }}) && sigData" x-cloak :src="sigData ? sigData : null" alt="Signature preview" class="h-9 w-auto max-w-[7rem] object-contain">
                        <span x-show="!(selected.includes({{ $claim->id }}) && sigData)" class="text-slate-300">—</span>
                    </div>
                @endif

                @if ($tab === 'completed')
                    <div class="leading-snug text-slate-700">
                        @if ($claim->director_signed_at)
                            {{ $claim->director_signed_at->timezone($tz)->format('d/m/Y') }}
                        @else <span class="text-slate-300">—</span> @endif
                    </div>
                @endif

                <div class="flex items-center justify-end gap-2">
                    @if ($tab === 'pending')
                        <button type="button" @click="open({{ $claim->id }})"
                                class="rounded-lg border border-[#263c76] px-4 py-1.5 text-xs font-bold text-[#263c76] hover:bg-[#263c76] hover:text-white">Review</button>
                    @endif

                    <div class="relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape.window="menu = false">
                        <button type="button" @click="menu = !menu" :aria-expanded="menu" aria-label="More actions for claim {{ $claim->claim_number }}"
                                class="flex h-9 w-9 items-center justify-center rounded-xl border border-slate-300 bg-white text-slate-700 hover:bg-slate-100">
                            <x-heroicon-o-ellipsis-horizontal class="h-5 w-5" />
                        </button>

                        <div x-show="menu" x-cloak x-transition.opacity
                             class="absolute right-0 z-30 mt-1 w-60 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 text-sm shadow-xl">
                            @if ($tab !== 'pending')
                                <button type="button" @click="menu = false; open({{ $claim->id }})" class="flex w-full items-center gap-2 px-4 py-2 text-left hover:bg-slate-100">
                                    <x-heroicon-o-eye class="h-4 w-4 text-slate-500" /> View claim
                                </button>
                            @endif

                            @if ($claim->status !== 'rejected')
                                <a href="{{ route('admin.claims.form', ['ids' => [$claim->id]]) }}" target="_blank" rel="noopener" @click="menu = false"
                                   class="flex items-center gap-2 px-4 py-2 hover:bg-slate-100" title="Claim form on one A4 page">
                                    <x-heroicon-o-printer class="h-4 w-4 text-slate-500" /> Print
                                </a>
                            @endif

                            @if ($tab === 'awaiting')
                                {{-- Fallback when the Immediate Superior is outstation: upload the PDF he signed --}}
                                <form method="POST" action="{{ route('admin.claims.signed-upload', $claim) }}" enctype="multipart/form-data"
                                      onsubmit="return confirm('Upload this signed PDF and mark claim #{{ $claim->claim_number }} as fully approved?')">
                                    @csrf
                                    <label class="flex cursor-pointer items-center gap-2 border-t border-slate-100 px-4 py-2 hover:bg-slate-100">
                                        <x-heroicon-o-arrow-up-tray class="h-4 w-4 text-slate-500" /> Upload signed PDF
                                        <input type="file" name="signed_pdf" accept="application/pdf,.pdf" class="sr-only" onchange="if (this.files.length) this.form.requestSubmit()">
                                    </label>
                                </form>
                            @endif

                            @if ($tab === 'completed' && $claim->signed_form_path)
                                <a href="{{ route('admin.claims.signed-copy', $claim) }}" target="_blank" rel="noopener" @click="menu = false"
                                   class="flex items-center gap-2 border-t border-slate-100 px-4 py-2 hover:bg-slate-100">
                                    <x-heroicon-o-document-check class="h-4 w-4 text-slate-500" /> Signed copy
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-xl bg-white px-4 py-10 text-center text-slate-500 shadow-sm ring-1 ring-slate-200">
                @if ($tab === 'pending') No claims waiting for review.
                @elseif ($tab === 'awaiting') No claims waiting for the Immediate Superior's signature.
                @elseif ($tab === 'rejected') No rejected claims for this period.
                @else No approved claims for this period.
                @endif
                @if ($search !== '') <div class="mt-1 text-xs">Nothing matches "{{ $search }}".</div> @endif
            </div>
        @endforelse
    </div>

    <div class="rounded-lg bg-white px-3 py-2 empty:hidden">{{ $claims->links() }}</div>

    {{-- ============ Review pop-up: same layout as the staff form ============ --}}
    <div x-show="openModal" x-cloak x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4" @click.self="close()">
        <div class="relative flex max-h-[92vh] w-full max-w-7xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl" @click.stop>


            {{-- Header --}}
            <div class="relative flex items-center justify-between border-b bg-white/80 px-6 py-4">
                <div class="flex flex-wrap items-baseline gap-3">
                    <h2 class="text-3xl font-extrabold tracking-tight" x-text="selectedClaim ? 'CLAIM OF ' + selectedClaim.period : 'CLAIM'"></h2>
                    <span class="font-mono text-sm text-slate-500" x-text="selectedClaim ? '#' + selectedClaim.claim_number : ''"></span>
                </div>
                <button type="button" @click="close()" class="rounded-full p-1.5 hover:bg-slate-200" aria-label="Close">
                    <x-heroicon-o-x-mark class="h-6 w-6" />
                </button>
            </div>

            <template x-if="selectedClaim">
                <div class="relative flex-1 space-y-6 overflow-y-auto p-6">

                    {{-- Employee info: display boxes, dash when empty --}}
                    <section class="overflow-hidden rounded-lg border-2 border-slate-800">
<div class="bg-slate-800 px-4 py-2 text-left font-bold text-white">Claimant Details</div>
<div class="p-5">
<div class="grid gap-x-8 gap-y-3 md:grid-cols-2">
                            @foreach ([$left, $right] as $col)
                                <div class="space-y-3">
                                    @foreach ($col as $field => $label)
                                        <div>
                                            <span class="mb-1 block text-xs font-semibold">{{ $label }}</span>
                                            <div class="{{ $box }}" x-text="selectedClaim.{{ $field }} || '—'"></div>
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </div>
</section>

                    <p x-show="isPending()" class="text-sm text-slate-500">Click a line to review it.</p>
                    
                    {{-- Trip details --}}
                    <section class="overflow-hidden rounded-lg border-2 border-slate-800">
<div class="bg-slate-800 px-4 py-2 text-left font-bold text-white">Trip Details</div>
<div class="p-5">
                        <span class="mb-2 block text-xs font-bold">Destination</span>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div><span class="mb-1 block text-xs font-semibold">From</span><div class="{{ $box }}" x-text="selectedClaim.trip_from || '—'"></div></div>
                            <div><span class="mb-1 block text-xs font-semibold">To</span><div class="{{ $box }}" x-text="selectedClaim.trip_to || '—'"></div></div>
                        </div>
                        <div class="mt-3 grid gap-4 md:grid-cols-2">
                            <div><span class="mb-1 block text-xs font-bold">Start Date</span>
                                <div class="{{ $box }}" x-text="selectedClaim.trip_date || '—'"></div></div>
                            <div><span class="mb-1 block text-xs font-bold">End Date</span>
                                <div class="{{ $box }}" x-text="selectedClaim.trip_end_date || '—'"></div></div>
                        </div>
                        <div class="mt-3"><span class="mb-1 block text-xs font-semibold">Job Description &amp; Location</span>
                            <div class="{{ $box }} whitespace-pre-line" x-text="selectedClaim.trip_job || '—'"></div></div>
</div>
                    </section>

                    {{-- Claims table: same 7 columns as the form, fits the pop-up (no sideways scroll) --}}
                    <section class="rounded-lg border-2 border-slate-800">
                        <table class="w-full table-fixed border-collapse text-sm">
                            <colgroup>
                                <col class="w-[22%]"><col class="w-[12%]"><col class="w-[15%]"><col class="w-[16%]"><col class="w-[15%]"><col class="w-[4%]"><col class="w-[16%]">
                            </colgroup>
                            <thead><tr><th colspan="7" class="bg-slate-800 px-4 py-2 text-left text-white">Types of Claims allowed</th></tr></thead>
                            <tbody>
                                @php $travelHeadingDone = false; @endphp
                                @foreach ($rows as $row)
                                    @php $isMileage = $row['layout'] === 'mileage'; $k = $row['key']; @endphp
                                    @if (in_array($k, ['travelling', 'travelling_fuel']) && ! $travelHeadingDone)
                                        @php $travelHeadingDone = true; @endphp
                                        <tr class="border-b border-t border-slate-300 border-t-slate-400">
                                            <td colspan="5" class="px-3 py-2 font-semibold">Travelling</td>
                                            <td class="px-2 py-2 text-right font-semibold">RM</td>
                                            <td class="px-2 py-2"><div class="{{ $box }} text-right font-mono font-semibold" x-text="hasTravelling ? fmt(travellingTotal) : '—'"></div></td>
                                        </tr>
                                    @endif
                                    <tr class="border-b border-slate-300 {{ $row['title'] ? 'border-t border-t-slate-400' : '' }}"
                                        @if (! empty($row['legacy']) || ! empty($row['text'])) x-show="item('{{ $k }}', 'id')" x-cloak @endif
                                        :class="{
                                            'cursor-pointer hover:bg-sky-50': canReview('{{ $k }}') && !isOut('{{ $k }}'),
                                            'cursor-pointer bg-slate-100 text-slate-400': isOut('{{ $k }}') && canReview('{{ $k }}'),
                                            'bg-slate-100 text-slate-400': isOut('{{ $k }}') && !canReview('{{ $k }}'),
                                            'bg-sky-100': activeKey === '{{ $k }}'
                                        }"
                                        @click="toggle('{{ $k }}')">
                                        <td class="px-3 py-2 align-middle">
                                            @if ($row['title']) <span class="block font-semibold">{{ $row['title'] }}</span> @endif
                                            @if ($row['sub']) <span class="block text-xs font-normal text-slate-500">{{ $row['sub'] }}</span> @endif
                                            @if (! empty($row['part']) && empty($row['text'])) <span class="block pl-4 text-slate-700">{{ $row['part'] }}</span> @endif
                                            @if ($isMileage) <span class="block pl-4 text-slate-700">{{ $row['tier'] }}</span> @endif
                                            @if (! empty($row['text']))
                                                <span class="block pl-4 text-slate-700" x-text="noteOf('{{ $k }}') || 'Other'"></span>
                                            @endif
                                        </td>

                                        @if ($isMileage)
                                            <td class="px-2 py-2"><div class="{{ $box }} text-right" :class="isOut('{{ $k }}') && 'line-through'" x-text="qty('{{ $k }}') || '—'"></div></td>
                                            <td class="px-2 py-2 text-slate-600">km</td>
                                            <td class="px-2 py-2">{{ $row['rate_text'] }}</td>
                                            <td class="px-2 py-2 text-slate-600">{{ $row['rule'] }}</td>
                                        @else
                                            <td class="px-2 py-2">
                                                <div class="flex items-center gap-2">
                                                    @if ($row['unit'] === 'RM') <span class="shrink-0 font-semibold text-slate-600">RM</span> @endif
                                                    <div class="{{ $box }} min-w-0 flex-1 text-right" :class="isOut('{{ $k }}') && 'line-through'" x-text="qty('{{ $k }}') || '—'"></div>
                                                </div>
                                            </td>
                                            <td class="px-2 py-2 text-slate-600">{{ $row['unit'] === 'RM' ? '' : $row['unit'] }}</td>
                                            <td class="px-2 py-2">{{ $row['rate_text'] }}</td>
                                            <td class="px-2 py-2 text-slate-600">{{ $row['rule'] }}</td>
                                        @endif

                                        <td class="px-2 py-2 text-right font-semibold">RM</td>
                                        <td class="px-2 py-2"><div class="{{ $box }} text-right font-mono" :class="isOut('{{ $k }}') && 'line-through'" x-text="amt('{{ $k }}')"></div></td>
                                    </tr>
                                    @if (! empty($row['proof']))
                                        {{-- Receipts attached to this line --}}
                                        <tr x-show="item('{{ $k }}', 'id') && (filesOf('{{ $k }}').length || breakdownOf('{{ $k }}') || selectedClaim.per_line)" x-cloak class="border-b border-slate-200 bg-slate-50">
                                            <td colspan="7" class="px-3 py-2">
                                                <div class="flex flex-wrap items-center gap-2 pl-4">
                                                    <span class="inline-flex items-center gap-1 text-[11px] font-bold uppercase tracking-wide text-slate-500"><x-heroicon-o-paper-clip class="h-3.5 w-3.5" /> Proof</span>
                                                    <template x-for="file in filesOf('{{ $k }}')" :key="file.id">
                                                        <a :href="file.url" target="_blank" rel="noopener"
                                                           class="flex max-w-[16rem] items-center gap-2 rounded-full border border-slate-400 bg-white px-3 py-1 text-xs hover:bg-slate-100">
                                                            <span class="rounded px-1 text-[10px] font-bold text-white" :class="file.type === 'pdf' ? 'bg-red-600' : 'bg-blue-600'" x-text="file.type.toUpperCase()"></span>
                                                            <span class="truncate" x-text="file.name"></span>
                                                        </a>
                                                    </template>
                                                    <span x-show="!filesOf('{{ $k }}').length" class="text-xs font-semibold text-amber-600">No receipt attached</span>
                                                    <span x-show="breakdownOf('{{ $k }}')" x-cloak class="ml-auto text-xs text-slate-600">Added: <span class="font-mono" x-text="breakdownOf('{{ $k }}')"></span></span>
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                    {{-- Small panel that opens when the admin clicks this line --}}
                                    <tr x-show="activeKey === '{{ $k }}'" x-cloak class="border-b border-slate-300 bg-sky-50">
                                        <td colspan="7" class="px-3 py-3" @click.stop>
                                            <p x-show="err && activeKey === '{{ $k }}'" x-cloak class="mb-2 text-right text-xs font-semibold text-red-700" x-text="err"></p>
                                            <div class="flex flex-wrap items-center justify-end gap-3">
                                                <span x-show="isOut('{{ $k }}') && reasonOf('{{ $k }}')" class="mr-auto text-xs text-slate-600">
                                                    Declined – <span x-text="reasonOf('{{ $k }}')"></span>
                                                </span>
                                                <input x-show="!isOut('{{ $k }}')" type="text" x-model="reason" maxlength="500"
                                                       placeholder="Reason for declining, e.g. Receipt not provided" class="w-96 rounded border-slate-300 text-sm">
                                                <button type="button" x-show="!isOut('{{ $k }}')" @click="send('{{ $k }}', 'disallow')" :disabled="busy"
                                                        class="rounded-lg bg-red-600 px-4 py-1.5 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-50">Decline</button>
                                                <button type="button" x-show="isOut('{{ $k }}')" @click="send('{{ $k }}', 'restore')" :disabled="busy"
                                                        class="rounded-lg border border-slate-700 px-4 py-1.5 text-sm font-bold hover:bg-slate-800 hover:text-white disabled:opacity-50">Reinstate</button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="bg-slate-100">
                                    <td colspan="5" class="px-3 py-3 text-right font-extrabold">TOTAL</td>
                                    <td class="px-2 py-3 text-right font-semibold">RM</td>
                                    <td class="px-2 py-3"><div class="min-h-[2rem] border-2 border-slate-800 bg-white px-2 py-1 text-right font-mono font-bold" x-text="fmt(selectedClaim.total_amount)"></div></td>
                                </tr>
                            </tfoot>
                        </table>
                    </section>

                    <section class="overflow-hidden rounded-lg border-2 border-slate-800">
<div class="bg-slate-800 px-4 py-2 text-left font-bold text-white">Other Supporting Documents</div>
<div class="p-5">
                        <p x-show="!generalFiles.length" class="text-sm text-slate-500">No other documents.</p>
                        <ul class="flex flex-wrap gap-2">
                            <template x-for="file in generalFiles" :key="file.id">
                                <li>
                                    <a :href="file.url" target="_blank" rel="noopener"
                                       class="flex items-center gap-2 rounded-full border border-slate-400 bg-slate-100 px-3 py-1 text-sm hover:bg-slate-200">
                                        <span class="rounded px-1 text-[10px] font-bold text-white"
                                              :class="file.type === 'pdf' ? 'bg-red-600' : 'bg-blue-600'" x-text="file.type.toUpperCase()"></span>
                                        <span class="max-w-[16rem] truncate" x-text="file.name"></span>
                                    </a>
                                </li>
                            </template>
                        </ul>
                    </div>
</section>

                    <p x-show="selectedClaim.status === 'rejected' && selectedClaim.rejection_reason" class="text-sm text-red-700">
                        Rejection reason: <span x-text="selectedClaim.rejection_reason"></span>
                    </p>
                </div>
            </template>

            {{-- Admin action footer --}}
            <div class="relative border-t bg-white px-6 py-4" x-show="selectedClaim && selectedClaim.status === 'pending'">
                <div class="flex flex-wrap items-start justify-end gap-3">
                    <form method="POST" :action="selectedClaim ? '{{ url('/admin/claims') }}/' + selectedClaim.id + '/status' : '#'">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="approved">
                        <button :disabled="!hasValid" class="rounded-lg bg-green-600 px-6 py-2.5 font-bold text-white hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-40">Verify</button>
                    </form>

                    <form method="POST" :action="selectedClaim ? '{{ url('/admin/claims') }}/' + selectedClaim.id + '/status' : '#'" class="flex flex-col items-end gap-2">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="rejected">
                        <textarea x-show="rejecting" x-cloak name="rejection_reason" rows="2" maxlength="1000"
                                  placeholder="Reason for rejection (optional)" class="w-72 rounded border-slate-300 text-sm"></textarea>
                        <button type="button" x-show="!rejecting" @click="rejecting = true"
                                class="rounded-lg bg-red-600 px-6 py-2.5 font-bold text-white hover:bg-red-700">Reject</button>
                        <button x-show="rejecting" x-cloak class="rounded-lg bg-red-600 px-6 py-2.5 font-bold text-white hover:bg-red-700">Confirm Reject</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
