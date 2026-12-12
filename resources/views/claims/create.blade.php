@extends('layouts.app')
@section('title', 'Submit New Claim – Apex')

@push('head')
<script>window.CLAIM_RATES = @json(config('claim_rates'));</script>
@endpush

@section('content')
<form method="POST" action="{{ route('claims.store') }}" enctype="multipart/form-data"
      x-data="claimCalculator(@js(old('items', [])), @js(old('notes', [])))" @submit="validate($event)" class="mx-auto max-w-6xl space-y-6">
    @csrf

    {{-- First screen: the title and the Claimant Details box fill the visible area, so Trip Details starts below the fold. --}}
    <div class="flex min-h-[calc(100vh-72px)] flex-col gap-6">
    <x-page-title light="CLAIM OF" :bold="$period" />

    @if ($errors->any())
        <div class="rounded-md border border-red-300 bg-red-50 p-4 text-sm text-red-800">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $e) <li>{{ $e }}</li> @endforeach
            </ul>
        </div>
    @endif

    {{-- Employee info (all boxes start empty) --}}
    <section class="flex flex-1 flex-col overflow-hidden rounded-lg border-2 border-slate-800 bg-white">
<div class="bg-slate-800 px-4 py-2 text-center font-bold text-white">Claimant Details</div>
<div class="flex flex-1 flex-col p-6">
        @php
            $left = [
                'full_name' => 'Full Name',
                'designation' => 'Designation',
                'department' => 'Department',
                'staff_no' => 'Staff No',
                'bank_account' => 'Bank & Account No',
            ];
            $right = [
                'vehicle_reg_no' => 'Vehicle registration no',
                'vehicle_type' => 'Type',
                'vehicle_model' => 'Vehicle Model',
                'vehicle_capacity' => 'Capacity',
                'vehicle_ownership' => 'Ownership',
            ];
        @endphp
        <div class="grid flex-1 gap-x-10 gap-y-4 md:grid-cols-2">
            <div class="flex flex-col justify-between gap-4">
                @foreach ($left as $name => $label)
                    <label class="block">
                        <span class="mb-1 block text-sm font-semibold">{{ $label }} <span class="font-bold text-red-600">*</span></span>
                        <input type="text" name="{{ $name }}" value="{{ old($name) }}" autocomplete="off" required
                               class="w-full rounded-none border-slate-500">
                    </label>
                @endforeach
            </div>
            <div class="flex flex-col justify-between gap-4">
                @foreach ($right as $name => $label)
                    <label class="block">
                        <span class="mb-1 block text-sm font-semibold">{{ $label }}</span>
                        <input type="text" name="{{ $name }}" value="{{ old($name) }}" autocomplete="off"
                               class="w-full rounded-none border-slate-500">
                    </label>
                @endforeach
            </div>
        </div>
    </div>
</section>
    </div>

    {{-- Trip details (optional, never required) --}}
    <section class="overflow-hidden rounded-lg border-2 border-slate-800 bg-white">
        <div class="bg-slate-800 px-4 py-2 text-center font-bold text-white">Trip Details</div>
        <div class="p-6">
            <span class="mb-2 block text-sm font-bold">Destination</span>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-semibold">From</span>
                    <input type="text" name="trip_from" value="{{ old('trip_from') }}" maxlength="255" autocomplete="off" class="w-full rounded-none border-slate-500">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-semibold">To</span>
                    <input type="text" name="trip_to" value="{{ old('trip_to') }}" maxlength="255" autocomplete="off" class="w-full rounded-none border-slate-500">
                </label>
            </div>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-bold">Start Date</span>
                    <input type="date" name="trip_date" value="{{ old('trip_date') }}" class="w-full rounded-none border-slate-500">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-bold">End Date</span>
                    <input type="date" name="trip_end_date" value="{{ old('trip_end_date') }}" class="w-full rounded-none border-slate-500">
                </label>
            </div>
            <label class="mt-4 block">
                <span class="mb-1 block text-sm font-semibold">Job Description &amp; Location</span>
                <textarea name="trip_job" rows="2" maxlength="1000" class="w-full rounded-none border-slate-500">{{ old('trip_job') }}</textarea>
            </label>
        </div>
    </section>

    {{-- Claims table: 7 columns --}}
    <section class="overflow-x-auto rounded-lg border-2 border-slate-800 bg-white">
        <table class="w-full min-w-[60rem] table-fixed border-collapse text-sm">
            <colgroup>
                <col class="w-60"><col class="w-36"><col class="w-40"><col class="w-44"><col class="w-40"><col class="w-12"><col class="w-32">
            </colgroup>
            <thead>
                <tr><th colspan="7" class="bg-slate-800 px-4 py-2 text-center text-white">Types of Claims allowed</th></tr>
                {{-- Two always-visible hints for the whole table (not tied to one row) --}}
                <tr>
                    <td colspan="7" class="border-b border-slate-300 bg-slate-50 px-3 py-2.5 text-center text-xs text-slate-700">
                        <p><span class="font-bold">*1</span> = First 14 days of travel &nbsp;&middot;&nbsp; <span class="font-bold">*2</span> = 15th day of travel onwards</p>
                        <p class="mt-1"><span class="font-bold">Hardship allowance (Office work)</span> = Administrative work &nbsp;&middot;&nbsp; <span class="font-bold">Hardship allowance (Site work)</span> = Physical / Manual work</p>
                    </td>
                </tr>
            </thead>
            <tbody>
                @php $travelHeadingDone = false; @endphp
                @foreach (config('claim_rates.rows') as $row)
                    @php $isMileage = $row['layout'] === 'mileage'; @endphp
                    @if ($row['key'] === 'travelling_fuel')
                        {{-- Travelling heading line with the running total --}}
                        <tr class="border-b border-t border-slate-300 border-t-slate-400">
                            <td colspan="5" class="px-3 py-2 font-semibold">Travelling</td>
                            <td class="px-2 py-2 text-right font-semibold">RM</td>
                            <td class="px-2 py-2"><div class="border border-slate-500 bg-slate-100 px-2 py-1 text-right font-mono font-semibold" x-text="fmt(travellingTotal)">0.00</div></td>
                        </tr>
                    @endif
                    <tr class="border-b border-slate-300 {{ $row['title'] ? 'border-t border-t-slate-400' : '' }}">
                        {{-- 1 Description --}}
                        <td class="px-3 py-2 align-middle">
                            @if ($row['title']) <span class="block font-semibold">{{ $row['title'] }}</span> @endif
                            @if ($row['sub']) <span class="block text-xs font-normal text-slate-500">{{ $row['sub'] }}</span> @endif
                            @if (! empty($row['part']) && empty($row['text'])) <span class="block pl-4 text-slate-700">{{ $row['part'] }}</span> @endif
                            @if (! empty($row['text']))
                                <div class="pl-4">
                                    <input type="text" name="notes[{{ $row['key'] }}]" x-model="notes.{{ $row['key'] }}" maxlength="100" autocomplete="off"
                                           placeholder="Other (please specify)" class="w-full rounded-none border-slate-500 py-1 text-sm">
                                </div>
                            @endif
                        </td>

                        @if ($isMileage)
                            {{-- 2 Tier name, 3 (blank), 4 Input + km, 5 Price: same columns as the rows above and below --}}
                            <td class="px-2 py-2 text-slate-700">{{ $row['tier'] }}</td>
                            <td class="px-2 py-2"></td>
                            <td class="px-2 py-2">
                                <div class="flex items-center gap-2">
                                    <input type="number" step="0.01" min="0" max="{{ $row['max'] }}"
                                           name="items[{{ $row['key'] }}]" x-model.number="form.{{ $row['key'] }}" @wheel="$el.blur()"
                                           class="w-28 min-w-0 rounded-none border-slate-500 py-1 text-right">
                                    <span class="shrink-0 font-semibold text-slate-600">km</span>
                                </div>
                            </td>
                            <td class="px-2 py-2 text-slate-600">{{ $row['rate_text'] }}</td>
                        @else
                            {{-- 2 Input, 3 Unit, 4 Rate, 5 Rule --}}
                            <td class="px-2 py-2">
                                <div class="flex items-center gap-2">
                                    @if ($row['unit'] === 'RM') <span class="shrink-0 font-semibold text-slate-600">RM</span> @endif
                                    @if (! empty($row['sum']))
                                    <input type="text" inputmode="decimal" autocomplete="off" maxlength="255"
                                           name="items[{{ $row['key'] }}]" x-model="form.{{ $row['key'] }}"
                                           :class="badAmount('{{ $row['key'] }}') ? 'border-red-500 bg-red-50' : 'border-slate-500'"
                                           class="min-w-0 flex-1 rounded-none py-1 text-right">
                                @else
                                    <input type="number" step="0.01" min="0" max="{{ $row['max'] }}"
                                           name="items[{{ $row['key'] }}]" x-model.number="form.{{ $row['key'] }}" @wheel="$el.blur()"
                                           class="min-w-0 flex-1 rounded-none border-slate-500 py-1 text-right">
                                    @endif
                                </div>
                            </td>
                            <td class="px-2 py-2 text-slate-600">{{ $row['unit'] === 'RM' ? '' : $row['unit'] }}</td>
                            <td class="px-2 py-2">{{ $row['rate_text'] }}</td>
                            <td class="px-2 py-2 text-slate-600">{{ $row['rule'] }}</td>
                        @endif

                        {{-- 6 Currency --}}
                        <td class="px-2 py-2 text-right font-semibold">RM</td>
                        {{-- 7 Result --}}
                        <td class="px-2 py-2">
                            <div class="border border-slate-500 bg-slate-100 px-2 py-1 text-right font-mono"
                                 x-text="fmt(amounts.{{ $row['key'] }})">0.00</div>
                        </td>
                    </tr>
                    @if (! empty($row['proof']))
                        {{-- Receipt / proof for this line: appears once an amount is entered --}}
                        <tr x-show="num('{{ $row['key'] }}') > 0" x-cloak class="border-b border-slate-300 bg-slate-50">
                            <td colspan="7" class="px-3 py-2.5">
                                <div class="flex flex-wrap items-center gap-2 pl-4">
                                    <label class="relative inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-slate-500 bg-white px-3.5 py-1.5 text-xs font-bold text-slate-800 shadow-sm transition hover:bg-slate-100">
                                        <x-heroicon-o-paper-clip class="h-4 w-4" /> Attach receipt / proof
                                        <input type="file" id="proof_{{ $row['key'] }}" name="proofs[{{ $row['key'] }}][]" multiple
                                               accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg" class="sr-only" @change="addProofs('{{ $row['key'] }}', $event)">
                                    </label>
                                    <span x-show="!(proofs['{{ $row['key'] }}'] || []).length" class="inline-flex items-center gap-1 text-xs font-semibold"
                                          :class="attempted ? 'text-red-600' : 'text-amber-600'">
                                        <x-heroicon-s-exclamation-circle class="h-4 w-4" /> Receipt required
                                    </span>
                                    <template x-for="(file, i) in (proofs['{{ $row['key'] }}'] || [])" :key="file.name + file.size">
                                        <span class="flex h-7 max-w-[12.5rem] items-center gap-1 rounded-full border border-slate-400 bg-white pl-1 pr-0.5 text-[11px]">
                                            <button type="button" @click="openPreview(file)" title="Click to preview this file"
                                                    class="flex min-w-0 flex-1 items-center gap-2 rounded-full pl-0.5 pr-2 text-left hover:bg-slate-100">
                                                <span class="flex h-5 w-5 shrink-0 items-center justify-center overflow-hidden rounded bg-white">
                                                    <img x-show="!isPdf(file)" :src="isPdf(file) ? '' : urlFor(file)" alt="" class="h-full w-full object-cover">
                                                    <span x-show="isPdf(file)" class="flex h-full w-full items-center justify-center bg-red-600 text-[7px] font-bold text-white">PDF</span>
                                                </span>
                                                <span x-text="file.name" class="min-w-0 flex-1 truncate"></span>
                                            </button>
                                            <button type="button" @click="removeProof('{{ $row['key'] }}', i)" aria-label="Remove file"
                                                    class="shrink-0 rounded-full p-1 text-slate-500 hover:bg-slate-200 hover:text-slate-900">
                                                <x-heroicon-s-x-mark class="h-3.5 w-3.5" />
                                            </button>
                                        </span>
                                    </template>
                                    <span x-show="terms('{{ $row['key'] }}').length > 1" x-cloak class="ml-auto text-xs font-medium text-slate-500">
                                        <span x-text="terms('{{ $row['key'] }}').length"></span> amounts added
                                    </span>
                                </div>
                                <p x-show="proofError['{{ $row['key'] }}']" x-cloak class="mt-1 pl-4 text-xs text-red-600" x-text="proofError['{{ $row['key'] }}']"></p>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
            <tfoot>
                <tr class="bg-slate-100">
                    <td colspan="5" class="px-3 py-3 text-right text-base font-extrabold">TOTAL</td>
                    <td class="px-2 py-3 text-right font-semibold">RM</td>
                    <td class="px-2 py-3">
                        <div class="border-2 border-slate-800 bg-white px-2 py-1 text-right font-mono font-bold" x-text="fmt(total)">0.00</div>
                    </td>
                </tr>
                {{-- Signatures: claimant draws here; the director signs later (screen or paper) --}}
                <tr>
                    <td colspan="7" class="border-t-2 border-slate-800 bg-white p-4" @sig-change="onSig($event)">
                        {{-- Stacked: claimant first, immediate superior right below. Small boxes (signing only). --}}
                        <div class="space-y-5">
                            <div>
                                <label class="flex cursor-pointer items-start gap-2">
                                    <input type="checkbox" name="declare" value="1" x-model="declared" class="mt-0.5 h-4 w-4 rounded border-slate-500">
                                    <span class="text-xs font-semibold">I verify that the above claims are correct.</span>
                                </label>
                                <input type="hidden" name="signature" :value="signature">
                                <div class="mt-2 w-60 max-w-full" x-data="signaturePad()">
                                    <canvas x-ref="canvas" style="touch-action: none"
                                            @pointerdown="start($event)" @pointermove="move($event)" @pointerup="end()" @pointerleave="end()" @pointercancel="end()"
                                            class="h-20 w-full cursor-crosshair rounded border border-dashed border-slate-500 bg-white"></canvas>
                                    <div class="mt-1 flex items-center justify-between">
                                        <span class="text-xs font-bold">Signature of Claimant <span class="text-red-600">*</span></span>
                                        <button type="button" @click="clear()" class="rounded-full border border-slate-500 px-2.5 py-0.5 text-[11px] font-bold hover:bg-slate-100">Clear</button>
                                    </div>
                                </div>
                            </div>
                            <div>
                                <p class="text-xs font-semibold">It is hereby confirmed that this staff has completed the tasks stated in this claim on the dates and sites/places mentioned.</p>
                                <div class="mt-2 h-20 w-60 max-w-full rounded border border-dashed border-slate-300 bg-slate-50"></div>
                                <div class="mt-1 text-xs font-bold">Signature of Immediate Superior</div>
                            </div>
                        </div>
                    </td>
                </tr>
            </tfoot>
        </table>
    </section>

    {{-- Attachments --}}
    <section class="overflow-hidden rounded-lg border-2 border-slate-800 bg-white">
<div class="bg-slate-800 px-4 py-2 text-center font-bold text-white">Other Supporting Documents</div>
<div class="p-6">

        <div class="flex items-center gap-3">
            <label class="relative cursor-pointer rounded border border-slate-600 bg-slate-100 px-4 py-2 text-sm font-semibold hover:bg-slate-200">
                Choose File
                <input type="file" name="attachments[]" x-ref="fileInput" multiple accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg"
                       class="sr-only" @change="addFiles($event)">
            </label>
            <span class="text-sm text-slate-500" x-text="fileStatus">No file chosen</span>
        </div>
        <p class="mt-2 text-xs text-slate-500">Optional, for anything that does not belong to one line above (for example an approval email). PDF or JPG, up to 10 MB each.</p>

        <p x-show="fileError" x-cloak x-text="fileError" class="mt-2 text-sm text-red-600"></p>

        <ul class="mt-4 flex flex-col gap-2">
            <template x-for="(file, i) in files" :key="file.name + file.size">
                <li class="flex h-14 w-full max-w-xl items-center gap-1 rounded-full border border-slate-400 bg-slate-100 pl-2 pr-2 text-sm">
                    <button type="button" @click="openPreview(file)" title="Click to preview this file"
                            class="flex h-11 min-w-0 flex-1 items-center gap-3 rounded-full pl-1 pr-3 text-left hover:bg-slate-200">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded bg-white">
                            <img x-show="!isPdf(file)" :src="isPdf(file) ? '' : urlFor(file)" alt="" class="h-full w-full object-cover">
                            <span x-show="isPdf(file)" class="flex h-full w-full items-center justify-center bg-red-600 text-[10px] font-bold text-white">PDF</span>
                        </span>
                        <span class="w-11 shrink-0 rounded py-0.5 text-center text-[10px] font-bold text-white"
                              :class="isPdf(file) ? 'bg-red-600' : 'bg-blue-600'" x-text="isPdf(file) ? 'PDF' : 'JPG'"></span>
                        <span x-text="file.name" class="min-w-0 flex-1 truncate underline decoration-dotted"></span>
                    </button>
                    <button type="button" @click="removeFile(i)" aria-label="Remove file"
                            class="shrink-0 rounded-full p-1 text-slate-500 hover:bg-slate-300 hover:text-slate-900">
                        <x-heroicon-s-x-mark class="h-4 w-4" />
                    </button>
                </li>
            </template>
        </ul>
    </div>
</section>

    <p x-show="submitError" x-cloak x-text="submitError" class="rounded-lg bg-white px-4 py-2 text-sm font-medium text-red-600"></p>

    <button type="submit" :disabled="submitting"
            class="w-full rounded-lg bg-slate-900 py-4 text-lg font-bold uppercase tracking-wider text-white hover:bg-slate-700 disabled:opacity-60">
        <span x-text="submitting ? 'Submitting…' : 'Submit Claim'">Submit Claim</span>
    </button>
    {{-- File preview pop-up (shows the chosen file before it is submitted) --}}
    <div x-show="previewFile" x-cloak x-transition.opacity @keydown.escape.window="closePreview()"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4" @click.self="closePreview()">
        <div class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl" @click.stop>
            <div class="flex items-center justify-between border-b px-5 py-3">
                <span class="truncate font-semibold" x-text="previewFile ? previewFile.name : ''"></span>
                <button type="button" @click="closePreview()" class="rounded-full p-1.5 hover:bg-slate-200" aria-label="Close preview">
                    <x-heroicon-o-x-mark class="h-6 w-6" />
                </button>
            </div>
            <div class="flex min-h-0 flex-1 items-center justify-center overflow-auto bg-slate-100 p-3">
                <template x-if="previewFile && !isPdf(previewFile)">
                    <img :src="previewUrl" alt="Preview" class="max-h-[78vh] max-w-full object-contain">
                </template>
                <template x-if="previewFile && isPdf(previewFile)">
                    <iframe :src="previewUrl" class="h-[78vh] w-full bg-white" title="PDF preview"></iframe>
                </template>
            </div>
        </div>
    </div>
</form>
@endsection
