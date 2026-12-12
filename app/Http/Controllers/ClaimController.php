<?php

namespace App\Http\Controllers;

use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Services\ClaimCalculator;
use App\Services\ClaimPdf;
use App\Services\SignatureStore;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClaimController extends Controller
{
    public function create(Request $request)
    {
        // Heading "CLAIM OF <MONTH YEAR>" follows the calendar (Malaysia time) on every page load.
        return view('claims.create', [
            'period' => strtoupper(now(config('claim_rates.timezone'))->format('F Y')),
        ]);
    }

    public function store(Request $request, ClaimCalculator $calculator)
    {
        $fileRules = [
            'file',
            'mimes:'.implode(',', config('claim_rates.allowed_mimes')),
            'mimetypes:application/pdf,image/jpeg',
            'max:'.config('claim_rates.max_file_kb'),
        ];

        $rules = [
            'full_name' => ['required', 'string', 'max:255'],
            'designation' => ['required', 'string', 'max:255'],
            'department' => ['required', 'string', 'max:255'],
            'staff_no' => ['required', 'string', 'max:50'],
            'bank_account' => ['required', 'string', 'max:255'],
            'vehicle_reg_no' => ['nullable', 'string', 'max:30'],
            'vehicle_type' => ['nullable', 'string', 'max:50'],
            'vehicle_model' => ['nullable', 'string', 'max:100'],
            'vehicle_capacity' => ['nullable', 'string', 'max:50'],
            'vehicle_ownership' => ['nullable', 'string', 'max:50'],

            // Trip details are optional.
            'trip_from' => ['nullable', 'string', 'max:255'],
            'trip_to' => ['nullable', 'string', 'max:255'],
            'trip_date' => ['nullable', 'date', 'required_with:trip_end_date'],
            'trip_end_date' => ['nullable', 'date', 'after_or_equal:trip_date'],
            'trip_job' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'array'],
            'notes.travelling_other' => ['nullable', 'string', 'max:100'],

            // Declaration + the claimant's drawn signature (checked and stored privately below).
            'declare' => ['accepted'],
            'signature' => ['required', 'string'],

            'items' => ['required', 'array'],

            // Receipts per claim line: proofs[<line key>][] (any number of files, 10 MB each).
            'proofs' => ['nullable', 'array'],
            'proofs.*' => ['nullable', 'array'],
            'proofs.*.*' => $fileRules,

            // "Other supporting documents" are optional and not tied to a line.
            'attachments' => ['nullable', 'array'],
            'attachments.*' => $fileRules,
        ];

        // Per-row numeric bounds generated from the rate matrix.
        // Receipt-backed lines also accept several amounts added together, e.g. "1.10 + 2.40".
        foreach (config('claim_rates.rows') as $row) {
            $rules['items.'.$row['key']] = empty($row['sum'])
                ? ['nullable', 'numeric', 'min:0', 'max:'.$row['max']]
                : ['nullable', 'string', 'max:255', function ($attribute, $value, $fail) use ($row) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    [$sum] = ClaimCalculator::evaluate($value);
                    if ($sum <= 0 && ! preg_match('/^\s*0+(\.0+)?\s*$/', (string) $value)) {
                        $fail('Amount for '.$row['label'].': type a number such as 12.50, or amounts joined with + such as 1.10 + 2.40.');
                    } elseif ($sum > $row['max']) {
                        $fail('Amount for '.$row['label'].' is too large.');
                    }
                }];
        }

        $data = $request->validate($rules, [
            'declare.accepted' => 'Please tick the declaration that the claims are correct.',
            'signature.required' => 'Please sign in the signature box.',
            'trip_date.required_with' => 'Please enter the start date of the trip.',
            'trip_end_date.after_or_equal' => 'The trip end date cannot be before the start date.',
            'attachments.*.mimes' => 'Attachments must be PDF or JPG files.',
            'attachments.*.mimetypes' => 'Attachments must be PDF or JPG files.',
            'proofs.*.*.mimes' => 'Receipts must be PDF or JPG files.',
            'proofs.*.*.mimetypes' => 'Receipts must be PDF or JPG files.',
        ]);

        // Recalculate server-side: any total sent by the browser is ignored.
        $result = $calculator->calculate($data['items'], $data['notes'] ?? []);
        if ($result['total'] <= 0) {
            throw ValidationException::withMessages(['items' => 'Enter at least one claim item with a value above zero.']);
        }

        // Every line that needs a receipt must have at least one file.
        $proofFiles = [];
        foreach ((array) $request->file('proofs', []) as $key => $files) {
            $proofFiles[$key] = array_values(array_filter((array) $files));
        }
        $missing = [];
        foreach (config('claim_rates.rows') as $row) {
            $filled = collect($result['lines'])->contains('item_key', $row['key']);
            if ($filled && ! empty($row['proof']) && empty($proofFiles[$row['key']])) {
                $missing[] = $row['label'];
            }
        }
        if ($missing) {
            throw ValidationException::withMessages(['proofs' => 'Please attach a receipt or proof for: '.implode(', ', $missing).'.']);
        }

        // Validate the drawn signature (throws a normal validation error if it is empty or not a real image).
        $signaturePng = SignatureStore::normalise($data['signature']);

        $storedPaths = [];

        try {
            $claim = DB::transaction(function () use ($request, $data, $result, $proofFiles, $signaturePng, &$storedPaths) {
                $now = now();
                $local = now(config('claim_rates.timezone')); // claim month/year follow Malaysia time

                $claim = Claim::create([
                    'user_id' => $request->user()->id,
                    'full_name' => $data['full_name'],
                    'designation' => $data['designation'] ?? null,
                    'department' => $data['department'] ?? null,
                    'staff_no' => $data['staff_no'],
                    'bank_account' => $data['bank_account'],
                    'vehicle_reg_no' => $data['vehicle_reg_no'] ?? null,
                    'vehicle_type' => $data['vehicle_type'] ?? null,
                    'vehicle_model' => $data['vehicle_model'] ?? null,
                    'vehicle_capacity' => $data['vehicle_capacity'] ?? null,
                    'vehicle_ownership' => $data['vehicle_ownership'] ?? null,
                    'trip_from' => $data['trip_from'] ?? null,
                    'trip_to' => $data['trip_to'] ?? null,
                    'trip_date' => $data['trip_date'] ?? null,
                    'trip_end_date' => $data['trip_end_date'] ?? null,
                    'trip_job' => $data['trip_job'] ?? null,
                    'total_amount' => $result['total'],
                    'submitted_at' => $now,
                    'claim_month' => $local->month,
                    'claim_year' => $local->year,
                    'declared_at' => $now,
                    'claim_no' => Claim::generateClaimNo(),
                ]);

                // Claimant's signature: private storage, one file per claim.
                $sigPath = SignatureStore::put("signatures/claims/{$claim->id}/claimant.png", $signaturePng);
                $storedPaths[] = $sigPath;
                $claim->update(['claimant_signature' => $sigPath]);

                $claim->items()->createMany($result['lines']);

                // Receipts tied to a claim line, then the optional "other supporting documents".
                $filledKeys = collect($result['lines'])->pluck('item_key')->all();
                $groups = [];
                foreach ($proofFiles as $key => $files) {
                    if (in_array($key, $filledKeys, true)) {
                        $groups[] = [$key, $files];
                    }
                }
                $groups[] = [null, array_values(array_filter((array) $request->file('attachments', [])))];

                foreach ($groups as [$itemKey, $files]) {
                    foreach ($files as $file) {
                        // Random server-side name; the client filename is only stored as display text.
                        $ext = $file->guessExtension() === 'pdf' ? 'pdf' : 'jpg';
                        $path = $file->storeAs("claims/{$claim->id}", Str::uuid().'.'.$ext, 'local');
                        $storedPaths[] = $path;

                        $claim->attachments()->create([
                            'item_key' => $itemKey,
                            'file_path' => $path,
                            'original_name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
                            'file_type' => $ext,
                            'file_size' => $file->getSize(),
                        ]);
                    }
                }

                return $claim;
            });
        } catch (\Throwable $e) {
            // Roll back files too if the DB transaction failed.
            Storage::disk('local')->delete($storedPaths);
            report($e);

            return back()->withInput()->withErrors(['submit' => 'Could not save your claim. Please try again.']);
        }

        return redirect()->route('claims.history')
            ->with('status', "Claim #{$claim->claim_number} submitted successfully.");
    }

    public function history(Request $request)
    {
        $user = $request->user();

        // Opens on the current month; "filtered" in the URL means the person chose a month / year (or "all").
        [$month, $year] = Period::resolve($request);

        $claims = $user->claims()
            ->with(['items', 'attachments'])
            ->forPeriod($month, $year)
            ->latest('submitted_at')
            ->paginate(10)
            ->withQueryString();

        // Compact data for the read-only claim pop-up (disallow marks only on approved claims).
        $payload = $claims->getCollection()->map(fn ($c) => $c->reviewPayload(true))->values();

        $years = Period::years($user->claims()->select('claim_year')->distinct()->pluck('claim_year'));

        return view('claims.history', [
            'claims' => $claims,
            'payload' => $payload,
            'years' => $years,
            'month' => $month,
            'year' => $year,
            'rows' => \App\Services\ClaimCalculator::displayRows(),
        ]);
    }

    /**
     * Staff print their OWN claim as a PDF (paper backup): the claim form, or the form followed by
     * every receipt / supporting document (full=1). Rejected claims cannot be printed.
     */
    public function print(Request $request, Claim $claim, ClaimPdf $pdf)
    {
        abort_unless((int) $claim->user_id === (int) $request->user()->id, 403);
        abort_if($claim->status === 'rejected', 404);

        $full = $request->boolean('full');

        try {
            $output = $pdf->render(collect([$claim]), $full);
        } catch (\RuntimeException $e) {
            return ClaimPdf::errorResponse($e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return ClaimPdf::errorResponse('Something went wrong while making the PDF.'.(config('app.debug') ? ' ['.class_basename($e).': '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine().']' : ''));
        }

        return response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="claim-'.$claim->claim_number.($full ? '-with-attachments' : '').'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Authorised download/preview of a private attachment (owner or admin). */
    public function attachment(Request $request, ClaimAttachment $attachment)
    {
        $claim = $attachment->claim;
        abort_unless($request->user()->isAdmin() || $claim->user_id === $request->user()->id, 403);
        abort_unless(Storage::disk('local')->exists($attachment->file_path), 404);

        return response()->file(Storage::disk('local')->path($attachment->file_path), [
            'Content-Type' => $attachment->file_type === 'pdf' ? 'application/pdf' : 'image/jpeg',
            'Content-Disposition' => 'inline; filename="'.addslashes($attachment->original_name).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
