<?php

namespace App\Http\Controllers;

use App\Models\Claim;
use App\Models\ClaimItem;
use App\Services\ClaimCalculator;
use App\Services\ClaimPdf;
use App\Services\SignatureStore;
use App\Support\Period;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class AdminController extends Controller
{
    public const SORTS = [
        'newest' => 'Newest first',
        'oldest' => 'Oldest first',
        'lowest' => 'Lowest amount',
        'highest' => 'Highest amount',
        'name' => 'Staff name (A–Z)',
    ];

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['pending', 'awaiting', 'completed', 'rejected'], true) ? $request->query('tab') : 'pending';

        // Month + year only apply to Approved Claims (completed) and Rejected; pending / awaiting always show everything.
        // They always use a real month and year (default: this month), so the Excel export matches the screen.
        [$month, $year] = Period::resolve($request);
        $now = now(config('claim_rates.timezone', 'Asia/Kuala_Lumpur'));
        $month = $month ?: (int) $now->month;
        $year = $year ?: (int) $now->year;

        $query = Claim::with(['items', 'attachments', 'user']);
        if ($tab === 'pending') {
            $query->where('status', 'pending');
        } elseif ($tab === 'awaiting') {
            $query->awaiting();
        } elseif ($tab === 'completed') {
            $query->fullyApproved()->forPeriod($month, $year);
        } else {
            $query->where('status', 'rejected')->forPeriod($month, $year);
        }

        // One search box: staff name, staff ID or claim number.
        $search = trim(ltrim(trim((string) $request->query('q', '')), '#'));
        $search = mb_substr($search, 0, 60);
        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->where(fn ($q) => $q->where('full_name', 'like', $like)
                ->orWhere('staff_no', 'like', $like)
                ->orWhere('claim_no', 'like', $like));
        }

        $sorts = self::SORTS;
        $sort = array_key_exists($request->query('sort'), $sorts) ? $request->query('sort') : 'newest';
        match ($sort) {
            'oldest' => $query->orderBy('submitted_at')->orderBy('id'),
            'lowest' => $query->orderBy('total_amount')->orderByDesc('submitted_at'),
            'highest' => $query->orderByDesc('total_amount')->orderByDesc('submitted_at'),
            'name' => $query->orderBy('full_name')->orderByDesc('submitted_at'),
            default => $query->orderByDesc('submitted_at')->orderByDesc('id'),
        };

        $claims = $query->paginate($tab === 'awaiting' ? 100 : 15)->withQueryString();

        // Compact payload for the Alpine review / signing pop-ups.
        $payload = $claims->getCollection()->map(fn (Claim $c) => self::claimPayload($c))->values();

        $years = Period::years(Claim::select('claim_year')->distinct()->pluck('claim_year'));

        return view('admin.dashboard', [
            'claims' => $claims,
            'payload' => $payload,
            'tab' => $tab,
            'years' => $years,
            'month' => $month,
            'year' => $year,
            'search' => $search,
            'sort' => $sort,
            'sorts' => $sorts,
            'rows' => ClaimCalculator::displayRows(),
        ]);
    }

    /**
     * The director signs once (drawn in front of the admin); the same signature is applied to every selected claim.
     * Nothing is stored for later use, so a signature only exists when the director actually draws it.
     */
    public function sign(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'signature' => ['required', 'string'],
        ], [
            'ids.required' => 'Tick at least one claim to sign.',
            'signature.required' => 'The director needs to sign in the box first.',
        ]);

        $png = SignatureStore::normalise($data['signature'], 'signature', 'The director needs to sign in the box first.');
        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $session = (string) Str::uuid();
        $path = "signatures/director/{$session}.png";
        $admin = $request->user();

        $signed = DB::transaction(function () use ($ids, $png, $path, $session, $admin) {
            $claims = Claim::awaiting()->whereIn('id', $ids)->lockForUpdate()->get();
            if ($claims->count() !== count($ids)) {
                return null; // one of them is not awaiting any more (already signed, rejected or not found)
            }

            SignatureStore::put($path, $png);
            $now = now();
            foreach ($claims as $claim) {
                $claim->forceFill([
                    'director_signature' => $path,
                    'director_signed_at' => $now,
                    'sign_method' => 'drawn',
                    'sign_session' => $session,
                    'signed_by' => $admin->id,
                ])->save();
            }

            return $claims->count();
        });

        if ($signed === null) {
            return response()->json(['message' => 'Some selected claims are no longer waiting for approval. Please refresh the page and try again.'], 422);
        }

        session()->flash('status', $signed === 1 ? '1 claim signed and fully approved.' : "{$signed} claims signed and fully approved.");

        return response()->json(['ok' => true, 'signed' => $signed]);
    }

    /**
     * Printable claim form(s) as ONE PDF, each claim on its own page.
     * With full=1 the receipts / supporting documents follow each form, one per page.
     */
    public function form(Request $request, ClaimPdf $pdf)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'full' => ['nullable', 'boolean'],
        ]);

        $claims = Claim::whereIn('id', $data['ids'])
            ->where('status', '!=', 'rejected')
            ->orderBy('full_name')->orderBy('submitted_at')
            ->get();
        abort_if($claims->isEmpty(), 404);

        $full = (bool) ($data['full'] ?? false);
        $name = $claims->count() === 1 ? "claim-{$claims->first()->claim_number}" : 'claims-'.now(config('claim_rates.timezone'))->format('Y-m-d');
        $name .= $full ? '-with-attachments.pdf' : '.pdf';

        try {
            $output = $pdf->render($claims, $full);
        } catch (\RuntimeException $e) {
            return ClaimPdf::errorResponse($e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return ClaimPdf::errorResponse('Something went wrong while making the PDF.'.(config('app.debug') ? ' ['.class_basename($e).': '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine().']' : ''));
        }

        return response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Fallback (director outstation): the admin uploads the PDF the director signed. */
    public function uploadSigned(Request $request, Claim $claim)
    {
        if ($claim->stage !== 'awaiting') {
            return back()->withErrors(['status' => "Claim #{$claim->claim_number} is not waiting for approval."]);
        }

        $check = Validator::make(
            $request->all(),
            ['signed_pdf' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('claim_rates.max_file_kb')]],
            ['signed_pdf.required' => 'Choose the signed PDF first.', 'signed_pdf.mimes' => 'The signed form must be a PDF.', 'signed_pdf.mimetypes' => 'The signed form must be a PDF.', 'signed_pdf.max' => 'The signed PDF is too large (10 MB maximum).']
        );
        if ($check->fails()) {
            return back()->withErrors(['status' => $check->errors()->first()]);
        }

        $path = $request->file('signed_pdf')->storeAs('signed-forms', "{$claim->id}-".Str::uuid().'.pdf', 'local');

        $claim->forceFill([
            'signed_form_path' => $path,
            'director_signed_at' => now(),
            'sign_method' => 'uploaded',
            'signed_by' => $request->user()->id,
        ])->save();

        return back()->with('status', "Claim #{$claim->claim_number} signed form uploaded and fully approved.");
    }

    public function signedCopy(Claim $claim)
    {
        abort_unless($claim->signed_form_path && Storage::disk('local')->exists($claim->signed_form_path), 404);

        return response()->file(Storage::disk('local')->path($claim->signed_form_path), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="claim-'.$claim->claim_number.'-signed.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updateStatus(Request $request, Claim $claim)
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($claim->status !== 'pending') {
            return back()->withErrors(['status' => "Claim #{$claim->claim_number} has already been {$claim->status}."]);
        }

        if ($data['status'] === 'approved') {
            // Approving needs at least one valid (not disallowed) line.
            if ($claim->items()->where('disallowed', false)->doesntExist()) {
                return back()->withErrors(['status' => 'Every line of this claim is declined. Reject the claim instead.']);
            }
            $claim->recalculateTotal();
        }

        $claim->forceFill([
            'status' => $data['status'],
            'rejection_reason' => $data['status'] === 'rejected' ? ($data['rejection_reason'] ?? null) : null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        $message = $data['status'] === 'approved'
            ? "Claim #{$claim->claim_number} verified. It is now under Awaiting Approval, ready for the Immediate Superior's signature."
            : "Claim #{$claim->claim_number} rejected.";

        return back()->with('status', $message);
    }

    /** Disallow one line of a pending claim. The claim total is recalculated from the valid lines. */
    public function disallowItem(Request $request, Claim $claim, ClaimItem $item): JsonResponse
    {
        $this->guardItem($claim, $item);

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Please enter a reason for declining.']);

        $item->forceFill([
            'disallowed' => true,
            'disallow_reason' => $data['reason'] ?? null,
            'disallowed_by' => $request->user()->id,
            'disallowed_at' => now(),
        ])->save();

        return $this->respond($claim);
    }

    /** Bring a disallowed line back (only while the claim is still pending). */
    public function restoreItem(Request $request, Claim $claim, ClaimItem $item): JsonResponse
    {
        $this->guardItem($claim, $item);

        $item->forceFill([
            'disallowed' => false,
            'disallow_reason' => null,
            'disallowed_by' => null,
            'disallowed_at' => null,
        ])->save();

        return $this->respond($claim);
    }

    private function guardItem(Claim $claim, ClaimItem $item): void
    {
        abort_unless($item->claim_id === $claim->id, 404);
        abort_if($claim->status !== 'pending', 422, 'Only pending claims can be changed.');
    }

    private function respond(Claim $claim): JsonResponse
    {
        $claim->recalculateTotal();
        $claim->load(['items', 'attachments']);

        return response()->json(['claim' => self::claimPayload($claim)]);
    }

    public static function claimPayload(Claim $c): array
    {
        return $c->reviewPayload(false);
    }
}
